<?php

namespace App\Services\Accounts;

use App\Exceptions\BusinessRuleException;
use App\Models\Company;
use App\Models\PhoneVerification;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\WhatsAppAccount;
use App\Notifications\VerificationCodeMail;
use App\Services\Messaging\Gateways\SmsGateway;
use App\Services\Messaging\MessagingException;
use App\Services\Platform\PlatformWhatsApp;
use App\Services\Platform\WaveSettings;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Throwable;

/**
 * Vérification d'un numéro de téléphone, pour l'inscription d'un e-commerçant, un
 * mot de passe oublié ou une connexion par WhatsApp :
 *  - WhatsApp (gratuit, d'abord) : la personne envoie depuis son WhatsApp un message prérempli
 *    contenant un code au numéro de l'entreprise (ou à celui de Jibiat si l'entreprise n'en a
 *    pas de relié) ; l'expéditeur prouve le numéro ;
 *  - SMS (payant, dernier recours) : un code secret envoyé au numéro et saisi sur la page,
 *    proposé seulement quand aucun numéro WhatsApp n'est relié ;
 *  - e-mail (gratuit, en secours) : le même code envoyé à l'adresse du compte, quand elle est connue et que
 *    l'envoi d'e-mails est réglé.
 */
class PhoneVerifier
{
    public const TTL_MINUTES = 30;

    public const MAX_ATTEMPTS = 5;

    public const MAX_SMS = 3;

    public const SMS_COOLDOWN_SECONDS = 60;

    // Par numéro et par heure : demandes de vérification (par adresse IP, pour qu'un inconnu ne bloque pas le titulaire,
    // et toutes adresses confondues, plus large), SMS envoyés
    public const MAX_STARTS_PER_HOUR = 5;

    public const MAX_STARTS_PER_HOUR_ALL_IPS = 20;

    public const MAX_SMS_PER_HOUR = 3;

    // Par numéro et par heure, toutes demandes confondues : codes faux saisis
    public const MAX_WRONG_PER_HOUR = 10;

    // Connexion ou mot de passe oublié par WhatsApp : délai pour répondre « OUI » après le message du code
    public const CONFIRM_MINUTES = 10;

    // Début du message WhatsApp prérempli, reconnu à la réception
    public const WHATSAPP_PREFIX = 'Code de vérification';

    // Inscription acceptée sans vérification du numéro (réglage de l'entreprise)
    public const UNVERIFIED = 'none';

    // Bouton de confirmation d'une connexion ou d'un mot de passe oublié (là où WhatsApp affiche des boutons)
    public const CONFIRM_BUTTON = ['oui' => "OUI, c'est moi"];

    /** @var array<string, string> Boutons à joindre à la dernière réponse rendue */
    private array $replyButtons = [];

    public function __construct(private readonly SmsGateway $sms) {}

