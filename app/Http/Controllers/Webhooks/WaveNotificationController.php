<?php

namespace App\Http\Controllers\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Services\Payments\DoorPayments;
use App\Services\Payments\GatewayHealth;
use App\Services\Platform\WaveNotifications;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Notifications de Wave Business transmises par le téléphone du compte marchand (application Passerelle Wave),
 * identifié par le jeton créé dans la console. Le même téléphone envoie aussi son signe de vie (batterie, branchement,
 * accès aux notifications), voir GatewayHealth.
 */
class WaveNotificationController extends Controller
{
    public function __invoke(Request $request, WaveNotifications $notifications, DoorPayments $door, GatewayHealth $health): JsonResponse
    {
        // Téléphone d'une agence (paiement Wave à la porte) : même application, son propre code de liaison
        if (($company = $door->companyForToken($request->bearerToken())) !== null) {
            $door->seen($company);
            if ($request->boolean('test')) {
                return response()->json(['data' => ['outcome' => 'test']]);
            }
            if ($request->boolean('heartbeat')) {
                return $this->heartbeat($request, $health, $company);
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
            return $this->heartbeat($request, $health, null);
        }
        $data = $request->validate([
            'text' => ['required', 'string', 'max:2000'],
            'title' => ['nullable', 'string', 'max:200'],
            'posted_at' => ['nullable', 'date'],
            'key' => ['nullable', 'string', 'max:200'],
        ]);

        return response()->json(['data' => ['outcome' => $notifications->receive($data)->outcome]]);
    }

    /** Signe de vie de l'application (toutes les quelques minutes) */
    private function heartbeat(Request $request, GatewayHealth $health, ?Company $company): JsonResponse
    {
        $health->beat($company, $request->validate([
            'battery' => ['nullable', 'integer', 'between:0,100'],
            'charging' => ['nullable', 'boolean'],
            'listener' => ['nullable', 'boolean'],
            'sms' => ['nullable', 'boolean'],
            'version' => ['nullable', 'string', 'max:20'],
        ]));

        return response()->json(['data' => ['outcome' => 'heartbeat']]);
    }
}
