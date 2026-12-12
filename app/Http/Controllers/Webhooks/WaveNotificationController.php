<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\DoorPayment;
use App\Models\PlatformWavePayment;
use App\Services\Payments\DoorPayments;
use App\Services\Payments\GatewayHealth;
use App\Services\Platform\WaveNotifications;
use App\Services\Platform\WavePayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Notifications de Wave Business transmises par le téléphone du compte marchand (application Passerelle Wave),
 * identifié par le jeton créé dans la console. Le même téléphone envoie aussi son signe de vie (batterie, branchement,
 * accès aux notifications, voir GatewayHealth) : la réponse lui donne les paiements qui attendent une décision, pour
 * qu'il sonne, et il peut y répondre (« decide »).
 */
class WaveNotificationController extends Controller
{
    public function __invoke(Request $request, WaveNotifications $notifications, DoorPayments $door, GatewayHealth $health, WavePayments $payments): JsonResponse
    {
        // Téléphone d'une agence (paiement Wave à la porte) : même application, son propre code de liaison
        if (($company = $door->companyForToken($request->bearerToken())) !== null) {
            $door->seen($company);
            if ($request->boolean('test')) {
                return response()->json(['data' => ['outcome' => 'test']]);
            }
            if ($request->boolean('heartbeat')) {
                return $this->heartbeat($request, $health, $company, $door->alarms($company));
            }
            if ($request->filled('decide')) {
                return $this->decide($request, $company, $door, $payments);
            }
            $data = $request->validate([
                'text' => ['required', 'string', 'max:2000'],
                'title' => ['nullable', 'string', 'max:200'],
                'posted_at' => ['nullable', 'date'],
                'key' => ['nullable', 'string', 'max:200'],
            ]);

            return response()->json(['data' => ['outcome' => $door->receive($company, $data)]]);
        }
        if (! $notifications->checkToken($request->bearerToken())) {
            return response()->json(['message' => 'Jeton inconnu : reliez de nouveau le téléphone depuis la console.'], 401);
        }
        $notifications->seen();
        // Bouton « Essayer » de l'application
        if ($request->boolean('test')) {
            return response()->json(['data' => ['outcome' => 'test']]);
        }
        if ($request->boolean('heartbeat')) {
            return $this->heartbeat($request, $health, null, $payments->alarms());
        }
        if ($request->filled('decide')) {
            return $this->decide($request, null, $door, $payments);
        }
        $data = $request->validate([
            'text' => ['required', 'string', 'max:2000'],
            'title' => ['nullable', 'string', 'max:200'],
            'posted_at' => ['nullable', 'date'],
            'key' => ['nullable', 'string', 'max:200'],
        ]);

        return response()->json(['data' => ['outcome' => $notifications->receive($data)->outcome]]);
    }

    /**
     * Signe de vie de l'application ; la réponse porte les paiements qui attendent une décision (le téléphone sonne).
     *
     * @param  list<array<string, mixed>>  $alarms
     */
    private function heartbeat(Request $request, GatewayHealth $health, ?Company $company, array $alarms): JsonResponse
    {
        $health->beat($company, $request->validate([
            'battery' => ['nullable', 'integer', 'between:0,100'],
            'charging' => ['nullable', 'boolean'],
            'listener' => ['nullable', 'boolean'],
            'sms' => ['nullable', 'boolean'],
            'version' => ['nullable', 'string', 'max:20'],
        ]));

        return response()->json(['data' => ['outcome' => 'heartbeat', 'alarms' => $alarms]]);
    }

    /**
     * Réponse donnée sur le téléphone des paiements, devant Wave Business : reçu ou non reçu. « p12 » : paiement
     * d'une facture de la plateforme ; « d34 » : paiement à la porte de l'agence.
     */
    private function decide(Request $request, ?Company $company, DoorPayments $door, WavePayments $payments): JsonResponse
    {
        $data = $request->validate(['decide' => ['required', 'string', 'regex:/^[pd]\d{1,18}$/'], 'decision' => ['required', Rule::in(['received', 'missing'])]]);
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
