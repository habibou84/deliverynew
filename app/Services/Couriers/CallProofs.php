<?php

namespace App\Services\Couriers;

use App\Enums\PlatformFeature;
use App\Models\Company;
use App\Models\Order;
use App\Models\OrderCall;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Preuve d'appel (module « Preuve d'appel ») : l'application du livreur note chaque appui sur « Appeler » et, sur
 * Android, relit le journal d'appels du téléphone pour les numéros de la course : heure et durée réelles. Le dispatch
 * voit sur la course si le client « injoignable » a vraiment été appelé. Seuls les appels vers les numéros de la
 * course sont gardés.
 */
class CallProofs
{
    /** Un appui sur « Appeler » et l'appel lu dans le journal sont le même appel à moins de 3 minutes d'écart */
    private const SAME_CALL_SECONDS = 180;

    public function enabled(?Company $company): bool
    {
        return $company !== null && $company->hasFeature(PlatformFeature::CallProof);
    }

    /**
     * @param  list<array{phone: string, started_at: string, duration?: int|null, verified?: bool}>  $calls
     * @return int nombre d'appels gardés (nouveaux ou complétés)
     */
    public function record(User $user, Order $order, array $calls): int
    {
        $order->loadMissing(['company', 'merchant']);
        if (! $this->enabled($order->company)) {
            return 0;
        }

        $kept = 0;
        foreach ($calls as $call) {
            $party = $this->party($order, $call['phone']);
            $at = CarbonImmutable::parse($call['started_at']);
            // Ni futur ni vieux de plus de deux jours, et seulement les numéros de la course
            if ($party === null || $at->gt(now()->addMinutes(5)) || $at->lt(now()->subDays(2))) {
                continue;
            }
            $verified = (bool) ($call['verified'] ?? false);
            $duration = $verified ? max(0, (int) ($call['duration'] ?? 0)) : null;
            $near = OrderCall::withoutGlobalScopes()->where('order_id', $order->id)->where('user_id', $user->id)
                ->where('party', $party)
                ->whereBetween('started_at', [$at->subSeconds(self::SAME_CALL_SECONDS), $at->addSeconds(self::SAME_CALL_SECONDS)]);

            if ($verified) {
                // Déjà lu dans le journal : rien ; appui déjà noté : complété par l'heure et la durée réelles
                if ((clone $near)->where('verified', true)->where('started_at', $at)->exists()) {
                    continue;
                }
                $tap = (clone $near)->where('verified', false)->orderBy('started_at')->first();
                if ($tap) {
                    $tap->update(['started_at' => $at, 'duration_seconds' => $duration, 'verified' => true]);
                    $kept++;

                    continue;
                }
            } elseif ($near->exists()) {
                continue;
            }

            OrderCall::create([
                'company_id' => $order->company_id, 'order_id' => $order->id, 'user_id' => $user->id,
                'phone' => mb_substr($call['phone'], 0, 20), 'party' => $party, 'started_at' => $at,
                'duration_seconds' => $duration, 'verified' => $verified,
            ]);
            $kept++;
        }

        return $kept;
    }

    /**
     * Appels de la course, du plus récent au plus ancien.
     *
     * @return list<array<string, mixed>>
     */
    public function of(Order $order): array
    {
        return OrderCall::withoutGlobalScopes()->where('order_id', $order->id)->with('user:id,name')
            ->orderByDesc('started_at')->limit(20)->get()
            ->map(fn (OrderCall $c) => [
                'id' => $c->id,
                'party' => $c->party,
                'by' => $c->user?->name,
                'started_at' => $c->started_at,
                'duration_seconds' => $c->duration_seconds,
                'verified' => $c->verified,
                // Décroché : au moins quelques secondes de conversation, d'après le journal du téléphone
                'answered' => $c->verified ? $c->duration_seconds > 0 : null,
            ])->all();
    }

    /** « recipient », « merchant », ou null quand le numéro n'est pas un numéro de la course */
    private function party(Order $order, string $phone): ?string
    {
        $tail = fn (?string $p) => ($d = preg_replace('/\D/', '', (string) $p)) !== '' && strlen($d) >= 8 ? substr($d, -8) : null;
        $called = $tail($phone);
        if ($called === null) {
            return null;
        }

        return match (true) {
            in_array($called, array_filter([$tail($order->recipient_phone), $tail($order->recipient_phone2)]), true) => 'recipient',
            in_array($called, array_filter([$tail($order->pickup_phone ?? null), $tail($order->merchant?->phone), $tail($order->merchant?->whatsapp_phone)]), true) => 'merchant',
            default => null,
        };
    }
}
