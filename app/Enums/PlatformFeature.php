<?php

namespace App\Enums;

/**
 * Fonctionnalités du catalogue (console › Fonctionnalités). Trois sortes : les modules, inclus ou non selon la formule
 * de l'entreprise ; les fonctionnalités de base, ouvertes à toutes ; celles sur autorisation, accordées par Jibiat
 * entreprise par entreprise.
 */
enum PlatformFeature: string
{
    case WhatsAppBot = 'whatsapp_bot';
    case Api = 'api';
    case Stock = 'stock';
    case Shop = 'shop';
    case AdvancedStats = 'advanced_stats';
    case CustomDomain = 'custom_domain';
    case Automation = 'automation';
    case ClientConfirmation = 'client_confirmation';
    case CallProof = 'call_proof';
    case DoorPayment = 'door_payment';
    case CourierWatch = 'courier_watch';
    case LiveAvailability = 'live_availability';
    // Détail de l'assignation automatique et du paiement à la porte : chaque ligne suit son module, sauf réglage
    // propre (formule, exception de la console, interrupteur général)
    case AutoPickup = 'auto_pickup';
    case AutoDelivery = 'auto_delivery';
    case ReturnTrips = 'return_trips';
    case DoorWave = 'door_wave';
    case DoorOrange = 'door_orange';
    // Ouvertes à toutes les entreprises, sauf décision de Jibiat ou formule qui les retire
    case Relays = 'relays';
    case OrderImport = 'order_import';
    case MerchantSignup = 'merchant_signup';
    case DayAdvice = 'day_advice';
    // Produits Jibiat : ouverts à toutes les entreprises (base), ou accordés une par une (QR code)
    case JibiatAi = 'jibiat_ai';
    case Live = 'live';
    case PremiumCards = 'premium_cards';
    case Directory = 'directory';
    case Legacy = 'legacy';
    case WhatsAppQr = 'whatsapp_qr';
    // Espace propre à l'entreprise pour ses e-commerçants (site et application Android) ; sans lui : Jibiat Marchand
    case MerchantSpace = 'merchant_space';

    /** Module : selon la formule (sans formule tout, à la course livrée selon le Pro) */
    public const MODULE = 'module';

    /** De base : ouverte à toutes les entreprises, sauf décision de Jibiat */
    public const BASE = 'base';

    /** Sur autorisation : fermée, sauf pour les entreprises à qui Jibiat l'accorde */
    public const GRANT = 'grant';

    public function tier(): string
    {
        return match ($this) {
            self::JibiatAi, self::Live, self::PremiumCards, self::Directory, self::Legacy,
            self::Relays, self::OrderImport, self::MerchantSignup, self::DayAdvice => self::BASE,
            self::WhatsAppQr, self::MerchantSpace => self::GRANT,
            default => self::MODULE,
        };
    }

