# Annuaire des entreprises de livraison et connexion en un clic

Objectif : les e-commerçants trouvent une entreprise de livraison fiable, et les entreprises de livraison trouvent
de nouveaux clients. Contrat partagé avec Jibiat Marchand : `habibou84/socle`, schémas `directory` et `connect-token`.

## Annuaire

- Toute entreprise y figure d'office dès qu'elle a des zones et des tarifs ; elle peut s'en retirer dans Réglages ›
  E-commerçants › « Figurer dans l'annuaire », et y écrit sa phrase de présentation. Son lien d'invitation ne dépend
  pas de l'annuaire.
- Ouvert à toutes les formules : la clé remise à Jibiat Marchand par la connexion en un clic (`api_keys.client`) ouvre l'API publique et les webhooks même sans le module Intégrations ; les clés créées à la main restent réservées à ce module.
- Publié sur `jibiat.com/annuaire` et en JSON sur `GET https://jibiat.com/api/public/directory` (lu par Jibiat Marchand).
- Chiffres calculés par l'application sur 90 jours, hors courses d'essai : colis livrés, part de réussite
  (livrés / livrés + retours + perdus), délai moyen entre l'enregistrement et la livraison. Masqués sous 20 courses.
- Prix de départ : plus petit prix de la grille de tarifs par défaut. Mise à jour toutes les 10 minutes, aussitôt
  après une modification de la fiche.

## Connexion en un clic (Jibiat Marchand)

1. Dans Jibiat Marchand, l'e-commerçant choisit une entreprise et touche « Connecter ».
2. Il arrive sur `{entreprise}.jibiat.com/marchand/connecter` :
   - déjà client : il se connecte puis touche « Autoriser » ;
   - inscriptions ouvertes : il crée son compte, puis autorise ;
   - inscriptions fermées : il envoie une demande d'ouverture de compte.
3. Jibiat Marchand reçoit un code à usage unique (10 minutes, PKCE) et l'échange contre une clé `lv_…` ; il crée
   lui-même son adresse webhook. Le marchand ne copie jamais de clé.

Applications autorisées et adresses de retour : `config/connect.php` (`CONNECT_JIBIAT_MARCHAND_HOSTS`, par défaut
`jibiat-marchand.com,*.jibiat-marchand.com`), ou la console (voir « Liaison avec Jibiat Marchand »). L'accès se coupe en supprimant la clé dans Profil › Intégrations.

## Demandes d'ouverture de compte

- Arrivent dans E-commerçants (encadré « nouveaux clients potentiels ») et dans la cloche de l'équipe qui gère les e-commerçants.
- Accepter crée la boutique et le compte du gérant avec le mot de passe qu'il a choisi ; il peut se connecter aussitôt
  et relancer « Connecter » depuis Jibiat Marchand. Refuser clôt la demande. Le mot de passe haché est effacé dans les deux cas.

## Inviter ses e-commerçants sur Jibiat Marchand (contrat 1.25)

- **Le lien** : `https://jibiat-marchand.com/creer-ma-boutique?partenaire=<identifiant de l'entreprise>` (adresse de
  Jibiat Marchand réglable par `JIBIAT_MARCHAND_URL`), et son lien court `{entreprise}.jibiat.com/inviter`, qui y
  renvoie. Il marche pour toute entreprise active, **dans l'annuaire ou non** : Jibiat Marchand lit sa fiche courte
  sur `GET https://jibiat.com/api/public/directory/{slug}` (`directory-company`).
- **Toujours sous la main** : bouton « Inviter un e-commerçant » du menu de l'équipe (en-tête sur téléphone), pour
  tous ceux qui voient les e-commerçants. Numéro saisi → WhatsApp s'ouvre sur sa conversation, message prêt ; sinon
  copie, partage du téléphone ou QR code à montrer au ramassage. Aussi dans E-commerçants et Réglages clients.
