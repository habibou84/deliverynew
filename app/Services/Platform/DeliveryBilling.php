<?php

namespace App\Services\Platform;

use App\Enums\PlatformFeature;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\ProBalanceNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Facturation « à la course livrée », au choix avec l'abonnement (mode par défaut des nouvelles entreprises réglé
 * dans la console, bascule possible entreprise par entreprise, dans les deux sens).
 *
 * Tout le travail manuel est gratuit et sans limite : ni formule, ni essai, ni facture de période, ni blocage des
 * courses, ni limite de livreurs. Le Pro (modules, automatisation, Jibiat IA) se paie d'avance en packs de courses :
 * une course est retirée du solde à chaque livraison réussie pendant que le Pro est allumé ; une course annulée,
 * échouée ou retournée ne coûte rien. Chaque pack apporte autant d'actions Jibiat IA que de courses.
 *
 * Solde épuisé : le Pro tient jusqu'au soir (jamais coupé en pleine tournée, le solde finit sous zéro, repris sur la
 * recharge suivante), puis s'arrête ; le gratuit continue.
 */
class DeliveryBilling
{
    public const SUBSCRIPTION = 'subscription';

    public const DELIVERY = 'delivery';

    public const MODES = [self::SUBSCRIPTION, self::DELIVERY];

    /** Tant que la console n'a rien enregistré */
    public const DEFAULTS = [
        // Mode des entreprises qui s'inscrivent ou sont créées
        'default_mode' => self::SUBSCRIPTION,
        // Courses Pro (et autant d'actions IA) offertes une fois, au départ
        'welcome' => 100,
        // Alerte « solde bas » à partir de ce reste
        'low' => 20,
        'packs' => [
            ['deliveries' => 100, 'price' => 2500],
            ['deliveries' => 300, 'price' => 6000],
            ['deliveries' => 1000, 'price' => 15000],
        ],
    ];

    public const MAX_PACKS = 6;

    /** @return array{default_mode: string, welcome: int, low: int, packs: list<array{deliveries: int, price: int}>} */
    public static function settings(): array
    {
        $stored = json_decode((string) PlatformSetting::get('billing.delivery'), true) ?: [];
        $packs = collect(is_array($stored['packs'] ?? null) ? $stored['packs'] : self::DEFAULTS['packs'])
            ->map(fn ($p) => ['deliveries' => max(0, (int) ($p['deliveries'] ?? 0)), 'price' => max(0, (int) ($p['price'] ?? 0))])
            ->filter(fn (array $p) => $p['deliveries'] > 0 && $p['price'] > 0)
            ->unique('deliveries')->sortBy('deliveries')->take(self::MAX_PACKS)->values()->all();

        return [
            'default_mode' => in_array($stored['default_mode'] ?? null, self::MODES, true) ? $stored['default_mode'] : self::DEFAULTS['default_mode'],
            'welcome' => max(0, min(100000, (int) ($stored['welcome'] ?? self::DEFAULTS['welcome']))),
            'low' => max(0, min(100000, (int) ($stored['low'] ?? self::DEFAULTS['low']))),
            'packs' => $packs,
        ];
    }

    /** @param  array<string, mixed>  $values */
    public static function updateSettings(array $values): array
    {
        PlatformSetting::put('billing.delivery', json_encode([...self::settings(), ...array_intersect_key($values, self::DEFAULTS)]));

        return self::settings();
    }

    public static function defaultMode(): string
    {
        return self::settings()['default_mode'];
    }

    /**
     * Le Pro sert maintenant : entreprise à la course livrée, Pro allumé, du solde (ou épuisé aujourd'hui seulement).
     */
    public function proActive(Company $company): bool
    {
        if (! $company->isPerDelivery() || ! $company->pro_enabled) {
            return false;
        }

        return $company->pro_credits > 0
            || $company->pro_exhausted_on?->toDateString() === CarbonImmutable::now($company->timezone)->toDateString();
    }

