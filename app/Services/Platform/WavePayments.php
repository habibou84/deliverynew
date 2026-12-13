<?php

namespace App\Services\Platform;

use App\Enums\PlatformTemplate;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Jobs\AlertWaveValidator;
use App\Models\PlatformInvoice;
use App\Models\PlatformSetting;
use App\Models\PlatformWavePayment;
use App\Models\User;
use App\Notifications\WavePaymentDecided;
use App\Notifications\WavePaymentReceived;
use App\Notifications\WavePaymentToValidate;
use App\Services\Messaging\Gateways\SmsGateway;
use App\Support\Money;
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Paiement d'une facture de la plateforme par le lien marchand Wave : l'entreprise annonce le paiement (numéro qui
 * paie), paie dans Wave (lien ou QR code), puis appuie sur « J'ai payé ». Le validateur est prévenu à chaque étape
 * (WhatsApp depuis le numéro de Jibiat d'abord, puis e-mail, puis SMS, et toujours la cloche de la console) et confirme quand le message de Wave arrive : le paiement est
 * alors enregistré sur la facture. Quand un téléphone transmet les notifications de Wave Business (validation
 * automatique, voir WaveNotifications), le validateur n'est prévenu que si le paiement déclaré n'a pas été validé seul
 * au bout d'une minute. Tant qu'un paiement déclaré payé n'est pas décidé, le validateur est relancé (REMINDERS) :
 * WhatsApp et e-mail à chaque fois, SMS aux deux premières relances, cloche de la console.
 */
class WavePayments
{
    /** Validation automatique : délai laissé à la notification de Wave Business avant de prévenir le validateur (secondes) */
    public const AUTO_WAIT = 60;

    /** Relances d'un paiement déclaré payé et toujours pas décidé : minutes écoulées depuis « J'ai payé » */
    public const REMINDERS = [3, 5, 10, 15, 20, 25, 30, 40, 50, 60];

    /** Relances accompagnées d'un SMS (les premières) */
    private const SMS_REMINDERS = 2;

    public function __construct(
        private readonly WaveSettings $settings,
        private readonly Billing $billing,
        private readonly SmsGateway $sms,
        private readonly PlatformWhatsApp $whatsapp,
    ) {}

    public function start(PlatformInvoice $invoice, User $user, string $payerPhone): PlatformWavePayment
    {
        if (! $this->settings->enabled()) {
            throw ValidationException::withMessages(['payer_phone' => 'Le paiement par Wave n\'est pas encore disponible. Utilisez les instructions de paiement.']);
        }
        if ($invoice->status !== PlatformInvoice::OPEN || $invoice->balance() <= 0) {
            throw ValidationException::withMessages(['payer_phone' => 'Cette facture n\'est plus à payer.']);
        }

        $payment = PlatformWavePayment::create([
            'platform_invoice_id' => $invoice->id,
            'company_id' => $invoice->company_id,
            'amount' => $invoice->balance(),
            'payer_phone' => $payerPhone,
            'user_id' => $user->id,
        ]);
        // Validation automatique en place : personne à prévenir tant que l'entreprise n'a pas déclaré avoir payé
        if (! $this->automatic()) {
            $this->alert($payment, claimed: false);
        }

        return $payment->fresh();
    }

    /** Un téléphone relié transmet les notifications de Wave Business : les paiements se valident seuls */
    public function automatic(): bool
    {
        return filled(PlatformSetting::get('wave.gateway_token'));
    }

    /**
     * « J'ai payé » : alerte du validateur, une seule fois par paiement ; avec la validation automatique, seulement
     * si le paiement attend encore une minute plus tard.
     */
    public function claim(PlatformWavePayment $payment): PlatformWavePayment
    {
        if ($payment->status !== PlatformWavePayment::PENDING || $payment->claimed_at !== null) {
            return $payment;
        }
        $payment->update(['claimed_at' => now()]);
        if ($this->automatic()) {
            AlertWaveValidator::dispatch($payment->id)->delay(now()->addSeconds(self::AUTO_WAIT));
        } else {
            $this->alert($payment, claimed: true);
        }

        return $payment->fresh();
    }

    /** Paiement déclaré payé et toujours pas validé : au validateur de décider (une seule alerte) */
    public function alertIfStillPending(int $paymentId): void
    {
        $payment = PlatformWavePayment::find($paymentId);
        if ($payment === null || $payment->status !== PlatformWavePayment::PENDING || $payment->claimed_at === null
            || collect($payment->alerts ?? [])->contains(fn (array $a) => $a['claimed'] ?? false)) {
            return;
        }
        $this->alert($payment, claimed: true);
    }

    /**
     * Relances des paiements déclarés payés et toujours pas décidés (planificateur, chaque minute). Une relance manquée
     * (serveur arrêté) n'est pas rattrapée : seule la dernière due part. Renvoie le nombre de relances parties.
     */
    public function remindDue(): int
    {
        $sent = 0;
        PlatformWavePayment::query()->where('status', PlatformWavePayment::PENDING)->whereNotNull('claimed_at')
            ->where('claimed_at', '>=', now()->subMinutes(max(self::REMINDERS) + 10))->get()
            ->each(function (PlatformWavePayment $payment) use (&$sent) {
                $alerts = collect($payment->alerts ?? [])->filter(fn (array $a) => $a['claimed'] ?? false);
                if ($alerts->isEmpty()) {
                    // Première alerte : la tâche différée s'en charge ; rattrapage si elle s'est perdue
                    if ($payment->claimed_at->lte(now()->subSeconds(self::AUTO_WAIT * 2))) {
                        $this->alert($payment, claimed: true);
                        $sent++;
                    }

                    return;
                }
                $due = collect(self::REMINDERS)->filter(fn (int $minutes) => $payment->claimed_at->lte(now()->subMinutes($minutes)))->count();
                if ($due > (int) $alerts->max(fn (array $a) => $a['reminder'] ?? 0)) {
                    $this->alert($payment, claimed: true, reminder: $due);
                    $sent++;
                }
            });

        return $sent;
    }

    /**
     * Ce qui fait sonner le téléphone des paiements de la plateforme : les paiements déclarés payés dont l'alerte est
     * partie et qui attendent encore la décision.
     *
     * @return list<array{id: string, title: string, amount: string, line: string, since: ?string}>
     */
    public function alarms(): array
    {
        return PlatformWavePayment::query()->where('status', PlatformWavePayment::PENDING)->whereNotNull('claimed_at')
            ->where('claimed_at', '>=', now()->subMinutes(max(self::REMINDERS) + 10))->with(['invoice:id,number', 'company:id,name'])->oldest('claimed_at')->get()
            ->filter(fn (PlatformWavePayment $payment) => collect($payment->alerts ?? [])->contains(fn (array $a) => $a['claimed'] ?? false))
            ->map(fn (PlatformWavePayment $payment) => [
                'id' => 'p'.$payment->id,
                'title' => 'Paiement Wave à valider',
                'amount' => Money::format($payment->amount),
                'line' => trim(($payment->company?->name ?? '').' · facture '.($payment->invoice?->number ?? '').' · depuis le '.$payment->payer_phone, ' ·'),
                'since' => $payment->claimed_at?->toIso8601String(),
            ])->values()->all();
    }

    /**
     * Décision du validateur : reçu (le paiement est enregistré sur la facture) ou non reçu. $note : validé autrement
     * (notification de Wave Business, voir WaveNotifications), $paidOn : jour du paiement écrit par Wave.
     */
    public function decide(PlatformWavePayment $payment, bool $received, ?User $actor, ?string $note = null, ?string $paidOn = null): PlatformWavePayment
    {
        if ($payment->status !== PlatformWavePayment::PENDING) {
            return $payment;
        }

        $payment = DB::transaction(function () use ($payment, $received, $actor, $note, $paidOn) {
            $invoice = PlatformInvoice::query()->lockForUpdate()->findOrFail($payment->platform_invoice_id);
            if ($received && $invoice->status === PlatformInvoice::OPEN && $invoice->balance() > 0) {
                $this->billing->recordPayment($invoice, [
                    'amount' => min($payment->amount, $invoice->balance()),
                    'method' => 'mobile_money',
                    'reference' => 'Wave '.$payment->payer_phone,
                    'paid_on' => $paidOn ?? now()->toDateString(),
                    'notes' => $note ?? 'Lien marchand Wave, validé'.($actor ? '' : ' avec le code du validateur'),
                ], $actor);
            }
            $payment->update(['status' => $received ? PlatformWavePayment::RECEIVED : PlatformWavePayment::MISSING, 'decided_by' => $actor?->id, 'decided_at' => now()]);

            return $payment->fresh();
        });
        $this->tellCompany($payment);

        return $payment;
    }

    /** Cloche des administrateurs de l'entreprise : paiement confirmé, ou pas retrouvé */
    private function tellCompany(PlatformWavePayment $payment): void
    {
        try {
            $admins = User::query()->where('company_id', $payment->company_id)->where('status', UserStatus::Active->value)->role(Role::Admin->value)->get();
            Notification::send($admins, new WavePaymentDecided($payment->loadMissing('invoice')));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Alerte d'essai depuis la console : WhatsApp, e-mail et SMS au validateur, avec ce qui a bloqué.
     *
     * @return array{whatsapp: array{ok: bool, detail: string}, mail: array{ok: bool, detail: string}, sms: array{ok: bool, detail: string}}
     */
    public function test(): array
    {
        $details = ['test' => true, 'console_url' => self::consoleUrl('/console/paiements')];
        $whatsapp = $this->whatsApp($details);
        $mail = $this->mail($details);
        $sms = $this->settings->smsReady() ? $this->text($details) : 'Le serveur n\'envoie pas encore de vrais SMS (fournisseur de SMS non configuré).';

        return [
            'whatsapp' => ['ok' => $whatsapp === null, 'detail' => $whatsapp ?? 'Message WhatsApp envoyé au '.$this->settings->validatorPhone().' depuis le numéro de Jibiat.'],
            'mail' => ['ok' => $mail === null, 'detail' => $mail ?? 'E-mail envoyé à '.$this->settings->validatorEmail().'. Regardez aussi dans les spams.'],
            'sms' => ['ok' => $sms === null, 'detail' => $sms ?? 'SMS envoyé au '.$this->settings->validatorPhone().'.'],
        ];
    }

    /**
     * Adresse de la console (admin.jibiat.com), où se trouvent la liste des paiements et la page de validation.
     */
    public static function consoleUrl(string $path = '/'): string
    {
        $base = Tenancy::enabled()
            ? config('platform.scheme').'://'.config('platform.admin_subdomain').'.'.Tenancy::domain()
            : rtrim((string) config('app.url'), '/');

        return $base.$path;
    }

    /** $reminder : numéro de la relance (0 : première alerte) */
    private function alert(PlatformWavePayment $payment, bool $claimed, int $reminder = 0): void
    {
        $payment->loadMissing(['invoice', 'company']);
        $details = [
            'amount' => Money::format($payment->amount),
            'payer' => $payment->payer_phone,
            'company' => $payment->company?->name ?? '—',
            'number' => $payment->invoice?->number ?? '',
            'claimed' => $claimed,
            'reminder' => $reminder,
            'waiting' => $reminder > 0 ? (int) $payment->claimed_at?->diffInMinutes(now()) : 0,
            'validate_url' => self::consoleUrl(URL::temporarySignedRoute('wave-payments.validate', now()->addHours(48), ['payment' => $payment->id], absolute: false)),
            'console_url' => self::consoleUrl('/console/paiements'),
        ];

        // WhatsApp d'abord (numéro de Jibiat), puis e-mail, puis SMS (« journal » : le serveur n'envoie pas encore de vrais SMS)
        if ($reminder === 0) {
            $channel = match (true) {
                $this->whatsApp($details) === null => 'whatsapp',
                $this->mail($details) === null => 'mail',
                $this->text($details) === null => $this->settings->smsReady() ? 'sms' : 'journal',
                default => null,
            };
        } else {
            // Relance : WhatsApp et e-mail ensemble ; SMS aux premières relances, ou si rien d'autre n'est parti
            $channels = array_keys(array_filter(['whatsapp' => $this->whatsApp($details) === null, 'mail' => $this->mail($details) === null]));
            if (($reminder <= self::SMS_REMINDERS || $channels === []) && $this->text($details) === null) {
                $channels[] = $this->settings->smsReady() ? 'sms' : 'journal';
            }
            $channel = $channels === [] ? null : implode('+', $channels);
        }
        $payment->update(['alerts' => [...($payment->alerts ?? []), ['at' => now()->toIso8601String(), 'claimed' => $claimed, 'channel' => $channel, 'reminder' => $reminder]]]);

        // Cloche de la console, quoi qu'il arrive
        try {
            // Propriétaires et comptables de la console
            $admins = User::query()->whereNull('company_id')->where('status', 'active')->role([Role::SuperAdmin->value, Role::PlatformAccountant->value])->get();
            Notification::send($admins, new WavePaymentReceived($payment, $claimed, $reminder));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /**
     * Titre de l'alerte : annoncé, déclaré payé, ou relance (« Rappel 2 : paiement Wave toujours à valider, depuis 5 min »).
     *
     * @param  array<string, mixed>  $details
     */
    public static function headline(array $details, bool $emoji = false): string
    {
        if (($details['reminder'] ?? 0) > 0) {
            return ($emoji ? '⏰ ' : '')."Rappel {$details['reminder']} : paiement Wave toujours à valider, depuis {$details['waiting']} min";
        }

        return $details['claimed'] ? ($emoji ? '✅ ' : '').'Paiement Wave déclaré payé' : ($emoji ? '💳 ' : '').'Paiement Wave en cours';
    }

    /**
     * @return string|null null si le message WhatsApp est parti, sinon la raison
     */
    private function whatsApp(array $details): ?string
    {
        $phone = $this->settings->validatorPhone();
        if ($phone === null) {
            return 'Aucun téléphone de validateur.';
        }
        if (! $this->whatsapp->connected()) {
            return 'Le numéro WhatsApp de Jibiat n\'est pas relié (console › WhatsApp).';
        }
        $text = ($details['test'] ?? false)
            ? "Jibiat · Essai : les alertes de paiement Wave arrivent bien sur WhatsApp.\nConsole : {$details['console_url']}"
            : implode("\n", [
                'Jibiat · '.self::headline($details, emoji: true),
                "Montant : {$details['amount']}",
                "Numéro Wave : {$details['payer']}",
                "Entreprise : {$details['company']}",
                "Facture : {$details['number']}",
                '',
                'Vérifiez dans Wave que le montant est arrivé, puis confirmez :',
                $details['validate_url'],
            ]);
        try {
            $this->whatsapp->notify($phone, $text, PlatformTemplate::WavePayment, ($details['test'] ?? false)
                ? ['Essai des alertes de paiement Wave', '0 F', '—', 'Jibiat', 'ESSAI', $details['console_url']]
                : [self::headline($details), $details['amount'], $details['payer'], $details['company'], $details['number'], $details['validate_url']]);

            return null;
        } catch (Throwable $e) {
            Log::warning('WhatsApp de paiement Wave non envoyé, passage à l\'e-mail', ['invoice' => $details['number'] ?? 'essai', 'error' => $e->getMessage()]);

            return 'Le message WhatsApp n\'est pas parti : '.mb_substr($e->getMessage(), 0, 200);
        }
    }

    /**
     * @return string|null null si l'e-mail est parti, sinon la raison
     */
    private function mail(array $details): ?string
    {
        $email = $this->settings->validatorEmail();
        if ($email === null) {
            return 'Aucune adresse e-mail de validateur.';
        }
        $mailer = $this->settings->mailer();
        if ($mailer === null) {
            return 'Aucun serveur d\'e-mail réglé (Envoi des e-mails, plus bas).';
        }
        try {
            Notification::route('mail', $email)->notifyNow(new WavePaymentToValidate($details, $mailer['mailer'], $mailer['from']));

            return null;
        } catch (Throwable $e) {
            Log::warning('E-mail de paiement Wave non envoyé, passage au SMS', ['invoice' => $details['number'] ?? 'essai', 'error' => $e->getMessage()]);

            return 'Le serveur d\'e-mail a refusé l\'envoi : '.mb_substr($e->getMessage(), 0, 200);
        }
    }

    /**
     * @return string|null null si le SMS est parti, sinon la raison
     */
    private function text(array $details): ?string
    {
        $phone = $this->settings->validatorPhone();
        if ($phone === null) {
            return 'Aucun téléphone de validateur.';
        }
        $text = ($details['test'] ?? false)
            ? 'Jibiat · Essai : les alertes de paiement par SMS fonctionnent.'
            : 'Jibiat · '.(($details['reminder'] ?? 0) > 0 ? self::headline($details) : ($details['claimed'] ? 'Paiement Wave déclaré payé' : 'Paiement Wave à vérifier'))
                ." : {$details['amount']} depuis le {$details['payer']}. {$details['company']}, facture {$details['number']}. Confirmer : {$details['validate_url']}";
        try {
            $this->sms->send($phone, $text);

            return null;
        } catch (Throwable $e) {
            Log::warning('SMS de paiement Wave non envoyé', ['invoice' => $details['number'] ?? 'essai', 'error' => $e->getMessage()]);

            return 'Le SMS n\'est pas parti : '.mb_substr($e->getMessage(), 0, 200);
        }
    }
}
