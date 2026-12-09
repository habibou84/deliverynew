<?php

namespace App\Services\Platform;

use App\Enums\PlatformFeature;
use App\Models\Company;
use App\Models\WhatsAppAccount;
use App\Services\Connect\Directory;
use App\Services\Messaging\MessagingException;
use App\Services\Messaging\WhatsAppBridge;

/**
 * Ce qui doit suivre tout de suite un changement de droit : le numéro WhatsApp relié par QR code est déconnecté
 * quand la connexion par QR code n'est plus autorisée, et l'annuaire est recalculé.
 */
class FeatureEffects
{
    public function afterChange(Company $company, PlatformFeature $feature): void
    {
        if ($feature === PlatformFeature::WhatsAppQr && ! $company->hasFeature($feature)) {
            $this->disconnectQr($company);
        }
        if ($feature === PlatformFeature::Directory) {
            Directory::forget();
        }
    }

    /** Interrupteur général changé : même suite, pour toutes les entreprises concernées */
    public function afterSwitch(PlatformFeature $feature): void
    {
        if ($feature === PlatformFeature::WhatsAppQr) {
            $ids = WhatsAppAccount::query()->withoutGlobalScopes()->where('owner_type', 'company')->where('status', '!=', 'disconnected')->whereNotNull('company_id')->pluck('company_id')->unique();
            Company::query()->whereIn('id', $ids)->get()->each(fn (Company $company) => $this->afterChange($company, $feature));
        }
        if ($feature === PlatformFeature::Directory) {
            Directory::forget();
        }
    }

    private function disconnectQr(Company $company): void
    {
        $account = WhatsAppAccount::forCompanyId($company->id);
        if (! $account?->isQr() || $account->status === 'disconnected') {
            return;
        }
        try {
            app(WhatsAppBridge::class)->logout($account->bridgeSession());
        } catch (MessagingException) {
            // Service injoignable : le compte est tout de même marqué déconnecté
        }
        $account->forceFill(['status' => 'disconnected', 'last_error' => null])->save();
    }
}