    /**
     * Change le mode de facturation d'une entreprise, à partir d'aujourd'hui. Vers « à la course livrée » : les
     * courses de bienvenue sont offertes (une seule fois). Vers l'abonnement : sa formule reprend (ou l'illimité, ou
     * le choix de sa formule, comme avant), facturée à partir d'aujourd'hui seulement ; le solde Pro restant est gardé
     * pour un retour.
     */
    public function switch(Company $company, string $mode): Company
    {
        if (! in_array($mode, self::MODES, true)) {
            throw ValidationException::withMessages(['billing_mode' => 'Mode de facturation inconnu.']);
        }
        if ($company->billing_mode === $mode) {
            return $company;
        }

        return DB::transaction(function () use ($company, $mode) {
            $today = CarbonImmutable::now($company->timezone)->toDateString();
            $company->forceFill(['billing_mode' => $mode, 'billing_mode_since' => $today]);
            if ($mode === self::SUBSCRIPTION && $company->plan_id !== null) {
                // Formule facturée à partir du retour à l'abonnement, pas depuis le début de la période
                $company->plan_started_at = $today;
            }
            $company->save();
            if ($mode === self::DELIVERY) {
                $this->welcome($company);
            }

            return $company->refresh();
        });
    }

    /**
     * Courses offertes au départ (une seule fois par entreprise), avec autant d'actions Jibiat IA.
     */
    public function welcome(Company $company): void
    {
        if ($company->pro_welcomed_at !== null) {
            return;
        }
        $company->forceFill(['pro_welcomed_at' => now()])->save();
        $this->credit($company, self::settings()['welcome']);
    }

    /**
     * Ajoute des courses au solde (pack payé, bienvenue, geste de la console), et autant d'actions Jibiat IA.
     */
    public function credit(Company $company, int $deliveries, ?int $aiActions = null): void
    {
        if ($deliveries <= 0) {
            return;
        }
        Company::query()->whereKey($company->id)->update([
            'pro_credits' => DB::raw('pro_credits + '.$deliveries),
            // Un solde IA resté à zéro ou en dessous repart du nombre ajouté
            'ai_credits' => DB::raw('(CASE WHEN ai_credits > 0 THEN ai_credits ELSE 0 END) + '.max(0, $aiActions ?? $deliveries)),
            'pro_low_alerted_at' => null,
        ]);
        $company->refresh();
        if ($company->pro_credits > 0 && $company->pro_exhausted_on !== null) {
            $company->forceFill(['pro_exhausted_on' => null])->save();
        }
    }

    /**
     * Course livrée : une course retirée du solde, une seule fois par course, seulement quand le Pro sert. Appelé
     * dans la transaction du changement de statut ; la course est enregistrée par l'appelant.
     */
    public function delivered(Order $order): void
    {
        $company = $order->company;
        if ($company === null || $order->pro_billed_at !== null || ! $this->proActive($company)) {
            return;
        }
        $order->pro_billed_at = now();
        Company::query()->whereKey($company->id)->decrement('pro_credits');
        $company->refresh();

        $settings = self::settings();
        if ($company->pro_credits <= 0 && $company->pro_exhausted_on === null) {
            $company->forceFill(['pro_exhausted_on' => CarbonImmutable::now($company->timezone)->toDateString(), 'pro_low_alerted_at' => now()])->save();
            $this->notify($company, 'empty');
        } elseif ($company->pro_credits > 0 && $company->pro_credits <= $settings['low'] && $company->pro_low_alerted_at === null) {
            $company->forceFill(['pro_low_alerted_at' => now()])->save();
            $this->notify($company, 'low');
        }
    }

    /** Pro allumé ou éteint par l'entreprise (éteint : plus rien n'est compté, les modules s'arrêtent) */
    public function setEnabled(Company $company, bool $enabled): Company
    {
        $company->forceFill(['pro_enabled' => $enabled])->save();

        return $company;
    }

