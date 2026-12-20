# Vidéo « Deux colis, ça compte aussi » : le stock chez le livreur, et Jibiat Marchand

Vidéo pour les e-commerçants qui vendent peu chaque jour. D'abord un conseil, sans marque : déposer son stock chez son
entreprise de livraison (plus de ramassage, plus de retour à payer). Ensuite l'offre : Jibiat Marchand (annuaire des
entreprises qui utilisent Jibiat, connexion en un clic, assistant qui répond aux clients et prend les commandes) et
les entreprises de livraison qui utilisent Jibiat.

Format 9:16, environ 1 min 45 (et une version de 30 s). Les scènes de vie viennent de 12 images générées ; les
écrans réels se filment en préproduction, jamais en production.

## Préparer le tournage (préproduction)

1. **Jibiat** (serveur de préproduction) : `php artisan demo:stockage`. La commande crée ou remet en place :
   - trois entreprises dans l'annuaire, avec 90 jours d'historique pour que leurs chiffres s'affichent (il en faut
     20 courses arrivées au bout) : **Baobab Express** (140 courses, 94 % livrées, prix de départ 1 000 F),
     **Lagune Colis** (85, 90 %, 1 250 F), **Sika Livraison** (60, 88 %, 1 500 F). Inscriptions des e-commerçants
     ouvertes, commandes validées sans l'équipe ;
   - chez Baobab Express : l'entrepôt **Entrepôt Baobab — Marcory**, l'agent de dépôt Mariam Bamba, les livreurs
     Koffi Yao et Awa Koné, l'e-commerçante **Aminata Mode** et son stock (robe wax ×20, ensemble pagne ×12, sac en
     raphia ×15, boucles d'oreilles ×30), son contrat de stockage (300 F par commande préparée) et quatre commandes
     préparées à l'entrepôt : une livrée, une en livraison (Koffi), une **remise en stock** (client injoignable), une
     à préparer.
   - `php artisan demo:stockage --commandes=3` ajoute trois commandes d'Aminata Mode à préparer (pour refilmer la
     préparation).

   Une adresse déjà prise par une vraie entreprise n'est jamais reprise (la commande s'arrête). Aucun message ne part :
   les destinataires ont des numéros fictifs (+225 07 99 00 xx xx) et les entreprises ne préviennent personne.
2. **Jibiat Marchand** (serveur de préproduction) : `php artisan demo:stockage`. Elle crée la boutique **Aminata
   Mode** (`aminata-mode`) : les mêmes articles et références qu'à l'entrepôt, l'assistant des réponses allumé, les
   commandes confirmées confiées d'elles-mêmes à la livraison, et une conversation WhatsApp de Prisca Amon (prix,
   frais de livraison, commande à confirmer).
3. À vérifier une fois sur la préproduction de Jibiat Marchand : `DELIVERY_APP_DIRECTORY_URL` pointe sur l'annuaire
   de la préproduction de Jibiat (`https://preprod.jibiat.com/api/public/directory`) et son domaine est dans
   `DELIVERY_APP_DOMAINS` ; dans la console de Jibiat, l'annuaire et l'inscription des e-commerçants sont allumés.
4. Rien à faire pour les logos : `demo:stockage` pose un logo de démonstration à chacune des trois entreprises
   (`resources/demo/logos/`), avec les couleurs de l'application assorties.

### Comptes (mot de passe `password`)

| Application | Compte | Identifiant |
| --- | --- | --- |
| Jibiat | Administrateur Baobab Express (`/admin`) | `0711000110` |
| Jibiat | Administrateur Lagune Colis, Sika Livraison | `0711000120`, `0711000130` |
| Jibiat | Agent de dépôt Mariam Bamba (`/admin`) | `0711000141` |
| Jibiat | Livreur Koffi Yao (`/livreur`) | `0711000142` |
| Jibiat | Livreuse Awa Koné (`/livreur`) | `0711000143` |
| Jibiat | E-commerçante Aminata Mode (`/`) | `0511000101` |
| Jibiat Marchand | Propriétaire d'Aminata Mode (`/gestion`) | `+2250799009901` |

La commande affiche le tableau exact des comptes à la fin.

## Écrans à filmer

Dans l'ordre du montage. Les images 1 à 12 sont les scènes de vie.

| Moment | Application | Écran |
| --- | --- | --- |
| Conseil : le stock déposé (image 7) | Jibiat, admin Baobab Express | Stock : les articles d'Aminata Mode à l'entrepôt de Marcory ; le contrat de stockage |
| Préparé sur place (image 8) | Jibiat, agent de dépôt | Courses › À préparer : la commande des boucles d'oreilles, « Préparé au dépôt » |
| Il part tout de suite (image 9) | Jibiat, application de Koffi | La livraison du sac en raphia en cours |
| Retour sur l'étagère (image 10) | Jibiat, admin | La course de l'ensemble pagne : « Remis en stock », et le stock revenu à 12 |
| Annuaire | Jibiat Marchand | Livraisons › Entreprises de livraison : Baobab Express, Lagune Colis, Sika Livraison avec colis livrés, taux de réussite, délai, prix |
| Connexion en un clic | Jibiat Marchand → Jibiat | « Connecter » sur Baobab Express, connexion d'Aminata (`0511000101`), « Autoriser », retour connecté |
| Assistant (image 11) | Jibiat Marchand | Messages : la conversation de Prisca Amon, les réponses de l'assistant, la commande à confirmer |
| Suivi | Jibiat Marchand | La commande confirmée : expédition confiée à Baobab Express, puis ses étapes |

### Après la connexion : la commande qui part de l'entrepôt

1. Dans Jibiat Marchand, Livraisons › Entreprises de livraison › Baobab Express : rattacher l'entrepôt de Marcory au
   stock de la boutique (stock chez l'entreprise) ; les articles se reconnaissent à leur référence (`AM-…`).
2. Confirmer la commande de Prisca Amon : en mode automatique, l'expédition part chez Baobab Express, depuis
   l'entrepôt.
3. Côté Jibiat, la course arrive dans « À préparer » ; l'agent de dépôt la prépare, l'administrateur la confie à
   Koffi : le suivi avance dans Jibiat Marchand.

### Une vraie conversation (recommandé)

La conversation créée par la commande sert à avoir l'écran prêt. Pour filmer l'assistant qui répond vraiment : relier
un numéro WhatsApp de test à la boutique (Messages › WhatsApp), vérifier que l'assistant IA est allumé pour elle dans
la console, puis écrire depuis un autre téléphone. La réponse arrive environ 45 secondes après le dernier message.
