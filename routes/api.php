<?php

use App\Enums\ApiScope;
use App\Http\Controllers\Api\BrandedAppBuildController;
use App\Http\Controllers\Api\Connect\ConnectController;
use App\Http\Controllers\Api\Connect\DirectConnectController;
use App\Http\Controllers\Api\Connect\DirectoryAvailabilityController;
use App\Http\Controllers\Api\Connect\DirectoryQuoteController;
use App\Http\Controllers\Api\Connect\DirectoryTariffController;
use App\Http\Controllers\Api\Connect\PublicConnectController;
use App\Http\Controllers\Api\CspReportController;
use App\Http\Controllers\Api\NativeAppController;
use App\Http\Controllers\Api\PublicV1\PublicAccountController;
use App\Http\Controllers\Api\PublicV1\PublicApiController;
use App\Http\Controllers\Api\PublicV1\PublicMoneyController;
use App\Http\Controllers\Api\PublicV1\PublicReturnHandoverController;
use App\Http\Controllers\Api\PublicV1\PublicSettingsController;
use App\Http\Controllers\Api\PublicV1\PublicStockArrivalController;
use App\Http\Controllers\Api\PublicV1\PublicStockController;
use App\Http\Controllers\Api\PublicV1\SharedLabelController;
use App\Http\Controllers\Api\V1\AccountDeletionController;
use App\Http\Controllers\Api\V1\ApiKeyController;
use App\Http\Controllers\Api\V1\AppearanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AutomaticMessageController;
use App\Http\Controllers\Api\V1\CancellationController;
use App\Http\Controllers\Api\V1\CashClosingController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\CompanySignupController;
use App\Http\Controllers\Api\V1\CompanySupportController;
use App\Http\Controllers\Api\V1\ConsoleAccountController;
use App\Http\Controllers\Api\V1\ConsoleAppOptionController;
use App\Http\Controllers\Api\V1\ConsoleAuditController;
use App\Http\Controllers\Api\V1\ConsoleBillingController;
use App\Http\Controllers\Api\V1\ConsoleBrandedAppController;
use App\Http\Controllers\Api\V1\ConsoleController;
use App\Http\Controllers\Api\V1\ConsoleDashboardController;
use App\Http\Controllers\Api\V1\ConsoleFeatureController;
use App\Http\Controllers\Api\V1\ConsoleGmailController;
use App\Http\Controllers\Api\V1\ConsoleHealthController;
use App\Http\Controllers\Api\V1\ConsoleJibiatAiController;
use App\Http\Controllers\Api\V1\ConsoleLiveController;
use App\Http\Controllers\Api\V1\ConsoleMarchandLinkController;
use App\Http\Controllers\Api\V1\ConsolePlanController;
use App\Http\Controllers\Api\V1\ConsolePremiumController;
use App\Http\Controllers\Api\V1\ConsoleSearchController;
use App\Http\Controllers\Api\V1\ConsoleTeamController;
use App\Http\Controllers\Api\V1\ConsoleTodoController;
use App\Http\Controllers\Api\V1\ConsoleWaveController;
use App\Http\Controllers\Api\V1\ConsoleWhatsAppController;
use App\Http\Controllers\Api\V1\CourierActivityController;
use App\Http\Controllers\Api\V1\CourierAvailabilityController;
use App\Http\Controllers\Api\V1\CourierController;
use App\Http\Controllers\Api\V1\CourierDirectoryController;
use App\Http\Controllers\Api\V1\CourierMessageController;
use App\Http\Controllers\Api\V1\CourierRatingController;
use App\Http\Controllers\Api\V1\CourierRingController;
use App\Http\Controllers\Api\V1\CourierSpaceController;
use App\Http\Controllers\Api\V1\CustomDomainController;
use App\Http\Controllers\Api\V1\DeliveryDayController;
use App\Http\Controllers\Api\V1\DemoAccountController;
use App\Http\Controllers\Api\V1\DoorPaymentController;
use App\Http\Controllers\Api\V1\FieldReportController;
use App\Http\Controllers\Api\V1\FinanceController;
use App\Http\Controllers\Api\V1\HubController;
use App\Http\Controllers\Api\V1\InboxController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\JibiatAiController;
use App\Http\Controllers\Api\V1\LegacyCashBaselineController;
use App\Http\Controllers\Api\V1\LegacyImportController;
use App\Http\Controllers\Api\V1\LegacyOrdersController;
use App\Http\Controllers\Api\V1\LegacyOverviewController;
use App\Http\Controllers\Api\V1\LegacyPurgeController;
use App\Http\Controllers\Api\V1\LegacyRecheckController;
use App\Http\Controllers\Api\V1\LegacySettlementController;
use App\Http\Controllers\Api\V1\LegacySwitchController;
use App\Http\Controllers\Api\V1\LiveController;
use App\Http\Controllers\Api\V1\MerchantAppReferralController;
use App\Http\Controllers\Api\V1\MerchantController;
use App\Http\Controllers\Api\V1\MerchantLocationController;
use App\Http\Controllers\Api\V1\MerchantMessagesController;
use App\Http\Controllers\Api\V1\MerchantNotificationController;
use App\Http\Controllers\Api\V1\MerchantPaymentMethodController;
use App\Http\Controllers\Api\V1\MerchantShopController;
use App\Http\Controllers\Api\V1\MessageController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OfflineSyncController;
use App\Http\Controllers\Api\V1\OrderActionController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\OrderDraftController;
use App\Http\Controllers\Api\V1\OrderExpenseController;
use App\Http\Controllers\Api\V1\OrderImportController;
use App\Http\Controllers\Api\V1\OrderReassignmentController;
use App\Http\Controllers\Api\V1\ParcelController;
use App\Http\Controllers\Api\V1\ParcelDropController;
use App\Http\Controllers\Api\V1\ParcelRelayController;
use App\Http\Controllers\Api\V1\PasswordController;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\PayPlanController;
use App\Http\Controllers\Api\V1\PickedLateController;
use App\Http\Controllers\Api\V1\PlaceReportController;
use App\Http\Controllers\Api\V1\PlanningController;
use App\Http\Controllers\Api\V1\PremiumProgramController;
use App\Http\Controllers\Api\V1\PricingGridController;
use App\Http\Controllers\Api\V1\PricingGroupController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\ProductPhotoController;
use App\Http\Controllers\Api\V1\PublicLiveController;
use App\Http\Controllers\Api\V1\PublicRatingController;
use App\Http\Controllers\Api\V1\PublicRescheduleController;
use App\Http\Controllers\Api\V1\PushSubscriptionController;
use App\Http\Controllers\Api\V1\QuoteController;
use App\Http\Controllers\Api\V1\ReferenceController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\RescheduleController;
use App\Http\Controllers\Api\V1\ReturnHandoverController;
use App\Http\Controllers\Api\V1\ReturnSlipController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SetupGuideController;
use App\Http\Controllers\Api\V1\ShopController;
use App\Http\Controllers\Api\V1\SignupController;
use App\Http\Controllers\Api\V1\StatisticsController;
use App\Http\Controllers\Api\V1\StockArrivalController;
use App\Http\Controllers\Api\V1\StockMovementController;
use App\Http\Controllers\Api\V1\StorageContractController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use App\Http\Controllers\Api\V1\TrackingController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\VehicleController;
use App\Http\Controllers\Api\V1\VerificationController;
use App\Http\Controllers\Api\V1\WebhookController;
use App\Http\Controllers\Api\V1\WhatsAppLoginController;
use App\Http\Controllers\Api\V1\WhatsAppQrController;
use App\Http\Controllers\Api\V1\WhatsAppSettingsController;
use App\Http\Controllers\Api\V1\WhatsAppSignupController;
use App\Http\Controllers\Api\V1\ZoneController;
use App\Http\Controllers\Api\V1\ZoneLinkController;
use App\Http\Controllers\Api\V1\ZonePriceController;
use App\Http\Controllers\BrandingController;
use App\Http\Controllers\CourierAppController;
use App\Http\Controllers\Webhooks\PayDunyaWebhookController;
use App\Http\Controllers\Webhooks\WaveNotificationController;
use App\Http\Controllers\Webhooks\WhatsAppBridgeWebhookController;
use App\Http\Controllers\Webhooks\WhatsAppWebhookController;
use App\Http\Middleware\VerifyPartnerSignature;
use App\Services\Platform\MarchandLink;
use Illuminate\Support\Facades\Route;

// Webhooks des fournisseurs (authentifiés par signature)
Route::prefix('webhooks')->name('webhooks.')->group(function () {
    Route::get('whatsapp', [WhatsAppWebhookController::class, 'verify'])->name('whatsapp.verify');
    Route::post('whatsapp', [WhatsAppWebhookController::class, 'handle'])->name('whatsapp.handle');
    // Service whatsapp-bridge (connexion par QR code), signé avec WHATSAPP_BRIDGE_TOKEN
    Route::post('whatsapp-bridge', WhatsAppBridgeWebhookController::class)->name('whatsapp-bridge');
    // PayDunya : paiements des e-commerçants (outil live)
    Route::post('paydunya', PayDunyaWebhookController::class)->middleware('throttle:120,1')->name('paydunya');
    // Téléphone du compte marchand Wave (application Passerelle Wave) : notifications « Paiement réussi », avec son jeton
    Route::post('wave-notifications', WaveNotificationController::class)->middleware('throttle:60,1')->name('wave-notifications');
});

// Reprise depuis l'ancienne application (Laravel 5.8) : paquets envoyés par son bouton, avec la clé de reprise
Route::post('legacy-import', [LegacyImportController::class, 'receive'])->middleware('throttle:120,1')->name('legacy-import.receive');
// Bascule : l'ancienne application demande le lien de connexion du compte ouvert
Route::post('legacy-switch', [LegacySwitchController::class, 'ticket'])->middleware('throttle:120,1')->name('legacy-switch.ticket');

