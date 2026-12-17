<?php

namespace App\Services\Platform;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Plan;
use App\Models\UserAccountEvent;
use App\Services\Finance\CourierCash;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Livreurs ramenés au nombre permis par la formule par défaut quand une formule payante n'est pas payée.
 *
 * Gardés, dans l'ordre : ceux choisis par l'entreprise (« Mon abonnement »), ceux qui ont des colis en main ou de
 * l'argent à remettre, puis ceux qui ont le plus livré sur les 30 derniers jours. Les autres sont suspendus (compte,
 * historique et paie intacts) ; un livreur qui a encore des colis ou de l'argent ne reçoit plus de course et n'est
 * suspendu qu'une fois libre (vérifié chaque heure). Au retour d'une formule payante, ils sont réactivés dans sa
 * limite.
 */
class PlanCouriers
{
    public function __construct(private readonly CourierCash $cash) {}

    /**
     * Livreurs actifs de l'entreprise, du premier gardé au dernier.
     *
     * @return Collection<int, Courier>
     */
    public function ranked(Company $company): Collection
    {
        $couriers = Courier::withoutGlobalScopes()->where('company_id', $company->id)
            ->whereHas('user', fn ($q) => $q->where('status', UserStatus::Active->value)->role(Role::Courier->value))
            ->with('user:id,name,status')->get();
        if ($couriers->isEmpty()) {
            return $couriers;
        }
        $busy = $this->busyIds($company);
        $delivered = Order::withoutGlobalScopes()->where('company_id', $company->id)->whereNull('deleted_at')
            ->where('status', OrderStatus::Delivered->value)->where('delivered_at', '>=', now()->subDays(30))
            ->whereIn('delivery_courier_id', $couriers->modelKeys())
            ->groupBy('delivery_courier_id')->selectRaw('delivery_courier_id, COUNT(*) AS n')->pluck('n', 'delivery_courier_id');

        return $couriers->sortBy(fn (Courier $c) => [
            $c->kept_on_free ? 0 : 1,
            in_array($c->id, $busy, true) ? 0 : 1,
            -((int) ($delivered[$c->id] ?? 0)),
            $c->id,
        ])->values();
    }

    /**
     * Ce qui arriverait aux livreurs avec la formule par défaut (affiché avant qu'elle ne s'applique).
     *
     * @return array{limit: int, active: int, kept: list<int>, leaving: list<int>}|null null : rien à réduire
     */
    public function preview(Company $company, ?Plan $target = null): ?array
    {
        $target ??= Plan::fallback();
        if ($target === null || $target->max_couriers === null || $target->id === $company->plan_id) {
            return null;
        }
        $ranked = $this->ranked($company);
        if ($ranked->count() <= $target->max_couriers) {
            return null;
        }

        return [
            'limit' => (int) $target->max_couriers,
            'active' => $ranked->count(),
            'kept' => $ranked->take($target->max_couriers)->modelKeys(),
            'leaving' => $ranked->slice($target->max_couriers)->values()->modelKeys(),
        ];
    }

    /**
     * Livreurs gardés choisis par l'entreprise (au plus la limite de la formule par défaut).
     *
     * @param  list<int>  $courierIds
     */
    public function keep(Company $company, array $courierIds): void
    {
        DB::transaction(function () use ($company, $courierIds) {
            Courier::withoutGlobalScopes()->where('company_id', $company->id)->update(['kept_on_free' => false]);
            Courier::withoutGlobalScopes()->where('company_id', $company->id)->whereKey($courierIds)->update(['kept_on_free' => true]);
        });
    }

    /**
     * Réduit les livreurs actifs à la limite de la formule de l'entreprise : suspendus tout de suite, ou dès qu'ils
     * sont libres.
     *
     * @return array{suspended: int, pending: int}
     */
    public function reduce(Company $company): array
    {
        $limit = $company->loadMissing('plan')->plan?->max_couriers;
        $result = ['suspended' => 0, 'pending' => 0];
        if ($limit === null) {
            return $result;
        }
        $leaving = $this->ranked($company)->slice($limit);
        if ($leaving->isEmpty()) {
            return $result;
        }
        $busy = $this->busyIds($company);
        foreach ($leaving as $courier) {
            if (in_array($courier->id, $busy, true)) {
                $courier->forceFill(['plan_suspension_due_at' => now()])->save();
                $result['pending']++;
            } else {
                $this->suspend($courier);
                $result['suspended']++;
            }
        }

        return $result;
    }