    /**
     * Ouvre une vérification. Renvoie la vérification et le jeton à garder côté navigateur.
     *
     * @param  array<string, mixed>|null  $payload
     * @return array{0: PhoneVerification, 1: string}
     */
    public function start(Company $company, string $purpose, string $phone, ?User $user = null, ?array $payload = null, ?string $ip = null): array
    {
        $phone = PhoneNumber::normalize($phone) ?? $phone;

        $recent = PhoneVerification::where('phone', $phone)->where('created_at', '>', now()->subHour());
        $fromIp = (clone $recent)->when($ip !== null, fn ($q) => $q->where('ip', $ip), fn ($q) => $q->whereNull('ip'))->count();
        if ($fromIp >= self::MAX_STARTS_PER_HOUR || $recent->count() >= self::MAX_STARTS_PER_HOUR_ALL_IPS) {
            throw new BusinessRuleException('Trop de demandes pour ce numéro. Réessayez dans une heure.', 'phone');
        }

        $token = Str::random(48);

        $verification = DB::transaction(function () use ($company, $purpose, $phone, $user, $payload, $ip, $token) {
            // Une seule demande en cours par numéro et par usage
            PhoneVerification::where('company_id', $company->id)->where('purpose', $purpose)->where('phone', $phone)
                ->pending()->update(['expires_at' => now()]);

            return PhoneVerification::create([
                'company_id' => $company->id,
                'purpose' => $purpose,
                'phone' => $phone,
                'token_hash' => PhoneVerification::hashToken($token),
                'whatsapp_code' => $this->uniqueWhatsAppCode($company),
                'user_id' => $user?->id,
                'payload' => $payload,
                'ip' => $ip,
                'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            ]);
        });

        return [$verification, $token];
    }

    /**
     * Inscription d'un e-commerçant sans vérification du numéro (désactivée par l'entreprise) :
     * le compte est créé tout de suite.
     */
    public function acceptWithoutVerification(PhoneVerification $verification): void
    {
        $this->markVerified($verification, self::UNVERIFIED);
    }

    public function find(string $token): ?PhoneVerification
    {
        return PhoneVerification::where('token_hash', PhoneVerification::hashToken($token))->first();
    }

    /**
     * Numéro WhatsApp auquel envoyer le message de vérification : celui de l'entreprise s'il est relié (Meta ou QR
     * code), sinon celui de Jibiat (console) ; null si aucun n'est relié.
     */
    public function whatsappNumber(Company $company): ?string
    {
        $account = WhatsAppAccount::forCompanyId($company->id);
        if ($account?->isLive() && filled($account->display_phone)) {
            return PhoneNumber::normalize($account->display_phone);
        }
        $platform = app(PlatformWhatsApp::class)->state();

        return $platform['status'] === 'connected' && filled($platform['phone']) ? PhoneNumber::normalize($platform['phone']) : null;
    }

    /**
     * SMS proposé pour cette vérification : seulement quand WhatsApp n'est pas possible (aucun numéro relié), sauf
     * si la console autorise le SMS en secours pour tout le monde (« sms.fallback »).
     */
    public function smsOffered(PhoneVerification $verification): bool
    {
        if (! $this->smsAvailable($verification->phone)) {
            return false;
        }

        return $this->whatsappNumber($verification->company) === null || PlatformSetting::get('sms.fallback') === 'on';
    }

    /**
     * SMS possible vers ce numéro : envoi configuré et mobile du pays (les numéros
     * étrangers sont refusés pour couper court à la fraude aux SMS surtaxés).
     */
    public function smsAvailable(string $phone): bool
    {
        return config('messaging.sms.driver') !== 'none' && PhoneNumber::isLocalMobile($phone);
    }

    /**
     * SMS simulés (démonstration) : le code SMS est affiché sur la page, sinon personne
     * ne pourrait le lire. Jamais en production : le code renvoyé par l'API ouvrirait
     * n'importe quel compte avec son seul numéro.
     */
    public function demoMode(): bool
    {
        return ! app()->isProduction()
            && config('messaging.whatsapp.driver') !== 'meta' && config('messaging.sms.driver') === 'log';
    }

    /**
     * Envoie un code par SMS. Renvoie le code en mode démonstration, null sinon.
     */
    public function sendSms(PhoneVerification $verification): ?string
    {
        $this->ensureOpen($verification);

        if (! $this->smsOffered($verification)) {
            throw new BusinessRuleException("L'envoi de SMS n'est pas possible vers ce numéro. Utilisez la vérification par WhatsApp.");
        }

        $wait = $this->smsWaitSeconds($verification);
        if ($wait > 0) {
            throw new BusinessRuleException("Patientez {$wait} secondes avant de demander un nouveau code.");
        }

        if ($verification->sms_count >= self::MAX_SMS
            || PhoneVerification::where('phone', $verification->phone)->where('sms_sent_at', '>', now()->subHour())->sum('sms_count') >= self::MAX_SMS_PER_HOUR) {
            throw new BusinessRuleException('Nombre maximal de SMS atteint pour ce numéro. Réessayez dans une heure ou vérifiez par WhatsApp.');
        }

        $code = (string) random_int(100000, 999999);
        $verification->forceFill([
            'sms_code_hash' => Hash::make($code),
            'sms_count' => $verification->sms_count + 1,
            'sms_sent_at' => now(),
        ])->save();

        // Mot de passe oublié pour un numéro inconnu : rien n'est envoyé, sans le révéler
        if ($verification->purpose === PhoneVerification::PASSWORD_RESET && $verification->user_id === null) {
            return null;
        }

        // Envoi direct (hors journal des messages : le code ne doit pas y apparaître)
        try {
            $this->sms->send($verification->phone, $this->smsText($verification, $code));
        } catch (MessagingException $e) {
            Log::warning('SMS de vérification non envoyé', ['phone' => $verification->phone, 'error' => $e->getMessage()]);
            $verification->forceFill(['sms_count' => $verification->sms_count - 1, 'sms_sent_at' => null])->save();

            throw new BusinessRuleException("Le SMS n'a pas pu être envoyé. Réessayez dans un instant ou vérifiez par WhatsApp.");
        }

        return $this->demoMode() ? $code : null;
    }

    public function smsWaitSeconds(PhoneVerification $verification): int
    {
        if ($verification->sms_sent_at === null) {
            return 0;
        }

        return max(0, self::SMS_COOLDOWN_SECONDS - (int) $verification->sms_sent_at->diffInSeconds(now()));
    }

    /**
     * Adresse e-mail à laquelle un code peut être envoyé : celle du compte (mot de passe oublié, connexion) ou celle
     * donnée à l'inscription.
     */
    public function emailAddress(PhoneVerification $verification): ?string
    {
        $email = $verification->user?->email ?? ($verification->payload['email'] ?? null);

        return is_string($email) && filled($email) ? mb_strtolower($email) : null;
    }

    /**
     * E-mail proposé : adresse du compte connue et envoi d'e-mails réglé (serveur SMTP de la console ou du serveur) ;
     * jamais pour une inscription.
     */
    public function emailOffered(PhoneVerification $verification): bool
    {
        // Inscription : l'e-mail est choisi par celui qui s'inscrit, il ne prouve pas le numéro
        return $verification->purpose !== PhoneVerification::SIGNUP
            && $this->emailAddress($verification) !== null && app(WaveSettings::class)->mailReady();
    }

    /** « a•••@exemple.ci » */
    public static function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($name, 0, 1).'•••@'.$domain;
    }

    /**
     * Envoie le code par e-mail (même code que le SMS : saisi sur la page, ou recopié par le lien du message).
     */
    public function sendEmail(PhoneVerification $verification, ?string $link = null): void
    {
        $this->ensureOpen($verification);
        $email = $this->emailAddress($verification);
        if ($email === null || ! $this->emailOffered($verification)) {
            throw new BusinessRuleException('L\'envoi par e-mail n\'est pas possible pour cette demande.');
        }
        $payload = $verification->payload ?? [];
        $sentAt = isset($payload['email_sent_at']) ? Carbon::parse($payload['email_sent_at']) : null;
        if ($sentAt !== null && $sentAt->diffInSeconds(now()) < self::SMS_COOLDOWN_SECONDS) {
            throw new BusinessRuleException('Patientez une minute avant de demander un nouvel e-mail.');
        }
        if (($payload['email_count'] ?? 0) >= self::MAX_SMS) {
            throw new BusinessRuleException('Nombre maximal d\'e-mails atteint pour cette demande. Recommencez plus tard.');
        }

        $code = (string) random_int(100000, 999999);
        $verification->forceFill([
            'sms_code_hash' => Hash::make($code),
            'payload' => [...$payload, 'code_channel' => 'email', 'email_count' => ($payload['email_count'] ?? 0) + 1, 'email_sent_at' => now()->toIso8601String()],
        ])->save();

        // Mot de passe oublié ou connexion pour un numéro inconnu : rien n'est envoyé, sans le révéler
        if ($verification->user_id === null && $verification->purpose !== PhoneVerification::SIGNUP) {
            return;
        }
        $company = $verification->company;
        $what = match ($verification->purpose) {
            PhoneVerification::SIGNUP => 'pour créer votre compte',
            PhoneVerification::LOGIN => 'pour vous connecter',
            default => 'pour changer votre mot de passe',
        };
        $mailer = app(WaveSettings::class)->mailer();
        try {
            Notification::route('mail', $email)->notifyNow(new VerificationCodeMail(
                $code, $what, $company->name, $link !== null ? str_replace('__CODE__', $code, $link) : null, $mailer['mailer'] ?? null, $mailer['from'] ?? null,
            ));
        } catch (Throwable $e) {
            Log::warning('E-mail de vérification non envoyé', ['email' => $email, 'error' => $e->getMessage()]);
            $verification->forceFill(['payload' => [...$payload, 'email_sent_at' => null]])->save();

            throw new BusinessRuleException('L\'e-mail n\'a pas pu être envoyé. Réessayez dans un instant.');
        }
    }

    /**
     * Code reçu par SMS (ou par e-mail), saisi sur la page.
     */
    public function checkSmsCode(PhoneVerification $verification, string $code): void
    {
        $this->ensureOpen($verification);

        if ($verification->isVerified()) {
            return;
        }

        if ($verification->sms_code_hash === null) {
            throw new BusinessRuleException("Demandez d'abord un code (SMS ou e-mail).", 'code');
        }

        // Codes faux pour ce numéro dans l'heure, toutes demandes confondues : on ne devine pas un code en
        // multipliant les demandes
        $wrong = (int) PhoneVerification::where('phone', $verification->phone)->where('created_at', '>', now()->subHour())->whereNull('verified_at')->sum('attempts');
        if ($wrong >= self::MAX_WRONG_PER_HOUR) {
            throw new BusinessRuleException('Trop de codes faux pour ce numéro. Réessayez dans une heure.', 'code');
        }

        // Essai compté d'un seul coup en base : des requêtes simultanées ne passent pas toutes la limite
        $counted = PhoneVerification::whereKey($verification->id)->where('attempts', '<', self::MAX_ATTEMPTS)->increment('attempts');
        if ($counted === 0) {
            throw new BusinessRuleException('Trop d\'essais. Recommencez la demande depuis le début.', 'code');
        }
        $verification->refresh();

        if (! Hash::check(preg_replace('/\D+/', '', $code), $verification->sms_code_hash)) {
            $left = self::MAX_ATTEMPTS - $verification->attempts;
            throw new BusinessRuleException($left > 0 ? "Code incorrect. Encore {$left} essai(s)." : 'Code incorrect. Recommencez la demande depuis le début.', 'code');
        }

        $this->markVerified($verification, ($verification->payload['code_channel'] ?? 'sms') === 'email' ? 'email' : 'sms');
    }

    /**
     * Message WhatsApp reçu : s'il porte un code de vérification, valide le numéro et
     * renvoie la réponse à faire ; null si le message ne concerne pas une vérification. $buttons : la connexion
     * affiche de vrais boutons (Meta) ; ceux de la réponse se lisent ensuite par replyButtons().
     */
    public function handleWhatsApp(Company $company, string $from, ?string $text, bool $buttons = false): ?string
    {
        $this->replyButtons = [];
        if (self::isYes($text)) {
            return $this->confirm(PhoneVerification::where('company_id', $company->id), $from);
        }

        if (! preg_match('/code\s+de\s+v[ée]rification\D{0,10}(\d{6})/iu', (string) $text, $m)) {
            return null;
        }

        $verification = PhoneVerification::where('company_id', $company->id)->where('whatsapp_code', $m[1])
            ->pending()->latest('id')->first();

        return $this->answer($verification, $from, false, $buttons);
    }

    /**
     * Boutons à joindre à la réponse que handleWhatsApp ou handlePlatformWhatsApp vient de rendre.
     *
     * @return array<string, string>
     */
    public function replyButtons(): array
    {
        return $this->replyButtons;
    }

    /**
     * Message reçu sur le numéro de Jibiat (console) : même chose, pour n'importe quelle entreprise. Le code et le
     * numéro de l'expéditeur désignent la demande.
     */
    public function handlePlatformWhatsApp(string $from, ?string $text, bool $buttons = false): ?string
    {
        $this->replyButtons = [];
        if (self::isYes($text)) {
            return $this->confirm(PhoneVerification::query(), $from);
        }

        if (! preg_match('/code\s+de\s+v[ée]rification\D{0,10}(\d{6})/iu', (string) $text, $m)) {
            return null;
        }

        $candidates = PhoneVerification::where('whatsapp_code', $m[1])->pending()->latest('id')->get();
        $verification = $candidates->first(fn (PhoneVerification $v) => PhoneNumber::sameNumber($v->phone, $from)) ?? $candidates->first();

        return $this->answer($verification, $from, true, $buttons);
    }

    private function answer(?PhoneVerification $verification, string $from, bool $viaPlatform, bool $buttons = false): string
    {
        // Codes essayés au hasard depuis un même numéro : 10 par heure au plus (code inconnu ou d'un autre numéro)
        $misses = 'wa-code-miss:'.hash('sha256', (string) PhoneNumber::normalize($from));
        $miss = $verification === null || ! PhoneNumber::sameNumber($verification->phone, $from);
        if ($miss) {
            Cache::add($misses, 0, now()->addHour());
            if ((int) Cache::increment($misses) > self::MAX_WRONG_PER_HOUR) {
                return 'Trop de codes non reconnus depuis ce numéro. Réessayez dans une heure.';
            }
        }

        if ($verification === null) {
            return "Ce code n'est plus valable (il expire au bout de ".self::TTL_MINUTES.' minutes). Recommencez depuis la page du site.';
        }
        $company = $verification->company;

        // Le WhatsApp de l'expéditeur peut encore porter l'ancien numéro ivoirien à 8 chiffres
        if (! PhoneNumber::sameNumber($verification->phone, $from)) {
            Log::info('Code de vérification envoyé depuis un autre numéro', ['expected' => $verification->phone, 'from' => $from]);

            // Jamais le numéro lié au code : il ne se devine pas en envoyant des codes au hasard
            return 'Ce code a été demandé pour un autre numéro que celui de ce WhatsApp. '
                .'Envoyez le message depuis le WhatsApp du numéro saisi sur le site.';
        }

        // Connexion ou mot de passe oublié : le message a pu être envoyé à la demande d'un escroc (« envoyez ce
        // message pour confirmer votre livraison »). On demande une confirmation explicite avant d'ouvrir la session.
        if ($verification->purpose !== PhoneVerification::SIGNUP && $verification->user_id !== null) {
            $verification->forceFill(['payload' => [...($verification->payload ?? []), 'confirm_asked_at' => now()->toIso8601String()]])->save();
            $what = $verification->purpose === PhoneVerification::LOGIN ? 'Connexion à votre compte' : 'Changement du mot de passe de votre compte';
            $this->replyButtons = $buttons ? self::CONFIRM_BUTTON : [];

            // Le délai (CONFIRM_MINUTES) n'est pas écrit : message court, l'action d'abord
            return "*{$what} {$company->name}*"
                ."\n*C'est bien vous ? ".($buttons ? 'Appuyez sur OUI' : 'Répondez OUI').'.*'
                ."\n\nSinon, ne répondez pas. {$company->name} ne demande jamais ce message pour une livraison ou un paiement.";
        }

        return $this->verifiedAnswer($verification, $viaPlatform);
    }

    /**
     * « OUI » après le message d'un code de connexion ou de mot de passe oublié : la demande en attente de ce numéro
     * est validée. Null si rien n'attend de confirmation (le message suit son cours normal).
     *
     * @param  Builder<PhoneVerification>  $scope
     */
    private function confirm(Builder $scope, string $from): ?string
    {
        $verification = $scope->pending()->whereIn('purpose', [PhoneVerification::LOGIN, PhoneVerification::PASSWORD_RESET])
            ->where('created_at', '>', now()->subMinutes(self::TTL_MINUTES))->with('company')->latest('id')->limit(20)->get()
            ->first(fn (PhoneVerification $v) => PhoneNumber::sameNumber($v->phone, $from)
                && isset($v->payload['confirm_asked_at'])
                && Carbon::parse($v->payload['confirm_asked_at'])->gt(now()->subMinutes(self::CONFIRM_MINUTES)));

        return $verification ? $this->verifiedAnswer($verification, false) : null;
    }

    private function verifiedAnswer(PhoneVerification $verification, bool $viaPlatform): string
    {
        $company = $verification->company;
        try {
            $this->markVerified($verification, 'whatsapp');
        } catch (BusinessRuleException $e) {
            return $e->getMessage();
        }

        return match ($verification->purpose) {
            PhoneVerification::SIGNUP => "✅ Numéro vérifié ! Bienvenue chez {$company->name}. Votre compte « ".($verification->payload['business_name'] ?? '')
                .' » est ouvert : retournez sur la page du site, vous y êtes connecté.'
                .($viaPlatform ? '' : ' Vous pouvez aussi créer vos courses ici en tapant « menu ».'),
            PhoneVerification::LOGIN => $verification->user_id
                ? '✅ Numéro vérifié. Retournez sur la page du site : vous y êtes connecté.'
                : '✅ Numéro vérifié. Retournez sur la page du site : elle vous dit comment vous connecter.',
            default => $verification->user_id
                ? '✅ Numéro vérifié. Retournez sur la page du site pour choisir votre nouveau mot de passe.'
                : "Aucun compte n'est associé à ce numéro chez {$company->name}.",
        };
    }

    private static function isYes(?string $text): bool
    {
        // « OUI » tapé, ou libellé du bouton (« OUI, c'est moi »)
        return (bool) preg_match('/^\s*oui(\s*,?\s*c[\'’]est\s+moi)?\s*[.!]*\s*$/iu', (string) $text);
    }

    /**
     * Message WhatsApp prérempli : il dit ce qu'on autorise, pour qu'on ne l'envoie pas sans savoir.
     */
    public static function whatsappText(PhoneVerification $verification): string
    {
        $name = $verification->company?->name ?? 'Jibiat';
        $what = match ($verification->purpose) {
            PhoneVerification::SIGNUP => "Je crée mon compte chez {$name}",
            PhoneVerification::LOGIN => "Je me connecte à mon compte {$name}",
            default => "Je change mon mot de passe {$name}",
        };

        return "{$what}. ".self::WHATSAPP_PREFIX.' : '.$verification->whatsapp_code;
    }

    private function markVerified(PhoneVerification $verification, string $via): void
    {
        if (! $verification->isVerified()) {
            $verification->forceFill(['verified_at' => now(), 'verified_via' => $via])->save();
        }

        if ($verification->purpose === PhoneVerification::SIGNUP && $verification->user_id === null) {
            app(MerchantSignup::class)->complete($verification);
        }
    }

    private function ensureOpen(PhoneVerification $verification): void
    {
        if ($verification->completed_at !== null || ($verification->isExpired() && ! $verification->isVerified())) {
            throw new BusinessRuleException('Cette demande a expiré. Recommencez.');
        }
    }

    private function smsText(PhoneVerification $verification, string $code): string
    {
        $company = $verification->company;
        $what = match ($verification->purpose) {
            PhoneVerification::SIGNUP => 'pour créer votre compte',
            PhoneVerification::LOGIN => 'pour vous connecter',
            default => 'pour changer votre mot de passe',
        };

        return "{$code} est votre code {$company->name} {$what}. Il expire dans ".self::TTL_MINUTES.' minutes. Ne le communiquez à personne.';
    }

    private function uniqueWhatsAppCode(Company $company): string
    {
        do {
            $code = (string) random_int(100000, 999999);
        } while (PhoneVerification::where('company_id', $company->id)->where('whatsapp_code', $code)->pending()->exists());

        return $code;
    }
}
