<?php

namespace App\Enums;

/**
 * Modèles WhatsApp à faire approuver par Meta (catégorie « utility », langue fr).
 * Le texte ci-dessous est celui à soumettre tel quel dans le gestionnaire WhatsApp ;
 * il sert aussi de texte pour le SMS de repli.
 */
enum WhatsAppTemplate: string
{
    case OrderConfirmed = 'course_confirmee';
    case OrderPickedUp = 'colis_recupere';
    case OutForDelivery = 'colis_en_route';
    case OrderDelivered = 'colis_livre';
    case DeliveryIncident = 'incident_livraison';
    case PayoutPaid = 'reversement_effectue';
    case ActivityReport = 'rapport_activite';
    case Shipped = 'colis_expedie';
    case ShippedRecipient = 'colis_expedie_client';
    case ManagerReport = 'point_semaine_gerant';
    case OrderConfirmedForDate = 'course_validee_date';
    case RatingRequest = 'avis_livraison';
    case PaymentMethodChanged = 'moyen_paiement_modifie';
    case PremiumCardOffered = 'carte_premium_offerte';
    case PremiumLevelReached = 'niveau_premium_atteint';
    case MerchantWelcome = 'bienvenue_marchand';
    case CashReceipt = 'versement_recu';
    case CashReminder = 'argent_a_remettre';
    case CashClosing = 'cloture_caisse';
    case RescheduleRequest = 'colis_a_reporter';
    case RescheduleReminder = 'rappel_colis_a_reporter';
    case RescheduleDone = 'colis_reportes';
    case ConnectConfirm = 'connexion_boutique_a_confirmer';
    case DeliveryToday = 'livraison_du_jour';

    public const LANGUAGE = 'fr';

