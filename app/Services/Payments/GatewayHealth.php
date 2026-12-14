<?php

namespace App\Services\Payments;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\GatewayPhoneAlert;
use App\Services\Platform\PlatformWhatsApp;
use App\Services\Platform\WavePayments;
use App\Services\Platform\WaveSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Surveillance du téléphone des paiements (application Passerelle), celui de la plateforme comme celui de chaque
 * agence : l'application envoie un signe de vie toutes les quelques minutes (batterie, branchement, accès aux
 * notifications). Téléphone muet, débranché avec peu de batterie ou accès aux notifications retiré : le validateur
 * (plateforme) ou les administrateurs (agence) sont prévenus, puis rappelés toutes les heures, et prévenus du retour.
 * Un téléphone dont l'application n'envoie pas encore de signe de vie (ancienne version) n'est pas surveillé.
 */
class GatewayHealth
{
    /** Sans nouvelles depuis ce délai : le téléphone est considéré comme muet (minutes) */
    public const SILENT_MINUTES = 10;

    /** Batterie faible, téléphone débranché (%) */
    public const LOW_BATTERY = 20;

    /** Problème toujours là : rappel (minutes) */
    private const REMIND_MINUTES = 60;

    /** Téléphone muet depuis plus longtemps : plus de rappel (heures) */
    private const GIVE_UP_HOURS = 24;

    private const KEY = 'wave.gateway_health';

    public function __construct(private readonly WaveSettings $settings, private readonly PlatformWhatsApp $whatsapp) {}

    /**
     * Signe de vie reçu du téléphone ($company null : téléphone de la plateforme).
     *
     * @param  array<string, mixed>  $data
     */
    public function beat(?Company $company, array $data): void
    {
        $this->write($company, [
            ...$this->read($company),
            'battery' => isset($data['battery']) ? (int) $data['battery'] : null,
            'charging' => isset($data['charging']) ? (bool) $data['charging'] : null,
            'listener' => isset($data['listener']) ? (bool) $data['listener'] : null,
            'sms' => isset($data['sms']) ? (bool) $data['sms'] : null,
            'version' => isset($data['version']) ? (string) $data['version'] : null,
            'at' => now()->toIso8601String(),
        ]);
    }

    /** Téléphone délié ou relié de nouveau : on repart de zéro */
    public function forget(?Company $company): void
    {
        $this->write($company, null);
    }

    /**
     * État pour l'écran de réglage.
     *
     * @return array{monitored: bool, battery: ?int, charging: ?bool, listener: ?bool, sms: ?bool, version: ?string, protected: bool, pin_set: bool, problems: list<array{code: string, label: string}>}
     */
    public function state(?Company $company): array
    {
        $health = $this->read($company);
        $device = app(GatewayDevice::class);

        return [
            'monitored' => $health !== [],
            'battery' => $health['battery'] ?? null,
            'charging' => $health['charging'] ?? null,
            'listener' => $health['listener'] ?? null,
            'sms' => $health['sms'] ?? null,
            'version' => $health['version'] ?? null,
            // Envois signés par la clé du téléphone, et code choisi pour répondre depuis le téléphone
            'protected' => $device->protected($company),
            'pin_set' => $device->pinSet($company),
            'problems' => $this->problems($company, $health),
        ];
    }

    /**
     * Tous les téléphones surveillés : alerte au premier problème, rappel toutes les heures, message au retour.
     * Lancé chaque minute par le planificateur. Renvoie le nombre de messages partis.
     */
    public function watch(): int
    {
        $sent = filled(PlatformSetting::get('wave.gateway_token')) ? (int) $this->check(null) : 0;
        Company::query()->whereNotNull('wave_gateway_token')->whereNotNull('wave_gateway_health')->get()
            ->each(function (Company $company) use (&$sent) {
                $sent += (int) $this->check($company);
            });

        return $sent;
    }

