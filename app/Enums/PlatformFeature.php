<?php

namespace App\Enums;

/**
 * Modules inclus ou non selon la formule d'abonnement de l'entreprise.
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
            self::DoorPayment => 'Paiement Wave à la porte',
            self::CourierWatch => 'Surveillance des livreurs',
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
            self::DoorPayment => 'Le livreur montre le QR code du compte Wave de l\'agence ; le paiement du client est confirmé tout seul par la notification de Wave Business, et validé d\'office à la caisse.',
            self::CourierWatch => 'Statistiques › Surveillance : pour chaque livreur, les clients dits injoignables sans appel, les paiements mobile money reçus sur son téléphone, les écarts de caisse et les avis, avec des signaux à traiter.',
        };
    }

    /** Famille du catalogue (console › Fonctionnalités) */
    public function family(): string
    {
        return match ($this) {
            self::WhatsAppBot, self::Api, self::Shop => 'Commandes et saisie',
            self::Automation, self::CallProof, self::CourierWatch => 'Terrain et livreurs',
            self::ClientConfirmation, self::DoorPayment => 'Clients et paiement',
            self::Stock, self::AdvancedStats, self::CustomDomain => 'Entrepôt, pilotage et marque',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
