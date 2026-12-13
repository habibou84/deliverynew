<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\DoorPayment;
use App\Models\PlatformWavePayment;
use App\Services\Payments\DoorPayments;
use App\Services\Payments\GatewayDevice;
use App\Services\Payments\GatewayHealth;
use App\Services\Platform\WaveNotifications;
use App\Services\Platform\WavePayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Notifications de Wave Business transmises par le téléphone du compte marchand (application Passerelle Wave),
 * identifié par le jeton créé dans la console et par sa propre clé, qui signe chaque envoi (GatewayDevice). Le même
 * téléphone envoie aussi son signe de vie (batterie, branchement, accès aux notifications, voir GatewayHealth) : la
 * réponse lui donne les paiements qui attendent une décision, pour qu'il sonne, et il peut y répondre (« decide »,
 * avec le code choisi sur le téléphone).
 */
class WaveNotificationController extends Controller
{
    public function __invoke(Request $request, WaveNotifications $notifications, DoorPayments $door, GatewayHealth $health, WavePayments $payments, GatewayDevice $device): JsonResponse
    {
        // Téléphone d'une agence (paiement Wave à la porte) : même application, son propre code de liaison
        $company = $door->companyForToken($request->bearerToken());
        if ($company === null && ! $notifications->checkToken($request->bearerToken())) {
            return response()->json(['message' => 'Jeton inconnu : reliez de nouveau le téléphone depuis la console.'], 401);
        }
        // Le code de liaison ne suffit pas : l'envoi est signé par la clé du téléphone relié
        if (($refusal = $device->check($request, $company)) !== null) {
            return $refusal;
        }
        $company !== null ? $door->seen($company) : $notifications->seen();
        // Bouton « Essayer » de l'application
        if ($request->boolean('test')) {
            return response()->json(['data' => ['outcome' => 'test', 'pin_set' => $device->pinSet($company)]]);
        }
        if ($request->boolean('heartbeat')) {
            return $this->heartbeat($request, $health, $company, $company !== null ? $door->alarms($company) : $payments->alarms(), $device->pinSet($company));
        }
        if ($request->filled('set_pin')) {
            $data = $request->validate(['set_pin' => ['required', 'string', 'regex:/^\d{4,8}$/'], 'old_pin' => ['nullable', 'string', 'max:8']]);

            return $device->setPin($company, $data['set_pin'], $data['old_pin'] ?? null) ?? response()->json(['data' => ['outcome' => 'pin_set']]);
        }
        if ($request->filled('decide')) {
            return $this->decide($request, $company, $door, $payments, $device);
        }
        $data = $request->validate([
            'text' => ['required', 'string', 'max:2000'],
            'title' => ['nullable', 'string', 'max:200'],
            'posted_at' => ['nullable', 'date'],
            'key' => ['nullable', 'string', 'max:200'],
        ]);

        return response()->json(['data' => ['outcome' => $company !== null ? $door->receive($company, $data) : $notifications->receive($data)->outcome]]);
    }

    /**
     * Signe de vie de l'application ; la réponse porte les paiements qui attendent une décision (le téléphone sonne).
     *
     * @param  list<array<string, mixed>>  $alarms
     */
    private function heartbeat(Request $request, GatewayHealth $health, ?Company $company, array $alarms, bool $pinSet): JsonResponse
    {
        $health->beat($company, $request->validate([
            'battery' => ['nullable', 'integer', 'between:0,100'],
            'charging' => ['nullable', 'boolean'],
            'listener' => ['nullable', 'boolean'],
            'sms' => ['nullable', 'boolean'],
            'version' => ['nullable', 'string', 'max:20'],
        ]));

        return response()->json(['data' => ['outcome' => 'heartbeat', 'alarms' => $alarms, 'pin_set' => $pinSet]]);
    }

    /**
     * Réponse donnée sur le téléphone des paiements, devant Wave Business : reçu ou non reçu. « p12 » : paiement
     * d'une facture de la plateforme ; « d34 » : paiement à la porte de l'agence. Le code choisi sur le téléphone est
     * demandé : avoir le téléphone en main ne suffit pas.
     */
    private function decide(Request $request, ?Company $company, DoorPayments $door, WavePayments $payments, GatewayDevice $device): JsonResponse
    {
        $data = $request->validate(['decide' => ['required', 'string', 'regex:/^[pd]\d{1,18}$/'], 'decision' => ['required', Rule::in(['received', 'missing'])], 'pin' => ['nullable', 'string', 'max:8']]);
        if (($refusal = $device->checkPin($company, $data['pin'] ?? null)) !== null) {
            return $refusal;
        }
        $id = (int) substr($data['decide'], 1);
        $received = $data['decision'] === 'received';
        if ($company === null && $data['decide'][0] === 'p' && ($payment = PlatformWavePayment::find($id)) !== null) {
            $status = $payments->decide($payment, $received, null, 'Lien marchand Wave, validé sur le téléphone des paiements')->status;
        } elseif ($company !== null && $data['decide'][0] === 'd'
            && ($payment = DoorPayment::withoutGlobalScopes()->where('company_id', $company->id)->find($id)) !== null) {
            $status = $door->decide($payment, $received, null)->status;
        } else {
            return response()->json(['message' => 'Ce paiement n\'attend plus de réponse.'], 404);
        }

        return response()->json(['data' => ['outcome' => 'decided', 'status' => $status]]);
    }
}