    public function body(): string
    {
        return match ($this) {
            self::OrderConfirmed => 'Bonjour {{1}}, votre course {{2}} pour {{3}} est validée. Frais de livraison : {{4}}. Notre livreur passe bientôt récupérer le colis.',
            self::OrderConfirmedForDate => 'Bonjour {{1}}, votre course {{2}} pour {{3}} est validée pour une livraison le {{4}} ({{5}}). Frais de livraison : {{6}}. Notre livreur passe bientôt récupérer le colis.',
            self::OrderPickedUp => 'Bonjour {{1}}, le colis {{2}} pour {{3}} a été récupéré par notre livreur. Il sera livré prochainement.',
            self::OutForDelivery => 'Bonjour {{1}}, votre colis de {{2}} est en route. Montant à payer au livreur : {{3}}. Code de livraison à lui donner : {{4}}. Suivi du colis : {{5}} . Merci de votre confiance.',
            self::DeliveryToday => 'Bonjour {{1}}, votre colis de {{2}} vous sera livré aujourd\'hui par {{3}}. Montant à payer au livreur : {{4}}. Vous payez seulement après avoir vu le colis. Comment souhaitez-vous payer ? Répondez « Mobile money » ou « Espèces ». Merci.',
            self::OrderDelivered => 'Bonjour {{1}}, le colis {{2}} pour {{3}} a été livré. Montant encaissé : {{4}}. Merci de votre confiance.',
            self::DeliveryIncident => 'Bonjour {{1}}, incident sur le colis {{2}} pour {{3}} : {{4}}. Choisissez la suite depuis votre espace : {{5}} . Merci.',
            self::PayoutPaid => 'Bonjour {{1}}, votre reversement {{2}} de {{3}} a été effectué par {{4}}. Le détail est dans votre espace marchand. Merci.',
            self::ActivityReport => 'Bonjour {{1}}, voici votre point {{2}} : {{3}} courses, {{4}} livrées ou expédiées, {{5}} non livrées ou reportées, {{6}} retournées. Encaissé : {{7}}. Frais de livraison : {{8}}. Frais d\'expédition et autres frais : {{9}}. Net : {{10}}. Merci de votre confiance.',
            self::Shipped => 'Bonjour {{1}}, le colis {{2}} pour {{3}} a été expédié par {{4}} (ticket {{5}}). Frais d\'expédition : {{6}}, déduits de votre point. Merci.',
            self::ShippedRecipient => 'Bonjour {{1}}, votre colis de {{2}} a été expédié par {{3}} (ticket {{4}}). Récupérez-le à l\'arrivée auprès du transporteur. Merci de votre confiance.',
            self::RatingRequest => 'Bonjour {{1}}, votre colis de {{2}} a été livré par {{3}}. Comment s\'est passée la livraison ? Répondez par un chiffre de 1 (mauvais) à 5 (excellent), ou donnez votre avis ici : {{4}} . Merci !',
            self::PaymentMethodChanged => 'Bonjour {{1}}, un moyen de paiement a été {{2}} sur votre compte : {{3}}. Si ce n\'est pas vous, prévenez votre agence tout de suite. Merci.',
            self::PremiumLevelReached => 'Bonjour {{1}}, bravo ! Vous passez au niveau {{2}} chez {{3}}. Vos avantages : {{4}}. Merci de votre confiance.',
            self::PremiumCardOffered => 'Bonjour {{1}}, {{2}} vous offre la carte Membre Premium Jibiat Marchand : {{3}} mois offerts pour vendre en ligne avec votre propre boutique. Activez-la ici : {{4}} . Merci de votre confiance.',
            self::MerchantWelcome => 'Bonjour {{1}}, bienvenue chez {{2}} ! Votre course {{3}} est enregistrée : nous passons récupérer le colis. Suivez vos courses et votre argent ici (lien personnel, valable 7 jours) : {{4}} . À bientôt !',
            self::CashReceipt => 'Bonjour {{1}}, {{2}} a bien reçu votre versement {{3}} du {{4}} : {{5}} (attendu {{6}}). {{7}} Colis rendus : {{8}}. Colis gardés : {{9}}. Merci.',
            self::CashReminder => 'Bonjour {{1}}, vous avez {{2}} encaissés depuis le {{3}} à remettre à la caisse de {{4}}. Passez faire votre versement dès que possible. Merci.',
            self::CashClosing => 'Bonjour {{1}}, la caisse de {{2}} du {{3}} a été clôturée par {{4}}. Entré : {{5}}. Sorti : {{6}}. Espèces comptées : {{7}} (attendu {{8}}). {{9}} Encore chez les livreurs : {{10}}.',
            self::RescheduleRequest => 'Bonjour {{1}}, {{2}} colis prévu(s) {{3}} n\'ont pas pu être ramassés : {{4}}. Choisissez une nouvelle date ici : {{5}} , ou répondez à ce message, par exemple « tout demain » ou « 1 3 lundi ». Merci.',
            self::RescheduleReminder => 'Bonjour {{1}}, rappel : {{2}} colis attendent toujours une nouvelle date de livraison. Choisissez-la ici : {{3}} , ou répondez « tout aujourd\'hui », ou les numéros et le jour. Merci.',
            self::RescheduleDone => 'Bonjour {{1}}, nouvelle date de livraison pour {{2}} colis : {{3}}. Merci de votre confiance.',
            self::ConnectConfirm => 'Bonjour {{1}}, la boutique « {{2}} » sur Jibiat Marchand demande à confier ses colis à votre compte chez {{3}}. Si c\'est bien vous, confirmez ici : {{4}} . Sinon, refusez ou ignorez ce message : rien ne change sans votre accord.',
            self::ManagerReport => 'Bonjour {{1}}, voici le point de la semaine {{2}} pour {{3}} : {{4}} courses créées ({{5}}), {{6}} livrées, taux de livraison {{7}}. Chiffre d\'affaires : {{8}} ({{9}}). E-commerçants à relancer : {{10}}. Toutes les statistiques : {{11}} .',
        };
    }

    /**
     * Titre de la notification push quand le message part sur le téléphone du marchand.
     */
    public function notificationTitle(): string
    {
        return match ($this) {
            self::OrderConfirmed => '📋 Course validée',
            self::OrderConfirmedForDate => '📅 Course validée pour une date',
            self::OrderPickedUp => '📦 Colis récupéré',
            self::OutForDelivery => '🛵 Colis en route',
            self::DeliveryToday => '📦 Livraison aujourd\'hui',
            self::OrderDelivered => '✅ Colis livré',
            self::DeliveryIncident => '⚠️ Incident de livraison',
            self::PayoutPaid => '💰 Reversement effectué',
            self::ActivityReport => '📊 Votre point d\'activité',
            self::Shipped, self::ShippedRecipient => '🚌 Colis expédié',
            self::ManagerReport => '📊 Point de la semaine',
            self::RatingRequest => '⭐ Votre avis',
            self::PaymentMethodChanged => '🔒 Moyen de paiement modifié',
            self::PremiumLevelReached => '⭐ Nouveau niveau Premium',
            self::PremiumCardOffered => '🎁 Votre carte Membre Premium',
            self::MerchantWelcome => '👋 Bienvenue',
            self::CashReceipt => '🧾 Versement reçu',
            self::CashReminder => '💵 Argent à remettre',
            self::CashClosing => '🔒 Caisse clôturée',
            self::RescheduleRequest => '📅 Colis à reporter',
            self::RescheduleReminder => '📅 Colis à reporter (rappel)',
            self::RescheduleDone => '📅 Nouvelle date de livraison',
            self::ConnectConfirm => '🔗 Connecter votre boutique',
        };
    }

