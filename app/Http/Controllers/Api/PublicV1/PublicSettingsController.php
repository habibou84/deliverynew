<?php

namespace App\Http\Controllers\Api\PublicV1;

use App\Enums\ReportFrequency;
use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\Zone;
use App\Rules\PhoneNumber;
use App\Services\Merchants\MerchantLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Contrat 1.22 : réglages du marchand chez l'entreprise, depuis son application : lieu de ramassage par défaut,
 * étiquettes de plusieurs courses, rythme du point. Mêmes règles que dans son espace e-commerçant.
 */
class PublicSettingsController extends Controller
{
    public function __construct(private readonly MerchantLocation $locations) {}

    public function pickupLocation(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->location($this->merchant($request))]);
    }

    public function updatePickupLocation(Request $request): JsonResponse
    {
        $merchant = $this->merchant($request);
        $data = $request->validate([
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'landmark' => ['sometimes', 'nullable', 'string', 'max:255'],
            'lat' => ['sometimes', 'nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['sometimes', 'nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'accuracy' => ['nullable', 'integer', 'min:0', 'max:100000'],
            // Confirmation : la zone de ramassage devient celle trouvée à la position envoyée (detected_zone)
            'zone_id' => ['sometimes', 'nullable', 'integer'],
        ], [], ['address' => 'adresse', 'landmark' => 'repère', 'lat' => 'latitude', 'lng' => 'longitude', 'accuracy' => 'précision', 'zone_id' => 'zone']);

        foreach (['address' => 'pickup_address', 'landmark' => 'pickup_landmark'] as $field => $column) {
            if (array_key_exists($field, $data)) {
                $merchant->{$column} = $data[$field];
            }
        }
        $merchant->save();

        $zone = null;
        if (isset($data['lat'], $data['lng'])) {
            $samePlace = $merchant->pickup_lat !== null
                && abs((float) $merchant->pickup_lat - (float) $data['lat']) < 1e-7
                && abs((float) $merchant->pickup_lng - (float) $data['lng']) < 1e-7;
            if (! $samePlace) {
                $this->locations->set($merchant, (float) $data['lat'], (float) $data['lng'], Merchant::LOCATION_MERCHANT, $data['accuracy'] ?? null);
            }
            $zone = $this->locations->zoneAt($merchant, (float) $data['lat'], (float) $data['lng']);
        }
        if (! empty($data['zone_id'])) {
            // Les prix dépendent de la zone de ramassage : seulement vers la zone trouvée à la position validée
            if ($zone === null || $zone->id !== (int) $data['zone_id']) {
                throw ValidationException::withMessages(['zone_id' => 'Cette zone ne correspond pas à la position envoyée.']);
            }
            if ($zone->id !== $merchant->pickup_zone_id) {
                $this->locations->moveTo($merchant, $zone);
            }
        }

        return response()->json(['data' => $this->location($merchant->fresh(), $zone)]);
    }

    /** Une page qui imprime les étiquettes de plusieurs courses du marchand, dans l'ordre demandé */
    public function labels(Request $request): JsonResponse
    {
        $codes = collect($request->validate([
            'tracking_codes' => ['required', 'array', 'min:1', 'max:100'],
            'tracking_codes.*' => ['string', 'max:40'],
        ], [], ['tracking_codes' => 'courses'])['tracking_codes'])->map(fn (string $c) => mb_strtoupper(trim($c)))->unique()->values();

        $orders = Order::query()->where('merchant_id', $request->user()->merchant_id)->whereIn('tracking_code', $codes)->with('company')->get()
            ->filter(fn (Order $o) => SharedLabelController::printable($o))
            ->sortBy(fn (Order $o) => $codes->search($o->tracking_code))->values();
        $url = SharedLabelController::batchUrl($orders);

        return response()->json(['data' => [
            'url' => $url,
            'count' => $orders->count(),
            'missing' => $codes->diff($orders->pluck('tracking_code'))->values(),
            'expires_at' => $url ? SharedLabelController::expiry()->toIso8601String() : null,
        ]]);
    }

    public function reportSchedule(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->schedule($this->merchant($request))]);
    }

    public function updateReportSchedule(Request $request): JsonResponse
    {
        $merchant = $this->merchant($request);
        Gate::authorize('manageNotifications', $merchant);
        $data = $request->validate([
            'phone' => ['sometimes', 'nullable', 'string', new PhoneNumber],
            'reports' => ['sometimes', 'array'],
            'reports.*.active' => ['required', 'boolean'],
            'reports.*.send_time' => ['required', 'date_format:H:i'],
            'reports.*.weekday' => ['nullable', 'integer', 'between:1,7'],
        ], [], ['phone' => 'numéro WhatsApp', 'reports.*.send_time' => 'heure d\'envoi', 'reports.*.weekday' => 'jour']);
        if (array_diff(array_keys($data['reports'] ?? []), array_column(ReportFrequency::cases(), 'value')) !== []) {
            throw ValidationException::withMessages(['reports' => 'Rythme inconnu : daily ou weekly.']);
        }

        DB::transaction(function () use ($merchant, $data) {
            if (array_key_exists('phone', $data)) {
                $merchant->update(['whatsapp_phone' => $data['phone']]);
            }
            foreach ($data['reports'] ?? [] as $frequency => $settings) {
                $report = $merchant->scheduledReports()->firstOrNew(['frequency' => $frequency]);
                $activating = $settings['active'] && ! $report->is_active;
                $report->fill([
                    'company_id' => $merchant->company_id,
                    'is_active' => $settings['active'],
                    'send_time' => $settings['send_time'],
                    'weekday' => $settings['weekday'] ?? $report->weekday ?? 1,
                ]);
                // Pas de point rattrapé immédiatement : le premier part à la prochaine échéance
                if ($activating) {
                    $report->last_sent_at = now();
                }
                $report->save();
            }
        });

        return response()->json(['data' => $this->schedule($merchant->fresh())]);
    }

    private function merchant(Request $request): Merchant
    {
        return Merchant::findOrFail($request->user()->merchant_id);
    }

    /** @return array<string, mixed> */
    private function location(Merchant $merchant, ?Zone $detected = null): array
    {
        $zone = $merchant->pickupZone;

        return [
            'address' => $merchant->pickup_address,
            'landmark' => $merchant->pickup_landmark,
            'lat' => $merchant->pickup_lat !== null ? (float) $merchant->pickup_lat : null,
            'lng' => $merchant->pickup_lng !== null ? (float) $merchant->pickup_lng : null,
            'located_at' => $merchant->pickup_located_at?->toIso8601String(),
            'zone' => $zone ? ['id' => $zone->id, 'name' => $zone->fullName()] : null,
            // Zone trouvée à la position envoyée, quand elle diffère : à confirmer en la renvoyant dans zone_id
            'detected_zone' => $detected && $detected->id !== $merchant->pickup_zone_id ? ['id' => $detected->id, 'name' => $detected->fullName()] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function schedule(Merchant $merchant): array
    {
        $merchant->load('scheduledReports');

        return [
            'phone' => $merchant->messagingPhone(),
            'reports' => collect(ReportFrequency::cases())->mapWithKeys(function (ReportFrequency $f) use ($merchant) {
                $report = $merchant->scheduledReports->firstWhere('frequency', $f);

                return [$f->value => [
                    'label' => $f->label(),
                    'active' => (bool) $report?->is_active,
                    'send_time' => substr($report->send_time ?? ($f === ReportFrequency::Daily ? '19:00' : '09:00'), 0, 5),
                    'weekday' => $report->weekday ?? 1,
                ]];
            }),
        ];
    }
}