    /** Module dont cette ligne est le détail (elle le suit, sauf réglage propre) */
    public function parent(): ?self
    {
        return match ($this) {
            self::AutoPickup, self::AutoDelivery, self::ReturnTrips => self::Automation,
            self::DoorWave, self::DoorOrange => self::DoorPayment,
            default => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::WhatsAppBot => 'Commandes par WhatsApp',
            self::Api => 'API et webhooks',
            self::Stock => 'Stock et entrepôt',
            self::Shop => 'Boutiques en ligne des marchands',
            self::AdvancedStats => 'Statistiques avancées',
            self::CustomDomain => 'Domaine personnalisé',
            self::Automation => 'Assignation automatique',
            self::ClientConfirmation => 'Confirmation du client',
            self::CallProof => 'Preuve d\'appel',
            self::DoorPayment => 'Paiement à la porte (Wave, Orange Money)',
            self::CourierWatch => 'Surveillance des livreurs',
            self::LiveAvailability => 'Disponibilité en direct pour les e-commerçants',
            self::AutoPickup => 'Ramassages confiés seuls',
            self::AutoDelivery => 'Livraisons du jour confiées seules',
            self::ReturnTrips => 'Chemin retour',
            self::DoorWave => 'Wave à la porte',
            self::DoorOrange => 'Orange Money à la porte',
            self::MerchantSpace => 'Espace e-commerçant de l\'entreprise',
            self::Relays => 'Points relais',
            self::OrderImport => 'Import de courses',
            self::MerchantSignup => 'Inscription en ligne des marchands',
            self::DayAdvice => 'Conseil d\'ouverture et de fermeture de la journée',
            self::JibiatAi => 'Jibiat IA',
            self::Live => 'Outil live',
            self::PremiumCards => 'Cartes Premium Jibiat Marchand',
            self::Directory => 'Annuaire des entreprises',
            self::Legacy => 'Reprise de l\'ancienne application',
            self::WhatsAppQr => 'WhatsApp par QR code',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::WhatsAppBot => 'Les marchands créent leurs courses en écrivant au numéro WhatsApp de l\'entreprise.',
            self::Api => 'Clés d\'API et webhooks pour relier les sites des marchands (WooCommerce…).',
            self::Stock => 'Produits des marchands stockés à l\'entrepôt, mouvements et facturation du stockage.',
            self::Shop => 'Page de commande publique de chaque marchand (catalogue, panier, livraison).',
            self::AdvancedStats => 'Statistiques par zone et finances (revenus, dépenses, marge), export des tableaux vers Excel.',
            self::CustomDomain => 'L\'entreprise utilise sa propre adresse (ex. livraison.son-entreprise.ci) pour son espace, ses marchands, ses livreurs et ses liens de suivi.',
            self::Automation => 'Les ramassages et les livraisons sont confiés seuls au bon livreur (planning, zones, charge), avec passage au remplaçant quand il ne répond pas.',
            self::ClientConfirmation => 'Le matin, chaque client reçoit un WhatsApp qui annonce sa livraison et lui demande comment il paiera (mobile money ou espèces) ; sa réponse s\'affiche chez le livreur.',
            self::CallProof => 'Les appels du livreur au client sont notés sur la course ; l\'application Android relit le journal du téléphone (heure et durée réelles) : un client « injoignable » a-t-il vraiment été appelé ?',
            self::DoorPayment => 'Le client paie l\'agence par Wave (QR code) ou Orange Money ; le paiement est confirmé tout seul par la notification de Wave Business ou le SMS d\'Orange Money, et validé d\'office à la caisse.',
            self::CourierWatch => 'Statistiques › Surveillance : pour chaque livreur, les clients dits injoignables sans appel, les paiements mobile money reçus sur son téléphone, les écarts de caisse et les avis, avec des signaux à traiter.',
            self::LiveAvailability => 'Pendant la saisie d\'une course, les e-commerçants (Jibiat Marchand, annuaire) voient vos livreurs libres près de leur point de ramassage et ceux qui rentrent par le chemin retour, sans nom ni position : vous êtes suggérée quand vous pouvez ramasser tout de suite.',
            self::AutoPickup => 'Les ramassages sont confiés seuls selon le planning des livreurs, leurs zones et leur charge.',
            self::AutoDelivery => 'Les livraisons du jour même sont confiées seules, avec passage au remplaçant quand le livreur ne répond pas.',
            self::ReturnTrips => 'En fin de tournée, les colis qui vont vers les communes retour du livreur lui sont confiés sur son trajet.',
            self::DoorWave => 'Paiement à la porte par le QR code du compte Wave de l\'agence.',
            self::DoorOrange => 'Paiement à la porte vers le numéro Orange Money de l\'agence, confirmé par le SMS reçu.',
            self::MerchantSpace => 'Les e-commerçants utilisent le site et l\'application Android au nom de l\'entreprise. Coupé : ils passent par Jibiat Marchand, relié à l\'entreprise.',
            self::Relays => 'Un colis passe d\'un livreur à l\'autre dans un point relais, avec dépôt et retrait tracés.',
            self::OrderImport => 'Création de nombreuses courses d\'un coup depuis un fichier.',
            self::MerchantSignup => 'Les marchands créent eux-mêmes leur compte depuis la page de l\'entreprise.',
            self::DayAdvice => 'Conseil d\'ouvrir ou de fermer la journée selon les livreurs présents et la charge.',
            self::JibiatAi => 'L\'assistant Jibiat IA, dans la limite des points de la formule (prix et plafonds dans Jibiat IA).',
            self::Live => 'Les marchands de l\'entreprise vendent en direct avec l\'outil live (offre et packs dans Outil live).',
            self::PremiumCards => 'L\'entreprise offre des cartes Membre Premium Jibiat Marchand à ses meilleurs marchands (quotas dans Cartes Premium).',
            self::Directory => 'L\'entreprise peut paraître dans l\'annuaire des entreprises de livraison (jibiat.com et Jibiat Marchand).',
            self::Legacy => 'Les menus de la reprise restent visibles pour les entreprises qui ont repris leur ancienne application (anciennes adresses comprises).',
            self::WhatsAppQr => 'Connexion non officielle du numéro WhatsApp, comme WhatsApp Web. Coupée : le numéro relié par QR code est déconnecté.',
        };
    }

    /** Famille du catalogue (console › Fonctionnalités) */
    public function family(): string
    {
        return match ($this) {
            self::WhatsAppBot, self::Api, self::Shop, self::OrderImport, self::MerchantSignup => 'Commandes et saisie',
            self::Automation, self::AutoPickup, self::AutoDelivery, self::ReturnTrips, self::CallProof, self::CourierWatch,
            self::Relays, self::DayAdvice, self::LiveAvailability => 'Terrain et livreurs',
            self::ClientConfirmation, self::DoorPayment, self::DoorWave, self::DoorOrange => 'Clients et paiement',
            self::Stock, self::AdvancedStats, self::CustomDomain => 'Entrepôt, pilotage et marque',
            self::JibiatAi, self::Live, self::PremiumCards, self::Directory, self::Legacy, self::WhatsAppQr, self::MerchantSpace => 'Produits Jibiat',
        };
    }

    /**
     * Modules des formules.
     *
     * @return list<self>
     */
    public static function modules(): array
    {
        return array_values(array_filter(self::cases(), fn (self $f) => $f->tier() === self::MODULE));
    }

    /**
     * Clés des modules d'une formule complète (sans le détail, qui suit son module).
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(array_filter(self::modules(), fn (self $f) => $f->parent() === null), 'value');
    }
}
