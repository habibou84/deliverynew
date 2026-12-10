<?php

namespace App\Providers;

use App\Mail\GmailApiTransport;
use App\Models\PlatformInvoice;
use App\Models\User;
use App\Services\Merchants\QuickMerchant;
use App\Services\Messaging\Gateways\AutoWhatsAppGateway;
use App\Services\Messaging\Gateways\LogSmsGateway;
use App\Services\Messaging\Gateways\LogWhatsAppGateway;
use App\Services\Messaging\Gateways\MetaCloudGateway;
use App\Services\Messaging\Gateways\QrBridgeGateway;
use App\Services\Messaging\Gateways\SmsGateway;
use App\Services\Messaging\Gateways\TwilioSmsGateway;
use App\Services\Messaging\Gateways\WhatsAppGateway;
use App\Services\Platform\Features;
use App\Services\Platform\GmailConnection;
use App\Services\Platform\MarchandLink;
use App\Services\WhatsApp\ClaudeOrderParser;
use App\Services\WhatsApp\HeuristicOrderParser;
use App\Services\WhatsApp\OrderMessageParser;
use App\Support\PhoneNumber;
use App\Support\Tenancy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Entreprise de l'adresse : une par requête
        $this->app->scoped(Tenancy::class);
        // Droits aux fonctionnalités : interrupteurs et exceptions gardés en mémoire le temps d'une requête ou d'une tâche
        $this->app->scoped(Features::class);
        // Liaison avec Jibiat Marchand : réglages de la console lus une fois par requête
        $this->app->scoped(MarchandLink::class);
        // E-commerçant créé avec une course : confirmation remplacée par la bienvenue, le temps de la requête
        $this->app->scoped(QuickMerchant::class);

        // WhatsApp : réel pour les numéros connectés (auto), forcé (meta) ou simulé partout (log)
        $this->app->bind(WhatsAppGateway::class, fn () => match (config('messaging.whatsapp.driver')) {
            'meta' => new MetaCloudGateway,
            'log' => new LogWhatsAppGateway,
            default => new AutoWhatsAppGateway(new MetaCloudGateway, new LogWhatsAppGateway, app(QrBridgeGateway::class)),
        });

        // Messages WhatsApp libres : Claude si une clé API est configurée, sinon analyse par règles
        $this->app->bind(OrderMessageParser::class, fn ($app) => filled(config('messaging.ai.api_key'))
            ? $app->make(ClaudeOrderParser::class)
            : $app->make(HeuristicOrderParser::class));

        $this->app->bind(SmsGateway::class, fn () => match (config('messaging.sms.driver')) {
            'twilio' => new TwilioSmsGateway,
            default => new LogSmsGateway,
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->frenchRelativeDates();

        // Détecte en développement les requêtes N+1 et les attributs non assignables ignorés
        // (la préproduction se comporte comme la production)
        $strict = $this->app->environment('local', 'testing');
        Model::preventLazyLoading($strict);
        Model::preventSilentlyDiscardingAttributes($strict);

        DB::prohibitDestructiveCommands($this->app->isProduction());

        // Envoi des e-mails par Gmail relié dans la console (sans mot de passe d'application)
        Mail::extend('gmail', fn () => new GmailApiTransport(app(GmailConnection::class)));

        // Le super administrateur de la plateforme a tous les droits
        Gate::before(fn (User $user) => $user->isSuperAdmin() ? true : null);

        // Factures de la plateforme : {invoice} dans les routes de la console et de l'abonnement
        Route::model('invoice', PlatformInvoice::class);

        // Identifiant normalisé (07…, +225…, espaces : même compte) ; limite par compte toutes adresses IP confondues
        RateLimiter::for('login', function (Request $request) {
            $login = mb_strtolower(trim((string) $request->input('login')));
            $account = str_contains($login, '@') ? $login : (PhoneNumber::normalize($login) ?? $login);

            return [
                Limit::perMinute(5)->by('login:'.$account.'|'.$request->ip()),
                Limit::perMinute(20)->by('login-ip:'.$request->ip()),
                Limit::perMinute(10)->by('login-account:'.$account),
                Limit::perHour(60)->by('login-account-hour:'.$account),
            ];
        });

        // API publique : quota par clé, identifiée par son préfixe (en-têtes X-RateLimit-* renvoyés)
        // Demandes de vérification de numéro (inscription, mot de passe oublié) et SMS envoyés
        RateLimiter::for('verification-start', fn (Request $request) => [
            Limit::perMinute(3)->by('vs-min:'.$request->ip()),
            Limit::perHour(10)->by('vs-hour:'.$request->ip()),
        ]);

        // Commandes sur les pages des marchands (sans compte) : contre les robots
        RateLimiter::for('shop-order', fn (Request $request) => [
            Limit::perMinute(5)->by('shop-min:'.$request->ip()),
            Limit::perHour(30)->by('shop-hour:'.$request->ip()),
            // Par boutique, toutes adresses IP confondues : une boutique ne se noie pas sous de fausses commandes
            Limit::perMinute(20)->by('shop-all-min:'.mb_strtolower((string) $request->route('slug'))),
            Limit::perHour(200)->by('shop-all-hour:'.mb_strtolower((string) $request->route('slug'))),
        ]);

        // Commandes par le lien d'un live : beaucoup de clients en même temps, mais pas de robot
        RateLimiter::for('live-order', fn (Request $request) => [
            Limit::perMinute(5)->by('live-min:'.$request->ip()),
            Limit::perMinute(300)->by('live-all-min:'.mb_strtolower((string) $request->route('token'))),
        ]);

        // Inscription des entreprises en libre-service
        RateLimiter::for('company-signup', fn (Request $request) => [
            Limit::perMinute(5)->by('cs-min:'.$request->ip()),
            Limit::perHour(10)->by('cs-hour:'.$request->ip()),
        ]);

        RateLimiter::for('verification-sms', fn (Request $request) => Limit::perHour(10)->by('sms:'.$request->ip()));

        // Espace connecté : quota par compte et par entreprise
        RateLimiter::for('tenant', function (Request $request) {
            $user = $request->user();

            if (! $user) {
                return Limit::perMinute((int) config('platform.limits.user_per_minute'))->by('tenant-ip:'.$request->ip());
            }

            return array_filter([
                Limit::perMinute((int) config('platform.limits.user_per_minute'))->by('tenant-user:'.$user->id),
                $user->company_id
                    ? Limit::perMinute((int) config('platform.limits.company_per_minute'))->by('tenant-company:'.$user->company_id)
                    : null,
            ]);
        });

        RateLimiter::for('public-api', function (Request $request) {
            $key = (string) ($request->bearerToken() ?? $request->header('X-Api-Key'));

            return Limit::perMinute((int) config('services.public_api.rate_limit', 120))
                ->by(preg_match('/^lv_([a-z0-9]{8})_/', $key, $m) ? 'api-key:'.$m[1] : 'api-ip:'.$request->ip());
        });
    }

    /**
     * « after_or_equal:today » : « postérieure ou égale à aujourd'hui » (et non « au today »).
     */
    private function frenchRelativeDates(): void
    {
        $words = ['today' => 'aujourd\'hui', 'tomorrow' => 'demain', 'yesterday' => 'hier', 'now' => 'maintenant'];
        foreach (['after', 'after_or_equal', 'before', 'before_or_equal', 'date_equals'] as $rule) {
            Validator::replacer($rule, function (string $message, string $attribute, string $rule, array $parameters, $validator) use ($words) {
                $date = (string) ($parameters[0] ?? '');
                $label = $words[strtolower($date)] ?? (strtotime($date) !== false
                    ? $validator->getDisplayableValue($attribute, $date)
                    : $validator->getDisplayableAttribute($date));

                return str_replace(':date', $label, $message);
            });
        }
    }
}