    private function check(?Company $company): bool
    {
        $health = $this->read($company);
        if ($health === []) {
            return false;
        }
        $problems = $this->problems($company, $health);
        $codes = array_column($problems, 'code');
        $alerted = $health['alerted'] ?? [];

        if ($codes === []) {
            if ($alerted === []) {
                return false;
            }
            $this->write($company, [...$health, 'alerted' => [], 'alerted_at' => null]);
            $this->tell($company, [], recovered: true);

            return true;
        }
        $last = filled($health['alerted_at'] ?? null) ? Carbon::parse($health['alerted_at']) : null;
        $new = array_diff($codes, $alerted) !== [];
        if (! $new && ($last?->gt(now()->subMinutes(self::REMIND_MINUTES)) || $this->seenAt($company)?->lt(now()->subHours(self::GIVE_UP_HOURS)))) {
            return false;
        }
        $this->write($company, [...$health, 'alerted' => $codes, 'alerted_at' => now()->toIso8601String()]);
        $this->tell($company, array_column($problems, 'label'), recovered: false);

        return true;
    }

    /**
     * @param  array<string, mixed>  $health
     * @return list<array{code: string, label: string}>
     */
    private function problems(?Company $company, array $health): array
    {
        if ($health === []) {
            return [];
        }
        $seen = $this->seenAt($company);
        // Muet : ce qu'il disait de sa batterie ne vaut plus rien
        if ($seen === null || $seen->lt(now()->subMinutes(self::SILENT_MINUTES))) {
            $since = $seen?->copy()->setTimezone($company?->timezone ?? config('app.timezone'))->format('d/m à H:i');

            return [['code' => 'silent', 'label' => 'Le téléphone ne donne plus de nouvelles'.($since ? " depuis le {$since}" : '').' : éteint, sans réseau ou application arrêtée.']];
        }
        $problems = [];
        if (($health['listener'] ?? null) === false) {
            $problems[] = ['code' => 'listener', 'label' => 'L\'accès aux notifications a été retiré : les paiements Wave ne sont plus lus.'];
        }
        if (($health['battery'] ?? 100) < self::LOW_BATTERY && ($health['charging'] ?? null) === false) {
            $problems[] = ['code' => 'battery', 'label' => "Batterie à {$health['battery']} % et téléphone débranché : rebranchez-le."];
        }

        return $problems;
    }

    /**
     * @param  list<string>  $problems
     */
    private function tell(?Company $company, array $problems, bool $recovered): void
    {
        $details = [
            'who' => $company?->name,
            'problems' => $problems,
            'recovered' => $recovered,
            'href' => $company ? '/admin/reglages/courses' : '/console/paiements',
            'url' => $company ? $company->url('/admin/reglages/courses') : WavePayments::consoleUrl('/console/paiements'),
        ];
        try {
            if ($company !== null) {
                // Agence : cloche et e-mail de ses administrateurs
                $admins = User::query()->where('company_id', $company->id)->where('status', UserStatus::Active->value)->role(Role::Admin->value)->get();
                Notification::send($admins, new GatewayPhoneAlert($details, mailUsers: true));

                return;
            }
            // Plateforme : WhatsApp et e-mail du validateur, cloche de la console
            if (($phone = $this->settings->validatorPhone()) !== null && $this->whatsapp->connected()) {
                try {
                    $this->whatsapp->notify($phone, GatewayPhoneAlert::text($details));
                } catch (Throwable $e) {
                    report($e);
                }
            }
            if (($email = $this->settings->validatorEmail()) !== null && ($mailer = $this->settings->mailer()) !== null) {
                try {
                    Notification::route('mail', $email)->notifyNow(new GatewayPhoneAlert($details, $mailer['mailer'], $mailer['from']));
                } catch (Throwable $e) {
                    report($e);
                }
            }
            $team = User::query()->whereNull('company_id')->where('status', 'active')->role([Role::SuperAdmin->value, Role::PlatformAccountant->value])->get();
            Notification::send($team, new GatewayPhoneAlert($details));
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function seenAt(?Company $company): ?Carbon
    {
        if ($company !== null) {
            return $company->wave_gateway_seen_at;
        }
        $seen = PlatformSetting::get('wave.gateway_seen_at');

        return filled($seen) ? Carbon::parse($seen) : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function read(?Company $company): array
    {
        if ($company !== null) {
            return $company->wave_gateway_health ?? [];
        }

        return json_decode((string) PlatformSetting::get(self::KEY), true) ?: [];
    }

    /**
     * @param  array<string, mixed>|null  $health
     */
    private function write(?Company $company, ?array $health): void
    {
        if ($company !== null) {
            $company->forceFill(['wave_gateway_health' => $health])->save();

            return;
        }
        PlatformSetting::put(self::KEY, $health === null ? null : json_encode($health));
    }
}