    /** À qui il s'adresse (Messages › Messages prédéfinis) : client, merchant, courier ou team */
    public function audience(): string
    {
        return match ($this) {
            self::OutForDelivery, self::ShippedRecipient, self::RatingRequest, self::DeliveryToday => 'client',
            self::CashReceipt, self::CashReminder => 'courier',
            self::CashClosing, self::ManagerReport => 'team',
            default => 'merchant',
        };
    }

    /** Nom lisible, sans emoji */
    public function title(): string
    {
        return trim((string) preg_replace('/^\S+\s+/u', '', $this->notificationTitle()));
    }

    public function description(): string
    {
        return match ($this) {
            self::OrderConfirmed => 'Au marchand, quand sa course est validée',
            self::OrderConfirmedForDate => 'Au marchand, quand sa course est validée pour un autre jour (date choisie, heure limite passée ou journée fermée)',
            self::OrderPickedUp => 'Au marchand, quand le colis est récupéré',
            self::OutForDelivery => 'Au destinataire, quand le livreur part livrer (avec le code de livraison)',
            self::OrderDelivered => 'Au marchand, quand le colis est livré',
            self::DeliveryToday => 'Au destinataire, le matin de la livraison : montant à payer et choix du paiement (boutons Mobile money ou Espèces)',
            self::DeliveryIncident => 'Au marchand, en cas d\'échec de livraison, de ramassage ou de report',
            self::PayoutPaid => 'Au marchand, quand son reversement est payé',
            self::ActivityReport => 'Au marchand, point quotidien ou hebdomadaire',
            self::Shipped => 'Au marchand, quand un colis est déposé à la gare (zone d\'expédition)',
            self::ShippedRecipient => 'Au destinataire, quand son colis est déposé à la gare',
            self::ManagerReport => 'Aux administrateurs de l\'entreprise, point de la semaine (lundi matin)',
            self::RatingRequest => 'Au destinataire, après la livraison : noter le livreur (réponse de 1 à 5 ou lien)',
            self::PaymentMethodChanged => 'Au marchand, quand un moyen de paiement est ajouté, modifié ou retiré sur son compte (sécurité)',
            self::PremiumLevelReached => 'Au marchand, quand il passe à un niveau Premium plus haut au bilan du mois (avec ses avantages)',
            self::PremiumCardOffered => 'Au marchand, quand l\'entreprise lui offre la carte Membre Premium Jibiat Marchand (avec le lien pour l\'activer)',
            self::MerchantWelcome => 'Au nouveau marchand dont le compte est créé avec sa première course (code de la course et lien pour ouvrir son espace)',
            self::CashReceipt => 'Au livreur, quand la caisse reçoit son versement (reçu : montant, écart, colis rendus et gardés)',
            self::CashReminder => 'Au livreur, quand il garde l\'argent encaissé trop longtemps ou au-delà du plafond de l\'entreprise',
            self::CashClosing => 'Aux administrateurs de l\'entreprise, résumé de la clôture de la caisse du jour',
            self::RescheduleRequest => 'Au marchand, quand des colis n\'ont pas pu être ramassés à leur date : choisir une nouvelle date (message du soir ou demande du dispatch)',
            self::RescheduleReminder => 'Au marchand, rappel le matin quand il n\'a pas encore choisi la nouvelle date de ses colis',
            self::RescheduleDone => 'Au marchand, quand l\'agence donne elle-même une nouvelle date à ses colis pas ramassés',
            self::ConnectConfirm => 'Au marchand déjà client, quand sa boutique Jibiat Marchand demande à se connecter à son compte (lien pour confirmer ou refuser)',
        };
    }

