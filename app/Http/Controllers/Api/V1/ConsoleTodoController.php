<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CompanyStatus;
use App\Enums\PlatformFeature;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\AppOption;
use App\Models\Company;
use App\Models\FeatureOverride;
use App\Models\PlaceReport;
use App\Models\PlatformInvoice;
use App\Models\PlatformWavePayment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Console › À traiter : tout ce qui attend une action de l'équipe, du plus urgent au moins urgent, selon le rôle.
 * Niveaux : urgent (argent en attente), week (à faire cette semaine), info (à voir).
 */
class ConsoleTodoController extends Controller
{
    public const URGENT = 'urgent';

    public const WEEK = 'week';

    public const INFO = 'info';

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $owner = $user->hasRole(Role::SuperAdmin->value);
        $accounting = $owner || $user->hasRole(Role::PlatformAccountant->value);
        $support = $owner || $user->hasRole(Role::PlatformSupport->value);
        $now = now()->toImmutable();
        $names = fn ($rows) => $rows->take(4)->implode(' · ').($rows->count() > 4 ? ' …' : '');
        $items = [];
        $add = function (bool $allowed, string $key, string $level, int $count, string $title, string $detail, string $href) use (&$items) {
            if ($allowed && $count > 0) {
                $items[] = compact('key', 'level', 'count', 'title', 'detail', 'href');
            }
        };

        // Finance : paiements Wave déclarés à valider, factures en retard
        $wave = PlatformWavePayment::query()->with('company:id,name')->where('status', PlatformWavePayment::PENDING)->oldest('id')->get();
        $add($accounting, 'wave_payments', self::URGENT, $wave->count(), $wave->count().' paiement(s) Wave à valider',
            $wave->isEmpty() ? '' : 'Le plus ancien : '.$wave->first()->company?->name.', '.$wave->first()->created_at->diffForHumans(), '/console/paiements');
        $late = PlatformInvoice::query()->with('company:id,name')->where('status', PlatformInvoice::OPEN)->whereNotNull('due_at')
            ->where('due_at', '<', $now->startOfDay())->orderBy('due_at')->get();
        $add($accounting, 'late_invoices', self::URGENT, $late->count(), $late->count().' facture(s) en retard',
            number_format((int) $late->sum(fn (PlatformInvoice $i) => $i->balance()), 0, ',', ' ').' F à encaisser : '.$names($late->map(fn (PlatformInvoice $i) => $i->company?->name)->filter()->unique()), '/console/facturation');

        // Offre : demandes d'option, fonctionnalités offertes qui se terminent
        $options = AppOption::query()->with('company:id,name')->where('status', AppOption::PENDING)->oldest('id')->get();
        $add(true, 'app_options', self::WEEK, $options->count(), $options->count().' demande(s) d\'option à décider',
            $names($options->map(fn (AppOption $o) => $o->company?->name)->filter()->unique()), '/console/formules');
        $ending = FeatureOverride::query()->with('company:id,name')->whereNull('ended_at')->where('state', FeatureOverride::ON)
            ->whereNotNull('until')->where('until', '>=', $now->subDay()->toDateString())->where('until', '<=', $now->addDays(7)->toDateString())->orderBy('until')->get();
        $add($support, 'feature_offers', self::WEEK, $ending->count(), $ending->count().' fonctionnalité(s) offerte(s) se terminent cette semaine',
            $names($ending->map(fn (FeatureOverride $o) => (PlatformFeature::tryFrom($o->feature)?->label() ?? $o->feature).' ('.$o->company?->name.', '.$o->until->format('d/m').')')),
            $ending->count() === 1 ? '/console/entreprises/'.$ending->first()->company_id.'?onglet=fonctionnalites' : '/console/fonctionnalites');

        // Clients : essais qui se terminent, entreprises qui décrochent
        $trials = Company::query()->whereDate('trial_ends_at', '>=', $now->toDateString())->whereDate('trial_ends_at', '<=', $now->addDays(7)->toDateString())
            ->orderBy('trial_ends_at')->get(['id', 'name', 'trial_ends_at']);
        $add(true, 'trials', self::WEEK, $trials->count(), $trials->count().' essai(s) gratuit(s) se terminent cette semaine',
            $names($trials->map(fn (Company $c) => $c->name.' ('.$c->trial_ends_at->format('d/m').')')), $trials->count() === 1 ? '/console/entreprises/'.$trials->first()->id : '/console/entreprises');
        $since = $now->subDays(7);
        $dropping = Company::query()->where('status', CompanyStatus::Active->value)->where('created_at', '<', $since)
            ->whereHas('orders')->whereDoesntHave('orders', fn ($q) => $q->where('created_at', '>=', $since))->orderBy('name')->limit(20)->get(['id', 'name']);
        $add(true, 'dropping', self::INFO, $dropping->count(), $dropping->count().' entreprise(s) sans course depuis 7 jours',
            $names($dropping->pluck('name')), $dropping->count() === 1 ? '/console/entreprises/'.$dropping->first()->id : '/console');

        // Plateforme : lieux signalés par les entreprises
        $places = PlaceReport::query()->where('status', 'pending')->count();
        $add($support, 'place_reports', self::INFO, $places, $places.' lieu(x) signalé(s) à ajouter', 'Communes et quartiers proposés par les entreprises, en bas de cette page.', '/console/a-traiter');

        $order = [self::URGENT => 0, self::WEEK => 1, self::INFO => 2];
        usort($items, fn (array $a, array $b) => $order[$a['level']] <=> $order[$b['level']]);
        $count = fn (string $level) => (int) collect($items)->where('level', $level)->sum('count');

        return response()->json(['data' => $items, 'meta' => [
            'urgent' => $count(self::URGENT), 'week' => $count(self::WEEK), 'info' => $count(self::INFO),
            // Pastille du menu : ce qui demande une action (urgent et semaine)
            'badge' => $count(self::URGENT) + $count(self::WEEK),
        ]]);
    }
}