// API publique des marchands (clé API, quota par clé) : contrat documenté dans public/docs/openapi.yaml
Route::prefix('public/v1')->name('public.')->middleware(['api.key', 'throttle:public-api'])->controller(PublicApiController::class)->group(function () {
    $read = 'api.scope:'.ApiScope::OrdersRead->value;
    $write = 'api.scope:'.ApiScope::OrdersWrite->value;

    Route::get('zones', 'zones')->name('zones');
    Route::get('hubs', 'hubs')->name('hubs');
    Route::get('delivery-day', 'deliveryDay')->name('delivery-day');
    // Disponibilité en direct des livreurs (contrat 1.26)
    Route::get('availability', 'availability')->middleware($read)->name('availability');
    Route::post('quotes', 'quote')->name('quotes');
    // Contrat 1.24 : prix du marchand depuis un point de départ
    Route::get('tariffs', 'tariffs')->name('tariffs');
    Route::get('orders', 'orders')->middleware($read)->name('orders.index');
    Route::post('orders', 'store')->middleware([$write, 'idempotent'])->name('orders.store');
    Route::get('orders/{trackingCode}', 'show')->middleware($read)->name('orders.show');
    Route::post('orders/{trackingCode}/cancel', 'cancel')->middleware($write)->name('orders.cancel');
    // Contrat 1.10 : nouvelle date d'un colis pas ramassé à sa date
    Route::post('orders/{trackingCode}/reschedule', 'reschedule')->middleware($write)->name('orders.reschedule');
    // Actions du marchand : modifier, décider après un échec, demander le retour, laisser une note
    Route::patch('orders/{trackingCode}', 'update')->middleware($write)->name('orders.update');
    // Contrat 1.18 : aperçu d'une modification (prix, montant à encaisser, validation nécessaire), sans rien enregistrer
    Route::post('orders/{trackingCode}/edit-preview', 'editPreview')->middleware($write)->name('orders.edit-preview');
    // Contrat 1.19 : colis en retour réutilisables pour une autre commande du même article
    Route::get('returning-parcels', 'returningParcels')->middleware($read)->name('returning-parcels');
    Route::post('orders/{trackingCode}/decision', 'decision')->middleware($write)->name('orders.decision');
    Route::post('orders/{trackingCode}/return-request', 'returnRequest')->middleware($write)->name('orders.return-request');
    Route::post('orders/{trackingCode}/notes', 'note')->middleware($write)->name('orders.notes');
    Route::post('orders/{trackingCode}/rating', 'rate')->middleware($write)->name('orders.rating');
    Route::get('reports/summary', 'summary')->middleware($read)->name('reports.summary');
    // Contrat 1.21 : qualité des livraisons (premier passage, délais, motifs d'échec, communes)
    Route::get('reports/deliveries', 'reportDeliveries')->middleware($read)->name('reports.deliveries');
    Route::get('products', 'products')->middleware('api.scope:'.ApiScope::StockRead->value)->name('products');
    // Contrat 1.22 : réglages du marchand chez l'entreprise (lieu de ramassage, étiquettes groupées, rythme du point)
    Route::controller(PublicSettingsController::class)->group(function () use ($read, $write) {
        Route::get('pickup-location', 'pickupLocation')->middleware($read)->name('pickup-location');
        Route::put('pickup-location', 'updatePickupLocation')->middleware($write)->name('pickup-location.update');
        Route::post('labels', 'labels')->middleware($read)->name('labels');
        Route::get('report-schedule', 'reportSchedule')->middleware($read)->name('report-schedule');
        Route::put('report-schedule', 'updateReportSchedule')->middleware($write)->name('report-schedule.update');
    });
    // Contrat 1.20 : produits déclarés par le marchand (à déposer à l'entrepôt) et mouvements de son stock
    Route::controller(PublicStockController::class)->group(function () {
        Route::post('products', 'store')->middleware('api.scope:'.ApiScope::StockWrite->value)->name('products.store');
        Route::patch('products/{product}', 'update')->middleware('api.scope:'.ApiScope::StockWrite->value)->whereNumber('product')->name('products.update');
        Route::get('stock/movements', 'movements')->middleware('api.scope:'.ApiScope::StockRead->value)->name('stock.movements');
    });
    // Contrat 1.27 : arrivages annoncés par le marchand, comptés par l'entreprise à la réception
    Route::controller(PublicStockArrivalController::class)->group(function () {
        Route::get('stock/arrivals', 'index')->middleware('api.scope:'.ApiScope::StockRead->value)->name('stock.arrivals.index');
        Route::post('stock/arrivals', 'store')->middleware('api.scope:'.ApiScope::StockWrite->value)->name('stock.arrivals.store');
        Route::patch('stock/arrivals/{arrival}', 'update')->middleware('api.scope:'.ApiScope::StockWrite->value)->whereNumber('arrival')->name('stock.arrivals.update');
        Route::post('stock/arrivals/{arrival}/cancel', 'cancel')->middleware('api.scope:'.ApiScope::StockWrite->value)->whereNumber('arrival')->name('stock.arrivals.cancel');
    });
    // Contrat 1.14 : remise des retours confirmée par le marchand (tout reçu, il en manque)
    Route::controller(PublicReturnHandoverController::class)->group(function () use ($read, $write) {
        Route::get('return-handovers', 'index')->middleware($read)->name('return-handovers.index');
        Route::post('return-handovers/{reference}/confirm', 'confirm')->middleware($write)->name('return-handovers.confirm');
        Route::post('return-handovers/{reference}/dispute', 'dispute')->middleware($write)->name('return-handovers.dispute');
    });

    // Compte du marchand : identité, adresses webhook, reversements
    Route::controller(PublicAccountController::class)->group(function () {
        $webhooks = 'api.scope:'.ApiScope::WebhooksWrite->value;
        $payouts = 'api.scope:'.ApiScope::PayoutsRead->value;
        Route::get('me', 'me')->name('me');
        Route::put('merchant-app', 'merchantApp')->name('merchant-app');
        Route::get('webhooks', 'webhooks')->middleware($webhooks)->name('webhooks.index');
        Route::post('webhooks', 'storeWebhook')->middleware($webhooks)->name('webhooks.store');
        Route::delete('webhooks/{webhook}', 'destroyWebhook')->middleware($webhooks)->whereNumber('webhook')->name('webhooks.destroy');
        Route::get('payouts', 'payouts')->middleware($payouts)->name('payouts.index');
        Route::get('payouts/{reference}', 'payout')->middleware($payouts)->name('payouts.show');
    });

    // Contrat 1.16 : argent du marchand (comment il veut être payé, ce que l'entreprise lui doit)
    Route::controller(PublicMoneyController::class)->group(function () {
        $read = 'api.scope:'.ApiScope::PayoutsRead->value;
        $write = 'api.scope:'.ApiScope::PayoutsWrite->value;
        Route::get('payment-methods', 'paymentMethods')->middleware($read)->name('payment-methods.index');
        Route::post('payment-methods', 'storePaymentMethod')->middleware($write)->name('payment-methods.store');
        Route::patch('payment-methods/{method}', 'updatePaymentMethod')->middleware($write)->whereNumber('method')->name('payment-methods.update');
        Route::delete('payment-methods/{method}', 'destroyPaymentMethod')->middleware($write)->whereNumber('method')->name('payment-methods.destroy');
        Route::post('payment-methods/{method}/preferred', 'preferPaymentMethod')->middleware($write)->whereNumber('method')->name('payment-methods.prefer');
        Route::get('balance', 'balance')->middleware($read)->name('balance');
        Route::get('balance/entries', 'balanceEntries')->middleware($read)->name('balance.entries');
    });
});

// Annuaire des entreprises de livraison (adresse de la plateforme) et connexion en un clic d'une application
// au compte d'un e-commerçant (adresse de l'entreprise) ; contrat : directory et connect-token (habibou84/socle)
Route::get('public/directory', [PublicConnectController::class, 'directory'])->middleware('throttle:60,1')->name('public.directory');
Route::prefix('public/connect')->name('public.connect.')->controller(PublicConnectController::class)->group(function () {
    Route::get('client', 'client')->middleware('throttle:60,1')->name('client');
    Route::post('requests', 'requestAccount')->middleware('throttle:verification-start')->name('requests');
    Route::post('token', 'token')->middleware('throttle:30,1')->name('token');
});
// Devis des entreprises de l'annuaire pour un lieu, et connexion directe de Jibiat Marchand (serveur à serveur,
// requêtes signées) ; contrat : directory-quotes, connect-direct, connect-decision (habibou84/socle 1.12)
Route::post('public/directory/quotes', [DirectoryQuoteController::class, '__invoke'])->middleware('throttle:120,1')->name('public.directory.quotes');
Route::get('public/directory/availability', DirectoryAvailabilityController::class)->middleware('throttle:120,1')->name('public.directory.availability');
// Contrat 1.24 : tarifs d'une entreprise de l'annuaire depuis un point de départ, lisibles avant la connexion
Route::get('public/directory/{slug}/tariffs', DirectoryTariffController::class)->middleware('throttle:120,1')
    ->where('slug', '[A-Za-z0-9-]{1,100}')->name('public.directory.tariffs');
// Contrat 1.25 : fiche courte d'une entreprise active, même hors annuaire (lien d'invitation)
Route::get('public/directory/{slug}', [PublicConnectController::class, 'company'])->middleware('throttle:120,1')
    ->where('slug', '[A-Za-z0-9-]{1,100}')->name('public.directory.company');
Route::prefix('public/connect/direct')->name('public.connect.direct.')->controller(DirectConnectController::class)
    ->middleware([VerifyPartnerSignature::class, 'throttle:120,1'])->group(function () {
        Route::post('/', 'store')->name('store');
        // Contrat 1.24 : la boutique demande les tarifs de l'entreprise
        Route::post('tariff-requests', 'tariffRequest')->name('tariff-requests');
        Route::get('{requestId}', 'show')->where('requestId', '[A-Za-z0-9-]{8,64}')->name('show');
        Route::delete('{requestId}', 'destroy')->where('requestId', '[A-Za-z0-9-]{8,64}')->name('destroy');
    });

// Rapports des navigateurs sur la politique de contenu (CSP, mode « signalement seul ») : sans compte, limités
Route::post('csp-report', CspReportController::class)->middleware('throttle:30,1');

// Applications Android et iOS : entreprise désignée par son code (depuis l'adresse de la plateforme)
Route::get('public/apps/companies/{code}', [NativeAppController::class, 'company'])
    ->middleware('throttle:30,1')->where('code', '[A-Za-z0-9-]{1,60}')->name('public.apps.company');

// Fabrication des applications au nom d'une entreprise (workflow GitHub branded-app.yml, jeton de la version)
// Application Android des livreurs : version en ligne, et dépôt d'une nouvelle version par le workflow GitHub
Route::get('public/apps/livreur', [CourierAppController::class, 'latest'])->middleware('throttle:60,1')->name('public.apps.livreur');
Route::post('public/apps/livreur', [CourierAppController::class, 'upload'])->middleware('throttle:10,1')->name('public.apps.livreur.upload');
// Application Passerelle (téléphone des paiements) : dépôt par son workflow GitHub
Route::post('public/apps/passerelle', [CourierAppController::class, 'uploadGateway'])->middleware('throttle:10,1')->name('public.apps.passerelle.upload');

Route::prefix('public/apps/builds/{build}')->name('public.apps.builds.')->whereNumber('build')->middleware('throttle:60,1')
    ->controller(BrandedAppBuildController::class)->group(function () {
        Route::get('manifest', 'manifest')->name('manifest');
        Route::post('status', 'status')->name('status');
        Route::post('files', 'upload')->name('files');
    });

// Photo de preuve d'une course (lien signé et temporaire renvoyé par l'API publique, sans clé)
Route::get('public/v1/attachments/{attachment}', [PublicApiController::class, 'attachment'])
    ->middleware('signed')->whereNumber('attachment')->name('public.attachments.show');
// Étiquette d'une course (contrat 1.5, label_url) : lien signé sur le chemin seul, lu par /etiquette-partagee/{id}
Route::get('public/v1/labels/{order}', [SharedLabelController::class, 'show'])
    ->middleware(['signed:relative', 'throttle:60,1'])->whereNumber('order')->name('public.labels.show');
// Étiquettes de plusieurs courses (contrat 1.22, POST /labels) : même lien signé, lu par /etiquettes-partagees/{ids}
Route::get('public/v1/labels-batch/{orders}', [SharedLabelController::class, 'batch'])
    ->middleware(['signed:relative', 'throttle:60,1'])->where('orders', '[0-9]+(\.[0-9]+){0,99}')->name('public.labels.batch');