    /**
     * Packs proposés à l'entreprise, avec le prix par course.
     *
     * @return list<array{deliveries: int, price: int, per_delivery: int}>
     */
    public function packs(): array
    {
        return array_map(fn (array $p) => [...$p, 'per_delivery' => (int) round($p['price'] / $p['deliveries'])], self::settings()['packs']);
    }

    /**
     * État pour « Mon abonnement » et la console.
     *
     * @return array<string, mixed>
     */
    public function state(Company $company): array
    {
        $tz = $company->timezone;
        $monthStart = CarbonImmutable::now($tz)->startOfMonth();
        $since = CarbonImmutable::now($tz)->subDays(30);
        $billed = fn (CarbonImmutable $from) => Order::withoutGlobalScopes()->where('company_id', $company->id)->where('pro_billed_at', '>=', $from->utc())->count();
        $perDay = $billed($since) / 30;

        return [
            'enabled' => (bool) $company->pro_enabled,
            'active' => $this->proActive($company),
            'credits' => (int) $company->pro_credits,
            // Solde épuisé aujourd'hui : le Pro tient jusqu'au soir
            'exhausted_on' => $company->pro_exhausted_on?->toDateString(),
            'low' => $company->pro_credits > 0 && $company->pro_credits <= self::settings()['low'],
            'ai_credits' => max(0, (int) $company->ai_credits),
            'billed_this_month' => $billed($monthStart),
            // Au rythme des 30 derniers jours, jours de solde restants (null : pas encore de repère)
            'days_left' => $perDay > 0 && $company->pro_credits > 0 ? (int) floor($company->pro_credits / $perDay) : null,
            'packs' => $this->packs(),
        ];
    }

    /**
     * Le Pro dans l'application de l'entreprise (menu, pastilles « PRO », message d'accueil) : solde, modules qui en
     * dépendent, et message de présentation de l'offre à montrer ou non à cette personne.
     *
     * @return array<string, mixed>
     */
    public function glance(Company $company, ?User $user = null): array
    {
        $tz = $company->timezone;
        $perDay = Order::withoutGlobalScopes()->where('company_id', $company->id)
            ->where('pro_billed_at', '>=', CarbonImmutable::now($tz)->subDays(30)->utc())->count() / 30;
        $features = app(Features::class);
        $since = $company->billing_mode_since;
        $manages = $user !== null && ! $user->isSuperAdmin() && $user->can('settings.manage');

        return [
            'enabled' => (bool) $company->pro_enabled,
            'active' => $this->proActive($company),
            'credits' => (int) $company->pro_credits,
            'low' => $company->pro_credits > 0 && $company->pro_credits <= self::settings()['low'],
            'days_left' => $perDay > 0 && $company->pro_credits > 0 ? (int) floor($company->pro_credits / $perDay) : null,
            // Modules qui marchent avec le Pro et s'arrêtent sans lui (les autres suivent la console ou sont gratuits)
            'features' => array_values(array_map(
                fn (PlatformFeature $f) => $f->value,
                array_filter(PlatformFeature::modules(), fn (PlatformFeature $f) => $features->state($company, $f)['source'] === Features::BY_PRO),
            )),
            'welcome' => $company->pro_welcomed_at !== null ? self::settings()['welcome'] : 0,
            // Message de présentation : une fois par personne qui gère l'abonnement, après chaque passage à cette offre
            'intro' => $manages && ($user->pro_intro_seen_at === null
                || ($since !== null && $user->pro_intro_seen_at->timezone($tz)->toDateString() < $since->toDateString()))
                // Offre choisie à l'inscription, ou entreprise passée de l'abonnement à cette offre
                ? ($since !== null && $company->created_at?->timezone($tz)->toDateString() === $since->toDateString() ? 'signup' : 'switch')
                : null,
        ];
    }

    private function notify(Company $company, string $stage): void
    {
        $admins = User::query()->where('company_id', $company->id)->where('status', UserStatus::Active->value)
            ->role(Role::Admin->value)->get();

        Notification::send($admins, new ProBalanceNotice($stage, (int) $company->pro_credits));
    }
}