- **Relié sans validation** : dès que la boutique est créée avec le lien, Jibiat Marchand envoie la connexion directe
  avec `invited` à `true`. Le compte est ouvert tout de suite, même avec les inscriptions sur demande, et un numéro
  déjà client est rattaché sans confirmation sur WhatsApp. L'équipe reçoit « X vous a rejoint sur Jibiat Marchand ».
  Seuls refus : le numéro d'un membre de l'équipe, un compte que l'entreprise a suspendu.
- **Mois d'essai en plus** pour l'e-commerçant invité, et l'entreprise reste son entreprise attitrée.
- **Part de l'abonnement** : décidée dans la console de Jibiat Marchand (Parrainage), qui peut la verser ou la
  couper. Jibiat la lit sur `GET {API de Jibiat Marchand}/api/partners/v1/referral-terms` (`ReferralTerms`, gardée
  dix minutes ; injoignable, la dernière réponse sert, puis `JIBIAT_MARCHAND_REFERRAL_RATE` et
  `JIBIAT_MARCHAND_REFERRAL_MONTHS`). Coupée : plus aucune phrase ni chiffre d'argent côté entreprise, sauf des parts
  déjà gagnées, qui restent dues.

## Tarifs visibles avant la connexion et point de départ (contrat 1.24)

- **Tarifs publics** : `GET /api/public/directory/{slug}/tariffs?pickup_place=…` (adresse de la plateforme, sans clé)
  donne les prix de la grille par défaut depuis un point de départ ; une boutique les lit dans Jibiat Marchand avant
  de se connecter. Après la connexion, `GET /api/public/v1/tariffs` donne ses propres prix. Service : `TariffList`
  (mêmes prix que `PricingService`, une ligne par commune, plus les quartiers dont le prix diffère).
- **Tarifs non définis** (grille sans trajet, sans groupe et sans prix de base) : la boutique peut « Demander les
  tarifs » (`POST /api/public/connect/direct/tariff-requests`, signée). L'agence reçoit une notification
  (`TariffsRequested`), une fois par jour au plus pour la même boutique.
- **Point de départ** : une entreprise qui ne ramasse pas au lieu de départ (zone absente, ou ramassage coupé) n'est
  pas proposée : `pickup_covered` à `false` dans les devis de l'annuaire, `422` sur `pickup_place` pour un devis ou
  une course.

## Liaison avec Jibiat Marchand (console)

Console › Réglages › **Liaison avec Jibiat Marchand** (Propriétaire seulement) règle, sans toucher au fichier `.env` :

| Réglage | Variable du fichier `.env` | Sert à |
|---|---|---|
| Secret des cartes Membre Premium | `JIBIAT_PREMIUM_SECRET` | Signer les cartes Premium envoyées à Jibiat Marchand |
| Secret de la connexion directe | `CONNECT_JIBIAT_MARCHAND_SECRET` | Signer les demandes de connexion, dans les deux sens |
| Site de Jibiat Marchand | `JIBIAT_MARCHAND_URL` | Lien d'invitation des e-commerçants |
| API de Jibiat Marchand | `JIBIAT_MARCHAND_API_URL` | Envoi des cartes Premium et des décisions de connexion |
| Domaines de retour | `CONNECT_JIBIAT_MARCHAND_HOSTS` | Retour de la connexion en un clic |

- La valeur de la console l'emporte ; sans valeur dans la console, celle du fichier `.env` sert.
- Un secret est gardé chiffré avec `APP_KEY`, n'est jamais réaffiché et n'est pas écrit dans le Journal. Si `APP_KEY`
  change, il faut le saisir de nouveau.
- Chaque secret doit être le même dans la console de Jibiat Marchand (Réglages › Liaison avec Jibiat) : les deux
  consoles affichent une **empreinte** (8 caractères), identique quand les secrets sont identiques.
- « Créer un secret » tire 64 caractères au hasard dans le navigateur : le copier, l'enregistrer, puis le coller dans
  l'autre console.
