<?php

use App\Jobs\RunLegacyOrdersImport;
use App\Jobs\RunLegacyPurge;
use App\Jobs\RunLegacyRecheck;
use App\Models\Company;
use App\Models\CourierLocation;
use App\Models\IdempotencyKey;
use App\Models\WebhookDelivery;
use App\Services\Connect\DirectConnect;
use App\Services\Live\LiveStudio;
use App\Services\Orders\Cancellations;
use App\Services\Payments\DoorPayments;
use App\Services\Payments\GatewayHealth;
use App\Services\Platform\PlatformHealth;
use App\Services\Platform\WavePayments;
use App\Services\Stock\StockArrivals;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sanctum:prune-expired --hours=24')->daily();
// Battement des tâches planifiées (Console › Santé) et alertes de panne aux super administrateurs
Schedule::call(fn () => Cache::put(PlatformHealth::HEARTBEAT, now()->toIso8601String(), now()->addDay()))->everyMinute()->name('platform:heartbeat');
Schedule::command('platform:health --alert')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('horizon:snapshot')->everyFiveMinutes();
// Paiements Wave déclarés payés et toujours pas décidés : relances du validateur (3, 5, 10 min… jusqu'à une heure)
Schedule::call(fn () => app(WavePayments::class)->remindDue())->everyMinute()->name('wave:remind')->withoutOverlapping();
// Paiements à la porte déclarés payés par le livreur et sans réponse de l'agence : relances de la caisse
Schedule::call(fn () => app(DoorPayments::class)->remindDue())->everyMinute()->name('door-payments:remind')->withoutOverlapping();
// Téléphones des paiements (application Passerelle) : muet, débranché ou sans accès aux notifications
Schedule::call(fn () => app(GatewayHealth::class)->watch())->everyMinute()->name('gateways:watch')->withoutOverlapping();
Schedule::command('reports:send')->everyFiveMinutes()->withoutOverlapping();
// Référentiel des lieux (socle) : nouveaux quartiers ajoutés aux zones standard des entreprises
Schedule::command('places:sync')->hourly()->withoutOverlapping();
// Connexion directe : demande sans décision avant « decide_before » (24 h quand un colis attend) expirée et annoncée à Jibiat Marchand
Schedule::call(fn () => app(DirectConnect::class)->expireDue())->everyFiveMinutes()->name('connect:expire')->withoutOverlapping();
// Lives restés ouverts plus de 12 h (oubliés) : fermés et comptés
Schedule::call(fn () => app(LiveStudio::class)->closeStale())->hourly()->name('lives:close-stale')->withoutOverlapping();
// Point de la semaine des administrateurs : vérifié toutes les 15 minutes, envoyé le lundi à 7 h 30 (heure de l'entreprise)
Schedule::command('reports:weekly')->everyFifteenMinutes()->withoutOverlapping();
// Domaines personnalisés en attente : activés dès qu'ils répondent en HTTPS
Schedule::command('domains:check')->everyTenMinutes()->withoutOverlapping();
// Fiches de paie des livreurs à la fin de chaque période (prêtes à payer le matin)
Schedule::command('payroll:close')->dailyAt('00:20')->withoutOverlapping();
// Position des marchands d'après les ramassages des livreurs (rattrapage)
// Ancienne application : commandes créées ou modifiées là-bas copiées chaque minute ; courses en cours relues la nuit
Schedule::command('legacy:sync')->everyMinute()->withoutOverlapping(10);
Schedule::command('legacy:sync --recheck')->dailyAt('02:40')->withoutOverlapping();
// Reprise des commandes coupée (redémarrage, mise à jour) : relancée depuis son point d'arrêt
Schedule::call(fn () => RunLegacyOrdersImport::resumeStalled())->everyMinute()->name('legacy:resume-import')->withoutOverlapping();
Schedule::call(fn () => RunLegacyPurge::resumeStalled())->everyMinute()->name('legacy:resume-purge')->withoutOverlapping();
Schedule::call(fn () => RunLegacyRecheck::resumeStalled())->everyMinute()->name('legacy:resume-recheck')->withoutOverlapping();
Schedule::command('merchants:locate')->dailyAt('03:10')->withoutOverlapping();
Schedule::command('storage:bill')->monthlyOn(1, '01:10')->withoutOverlapping();
// Abonnements des entreprises : factures du mois écoulé, puis rappels d'impayés chaque matin
// Chaque nuit : le 1er, factures du mois écoulé ; le lundi, factures de la semaine écoulée
Schedule::command('billing:invoice')->dailyAt('01:30')->withoutOverlapping();
// Livreurs actifs de chaque jour (livreurs en plus de la formule, facturés au prorata des jours)
Schedule::command('billing:couriers')->hourly()->withoutOverlapping();
Schedule::command('billing:remind')->dailyAt('08:05')->withoutOverlapping();
// Formule payante impayée après le délai de grâce : retour à la formule par défaut, à minuit (jamais en journée) ;
// chaque heure, livreurs en trop suspendus dès qu'ils n'ont plus de colis ni d'argent à remettre
Schedule::command('billing:downgrade')->dailyAt('00:10')->withoutOverlapping();
Schedule::command('billing:downgrade --pending')->hourlyAt(40)->withoutOverlapping();
// Fonctionnalités offertes ou coupées par la console : fin à la date prévue, rappel trois jours avant la fin d'une offre
Schedule::command('features:expire')->hourlyAt(10)->withoutOverlapping();
// Accès WhatsApp du bouton « Connecter WhatsApp » (60 jours) : relais par la plateforme ou alerte avant l'échéance
Schedule::command('whatsapp:tokens')->dailyAt('08:15')->withoutOverlapping();
// Numéro officiel de Jibiat : supprimé ou retiré chez Meta, la console le signale dans l'heure
Schedule::command('whatsapp:verify')->hourlyAt(25)->withoutOverlapping();
// Modèles WhatsApp ajoutés depuis la connexion du numéro : soumis à Meta chaque nuit, état relu
Schedule::command('whatsapp:templates')->dailyAt('04:20')->withoutOverlapping();
Schedule::command('model:prune', ['--model' => [IdempotencyKey::class, WebhookDelivery::class, CourierLocation::class]])->daily();
// Certificats HTTPS (plateforme et domaines personnalisés) : alerte avant expiration (console › Santé)
Schedule::command('platform:certificates')->dailyAt('04:30')->withoutOverlapping();
// Tâches en échec gardées 30 jours
Schedule::command('queue:prune-failed --hours=720')->dailyAt('04:40');
// Cloche : anciennes notifications supprimées chaque nuit
Schedule::command('notifications:prune')->dailyAt('03:40')->withoutOverlapping();
Schedule::command('field-reports:remind')->everyMinute()->withoutOverlapping();
Schedule::command('parcels:overdue')->everyFifteenMinutes()->withoutOverlapping();
// Dépôts en libre-service non contrôlés depuis 24 h : confirmés ; rappel de 19 h aux livreurs qui ont des colis à rendre
Schedule::command('parcels:depot')->everyFifteenMinutes()->withoutOverlapping();
// Argent gardé trop longtemps par un livreur : caisse prévenue, rappel au livreur (une fois par jour)
Schedule::command('cash:held')->hourlyAt(5)->between('7:00', '21:00')->withoutOverlapping();
// Caisse pas clôturée à l'heure choisie par l'entreprise : rappel aux responsables (une fois par jour)
Schedule::command('cash:close-reminder')->everyFifteenMinutes()->withoutOverlapping();
// Courses sans livreur de ramassage ou de livraison au-delà du délai de l'entreprise
Schedule::command('orders:unassigned')->everyMinute()->withoutOverlapping();
// Livreurs libres ou bientôt libres avec des ramassages près d'eux : mission ramassage possible
Schedule::command('couriers:available')->everyMinute()->withoutOverlapping();
// Disponibilité en direct : webhook aux e-commerçants quand le niveau près de leur lieu de ramassage change
Schedule::command('availability:notify')->everyMinute()->withoutOverlapping();
// Colis gardés par le livreur après une mission ramassage : leur livraison lui est confiée le jour prévu
// Planning des livreurs : rattrapage de l'assignation automatique, message du matin
Schedule::command('assignments:auto')->everyFiveMinutes()->withoutOverlapping();
// Livreur injoignable, ramassages pas commencés avant l'heure limite
Schedule::command('assignments:watch')->everyMinute()->withoutOverlapping();
// Colis pas ramassés à leur date : message du soir, WhatsApp de relais, rappel ou report du matin
Schedule::command('orders:reschedule')->everyMinute()->withoutOverlapping();
Schedule::command('couriers:planning-digest')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('parcels:kept-deliveries')->everyFifteenMinutes()->withoutOverlapping();
// Confirmation du client : annonce de la livraison du jour et choix du paiement, à partir de l'heure de chaque entreprise
Schedule::command('orders:payment-choice')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('orders:due-today')->dailyAt('06:50')->withoutOverlapping();
// Papiers des véhicules et permis des livreurs : rappel 15 jours avant la fin, puis le jour même
Schedule::command('vehicles:documents')->dailyAt('07:40')->withoutOverlapping();
// Cartes Membre Premium Jibiat Marchand : état relu chez Jibiat Marchand, carte automatique aux marchands qui y ont droit
Schedule::command('premium:award')->dailyAt('10:20')->withoutOverlapping();
// Bilan des niveaux Premium le 1er du mois
Schedule::command('premium:levels')->monthlyOn(1, '07:40')->withoutOverlapping();
// Jibiat IA : fins d'essai, arrêts en fin de mois, alertes de volume
Schedule::command('ai:review')->dailyAt('08:10')->withoutOverlapping();
// Comptes supprimés depuis le profil : données personnelles effacées 30 jours après la demande
Schedule::command('accounts:erase-deleted')->dailyAt('03:40')->withoutOverlapping();

// E-commerçants qui annulent beaucoup (taux sur 7 jours au-dessus du seuil de l'entreprise) : alerte une fois par jour
Schedule::call(fn () => Company::query()->get()->filter->isActive()
    ->each(fn (Company $company) => app(Cancellations::class)->alertMerchantRates($company)))
    ->dailyAt('09:05')->name('cancellations:merchant-rates')->withoutOverlapping();

// Arrivages annoncés pour un jour passé, pas encore reçus : les agents de dépôt sont prévenus une fois, le matin
Schedule::call(fn () => app(StockArrivals::class)->notifyLate())->name('stock-arrivals-late')->dailyAt('07:40')->withoutOverlapping();
