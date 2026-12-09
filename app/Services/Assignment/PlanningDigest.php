<?php

namespace App\Services\Assignment;

use App\Enums\PlatformFeature;
use App\Models\Company;
use App\Models\Courier;
use App\Models\CourierRule;
use App\Models\User;
use App\Notifications\PlanningDigestNotice;
use Carbon\CarbonImmutable;

/**
 * Message du matin : chaque livreur reçoit ce qu'il couvre aujourd'hui (ou ce qu'il remplace), une fois par jour,
 * à partir de 6 h 45 (heure de l'entreprise).
 */
class PlanningDigest
{
    public const FROM = '06:45';

    public function __construct(private readonly CourierPlanning $planning) {}

    public function run(): int
    {
        $sent = 0;

        Company::query()->where('status', 'active')
            ->where(fn ($q) => $q->whereHas('courierRules', fn ($r) => $r->where('is_active', true))
                ->orWhere('return_trips', Company::AUTO_ON))
            ->each(function (Company $company) use (&$sent) {
                $now = CarbonImmutable::now($company->timezone ?: config('app.timezone'));
                $today = $now->toDateString();
                if ($now->format('H:i') < self::FROM || $company->planning_digest_sent_on?->toDateString() === $today) {
                    return;
                }

                foreach ($this->linesFor($company->id, $today) as $entry) {
                    $entry['user']->notify(new PlanningDigestNotice($today, $entry['lines']));
                    $sent++;
                }
                $company->forceFill(['planning_digest_sent_on' => $today])->save();
            });

        return $sent;
    }

    /**
     * Par livreur : « Ramassage : Cocody, Riviera », « Remplace Awa : Boutique Chic »…
     *
     * @return list<array{user: User, lines: list<string>}>
     */
    public function linesFor(int $companyId, string $date): array
    {
        $absent = $this->planning->absentOn($companyId, $date);
        $byCourier = [];

        foreach ([CourierRule::PICKUP => 'Ramassage', CourierRule::DELIVERY => 'Livraison'] as $type => $word) {
            foreach ($this->planning->rulesOn($companyId, $type, $date) as $rule) {
                $where = explode(' · ', $this->planning->describe($rule))[0];
                if ($this->planning->available($rule->courier, $absent)) {
                    $byCourier[$rule->courier_id]['user'] = $rule->courier->user;
                    $byCourier[$rule->courier_id]['lines'][] = "{$word} : {$where}";
                } elseif ($rule->backup && $this->planning->available($rule->backup, $absent)) {
                    $byCourier[$rule->backup_courier_id]['user'] = $rule->backup->user;
                    $byCourier[$rule->backup_courier_id]['lines'][] = "{$word} (remplace {$rule->courier?->user?->name}) : {$where}";
                }
            }
        }

        // Chemin retour actif : rappel de ses communes retour, dans l'ordre du trajet
        $company = Company::query()->find($companyId);
        if ($company?->return_trips === Company::AUTO_ON && ! $company->automationPaused() && $company->hasFeature(PlatformFeature::ReturnTrips)) {
            foreach (Courier::forCompany($companyId)->whereNotNull('return_zone_ids')->with('user')->get() as $courier) {
                $path = $courier->returnZones()->pluck('name');
                if ($path->isNotEmpty() && $this->planning->available($courier, $absent)) {
                    $byCourier[$courier->id]['user'] = $courier->user;
                    $byCourier[$courier->id]['lines'][] = 'Chemin retour : '.$path->join(' → ').' (colis à récupérer en fin de tournée et à livrer en rentrant)';
                }
            }
        }

        return array_values(array_filter($byCourier, fn ($e) => isset($e['user'])));
    }
}