Route::prefix('v1')->name('v1.')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('auth.login');
    Route::post('auth/two-factor', [AuthController::class, 'twoFactor'])->middleware('throttle:10,1')->name('auth.two-factor');

    // Inscription des e-commerçants et mot de passe oublié : numéro vérifié par WhatsApp ou SMS
    Route::get('signup', [SignupController::class, 'options'])->name('signup.options');
    Route::post('signup', [SignupController::class, 'store'])->middleware('throttle:verification-start')->name('signup.store');
    Route::post('password/forgot', [PasswordResetController::class, 'forgot'])->middleware('throttle:verification-start')->name('password.forgot');
    // Connexion par WhatsApp (sans mot de passe) : le numéro est vérifié puis la session s'ouvre
    Route::post('auth/whatsapp', [WhatsAppLoginController::class, 'start'])->middleware('throttle:verification-start')->name('auth.whatsapp');
    // Lien d'invitation (équipe, livreurs) : lecture puis ouverture de la session
    Route::get('invitations/{token}', [InvitationController::class, 'show'])->middleware('throttle:30,1')->name('invitations.show');
    Route::post('invitations/{token}/accept', [InvitationController::class, 'accept'])->middleware('throttle:10,1')->name('invitations.accept');
    Route::post('password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:10,1')->name('password.reset');
    Route::get('verifications/{token}', [VerificationController::class, 'show'])->middleware('throttle:90,1')->name('verifications.show');
    Route::post('verifications/{token}/sms', [VerificationController::class, 'sms'])->middleware('throttle:verification-sms')->name('verifications.sms');
    Route::post('verifications/{token}/code', [VerificationController::class, 'code'])->middleware('throttle:20,1')->name('verifications.code');
    Route::post('verifications/{token}/email', [VerificationController::class, 'email'])->middleware('throttle:verification-sms')->name('verifications.email');

    // Inscription d'une entreprise de livraison en libre-service (adresse de la console)
    Route::get('company-signup', [CompanySignupController::class, 'options'])->middleware('throttle:60,1')->name('company-signup.options');
    Route::get('company-signup/slug', [CompanySignupController::class, 'slug'])->middleware('throttle:60,1')->name('company-signup.slug');
    Route::post('company-signup', [CompanySignupController::class, 'store'])->middleware('throttle:company-signup')->name('company-signup.store');

    // Page de commande publique d'un marchand (/b/{lien}) : catalogue, devis, commande
    Route::get('shops/{slug}', [ShopController::class, 'show'])->middleware('throttle:60,1')->name('shops.show');
    Route::post('shops/{slug}/quote', [ShopController::class, 'quote'])->middleware('throttle:60,1')->name('shops.quote');
    Route::post('shops/{slug}/orders', [ShopController::class, 'order'])->middleware('throttle:shop-order')->name('shops.order');

    // Lien du live (/l/{jeton}) : les clientes commandent sans WhatsApp
    Route::get('lives/{token}', [PublicLiveController::class, 'show'])->middleware('throttle:120,1')->name('lives.public');
    Route::post('lives/{token}/orders', [PublicLiveController::class, 'order'])->middleware('throttle:live-order')->name('lives.public.order');

    // Bouton « Connecter WhatsApp » : page de jibiat.com ouverte avec un ticket de l'espace de l'entreprise
    Route::post('whatsapp-signup/session', [WhatsAppSignupController::class, 'session'])->middleware('throttle:30,1')->name('whatsapp-signup.session');
    Route::post('whatsapp-signup/complete', [WhatsAppSignupController::class, 'complete'])->middleware('throttle:10,1')->name('whatsapp-signup.complete');

    // Nom, logo et accroche de l'entreprise de livraison (pages de connexion)
    Route::get('branding', [BrandingController::class, 'show'])->name('branding.show');
    // Préproduction seulement : comptes de démonstration de l'entreprise affichés sur les pages de connexion
    Route::get('demo-accounts', DemoAccountController::class)->middleware('throttle:20,1')->name('demo-accounts');

    // Suivi public d'un colis (destinataire)
    Route::get('tracking/{code}', TrackingController::class)
        ->middleware('throttle:30,1')
        ->name('tracking.show');
    // Le destinataire envoie sa position GPS depuis le lien de suivi
    Route::post('tracking/{code}/location', [TrackingController::class, 'location'])
        ->middleware('throttle:10,1')
        ->name('tracking.location');
    // Avis du destinataire sur sa livraison (lien reçu après la livraison)
    Route::get('ratings/{token}', [PublicRatingController::class, 'show'])->middleware('throttle:30,1')->name('ratings.show');
    Route::post('ratings/{token}', [PublicRatingController::class, 'store'])->middleware('throttle:10,1')->name('ratings.store');
    // Nouvelle date des colis pas ramassés (lien du message WhatsApp envoyé à l'e-commerçant)
    Route::get('reschedule/{token}', [PublicRescheduleController::class, 'show'])->middleware('throttle:30,1')->name('reschedule.show');
    Route::post('reschedule/{token}', [PublicRescheduleController::class, 'store'])->middleware('throttle:10,1')->name('reschedule.store');

    Route::middleware(['auth:sanctum', 'active', 'throttle:tenant'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::put('auth/password', [PasswordController::class, 'update'])->middleware('throttle:10,1')->name('auth.password');
        // Suppression du compte (e-commerçant, livreur) et demandes en cours vues par l'entreprise
        Route::post('account/deletion', [AccountDeletionController::class, 'store'])->middleware('throttle:5,1')->name('account.deletion');
        Route::get('account-deletions', [AccountDeletionController::class, 'index'])->middleware('can:users.view')->name('account-deletions.index');
        Route::post('account-deletions/{deletion}/cancel', [AccountDeletionController::class, 'cancel'])->middleware('can:users.manage')->name('account-deletions.cancel');
        Route::post('company/logo', [BrandingController::class, 'upload'])->name('company.logo.store');
        Route::delete('company/logo', [BrandingController::class, 'destroy'])->name('company.logo.destroy');
        // Apparence des espaces : couleurs, noms et icônes des applications
        Route::get('company/appearance', [AppearanceController::class, 'show'])->name('company.appearance.show');
        Route::put('company/appearance', [AppearanceController::class, 'update'])->name('company.appearance.update');
        Route::get('company/appearance/logo-colors', [AppearanceController::class, 'logoColors'])->name('company.appearance.logo-colors');
        Route::post('company/appearance/icons/{space}', [AppearanceController::class, 'uploadIcon'])->name('company.appearance.icon.store');
        Route::delete('company/appearance/icons/{space}', [AppearanceController::class, 'destroyIcon'])->name('company.appearance.icon.destroy');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read', [NotificationController::class, 'markRead'])->name('notifications.read');

        // Notifications push de l'appareil (Web Push)
        Route::get('push', [PushSubscriptionController::class, 'show'])->name('push.show');
        Route::post('push/subscriptions', [PushSubscriptionController::class, 'store'])->middleware('throttle:20,1')->name('push.subscribe');
        Route::delete('push/subscriptions', [PushSubscriptionController::class, 'destroy'])->name('push.unsubscribe');
        Route::post('push/test', [PushSubscriptionController::class, 'test'])->middleware('throttle:5,1')->name('push.test');

        // Console de la plateforme. Rôles : Propriétaire (super_admin) partout ; Support : entreprises, assistance,
        // santé, conversations WhatsApp ; Comptable : factures et paiements Wave. Les autres lisent seulement.
        $owner = 'role:super_admin';
        $support = 'role:super_admin|platform_support';
        $accounting = 'role:super_admin|platform_accountant';
        $team = 'role:super_admin|platform_support|platform_accountant';

        Route::prefix('console')->name('console.')->middleware($team)->controller(ConsoleController::class)->group(function () use ($support, $accounting) {
            Route::get('companies', 'companies')->name('companies');
            Route::get('companies/{company}', 'show')->name('companies.show');
            Route::get('support-sessions', 'supportSessions')->middleware($support)->name('support-sessions');
            Route::post('companies/{company}/support-session', 'supportSession')->middleware([$support, 'throttle:10,1'])->name('companies.support');
            Route::delete('companies/{company}/support-sessions/{session}', 'closeSupportSession')->middleware($support)->name('companies.support.close');
            Route::put('companies/{company}/billing-cycle', 'billingCycle')->middleware($accounting)->name('companies.billing-cycle');
            Route::put('companies/{company}/billing-mode', 'billingMode')->middleware($accounting)->name('companies.billing-mode');
            Route::post('companies/{company}/pro-credits', 'grantPro')->middleware($accounting)->name('companies.pro-credits');
            Route::put('companies/{company}/whatsapp-qr', 'whatsappQr')->middleware($support)->name('companies.whatsapp-qr');
        });
        Route::get('console/dashboard', [ConsoleDashboardController::class, 'show'])->middleware($team)->name('console.dashboard');
        Route::get('console/todo', [ConsoleTodoController::class, 'index'])->middleware($team)->name('console.todo');
        Route::get('console/place-reports', [PlaceReportController::class, 'index'])->middleware($team)->name('console.place-reports');
        Route::put('console/place-reports/{placeReport}', [PlaceReportController::class, 'update'])->middleware($support)->name('console.place-reports.update');
        Route::get('console/search', [ConsoleSearchController::class, 'search'])->middleware([$team, 'throttle:60,1'])->name('console.search');
        Route::get('console/audit', [ConsoleAuditController::class, 'index'])->middleware($owner)->name('console.audit');
        Route::get('console/health', [ConsoleHealthController::class, 'show'])->middleware($support)->name('console.health');
        Route::prefix('console/account')->name('console.account.')->middleware($team)->controller(ConsoleAccountController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('throttle:10,1')->name('update');
            Route::post('two-factor/setup', 'twoFactorSetup')->middleware('throttle:10,1')->name('two-factor.setup');
            Route::post('two-factor/confirm', 'twoFactorConfirm')->middleware('throttle:10,1')->name('two-factor.confirm');
            Route::post('two-factor/recovery-codes', 'recoveryCodes')->middleware('throttle:10,1')->name('two-factor.recovery-codes');
            Route::delete('devices/{device?}', 'forgetDevices')->whereNumber('device')->name('devices.forget');
        });
        // Équipe de la console : invitations, rôles, suspension (Propriétaire)
        Route::prefix('console/team')->name('console.team.')->middleware($owner)->controller(ConsoleTeamController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'invite')->middleware('throttle:20,1')->name('invite');
            Route::patch('{member}', 'update')->name('update');
            Route::post('{member}/invitation', 'reinvite')->middleware('throttle:20,1')->name('reinvite');
        });
        Route::put('console/gmail/client', [ConsoleGmailController::class, 'client'])->middleware([$owner, 'throttle:10,1'])->name('console.gmail.client');
        Route::post('console/gmail/connect', [ConsoleGmailController::class, 'connect'])->middleware([$owner, 'throttle:10,1'])->name('console.gmail.connect');
        Route::delete('console/gmail', [ConsoleGmailController::class, 'disconnect'])->middleware($owner)->name('console.gmail.disconnect');
        // Messagerie WhatsApp du numéro de Jibiat (connexion officielle ou QR code) : réglages au Propriétaire,
        // conversations aussi au Support
        Route::prefix('console/whatsapp')->name('console.whatsapp.')->middleware($support)->controller(ConsoleWhatsAppController::class)->group(function () use ($owner) {
            Route::get('/', 'show')->name('show');
            Route::post('connect', 'connect')->middleware([$owner, 'throttle:20,1'])->name('connect');
            Route::delete('connect', 'disconnect')->middleware($owner)->name('disconnect');
            // Bouton « Connecter WhatsApp » : inscription intégrée de Meta, en un clic
            Route::post('signup-ticket', [WhatsAppSignupController::class, 'platformTicket'])->middleware([$owner, 'throttle:10,1'])->name('signup-ticket');
            Route::put('official', 'official')->middleware([$owner, 'throttle:20,1'])->name('official');
            Route::post('official/verify', 'verifyOfficial')->middleware([$owner, 'throttle:20,1'])->name('official.verify');
            Route::delete('official', 'removeOfficial')->middleware($owner)->name('official.remove');
            Route::post('templates/submit', 'submitTemplates')->middleware([$owner, 'throttle:5,1'])->name('templates.submit');
            Route::post('templates/sync', 'syncTemplates')->middleware([$owner, 'throttle:20,1'])->name('templates.sync');
            Route::put('sms', 'sms')->middleware($owner)->name('sms');
            Route::get('conversations', 'conversations')->name('conversations');
            Route::post('conversations', 'open')->name('open');
            Route::get('conversations/{conversation}', 'messages')->name('messages');
            Route::post('conversations/{conversation}/messages', 'reply')->middleware('throttle:60,1')->name('reply');
        });
        // Programme Premium Jibiat Marchand : réglages au Propriétaire
        Route::prefix('console/premium')->name('console.premium.')->middleware($team)->controller(ConsolePremiumController::class)->group(function () use ($owner) {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware($owner)->name('update');
            Route::put('companies/{company}', 'company')->middleware($owner)->name('company');
        });
        // Liaison avec Jibiat Marchand : secrets partagés et adresses, au Propriétaire seulement
        Route::prefix('console/marchand-link')->name('console.marchand-link.')->middleware($owner)->controller(ConsoleMarchandLinkController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware('throttle:20,1')->name('update');
            Route::delete('{field}', 'reset')->whereIn('field', [...MarchandLink::SECRETS, ...MarchandLink::ADDRESSES])->name('reset');
        });
        // Outil live des e-commerçants : prix, fiches IA, règles, suivi
        Route::prefix('console/live')->name('console.live.')->middleware($team)->controller(ConsoleLiveController::class)->group(function () use ($owner) {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware($owner)->name('update');
            // Paiements en ligne (PayDunya) et crédit des agences
            Route::get('payments', 'payments')->name('payments');
            Route::post('credits/{company}/payout', 'payout')->middleware($owner)->name('payout');
            // Offrir à un e-commerçant : commandes en live, crédit live, 30 jours
            Route::get('merchants', 'merchants')->name('merchants');
            Route::post('merchants/{merchant}/gift', 'gift')->middleware($owner)->whereNumber('merchant')->name('gift');
        });
        // Jibiat IA : interrupteur, prix des actions en points, coupure par entreprise au Propriétaire ; suivi
        Route::prefix('console/ai')->name('console.ai.')->middleware($team)->controller(ConsoleJibiatAiController::class)->group(function () use ($owner) {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware($owner)->name('update');
            Route::put('companies/{company}', 'company')->middleware($owner)->name('company');
        });
        // Applications Android au nom des entreprises : réglages et fabrication au Propriétaire
        Route::prefix('console/branded-apps')->name('console.branded-apps.')->middleware($team)->controller(ConsoleBrandedAppController::class)->group(function () use ($owner) {
            Route::get('/', 'index')->name('index');
            // Jeton GitHub (avant les routes {company})
            Route::put('github-token', 'saveToken')->middleware([$owner, 'throttle:10,1'])->name('github-token.save');
            Route::post('github-token/check', 'checkToken')->middleware([$owner, 'throttle:20,1'])->name('github-token.check');
            Route::delete('github-token', 'removeToken')->middleware($owner)->name('github-token.remove');
            Route::get('{company}', 'show')->name('show');
            Route::post('{company}', 'store')->middleware($owner)->name('store');
            Route::put('{company}', 'update')->middleware($owner)->name('update');
            Route::post('{company}/builds', 'build')->middleware([$owner, 'throttle:10,1'])->name('build');
            Route::post('{company}/builds/{build}/published', 'published')->middleware($owner)->name('published');
            Route::get('{company}/builds/{build}/{app}.{kind}', 'download')->where(['app' => 'ecommercant|livreur', 'kind' => 'aab|apk'])->name('download');
        });
        // Options « Applications à leur nom » demandées par les entreprises : décisions au Propriétaire
        Route::prefix('console/app-options')->name('console.app-options.')->middleware($team)->controller(ConsoleAppOptionController::class)->group(function () use ($owner) {
            Route::get('/', 'index')->name('index');
            Route::post('{option}/accept', 'accept')->middleware($owner)->name('accept');
            Route::post('{option}/refuse', 'refuse')->middleware($owner)->name('refuse');
            Route::post('{option}/stop', 'stop')->middleware($owner)->name('stop');
        });
        // Catalogue des fonctionnalités : interrupteur général (Propriétaire), exceptions par entreprise (le Support
        // offre pour une durée courte, le reste au Propriétaire : vérifié dans le contrôleur)
        Route::prefix('console')->name('console.')->middleware($team)->controller(ConsoleFeatureController::class)->group(function () use ($owner, $support) {
            Route::get('features', 'index')->name('features.index');
            Route::put('features/{feature}', 'switch')->middleware($owner)->name('features.switch');
            Route::post('features/{feature}/companies', 'bulk')->middleware($owner)->name('features.bulk');
            Route::get('companies/{company}/features', 'company')->name('companies.features');
            Route::put('companies/{company}/features/{feature}', 'decide')->middleware($support)->name('companies.features.decide');
        });
        Route::prefix('console')->name('console.')->middleware($team)->controller(ConsolePlanController::class)->group(function () use ($owner) {
            Route::get('plans', 'index')->name('plans.index');
            Route::post('plans', 'store')->middleware($owner)->name('plans.store');
            Route::post('plans/suggested', 'suggested')->middleware($owner)->name('plans.suggested');
            Route::patch('plans/{plan}', 'update')->middleware($owner)->name('plans.update');
        });
        Route::prefix('console')->name('console.')->middleware($team)->controller(ConsoleBillingController::class)->group(function () use ($owner, $accounting) {
            Route::get('invoices', 'index')->middleware($accounting)->name('invoices.index');
            Route::post('invoices/generate', 'generate')->middleware($accounting)->name('invoices.generate');
            Route::get('invoices/{invoice}', 'show')->middleware($accounting)->name('invoices.show');
            Route::post('invoices/{invoice}/payments', 'pay')->middleware($accounting)->name('invoices.pay');
            Route::post('invoices/{invoice}/void', 'void')->middleware($accounting)->name('invoices.void');
            Route::get('settings', 'settings')->name('settings.show');
            Route::put('settings', 'updateSettings')->middleware($owner)->name('settings.update');
        });
        Route::prefix('console')->name('console.')->middleware($team)->controller(ConsoleWaveController::class)->group(function () use ($owner, $accounting) {
            Route::get('wave', 'show')->middleware($owner)->name('wave.show');
            Route::put('wave', 'update')->middleware($owner)->name('wave.update');
            Route::post('wave/qr', 'uploadQr')->middleware($owner)->name('wave.qr');
            Route::delete('wave/qr', 'removeQr')->middleware($owner)->name('wave.qr.remove');
            Route::put('wave/mail', 'updateMail')->middleware($owner)->name('wave.mail');
            Route::post('wave/test-alert', 'testAlert')->middleware([$owner, 'throttle:5,1'])->name('wave.test-alert');
            Route::post('wave/gateway', 'linkGateway')->middleware([$owner, 'throttle:10,1'])->name('wave.gateway.link');
            Route::delete('wave/gateway', 'unlinkGateway')->middleware($owner)->name('wave.gateway.unlink');
            Route::get('wave/notifications', 'notifications')->middleware($accounting)->name('wave.notifications');
            Route::get('wave/payments', 'pending')->middleware($accounting)->name('wave.pending');
            Route::post('wave/payments/{payment}/decide', 'decide')->middleware($accounting)->name('wave.decide');
        });

        // Domaine personnalisé de l'entreprise (module de la formule pour le choisir)
        // Ouvertures de l'espace par l'assistance Jibiat
        // Messages aux e-commerçants : WhatsApp ou non par étape, choix verrouillés ou non
        Route::get('company/merchant-messages', [MerchantMessagesController::class, 'show'])->middleware('can:settings.manage')->name('company.merchant-messages');
        Route::put('company/merchant-messages', [MerchantMessagesController::class, 'update'])->middleware('can:settings.manage')->name('company.merchant-messages.update');
        Route::post('company/merchant-messages/apply-all', [MerchantMessagesController::class, 'applyToAll'])->middleware(['can:settings.manage', 'throttle:10,1'])->name('company.merchant-messages.apply-all');
        Route::get('company/support-sessions', [CompanySupportController::class, 'index'])->middleware('can:settings.manage')->name('company.support-sessions');
        // Reprise de l'ancienne application : accueil (où en est chaque étape, ce qui reste à faire)
        Route::get('company/legacy-overview', [LegacyOverviewController::class, 'show'])->middleware('can:settings.manage')->name('company.legacy-overview');
        // Reprise de l'ancienne application : clé à coller dans son bouton, module à y copier
        Route::prefix('company/legacy-import')->name('company.legacy-import.')->middleware('can:settings.manage')->controller(LegacyImportController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('key', 'createKey')->middleware('throttle:10,1')->name('key.store');
            Route::delete('key', 'destroyKey')->name('key.destroy');
            Route::get('module', 'module')->name('module');
        });
        // Reprise des commandes de l'ancienne application : lecture par Jibiat, copie en continu, soldes
        Route::prefix('company/legacy-orders')->name('company.legacy-orders.')->middleware('can:settings.manage')->controller(LegacyOrdersController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->name('update');
            Route::post('key', 'createKey')->middleware('throttle:10,1')->name('key.store');
            Route::post('test', 'test')->middleware('throttle:20,1')->name('test');
            Route::post('run/{mode}', 'run')->whereIn('mode', ['simulate', 'import'])->middleware('throttle:10,1')->name('run');
            Route::put('enabled', 'toggle')->name('toggle');
            Route::post('sync', 'syncNow')->middleware('throttle:10,1')->name('sync');
            Route::get('balances', 'balances')->name('balances');
            Route::post('balances/validate', 'validateBalances')->name('balances.validate');
            Route::put('payment-rule', 'paymentRule')->name('payment-rule');
            Route::get('module', 'module')->name('module');
            Route::get('accounts', 'accounts')->name('accounts');
            Route::post('accounts/sync', 'syncAccounts')->middleware('throttle:10,1')->name('accounts.sync');
        });
        // Nettoyage des anciennes courses reprises : simulation, clôture, annulation, en chemin à vérifier
        Route::prefix('company/legacy-purge')->name('company.legacy-purge.')->middleware('can:settings.manage')->controller(LegacyPurgeController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
            Route::post('{purge}/undo', 'undo')->middleware('throttle:10,1')->name('undo');
            Route::get('on-the-way', 'onTheWay')->name('on-the-way');
            Route::post('on-the-way', 'resolve')->middleware('throttle:30,1')->name('resolve');
            // Vieux colis de la reprise « à rendre » : clos comme retournés (annulable 7 jours)
            Route::get('returns', 'returns')->name('returns');
            Route::post('returns', 'closeReturns')->middleware('throttle:10,1')->name('returns.close');
        });
        // Recomparaison complète avec l'ancienne application : modifiées, supprimées (annulées ou à vérifier)
        Route::prefix('company/legacy-recheck')->name('company.legacy-recheck.')->middleware('can:settings.manage')->controller(LegacyRecheckController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
            Route::post('{recheck}/undo', 'undo')->middleware('throttle:10,1')->name('undo');
            Route::get('deleted', 'deleted')->name('deleted');
            Route::post('deleted/{order}', 'resolve')->whereNumber('order')->middleware('throttle:60,1')->name('resolve');
        });
        // Zones reprises rattachées aux lieux de la liste commune, courses « À préciser », tarifs proposés
        Route::prefix('company/zone-links')->name('company.zone-links.')->middleware('can:settings.manage')->controller(ZoneLinkController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::get('places', 'places')->name('places');
            Route::post('sure', 'linkSure')->middleware('throttle:10,1')->name('sure');
            Route::post('reclass', 'reclass')->middleware('throttle:10,1')->name('reclass');
            Route::post('zones/{zone}', 'link')->whereNumber('zone')->middleware('throttle:60,1')->name('link');
            Route::post('zones/{zone}/keep', 'keep')->whereNumber('zone')->name('keep');
            Route::post('{link}/undo', 'undo')->whereNumber('link')->middleware('throttle:30,1')->name('undo');
            Route::get('prices', 'prices')->name('prices');
            Route::post('prices', 'applyPrice')->middleware('throttle:60,1')->name('prices.apply');
            Route::post('prices/ignore', 'ignorePrice')->name('prices.ignore');
        });
        // Argent chez les livreurs venu de l'ancienne application : point de départ, annulation
        // Solder l'ancien : sommes dues aux e-commerçants pour les courses reprises, réglées hors Jibiat
        Route::prefix('company/legacy-settlement')->name('company.legacy-settlement.')->middleware('can:settings.manage')->controller(LegacySettlementController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
            Route::post('{settlement}/undo', 'undo')->name('undo');
        });
        Route::prefix('company/legacy-cash')->name('company.legacy-cash.')->middleware('can:settings.manage')->controller(LegacyCashBaselineController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
            Route::post('{baseline}/undo', 'undo')->middleware('throttle:10,1')->name('undo');
        });
        // Bascule depuis l'ancienne application : date, clé, module
        Route::prefix('company/legacy-switch')->name('company.legacy-switch.')->middleware('can:settings.manage')->controller(LegacySwitchController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'schedule')->name('schedule');
            Route::put('preview', 'preview')->name('preview');
            Route::post('key', 'createKey')->middleware('throttle:10,1')->name('key.store');
            Route::delete('key', 'destroyKey')->name('key.destroy');
            Route::get('module', 'module')->name('module');
        });
        Route::prefix('company/domain')->name('company.domain.')->middleware('can:settings.manage')->controller(CustomDomainController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::put('/', 'update')->middleware(['feature:custom_domain', 'throttle:10,1'])->name('update');
            Route::post('check', 'check')->middleware(['feature:custom_domain', 'throttle:10,1'])->name('check');
            Route::delete('/', 'destroy')->name('destroy');
        });

        // Jibiat IA : points compris dans la formule (et arrêt d'un ancien abonnement à part)
        Route::prefix('company/ai')->name('company.ai.')->middleware('can:settings.manage')->controller(JibiatAiController::class)->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('stop', 'stop')->middleware('throttle:10,1')->name('stop');
            Route::post('resume', 'resume')->middleware('throttle:10,1')->name('resume');
        });

        // Formule, essai et consommation du mois de l'entreprise
        Route::get('subscription', [SubscriptionController::class, 'show'])->middleware('can:settings.manage')->name('subscription.show');
        Route::post('subscription/apps/{platform}', [SubscriptionController::class, 'requestApps'])->middleware(['can:settings.manage', 'throttle:10,1'])->name('subscription.apps.request');
        Route::delete('subscription/apps/{platform}', [SubscriptionController::class, 'stopApps'])->middleware('can:settings.manage')->name('subscription.apps.stop');
        Route::get('subscription/invoices/{invoice}', [SubscriptionController::class, 'invoice'])->middleware('can:settings.manage')->name('subscription.invoice');
        Route::post('subscription/plan', [SubscriptionController::class, 'choosePlan'])->middleware(['can:settings.manage', 'throttle:10,1'])->name('subscription.plan');
        Route::post('subscription/upgrade', [SubscriptionController::class, 'upgrade'])->middleware(['can:settings.manage', 'throttle:10,1'])->name('subscription.upgrade');
        Route::put('subscription/kept-couriers', [SubscriptionController::class, 'keepCouriers'])->middleware(['can:settings.manage', 'throttle:20,1'])->name('subscription.kept-couriers');
        Route::post('subscription/purchases', [SubscriptionController::class, 'purchase'])->middleware(['can:settings.manage', 'throttle:10,1'])->name('subscription.purchase');
        Route::delete('subscription/purchases/{invoice}', [SubscriptionController::class, 'cancelPurchase'])->middleware(['can:settings.manage', 'throttle:10,1'])->name('subscription.purchase.cancel');
        Route::post('subscription/pro/intro-seen', [SubscriptionController::class, 'proIntroSeen'])->name('subscription.pro.intro-seen');
        Route::put('subscription/pro', [SubscriptionController::class, 'updatePro'])->middleware(['can:settings.manage', 'throttle:10,1'])->name('subscription.pro');
        Route::put('subscription/billing-cycle', [SubscriptionController::class, 'updateCycle'])->middleware(['can:settings.manage', 'throttle:10,1'])->name('subscription.cycle');
        Route::post('subscription/invoices/{invoice}/wave', [SubscriptionController::class, 'waveStart'])->middleware(['can:settings.manage', 'throttle:10,1'])->name('subscription.wave');
        Route::get('subscription/wave-payments', [SubscriptionController::class, 'wavePayments'])->middleware('can:settings.manage')->name('subscription.wave.index');
        Route::post('subscription/wave-payments/{payment}/paid', [SubscriptionController::class, 'waveClaim'])->middleware(['can:settings.manage', 'throttle:10,1'])->name('subscription.wave.paid');

        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
        Route::apiResource('companies', CompanyController::class)->except('destroy');
        Route::get('users/summary', [UserController::class, 'summary'])->name('users.summary');
        Route::apiResource('users', UserController::class);
        Route::post('users/{user}/logout', [UserController::class, 'logout'])->name('users.logout');
        Route::get('users/{user}/history', [UserController::class, 'history'])->name('users.history');
        Route::post('users/{user}/invitation', [InvitationController::class, 'store'])->name('users.invitation');

        // Référentiels
        Route::get('zones', [ZoneController::class, 'index'])->name('zones.index');
        Route::get('zones/legacy', [ZoneController::class, 'legacy'])->name('zones.legacy');
        // Quartier absent de la liste commune : signalé à la plateforme, ajouté ensuite pour tout le monde
        Route::post('place-reports', [PlaceReportController::class, 'store'])->middleware('throttle:20,1')->name('place-reports.store');
        Route::get('shipping-cities', [ZoneController::class, 'shippingCities'])->name('shipping-cities');
        Route::get('incident-reasons', [ReferenceController::class, 'incidentReasons'])->name('incident-reasons.index');
        Route::get('recipients', [ReferenceController::class, 'recipients'])->name('recipients.index');
        Route::post('quotes', QuoteController::class)->name('quotes.store');
        Route::get('hubs', [HubController::class, 'index'])->name('hubs.index');

        Route::middleware('can:settings.manage')->group(function () {
            // Parcours de mise en route de l'administrateur
            Route::get('setup', [SetupGuideController::class, 'show'])->name('setup.show');
            Route::post('setup/skip', [SetupGuideController::class, 'skip'])->name('setup.skip');
            Route::post('setup/seen', [SetupGuideController::class, 'seen'])->name('setup.seen');
            Route::post('setup/test-order', [SetupGuideController::class, 'startTest'])->name('setup.test-order.start');
            Route::delete('setup/test-order', [SetupGuideController::class, 'cleanTest'])->name('setup.test-order.clean');
            Route::post('zones', [ZoneController::class, 'store'])->name('zones.store');
            Route::patch('zones/{zone}', [ZoneController::class, 'update'])->name('zones.update');
            Route::delete('zones/{zone}', [ZoneController::class, 'destroy'])->name('zones.destroy');
            Route::post('hubs', [HubController::class, 'store'])->name('hubs.store');
            Route::patch('hubs/{hub}', [HubController::class, 'update'])->name('hubs.update');

            Route::apiResource('pricing-grids', PricingGridController::class);
            Route::put('pricing-grids/{pricing_grid}/rules', [PricingGridController::class, 'syncRules'])->name('pricing-grids.rules');
            Route::put('pricing-grids/{pricing_grid}/surcharges', [PricingGridController::class, 'syncSurcharges'])->name('pricing-grids.surcharges');
            // Prix par destination « depuis partout », par groupes de lieux
            Route::get('pricing-grids/{pricing_grid}/groups', [PricingGroupController::class, 'index'])->name('pricing-grids.groups.index');
            Route::post('pricing-grids/{pricing_grid}/groups', [PricingGroupController::class, 'store'])->name('pricing-grids.groups.store');
            Route::put('pricing-grids/{pricing_grid}/groups/{group}', [PricingGroupController::class, 'update'])->whereNumber('group')->name('pricing-grids.groups.update');
            Route::delete('pricing-grids/{pricing_grid}/groups/{group}', [PricingGroupController::class, 'destroy'])->whereNumber('group')->name('pricing-grids.groups.destroy');
            Route::get('pricing-grids/{pricing_grid}/check', [PricingGroupController::class, 'check'])->name('pricing-grids.check');
            // Zones et tarifs › Zones et prix : le prix de chaque lieu sur sa ligne (rangé dans le groupe de ce prix)
            Route::get('pricing-grids/{pricing_grid}/zone-prices', [ZonePriceController::class, 'index'])->name('pricing-grids.zone-prices.index');
            Route::put('pricing-grids/{pricing_grid}/zone-prices/{zone}', [ZonePriceController::class, 'update'])->whereNumber('zone')->name('pricing-grids.zone-prices.update');

            // Paie des livreurs : plans de rémunération
            Route::post('pay-plans/simulate', [PayPlanController::class, 'simulate'])->middleware('throttle:30,1')->name('pay-plans.simulate');
            Route::apiResource('pay-plans', PayPlanController::class);

            // WhatsApp
            Route::get('whatsapp/settings', [WhatsAppSettingsController::class, 'show'])->name('whatsapp.settings');
            // WhatsApp › Messages automatiques : un interrupteur par message
            Route::get('whatsapp/messages', [AutomaticMessageController::class, 'index'])->name('whatsapp.messages.index');
            Route::put('whatsapp/messages/{id}', [AutomaticMessageController::class, 'update'])->where('id', '[a-z_]+')->name('whatsapp.messages.update');
            Route::put('whatsapp/settings', [WhatsAppSettingsController::class, 'update'])->name('whatsapp.settings.update');
            Route::post('whatsapp/test', [WhatsAppSettingsController::class, 'test'])->middleware('throttle:10,1')->name('whatsapp.test');
            Route::post('whatsapp/templates/sync', [WhatsAppSettingsController::class, 'syncTemplates'])->name('whatsapp.templates.sync');
            Route::post('whatsapp/connect', [WhatsAppSettingsController::class, 'connect'])->middleware('throttle:20,1')->name('whatsapp.connect');
            Route::post('whatsapp/signup-ticket', [WhatsAppSignupController::class, 'ticket'])->middleware('throttle:10,1')->name('whatsapp.signup-ticket');
            Route::post('whatsapp/templates/submit', [WhatsAppSettingsController::class, 'submitTemplates'])->middleware('throttle:5,1')->name('whatsapp.templates.submit');
            // Connexion par QR code (en attendant la validation de Meta)
            Route::get('whatsapp/qr', [WhatsAppQrController::class, 'show'])->name('whatsapp.qr.show');
            Route::post('whatsapp/qr', [WhatsAppQrController::class, 'start'])->middleware('throttle:20,1')->name('whatsapp.qr.start');
            Route::delete('whatsapp/qr', [WhatsAppQrController::class, 'destroy'])->name('whatsapp.qr.destroy');
            Route::post('whatsapp/simulate', [WhatsAppSettingsController::class, 'simulate'])->middleware(['throttle:60,1', 'feature:whatsapp_bot'])->name('whatsapp.simulate');
        });

        // E-commerçants parrainés sur Jibiat Marchand et part de leur abonnement revenant à l'entreprise
        Route::get('jibiat-marchand/referrals', [MerchantAppReferralController::class, 'index'])->middleware('can:settings.manage')->name('jibiat-marchand.referrals');
        // Bouton « Inviter un e-commerçant » : lien, message et lien WhatsApp vers le numéro saisi
        Route::post('jibiat-marchand/invitation', [MerchantAppReferralController::class, 'invitation'])->middleware(['can:merchants.view', 'throttle:60,1'])->name('jibiat-marchand.invitation');
        // Programme Premium Jibiat Marchand : cartes offertes aux meilleurs marchands
        Route::prefix('premium')->name('premium.')->controller(PremiumProgramController::class)->group(function () {
            Route::get('/', 'show')->middleware('can:merchants.view')->name('show');
            Route::post('cards', 'offer')->middleware(['can:merchants.manage', 'throttle:30,1'])->name('cards.offer');
            Route::post('cards/{card}/revoke', 'revoke')->middleware('can:merchants.manage')->name('cards.revoke');
            Route::put('auto', 'auto')->middleware('can:settings.manage')->name('auto');
            // Niveaux (Argent, Or, Platine) : avantages livraison et Jibiat Marchand offert
            Route::get('levels', 'levels')->middleware('can:merchants.view')->name('levels');
            Route::put('levels', 'saveLevels')->middleware('can:settings.manage')->name('levels.save');
            Route::post('levels/review', 'review')->middleware(['can:settings.manage', 'throttle:10,1'])->name('levels.review');
        });

        // Notes des livreurs : classement, fiche, évaluation du mois, avis à traiter
        Route::middleware('can:orders.dispatch')->group(function () {
            Route::get('courier-ratings', [CourierRatingController::class, 'index'])->name('courier-ratings.index');
            Route::put('courier-ratings/settings', [CourierRatingController::class, 'settings'])->middleware('can:settings.manage')->name('courier-ratings.settings');
            Route::post('courier-ratings/{rating}/cancel', [CourierRatingController::class, 'cancel'])->name('courier-ratings.cancel');
            Route::post('courier-ratings/{rating}/handle', [CourierRatingController::class, 'handle'])->name('courier-ratings.handle');
            Route::get('couriers/{courier}/ratings', [CourierRatingController::class, 'show'])->name('couriers.ratings');
            Route::post('couriers/{courier}/reviews', [CourierRatingController::class, 'review'])->name('couriers.reviews.store');
        });

        // Parc des véhicules : consultation par le dispatch, modifications par ceux qui gèrent les comptes
        Route::middleware('can:orders.dispatch')->controller(VehicleController::class)->group(function () {
            Route::get('vehicles', 'index')->name('vehicles.index');
            Route::get('vehicles/{vehicle}', 'show')->name('vehicles.show');
            Route::get('vehicles/{vehicle}/photo', 'photoFile')->name('vehicles.photo.show');
            Route::get('vehicle-documents/{document}/file', 'documentFile')->name('vehicle-documents.file');
            Route::middleware('can:users.manage')->group(function () {
                Route::post('vehicles', 'store')->name('vehicles.store');
                Route::patch('vehicles/{vehicle}', 'update')->name('vehicles.update');
                Route::post('vehicles/{vehicle}/assign', 'assign')->name('vehicles.assign');
                Route::post('vehicles/{vehicle}/photo', 'photo')->name('vehicles.photo');
                Route::post('vehicle-documents', 'storeDocument')->name('vehicle-documents.store');
                Route::post('vehicle-documents/{document}', 'updateDocument')->name('vehicle-documents.update');
                Route::delete('vehicle-documents/{document}', 'destroyDocument')->name('vehicle-documents.destroy');
            });
        });

        // Remontées terrain des livreurs (notes, problèmes) : consultation et suivi par le dispatch
        Route::middleware('can:orders.dispatch')->prefix('field-reports')->name('field-reports.')->group(function () {
            Route::get('/', [FieldReportController::class, 'index'])->name('index');
            Route::get('counts', [FieldReportController::class, 'counts'])->name('counts');
            Route::post('{event}/handle', [FieldReportController::class, 'handle'])->name('handle');
            Route::post('{event}/act', [FieldReportController::class, 'act'])->name('act');
            Route::post('{event}/reopen', [FieldReportController::class, 'reopen'])->name('reopen');
        });

        // Bons de retour groupés par marchand (droits vérifiés dans le contrôleur)
        Route::get('return-slips', [ReturnSlipController::class, 'index'])->name('return-slips.index');
        Route::get('return-slips/candidates', [ReturnSlipController::class, 'candidates'])->name('return-slips.candidates');
        Route::get('return-slips/count', [ReturnSlipController::class, 'count'])->name('return-slips.count');
        // Confier à un livreur les colis à rendre d'un marchand (plus de bon de retour : remise par QR code)
        Route::post('return-slips/assign', [ReturnSlipController::class, 'assign'])->name('return-slips.assign');
        // Remises au marchand confirmées par lui : bandeau du marchand, remises à vérifier par l'agence (droits vérifiés dans le contrôleur)
        Route::get('return-handovers/mine', [ReturnHandoverController::class, 'mine'])->name('return-handovers.mine');
        Route::get('return-handovers/review', [ReturnHandoverController::class, 'review'])->name('return-handovers.review');
        Route::post('return-handovers/{returnHandover}/confirm', [ReturnHandoverController::class, 'confirm'])->middleware('throttle:30,1')->name('return-handovers.confirm');
        Route::post('return-handovers/{returnHandover}/dispute', [ReturnHandoverController::class, 'dispute'])->middleware('throttle:30,1')->name('return-handovers.dispute');
        Route::post('return-handovers/{returnHandover}/resolve', [ReturnHandoverController::class, 'resolve'])->name('return-handovers.resolve');
        Route::get('return-handovers/{returnHandover}/proof/{kind}', [ReturnHandoverController::class, 'proof'])->whereIn('kind', ['signature', 'photo'])->name('return-handovers.proof');

        // Colis chez les livreurs (droits vérifiés dans le contrôleur)
        Route::get('parcels/held', [ParcelController::class, 'index'])->name('parcels.held');
        Route::get('parcels/held/counts', [ParcelController::class, 'counts'])->name('parcels.held.counts');
        Route::get('couriers/{courier}/parcels', [ParcelController::class, 'parcels'])->name('couriers.parcels');
        Route::post('couriers/{courier}/parcels/receive', [ParcelController::class, 'receive'])->name('couriers.parcels.receive');
        // Dépôt en libre-service (borne, contrôle du bac) et écarts de remise
        Route::get('parcel-drops/kiosk', [ParcelDropController::class, 'kiosk'])->name('parcel-drops.kiosk');
        Route::get('parcel-drops', [ParcelDropController::class, 'index'])->name('parcel-drops.index');
        Route::get('parcel-drops/{parcelDrop}/photo', [ParcelDropController::class, 'photo'])->name('parcel-drops.photo');
        Route::post('parcel-drops/{parcelDrop}/control', [ParcelDropController::class, 'control'])->name('parcel-drops.control');
        Route::get('parcel-gaps', [ParcelDropController::class, 'gaps'])->name('parcel-gaps.index');
        Route::post('parcel-gaps/{parcelGap}/resolve', [ParcelDropController::class, 'resolve'])->name('parcel-gaps.resolve');

        // Relais entre livreurs (dispatch)
        Route::get('relays', [ParcelRelayController::class, 'index'])->name('relays.index');
        Route::post('relays/validate', [ParcelRelayController::class, 'validateRelay'])->name('relays.validate');

        // Journal des messages WhatsApp et SMS
        Route::get('messages', [MessageController::class, 'index'])->name('messages.index');
        Route::post('messages/{message}/retry', [MessageController::class, 'retry'])->name('messages.retry');
        // Messages › Reçus : conversations WhatsApp reçues sur le numéro de l'entreprise
        Route::controller(InboxController::class)->prefix('inbox')->name('inbox.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('summary', 'summary')->name('summary');
            Route::get('{phone}', 'show')->where('phone', '\\+?[0-9]{6,20}')->name('show');
            Route::post('{phone}/reply', 'reply')->where('phone', '\\+?[0-9]{6,20}')->middleware('throttle:60,1')->name('reply');
        });

        // Connexion en un clic d'une application (gérant) et demandes d'ouverture de compte (équipe)
        Route::post('connect/authorize', [ConnectController::class, 'authorize'])->middleware('throttle:20,1')->name('connect.authorize');
        Route::get('connect-requests', [ConnectController::class, 'requests'])->name('connect-requests.index');
        Route::post('connect-requests/{connectRequest}/accept', [ConnectController::class, 'accept'])->name('connect-requests.accept');
        Route::post('connect-requests/{connectRequest}/decline', [ConnectController::class, 'decline'])->name('connect-requests.decline');

        // Marchands
        Route::apiResource('merchants', MerchantController::class)->except('destroy');
        Route::post('merchants/{merchant}/users', [MerchantController::class, 'storeUser'])->name('merchants.users.store');
        Route::put('merchants/{merchant}/pickup-location', [MerchantLocationController::class, 'update'])->name('merchants.pickup-location');
        Route::get('merchant/pickup-location', [MerchantLocationController::class, 'mine'])->name('merchant.pickup-location');
        // Statistiques de l'e-commerçant (son application)
        Route::get('merchant/stats', [StatisticsController::class, 'merchant'])->middleware('can:orders.view')->name('merchant.stats');
        // Carte Membre Premium Jibiat Marchand de l'e-commerçant, ou ce qu'il lui reste pour la gagner
        Route::get('merchant/premium', [PremiumProgramController::class, 'mine'])->name('merchant.premium');
        Route::put('merchant/pickup-location', [MerchantLocationController::class, 'updateMine'])->name('merchant.pickup-location.update');
        // Lien Google Maps collé → coordonnées
        Route::post('geo/link', [MerchantLocationController::class, 'resolveLink'])->middleware('throttle:20,1')->name('geo.link');
        // Position → nom du lieu (quartier, commune), pour montrer où le repère est posé
        Route::get('geo/place', [MerchantLocationController::class, 'placeName'])->middleware('throttle:30,1')->name('geo.place');
        Route::get('merchants/{merchant}/notifications', [MerchantNotificationController::class, 'show'])->name('merchants.notifications');
        Route::put('merchants/{merchant}/notifications', [MerchantNotificationController::class, 'update'])->name('merchants.notifications.update');
        // Moyens de paiement du marchand : lui (propriétaire du compte) et la caisse, qui les vérifie
        Route::controller(MerchantPaymentMethodController::class)->group(function () {
            Route::get('merchants/{merchant}/payment-methods', 'index')->name('merchants.payment-methods.index');
            Route::post('merchants/{merchant}/payment-methods', 'store')->name('merchants.payment-methods.store');
            Route::post('merchant-payment-methods/{method}', 'update')->name('merchant-payment-methods.update');
            Route::delete('merchant-payment-methods/{method}', 'destroy')->name('merchant-payment-methods.destroy');
            Route::post('merchant-payment-methods/{method}/preferred', 'prefer')->name('merchant-payment-methods.prefer');
            Route::post('merchant-payment-methods/{method}/verify', 'verify')->name('merchant-payment-methods.verify');
            Route::post('merchant-payment-methods/{method}/reject', 'reject')->name('merchant-payment-methods.reject');
            Route::get('merchant-payment-methods/{method}/qr', 'qr')->name('merchant-payment-methods.qr');
        });

        // Planning des livreurs : qui ramasse ou livre où et quand, absences
        Route::middleware('can:orders.dispatch')->controller(PlanningController::class)->group(function () {
            Route::get('planning', 'show')->name('planning.show');
            Route::post('planning/pause', 'pause')->name('planning.pause');
            Route::post('planning/rules', 'storeRule')->name('planning.rules.store');
            Route::put('planning/rules/{rule}', 'updateRule')->name('planning.rules.update');
            Route::delete('planning/rules/{rule}', 'destroyRule')->name('planning.rules.destroy');
            Route::post('planning/absences', 'storeAbsence')->name('planning.absences.store');
            Route::delete('planning/absences/{absence}', 'destroyAbsence')->name('planning.absences.destroy');
        });

        // Livreurs (gestion par le personnel)
        Route::get('couriers/map', [CourierController::class, 'map'])->middleware('can:orders.dispatch')->name('couriers.map');
        Route::get('couriers/activity', [CourierActivityController::class, 'index'])->middleware('can:orders.dispatch')->name('couriers.activity');
        Route::get('couriers/{courier}/activity', [CourierActivityController::class, 'show'])->middleware('can:orders.dispatch')->name('couriers.activity.show');
        Route::get('couriers/availability', [CourierAvailabilityController::class, 'index'])->middleware('can:orders.dispatch')->name('couriers.availability');
        Route::get('couriers/{courier}/availability', [CourierAvailabilityController::class, 'show'])->middleware('can:orders.dispatch')->name('couriers.availability.show');
        Route::post('couriers/{courier}/pickup-mission', [CourierAvailabilityController::class, 'pickupMission'])->middleware('can:orders.dispatch')->name('couriers.pickup-mission');
        Route::get('couriers/{courier}/track', [CourierController::class, 'track'])->middleware('can:orders.dispatch')->name('couriers.track');
        Route::get('couriers', [CourierController::class, 'index'])->middleware('can:orders.dispatch')->name('couriers.index');
        Route::get('couriers/directory', [CourierDirectoryController::class, 'index'])->middleware('can:orders.dispatch')->name('couriers.directory');
        Route::get('couriers/{courier}/profile', [CourierDirectoryController::class, 'show'])->middleware('can:orders.dispatch')->name('couriers.profile');
        Route::get('couriers/{courier}', [CourierController::class, 'show'])->middleware('can:orders.dispatch')->name('couriers.show');
        Route::patch('couriers/{courier}', [CourierController::class, 'update'])->middleware('can:users.manage')->name('couriers.update');

        // Journée de livraison : état (dispatch, marchands), fermeture et réouverture (dispatch)
        Route::get('delivery-day', [DeliveryDayController::class, 'show'])->name('delivery-day.show');
        Route::post('delivery-day/close', [DeliveryDayController::class, 'close'])->name('delivery-day.close');
        Route::post('delivery-day/reopen', [DeliveryDayController::class, 'reopen'])->name('delivery-day.reopen');
        Route::get('delivery-day/advice', [DeliveryDayController::class, 'advice'])->name('delivery-day.advice');
        Route::post('delivery-day/advice/dismiss', [DeliveryDayController::class, 'dismissAdvice'])->name('delivery-day.advice.dismiss');

        // Courses
        Route::get('orders/import/template', [OrderImportController::class, 'template'])->name('orders.import.template');
        Route::post('orders/import', [OrderImportController::class, 'store'])->middleware(['throttle:20,1', 'feature:order_import'])->name('orders.import');
        Route::post('orders/bulk-assign', [OrderActionController::class, 'bulkAssign'])->name('orders.bulk-assign');
        Route::post('orders/bulk-unassign', [OrderActionController::class, 'bulkUnassign'])->name('orders.bulk-unassign');
        Route::post('orders/bulk-confirm', [OrderActionController::class, 'bulkConfirm'])->name('orders.bulk-confirm');
        // Avant la ressource : « counts » n'est pas un identifiant de course
        Route::get('orders/counts', [OrderController::class, 'counts'])->name('orders.counts');
        // Courses non traitées (jour de livraison dépassé) regroupées par date, livreur ou e-commerçant
        Route::get('orders/untreated-groups', [OrderController::class, 'untreatedGroups'])->name('orders.untreated-groups');
        // Plusieurs compteurs de la liste des courses en un seul appel (onglets)
        Route::get('orders/tally', [OrderController::class, 'tally'])->name('orders.tally');
        Route::get('orders/labels', [OrderController::class, 'labels'])->middleware('throttle:30,1')->name('orders.labels');
        Route::get('orders/pickup-groups', [OrderController::class, 'pickupGroups'])->name('orders.pickup-groups');
        // À reporter : colis pas ramassés dont la date de livraison est passée
        Route::get('orders/to-reschedule', [RescheduleController::class, 'index'])->name('orders.to-reschedule');
        Route::post('orders/reschedule', [RescheduleController::class, 'setDate'])->middleware('throttle:60,1')->name('orders.reschedule');
        Route::post('reschedule-requests', [RescheduleController::class, 'ask'])->middleware('throttle:30,1')->name('reschedule-requests.store');
        Route::post('reschedule-requests/{rescheduleRequest}/remind', [RescheduleController::class, 'remind'])->middleware('throttle:30,1')->name('reschedule-requests.remind');
        // Aide à la saisie : analyse d'un message collé, doublons du jour
        Route::post('orders/parse-message', [OrderDraftController::class, 'parse'])->middleware('throttle:30,1')->name('orders.parse-message');
        Route::get('orders/duplicates', [OrderDraftController::class, 'duplicates'])->name('orders.duplicates');
        Route::apiResource('orders', OrderController::class)->except('destroy');
        Route::post('orders/{order}/status', [OrderActionController::class, 'transition'])->name('orders.transition');
        // Annulations : motifs et quota du jour, point, demandes à valider, règles
        Route::get('cancellations/quota', [CancellationController::class, 'quota'])->name('cancellations.quota');
        Route::get('cancellations', [CancellationController::class, 'report'])->name('cancellations.report');
        Route::post('cancellation-requests/{cancellationRequest}/decision', [CancellationController::class, 'decide'])->middleware('throttle:60,1')->name('cancellation-requests.decide');
        Route::put('cancellations/rules', [CancellationController::class, 'updateRules'])->name('cancellations.rules');
        Route::post('orders/{order}/assign', [OrderActionController::class, 'assign'])->name('orders.assign');
        Route::post('orders/{order}/unassign', [OrderActionController::class, 'unassign'])->name('orders.unassign');
        Route::post('orders/{order}/decision', [OrderActionController::class, 'decide'])->name('orders.decision');
        // Ramassé, date de livraison dépassée : retour ou report (un ou plusieurs colis)
        Route::post('orders/picked-late/decide', [PickedLateController::class, 'decide'])->name('orders.picked-late.decide');
        Route::post('orders/{order}/lost', [OrderActionController::class, 'declareLost'])->name('orders.lost');
        Route::post('orders/{order}/notes', [OrderActionController::class, 'note'])->name('orders.notes');
        Route::post('orders/{order}/calls', [OrderActionController::class, 'calls'])->name('orders.calls');
        // Paiement Wave à la porte : demandé par le livreur, confirmé par le téléphone de l'agence
        Route::post('orders/{order}/door-payment', [DoorPaymentController::class, 'start'])->middleware('throttle:30,1')->name('orders.door-payment.start');
        Route::get('orders/{order}/door-payment', [DoorPaymentController::class, 'show'])->name('orders.door-payment.show');
        Route::post('orders/{order}/door-payment/claim', [DoorPaymentController::class, 'claim'])->middleware('throttle:30,1')->name('orders.door-payment.claim');
        Route::get('door-payments/pending', [DoorPaymentController::class, 'pending'])->name('door-payments.pending');
        Route::post('door-payments/{payment}/decide', [DoorPaymentController::class, 'decide'])->whereNumber('payment')->name('door-payments.decide');
        Route::post('door-payments/gateway', [DoorPaymentController::class, 'linkGateway'])->middleware('throttle:10,1')->name('door-payments.gateway.link');
        Route::delete('door-payments/gateway', [DoorPaymentController::class, 'unlinkGateway'])->name('door-payments.gateway.unlink');
        Route::post('orders/{order}/rating', [OrderActionController::class, 'rate'])->name('orders.rating');
        Route::post('orders/{order}/verify-delivery-code', [OrderActionController::class, 'verifyDeliveryCode'])->name('orders.verify-delivery-code');
        Route::post('orders/{order}/return-request', [OrderActionController::class, 'requestReturn'])->name('orders.return-request');
        // Colis en retour réaffecté à une autre course du même e-commerçant (même article)
        Route::get('orders/{order}/reassign-candidates', [OrderReassignmentController::class, 'candidates'])->name('orders.reassign-candidates');
        Route::post('orders/{order}/reassign', [OrderReassignmentController::class, 'reassign'])->name('orders.reassign');
        Route::post('orders/{order}/label', [OrderReassignmentController::class, 'confirmLabel'])->middleware('throttle:30,1')->name('orders.label');
        Route::get('returning-parcels', [OrderReassignmentController::class, 'returning'])->name('returning-parcels');
        // Colis pas ramassé à sa date : nouvelle date choisie dans l'application e-commerçant
        Route::post('orders/{order}/reschedule-date', [RescheduleController::class, 'choose'])->middleware('throttle:30,1')->name('orders.reschedule-date');
        Route::post('orders/{order}/edit-preview', [OrderController::class, 'editPreview'])->middleware('throttle:120,1')->name('orders.edit-preview');
        Route::post('orders/{order}/change-request', [OrderActionController::class, 'decideChange'])->name('orders.change-request');
        Route::post('orders/{order}/attachments', [OrderActionController::class, 'storeAttachment'])->name('orders.attachments.store');
        Route::get('orders/{order}/messages', [MessageController::class, 'forOrder'])->name('orders.messages');
        Route::get('orders/{order}/courier-messages', [CourierMessageController::class, 'index'])->name('orders.courier-messages.index');
        Route::post('orders/{order}/courier-messages', [CourierMessageController::class, 'store'])->middleware('throttle:60,1')->name('orders.courier-messages.store');
        Route::post('orders/{order}/expenses', [OrderExpenseController::class, 'store'])->name('orders.expenses.store');
        Route::post('orders/{order}/expenses/{expense}/approve', [OrderExpenseController::class, 'approve'])->name('orders.expenses.approve');
        Route::post('orders/{order}/expenses/{expense}/cancel', [OrderExpenseController::class, 'cancel'])->name('orders.expenses.cancel');
        Route::get('orders/{order}/attachments/{attachment}', [OrderActionController::class, 'showAttachment'])->name('orders.attachments.show');

        // Clés de l'API publique et webhooks sortants : module « API et webhooks »
        Route::middleware('feature:api')->group(function () {
            // Le marchand pour lui-même, l'administration pour un marchand
            Route::get('api-keys', [ApiKeyController::class, 'index'])->name('api-keys.index');
            Route::post('api-keys', [ApiKeyController::class, 'store'])->name('api-keys.store');
            Route::delete('api-keys/{apiKey}', [ApiKeyController::class, 'destroy'])->name('api-keys.destroy');

            Route::apiResource('webhooks', WebhookController::class)->except('show');
            Route::post('webhooks/{webhook}/secret', [WebhookController::class, 'rotateSecret'])->name('webhooks.secret');
            Route::post('webhooks/{webhook}/test', [WebhookController::class, 'test'])->middleware('throttle:10,1')->name('webhooks.test');
            Route::get('webhooks/{webhook}/deliveries', [WebhookController::class, 'deliveries'])->name('webhooks.deliveries');
            Route::post('webhook-deliveries/{delivery}/redeliver', [WebhookController::class, 'redeliver'])->middleware('throttle:30,1')->name('webhook-deliveries.redeliver');
        });

        // Produits : catalogue de la boutique ou stock en entrepôt (droits vérifiés par ProductPolicy)
        Route::middleware('feature:stock,shop')->group(function () {
            Route::apiResource('products', ProductController::class);
            Route::post('products/{product}/photo', [ProductPhotoController::class, 'store'])->middleware('throttle:30,1')->name('products.photo.store');
            Route::delete('products/{product}/photo', [ProductPhotoController::class, 'destroy'])->name('products.photo.destroy');
        });
        // Outil live de l'e-commerçant : préparation, fiche produit par l'IA, carte, direct, bilan
        Route::prefix('live')->name('live.')->controller(LiveController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('prepare', 'prepare')->name('prepare');
            Route::post('subscribe', 'subscribe')->middleware('throttle:10,1')->name('subscribe');
            // Pack de commandes en live, fiches IA incluses (PayDunya) : chaque commande d'un live y est retirée à la fin
            Route::post('orders', 'orders')->middleware('throttle:10,1')->name('orders-pack');
            Route::post('products/{product}/photo', 'productPhoto')->whereNumber('product')->middleware('throttle:60,1')->name('products.photo');
            // Paiement en ligne (PayDunya) : état relu au retour de la page de paiement
            Route::get('payments/{payment}', 'payment')->whereNumber('payment')->middleware('throttle:60,1')->name('payment');
            // WhatsApp de l'e-commerçante relié : commandes automatiques pendant le live
            Route::post('intro-seen', 'introSeen')->name('intro-seen');
            Route::get('whatsapp', 'whatsapp')->name('whatsapp');
            Route::post('whatsapp/connect', 'whatsappConnect')->middleware('throttle:10,1')->name('whatsapp.connect');
            Route::post('whatsapp/logout', 'whatsappLogout')->middleware('throttle:10,1')->name('whatsapp.logout');
            // Connexion officielle de son numéro WhatsApp Business (fenêtre de Meta)
            Route::post('whatsapp/official', [WhatsAppSignupController::class, 'merchantTicket'])->middleware('throttle:10,1')->name('whatsapp.official');
            Route::delete('whatsapp/official', 'whatsappOfficialLogout')->middleware('throttle:10,1')->name('whatsapp.official.logout');
            Route::get('{live}', 'board')->name('board');
            Route::put('{live}/items', 'items')->name('items');
            Route::post('{live}/recognize', 'recognize')->middleware('throttle:20,1')->name('recognize');
            Route::post('{live}/products', 'addProduct')->middleware('throttle:60,1')->name('products');
            Route::post('{live}/label-ready', 'labelReady')->name('label-ready');
            Route::post('{live}/chats/{chat}/complete', 'completeChat')->middleware('throttle:60,1')->name('chats.complete');
            Route::post('{live}/copy/{past}', 'copy')->middleware('throttle:30,1')->name('copy');
            Route::post('{live}/start', 'start')->middleware('throttle:10,1')->name('start');
            Route::post('{live}/orders', 'order')->middleware('throttle:120,1')->name('orders');
            Route::post('{live}/end', 'end')->name('end');
            Route::get('{live}/summary', 'summary')->name('summary');
        });
        Route::get('company/live-offer', [ConsoleLiveController::class, 'companyOfferShow'])->middleware('can:settings.manage')->name('company.live-offer.show');
        Route::put('company/live-offer', [ConsoleLiveController::class, 'companyOffer'])->middleware('can:settings.manage')->name('company.live-offer');
        // Réglages de la page de commande du marchand
        Route::middleware('feature:shop')->group(function () {
            Route::get('shop', [MerchantShopController::class, 'show'])->name('shop.show');
            Route::patch('shop', [MerchantShopController::class, 'update'])->name('shop.update');
        });
        Route::middleware('feature:stock')->group(function () {
            Route::get('stock/movements', [StockMovementController::class, 'index'])->name('stock.movements.index');
            Route::get('stock/arrivals', [StockArrivalController::class, 'index'])->name('stock.arrivals.index');
            Route::post('stock/arrivals/{arrival}/receive', [StockArrivalController::class, 'receive'])->whereNumber('arrival')->name('stock.arrivals.receive');
            Route::post('stock/movements', [StockMovementController::class, 'store'])->name('stock.movements.store');
            Route::apiResource('storage-contracts', StorageContractController::class)->except('show');
        });

        Route::get('reports/summary', [ReportController::class, 'summary'])->name('reports.summary');
        // Point du jour de la page Courses (équipe) : montants pour qui voit la caisse
        Route::get('reports/day', [ReportController::class, 'day'])->middleware('can:orders.dispatch')->name('reports.day');
        // Réglages qui manquent pour l'assignation automatique (bandeau de la page Courses)
        Route::get('reports/auto-assign-checks', [ReportController::class, 'autoAssignChecks'])->middleware('can:settings.manage')->name('reports.auto-assign-checks');

        // Statistiques de l'entreprise (back-office)
        Route::prefix('stats')->name('stats.')->middleware('can:orders.view')->controller(StatisticsController::class)->group(function () {
            Route::get('overview', 'overview')->name('overview');
            Route::get('deliveries', 'deliveries')->name('deliveries');
            Route::get('failures', 'failures')->name('failures');
            Route::get('live', 'live')->name('live');
            Route::get('couriers', 'couriers')->name('couriers');
            Route::get('merchants', 'merchants')->name('merchants');
            // Statistiques avancées : selon la formule de l'entreprise
            Route::get('zones', 'zones')->middleware('feature:advanced_stats')->name('zones');
            Route::get('finances', 'finances')->middleware('feature:advanced_stats')->name('finances');
            Route::get('watch', 'watch')->middleware('feature:courier_watch')->name('watch');
        });

        // Caisse et finances (droits vérifiés dans le contrôleur : finance.view / finance.manage)
        Route::prefix('finance')->name('finance.')->controller(CashClosingController::class)->group(function () {
            Route::get('closing', 'show')->name('closing.show');
            Route::post('closing', 'store')->name('closing.store');
            Route::get('closings', 'index')->name('closings.index');
        });
        Route::prefix('finance')->name('finance.')->controller(FinanceController::class)->group(function () {
            Route::get('cash', 'cash')->name('cash');
            Route::get('cash/days', 'cashDays')->name('cash.days');
            Route::get('couriers/{courier}/collections', 'collections')->name('couriers.collections');
            Route::post('collections/{collection}/confirm', 'confirmCollection')->name('collections.confirm');
            Route::post('couriers/{courier}/advances', 'storeAdvance')->name('couriers.advances.store');
            Route::get('couriers/{courier}/earnings', 'earnings')->name('couriers.earnings');
            Route::post('couriers/{courier}/adjustments', 'adjustCourier')->name('couriers.adjustments');
            Route::get('remittances', 'remittances')->name('remittances.index');
            Route::post('remittances', 'storeRemittance')->name('remittances.store');
            Route::post('remittances/batch', 'storeRemittanceBatch')->middleware('throttle:10,1')->name('remittances.batch');
            Route::get('remittances/{remittance}', 'showRemittance')->whereNumber('remittance')->name('remittances.show');
            Route::post('remittances/{remittance}/receipt', 'resendReceipt')->whereNumber('remittance')->middleware('throttle:10,1')->name('remittances.receipt');
            Route::post('remittances/{remittance}/cancel', 'cancelRemittance')->whereNumber('remittance')->name('remittances.cancel');
            Route::post('advances/{advance}/cancel', 'cancelAdvance')->whereNumber('advance')->name('advances.cancel');
            Route::get('journal', 'journal')->name('journal');

            Route::get('merchants', 'merchants')->name('merchants.index');
            Route::get('merchants/{merchant}/ledger', 'ledger')->name('merchants.ledger');
            Route::get('merchants/{merchant}/statement', 'merchantStatement')->name('merchants.statement');
            Route::post('merchants/{merchant}/adjustments', 'adjustMerchant')->name('merchants.adjustments');
            Route::get('payouts', 'payouts')->name('payouts.index');
            Route::post('payouts', 'storePayout')->name('payouts.store');
            Route::post('payouts/batch', 'storePayouts')->name('payouts.batch');
            Route::post('payouts/pay-batch', 'payPayouts')->name('payouts.pay-batch');
            Route::get('payouts/{payout}', 'showPayout')->name('payouts.show');
            Route::post('payouts/{payout}/pay', 'payPayout')->name('payouts.pay');
            Route::post('payouts/{payout}/cancel', 'cancelPayout')->name('payouts.cancel');

            Route::get('courier-payouts', 'courierPayouts')->name('courier-payouts.index');
            Route::post('courier-payouts', 'storeCourierPayout')->name('courier-payouts.store');
            Route::post('courier-payouts/pay-batch', 'payCourierPayouts')->name('courier-payouts.pay-batch');
            Route::get('courier-payouts/{courierPayout}', 'showCourierPayout')->name('courier-payouts.show');
            Route::post('courier-payouts/{courierPayout}/pay', 'payCourierPayout')->name('courier-payouts.pay');
            Route::post('courier-payouts/{courierPayout}/cancel', 'cancelCourierPayout')->name('courier-payouts.cancel');
        });

        // Espace livreur
        Route::prefix('courier')->name('courier.')->middleware('role:courier')->group(function () {
            Route::get('missions', [CourierSpaceController::class, 'missions'])->name('missions');
            Route::post('assignments/{assignment}/accept', [CourierSpaceController::class, 'accept'])->name('assignments.accept');
            Route::post('assignments/{assignment}/refuse', [CourierSpaceController::class, 'refuse'])->name('assignments.refuse');
            // Itinéraire : ordre de passage des missions choisi par le livreur
            Route::put('route', [CourierSpaceController::class, 'route'])->middleware('throttle:60,1')->name('route');
            Route::post('assignments/{assignment}/edit-seen', [CourierSpaceController::class, 'editSeen'])->name('assignments.edit-seen');
            // Sonnerie des missions (application Android)
            Route::post('devices', [CourierRingController::class, 'register'])->middleware('throttle:20,1')->name('devices.register');
            Route::delete('devices', [CourierRingController::class, 'unregister'])->name('devices.unregister');
            Route::get('ring', [CourierRingController::class, 'show'])->name('ring.show');
            Route::post('ring/answer', [CourierRingController::class, 'answer'])->name('ring.answer');
            Route::get('app', [CourierAppController::class, 'latest'])->name('app');
            Route::patch('status', [CourierSpaceController::class, 'updateStatus'])->name('status');
            // Actions faites hors connexion, envoyées au retour du réseau
            Route::post('sync', OfflineSyncController::class)->middleware('throttle:120,1')->name('sync');
            Route::get('wallet', [FinanceController::class, 'wallet'])->name('wallet');
            // Dépôt des colis au dépôt sans agent, réponse à un colis non réceptionné
            Route::post('parcel-drops/start', [ParcelDropController::class, 'start'])->middleware('throttle:30,1')->name('parcel-drops.start');
            Route::post('parcel-drops', [ParcelDropController::class, 'store'])->middleware('throttle:20,1')->name('parcel-drops.store');
            Route::post('parcel-gaps/{parcelGap}/answer', [ParcelDropController::class, 'answer'])->middleware('throttle:30,1')->name('parcel-gaps.answer');
            Route::get('messages', [CourierMessageController::class, 'mine'])->name('messages');
            Route::post('messages/{message}/ack', [CourierMessageController::class, 'acknowledge'])->name('messages.ack');
            // Remise au marchand : QR code à lui faire scanner, remise de secours
            Route::post('return-handovers', [ReturnHandoverController::class, 'start'])->middleware('throttle:30,1')->name('return-handovers.start');
            Route::get('return-handovers/{returnHandover}', [ReturnHandoverController::class, 'show'])->name('return-handovers.show');
            Route::post('return-handovers/{returnHandover}/renew', [ReturnHandoverController::class, 'renew'])->middleware('throttle:30,1')->name('return-handovers.renew');
            Route::post('return-handovers/{returnHandover}/cancel', [ReturnHandoverController::class, 'cancel'])->name('return-handovers.cancel');
            Route::post('return-handovers/{returnHandover}/fallback', [ReturnHandoverController::class, 'fallback'])->middleware('throttle:30,1')->name('return-handovers.fallback');
            // Relais : remettre des colis à un autre livreur (code) ou les recevoir
            Route::get('relays', [ParcelRelayController::class, 'mine'])->name('relays');
            Route::post('relays', [ParcelRelayController::class, 'offer'])->middleware('throttle:30,1')->name('relays.offer');
            Route::post('relays/{relay}/confirm', [ParcelRelayController::class, 'confirm'])->middleware('throttle:30,1')->name('relays.confirm');
        });
    });
});
