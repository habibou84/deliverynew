<?php

namespace App\Http\Controllers\Api\Connect;

use App\Http\Controllers\Controller;
use App\Models\Merchant;
use App\Services\Connect\Directory;
use App\Services\Pricing\TariffList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tarifs d'une entreprise de l'annuaire depuis un point de départ (contrat socle 1.24, tariffs), sans clé : une
 * boutique les lit dans Jibiat Marchand avant de se connecter. Ce sont ceux de la grille par défaut, celle que
 * reçoit un nouveau marchand.
 */
class DirectoryTariffController extends Controller
{
    public function __invoke(Request $request, string $slug, TariffList $tariffs): JsonResponse
    {
        $data = $request->validate(['pickup_place' => ['nullable', 'string', 'max:120']]);

        $company = Directory::listed()->where('slug', $slug)->first();
        abort_if($company === null, 404, 'Entreprise inconnue de l\'annuaire.');

        // Nouveau marchand : ni grille négociée ni niveau Premium
        $merchant = new Merchant;
        $merchant->company_id = $company->id;

        return response()->json(['data' => $tariffs->for($merchant, $data['pickup_place'] ?? null)]);
    }
}
