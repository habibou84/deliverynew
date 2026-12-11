<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MerchantAppAccount;
use App\Rules\PhoneNumber as PhoneRule;
use App\Services\Platform\ReferralTerms;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * E-commerçants parrainés par l'entreprise sur Jibiat Marchand : abonnement et part de l'abonnement revenant à
 * l'entreprise, tels que Jibiat Marchand les rapporte (contrat merchant-app).
 */
class MerchantAppReferralController extends Controller
{
    public function index(ReferralTerms $referral): JsonResponse
    {
        $terms = $referral->get();
        $accounts = MerchantAppAccount::with('merchant:id,business_name')->where('referred', true)
            ->orderByDesc('earned_total')->orderBy('store_name')->get();

        return response()->json([
            'data' => $accounts->map(fn (MerchantAppAccount $a) => [
                'id' => $a->id,
                'merchant' => $a->merchant?->business_name,
                'store_name' => $a->store_name,
                'store_url' => $a->store_url,
                'plan_name' => $a->plan_name,
                'plan_status' => $a->plan_status,
                'commission_rate' => $a->commission_rate,
                'commission_ends_at' => $a->commission_ends_at?->toDateString(),
                'earned_total' => $a->earned_total,
                'earned_month' => $a->earned_month,
                'paid_total' => $a->paid_total,
                'reported_at' => $a->reported_at,
            ])->values(),
            'meta' => [
                'referred' => $accounts->count(),
                'paying' => $accounts->where('plan_status', 'active')->count(),
                'earned_month' => $accounts->sum('earned_month'),
                'earned_total' => $accounts->sum('earned_total'),
                'paid_total' => $accounts->sum('paid_total'),
                'due' => max(0, $accounts->sum('earned_total') - $accounts->sum('paid_total')),
                // Part coupée dans la console de Jibiat Marchand : plus de phrase ni de chiffres d'argent, sauf un reste dû
                'enabled' => $terms['enabled'],
                'rate' => $terms['rate'],
                'months' => $terms['months'],
                'bonus_days' => $terms['bonus_days'],
            ],
        ]);
    }

    /**
     * Invitation à envoyer à un e-commerçant (bouton « Inviter un e-commerçant », toute l'équipe qui voit les
     * e-commerçants) : le lien de l'entreprise, le message, et le lien WhatsApp vers son numéro s'il est donné.
     */
    public function invitation(Request $request, ReferralTerms $referral): JsonResponse
    {
        if (is_string($request->input('phone'))) {
            $request->merge(['phone' => PhoneNumber::normalize($request->input('phone')) ?? $request->input('phone')]);
        }
        $data = $request->validate(['phone' => ['nullable', 'string', new PhoneRule]]);

        $company = $request->user()->company;
        $url = $company->jibiatMarchandShortInviteUrl();
        $bonus = $referral->get()['bonus_days'];
        $text = "Bonjour, c'est {$company->name}. Gérez vos commandes, votre stock et votre boutique en ligne avec Jibiat Marchand, "
            .'et envoyez-nous vos courses en un clic. '
            .($bonus > 0 ? 'Avec notre lien, vous avez '.self::duration($bonus)." d'essai en plus et nous sommes déjà votre entreprise de livraison : "
                : 'Avec notre lien, nous sommes déjà votre entreprise de livraison : ')
            .$url;
        $phone = $data['phone'] ?? null;

        return response()->json(['data' => [
            'url' => $url,
            'text' => $text,
            'phone' => $phone ? PhoneNumber::display($phone) : null,
            'whatsapp_link' => 'https://wa.me/'.($phone ? ltrim($phone, '+') : '').'?text='.rawurlencode($text),
        ]]);
    }

    private static function duration(int $days): string
    {
        return $days % 30 === 0 ? ($days === 30 ? 'un mois' : intdiv($days, 30).' mois') : "{$days} jours";
    }
}
