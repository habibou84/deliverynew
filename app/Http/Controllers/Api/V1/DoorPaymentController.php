<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\DoorPayment;
use App\Models\Order;
use App\Services\Payments\DoorPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Paiement Wave à la porte : le livreur demande le paiement d'une course et suit sa confirmation ; l'administrateur
 * relie le téléphone de l'agence (application Passerelle Wave). Paiement déclaré payé par le livreur sans confirmation :
 * la caisse vérifie et répond.
 */
class DoorPaymentController extends Controller
{
    public function __construct(private readonly DoorPayments $payments) {}

    /** Le livreur affiche le QR code : paiement demandé */
    public function start(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('addNote', $order);
        abort_unless($request->user()->isCourier(), 403, 'Réservé aux livreurs.');

        $data = $request->validate(['method' => ['nullable', 'in:wave,orange_money']]);

        return response()->json(['data' => $this->payments->present($this->payments->start($request->user(), $order, $data['method'] ?? null), $order->company)], 201);
    }

    /** Où en est le paiement (interrogé toutes les quelques secondes par l'écran du livreur) */
    public function show(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('view', $order);
        abort_if($request->user()->merchant_id !== null, 403);
        $payment = $this->payments->latest($order);

        return response()->json(['data' => $payment ? $this->payments->present($payment, $order->company) : null]);
    }

    /** « Le client a payé mais rien ne s'affiche » : l'agence est alertée et répondra */
    public function claim(Request $request, Order $order): JsonResponse
    {
        Gate::authorize('addNote', $order);
        abort_unless($request->user()->isCourier(), 403, 'Réservé aux livreurs.');
        $payment = $this->payments->latest($order);
        abort_if($payment === null, 404);

        return response()->json(['data' => $this->payments->present($this->payments->claim($payment), $order->company)]);
    }

    /** Caisse : paiements déclarés payés qui attendent une réponse */
    public function pending(Request $request): JsonResponse
    {
        $company = $this->cashDesk($request);

        return response()->json(['data' => $this->payments->toCheck($company)->map(fn (DoorPayment $p) => $this->payments->presentToCheck($p))->values()]);
    }

    /** Caisse : reçu (le livreur voit l'écran passer au vert) ou non reçu */
    public function decide(Request $request, DoorPayment $payment): JsonResponse
    {
        $company = $this->cashDesk($request);
        abort_unless($payment->company_id === $company->id, 404);
        $data = $request->validate(['decision' => ['required', Rule::in(['received', 'missing'])]]);
        $payment = $this->payments->decide($payment, $data['decision'] === 'received', $request->user());

        return response()->json(['data' => ['id' => $payment->id, 'status' => $payment->status]]);
    }

    private function cashDesk(Request $request)
    {
        $user = $request->user();
        abort_unless($user->company !== null && $user->can(Permission::FinanceManage->value), 403, 'Réservé à la caisse.');

        return $user->company;
    }

    public function linkGateway(Request $request): JsonResponse
    {
        $company = $this->company($request);

        return response()->json(['data' => [...$this->payments->gateway($company), 'linked' => true, 'code' => $this->payments->linkGateway($company)]]);
    }

    public function unlinkGateway(Request $request): JsonResponse
    {
        $company = $this->company($request);
        $this->payments->unlinkGateway($company);

        return response()->json(['data' => $this->payments->gateway($company->fresh())]);
    }

    private function company(Request $request)
    {
        $user = $request->user();
        abort_unless($user->company !== null && $user->hasRole(Role::Admin->value), 403, 'Réservé à l\'administrateur de l\'entreprise.');

        return $user->company;
    }
}