    /**
     * Exemples demandés par Meta lors de la soumission.
     *
     * @return list<string>
     */
    public function example(): array
    {
        return match ($this) {
            self::OrderConfirmed => ['Boutique Chic', 'LV-7K2M-9PQX', 'Awa Koné (Yopougon)', '1 500 F'],
            self::OrderConfirmedForDate => ['Boutique Chic', 'LV-7K2M-9PQX', 'Awa Koné (Yopougon)', 'mardi 21/10', 'livraisons du jour closes depuis 16:00', '1 500 F'],
            self::OrderPickedUp => ['Boutique Chic', 'LV-7K2M-9PQX', 'Awa Koné (Yopougon)'],
            self::OutForDelivery => ['Awa', 'Boutique Chic', '13 500 F', '4821', 'https://exemple.ci/suivi/LV-7K2M-9PQX'],
            self::OrderDelivered => ['Boutique Chic', 'LV-7K2M-9PQX', 'Awa Koné (Yopougon)', '13 500 F'],
            self::DeliveryToday => ['Awa', 'Boutique Chic', 'Abidjan Express', '13 500 F'],
            self::DeliveryIncident => ['Boutique Chic', 'LV-7K2M-9PQX', 'Awa Koné (Yopougon)', 'Client injoignable', 'https://exemple.ci/marchand/courses/12'],
            self::PayoutPaid => ['Boutique Chic', 'RV-2610-0004', '154 000 F', 'Wave'],
            self::ActivityReport => ['Boutique Chic', 'du 08/10/2026', '24', '20', '3', '1', '310 000 F', '36 000 F', '6 000 F', '268 000 F'],
            self::Shipped => ['Boutique Chic', 'LV-7K2M-9PQX', 'Awa Koné (Bouaké)', 'UTB Adjamé', 'A-15234', '3 000 F'],
            self::ShippedRecipient => ['Awa', 'Boutique Chic', 'UTB Adjamé', 'A-15234'],
            self::RatingRequest => ['Awa', 'Boutique Chic', 'Koffi', 'https://exemple.ci/avis/Xk29aLm4'],
            self::PaymentMethodChanged => ['Boutique Chic', 'ajouté', 'Wave 07 09 98 08 85'],
            self::PremiumLevelReached => ['Boutique Chic', 'Or', 'Rapide Express', '−10 % sur chaque livraison, ramassage en priorité'],
            self::PremiumCardOffered => ['Boutique Chic', 'Rapide Express', '6', 'https://jibiat-marchand.com/cle/K7M4Q2XP'],
            self::MerchantWelcome => ['Boutique Chic', 'Rapide Express', 'LV-7K2M-9PQX', 'https://rapide.jibiat.com/invitation/K7M4Q2XP'],
            self::CashReceipt => ['Koffi', 'Rapide Express', 'VR-261030-0042', '30/10 à 17:40', '118 000 F', '120 000 F', 'Écart de 2 000 F retenu sur votre paie.', '2', '1'],
            self::CashReminder => ['Koffi', '342 000 F', '28/10 à 16:00', 'Rapide Express'],
            self::CashClosing => ['Awa', 'Rapide Express', '30/10', 'Mariam', '612 000 F', '438 500 F', '153 500 F', '155 500 F', 'Écart : −2 000 F (monnaie rendue à un livreur).', '128 000 F'],
            self::RescheduleRequest => ['Boutique Chic', '3', 'aujourd\'hui', '1) LV-7K2M-9PQX Awa K. (Yopougon) ; 2) LV-3QX8-K2LM Yao B. (Cocody) ; 3) LV-9TQ4-R2KD Koné A. (Plateau)', 'https://rapide.jibiat.com/reporter/K7PQ2xZ8'],
            self::RescheduleReminder => ['Boutique Chic', '2', 'https://rapide.jibiat.com/reporter/K7PQ2xZ8'],
            self::RescheduleDone => ['Boutique Chic', '2', 'LV-7K2M-9PQX le ven. 6 nov. ; LV-3QX8-K2LM le lun. 9 nov.'],
            self::ConnectConfirm => ['Awa', 'Awa Mode', 'Rapide Express', 'https://rapide.jibiat.com/marchand/confirmer-connexion/12?signature=abc'],
            self::ManagerReport => ['Awa', 'du 05/10 au 11/10', 'Rapide Express', '312', '+12 %', '287', '94 %', '430 500 F', '+8 %', '3', 'https://exemple.ci/admin/statistiques'],
        };
    }

    public function parameterCount(): int
    {
        return count($this->example());
    }

    /**
     * Boutons de réponse rapide du modèle (WhatsApp officiel) : la réponse arrive comme un message portant ce texte.
     * Par QR code, le message part en texte : la personne répond par les mêmes mots.
     *
     * @return list<string>
     */
    public function buttons(): array
    {
        return match ($this) {
            self::DeliveryToday => ['Mobile money', 'Espèces'],
            default => [],
        };
    }

    /**
     * Texte final, paramètres remplacés.
     *
     * @param  list<string>  $params
     */
    public function render(array $params): string
    {
        return preg_replace_callback('/\{\{(\d+)\}\}/', fn ($m) => $params[(int) $m[1] - 1] ?? '', $this->body());
    }
}
