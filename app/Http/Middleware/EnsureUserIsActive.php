<?php

namespace App\Http\Middleware;

use App\Enums\PlatformFeature;
use App\Support\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bloque les comptes suspendus (ou dont l'entreprise est suspendue),
 * même s'ils possèdent encore un jeton valide. Sur la plateforme, un compte
 * ne s'utilise qu'à l'adresse de son entreprise (la console : super administrateur).
 */
class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->isActive()) {
            $token = $user->currentAccessToken();

            if ($token instanceof PersonalAccessToken) {
                $token->delete();
            }

            return response()->json(['message' => 'Compte suspendu. Contactez votre administrateur.'], 403);
        }

        if ($user !== null && ! self::allowedHere($user)) {
            return response()->json(['message' => 'Ce compte n\'appartient pas à cette entreprise.'], 401);
        }

        // Espace e-commerçant coupé pour l'entreprise : le compte ne sert plus qu'à relier Jibiat Marchand
        if ($user !== null && $user->merchant_id !== null && ! $request->routeIs(...self::WITHOUT_MERCHANT_SPACE)
            && $user->company?->hasFeature(PlatformFeature::MerchantSpace) === false) {
            return response()->json([
                'message' => 'Vos livraisons se gèrent maintenant dans Jibiat Marchand.',
                'code' => 'merchant_space_off',
                'jibiat_marchand_url' => $user->company->jibiatMarchandInviteUrl(),
            ], 403);
        }

        return $next($request);
    }

    /** Routes gardées sans espace e-commerçant : le compte, et l'autorisation de Jibiat Marchand */
    private const WITHOUT_MERCHANT_SPACE = ['v1.auth.*', 'v1.account.*', 'v1.connect.*', 'v1.push.*', 'v1.branding.*'];

    /**
     * Compte utilisable à cette adresse : son entreprise, ou la console pour le super administrateur.
     */
    public static function allowedHere($user): bool
    {
        $tenancy = app(Tenancy::class);

        return match ($tenancy->zone()) {
            Tenancy::COMPANY => $user->company_id !== null && $user->company_id === $tenancy->company()?->id,
            Tenancy::CONSOLE => $user->isPlatformStaff(),
            default => true,
        };
    }
}