    /**
     * Suspensions en attente : faites pour les livreurs maintenant libres (tâche de chaque heure).
     *
     * @return int livreurs suspendus
     */
    public function settlePending(): int
    {
        $done = 0;
        Courier::withoutGlobalScopes()->whereNotNull('plan_suspension_due_at')->with('user')->get()->groupBy('company_id')
            ->each(function (Collection $couriers, int $companyId) use (&$done) {
                $company = Company::find($companyId);
                $busy = $company ? $this->busyIds($company) : [];
                foreach ($couriers as $courier) {
                    if ($courier->user?->status !== UserStatus::Active) {
                        $courier->forceFill(['plan_suspension_due_at' => null])->save();
                    } elseif (! in_array($courier->id, $busy, true)) {
                        $this->suspend($courier);
                        $done++;
                    }
                }
            });

        return $done;
    }

    /**
     * Formule payante reprise : livreurs suspendus par la formule réactivés (dans sa limite), suspensions en
     * attente annulées.
     *
     * @return int livreurs réactivés
     */
    public function restore(Company $company): int
    {
        Courier::withoutGlobalScopes()->where('company_id', $company->id)->whereNotNull('plan_suspension_due_at')
            ->update(['plan_suspension_due_at' => null]);
        $plan = $company->loadMissing('plan')->plan;
        $room = $plan?->max_couriers === null ? PHP_INT_MAX
            : $plan->max_couriers + ($plan->allowsExtraCouriers() ? (int) $company->extra_couriers : 0) - $this->ranked($company)->count();
        $restored = 0;
        Courier::withoutGlobalScopes()->where('company_id', $company->id)->whereNotNull('plan_suspended_at')
            ->with('user')->orderBy('plan_suspended_at')->orderBy('id')->get()
            ->each(function (Courier $courier) use (&$room, &$restored) {
                // Suspendu entre-temps par l'entreprise pour une autre raison, ou supprimé : on n'y touche plus
                if ($courier->user?->status === UserStatus::Suspended && $room > 0) {
                    $courier->user->forceFill(['status' => UserStatus::Active])->save();
                    UserAccountEvent::record($courier->user, null, UserAccountEvent::REACTIVATED, ['reason' => 'plan']);
                    $room--;
                    $restored++;
                }
                $courier->forceFill(['plan_suspended_at' => null])->save();
            });

        return $restored;
    }

    /** Livreur en attente de suspension : plus aucune nouvelle course */
    public static function leaving(Courier $courier): bool
    {
        return $courier->plan_suspension_due_at !== null;
    }

    private function suspend(Courier $courier): void
    {
        $user = $courier->user;
        DB::transaction(function () use ($courier, $user) {
            $courier->forceFill(['plan_suspended_at' => now(), 'plan_suspension_due_at' => null, 'is_available' => false])->save();
            if ($user !== null && $user->status === UserStatus::Active) {
                $user->forceFill(['status' => UserStatus::Suspended])->save();
                UserAccountEvent::record($user, null, UserAccountEvent::SUSPENDED, ['reason' => 'plan']);
                // Comme une suspension à la main : déconnecté partout
                $user->tokens()->delete();
            }
        });
    }

    /**
     * Livreurs qui ont des colis en main ou de l'argent à remettre.
     *
     * @return list<int>
     */
    private function busyIds(Company $company): array
    {
        $holding = Order::withoutGlobalScopes()->where('company_id', $company->id)->whereNull('deleted_at')
            ->whereNotNull('held_by_courier_id')->distinct()->pluck('held_by_courier_id')->all();
        $owing = array_keys(array_filter($this->cash->balances($company->id), fn (array $b) => ($b['due'] ?? 0) > 0));

        return array_values(array_unique(array_map('intval', [...$holding, ...$owing])));
    }
}
