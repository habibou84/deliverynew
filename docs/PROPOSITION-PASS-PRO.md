# Proposition : les formules payées à la période (Pass Pro)

> Statut : **proposition validée dans ses grandes lignes, rien n'est encore codé.** Aucune entreprise réelle n'utilise
> encore la facturation : pas de reprise des abonnements ni des soldes « à la course livrée », on remplace directement.

## En bref

On garde **les formules d'abonnement existantes** (console › Formules) et on change **la façon de les payer** :

- **Gratuit** : une formule à part, éditée dans la console comme les autres, avec **un nombre maximum de livreurs** et
  **un nombre maximum de courses par mois**. C'est ce qui s'applique quand aucune formule payée n'est en cours.
- **Une formule payée pour 7, 30 ou 90 jours** à partir du jour du paiement (le « Pass Pro ») : les modules de la
  formule, ses livreurs, ses points Jibiat IA, ses options. Tout est **payé d'avance** : pas de facture après coup, pas
  de dette, pas de solde de courses.
- À la fin de la période, **la formule s'arrête à minuit** et l'entreprise repasse au Gratuit.
- Livreurs au-delà de la formule : **achetés tout de suite, au prorata des jours restants du pass**, au prix fixé dans
  la formule.
- Essai offert à l'inscription : **14 jours de la formule Pro**.

Disparaissent : le mode « à la course livrée » (`DeliveryBilling`, packs de courses Pro, débit à chaque livraison) et,
dans l'abonnement, la facture émise d'avance au rythme du calendrier, la restriction pour facture impayée, les courses
comprises, le dépassement et les packs de courses.

## La formule Gratuit

- Une formule marquée **« Gratuit »** dans la console (une seule ; nouvelle colonne `plans.is_free`), prix 0, jamais
  vendue en pass. Elle s'édite dans le même éditeur que les autres (`views/console/Plans.vue`) :
  - **livreurs actifs maximum** (`max_couriers`, existant) ;
  - **courses maximum par mois** (nouvelle colonne `plans.max_monthly_orders`, vide = sans limite) ;
  - modules compris ou retirés (`features`, `features_off`, existants ; par défaut : fonctionnalités de base seulement) ;
  - points Jibiat IA (`ai_points`, existant ; par défaut 0).
- **Courses par mois** : courses créées dans le mois civil (fuseau de l'entreprise), hors courses supprimées.
  - Alertes aux administrateurs à 80 % et 100 %.
  - Limite atteinte : la création de nouvelles courses est refusée avec « Courses du mois de la formule Gratuit
    épuisées : prenez une formule dans « Mon abonnement » ». Côté e-commerçant (et API publique, donc Jibiat Marchand) :
    « La création de courses est momentanément suspendue. Contactez votre entreprise de livraison. » C'est le refus
    qui existe déjà dans `OrderService::create` pour les courses épuisées ; Jibiat Marchand affiche déjà le message
    d'une réponse 422, sans changement de contrat.
  - Les courses déjà créées continuent normalement (ramassage, livraison, caisse) : seule la création est limitée.
  - Un pass payé débloque tout de suite.
- **Livreurs** : au-delà de la limite, l'activation d'un livreur de plus est refusée (`Subscription::ensureCourierRoom`,
  existant) avec « La formule Gratuit permet N livreurs : prenez une formule dans « Mon abonnement » ».

## Le pass (formule payée)

### Ce qu'on reprend des formules

| Champ de la formule | Rôle dans le pass |
|---|---|
| `name`, `description`, `position`, `is_active` | La formule proposée (Essentiel, Pro, Entreprise…) |
| `price_monthly` | Prix du pass de **30 jours** |
| `weeklyPrice()` (existant : mois × 12 / 52, arrondi à 5 F) | Prix du pass de **7 jours** |
| 3 × `price_monthly` − réduction (réglage console) | Prix du pass de **90 jours** |
| `features`, `features_off`, `feature_options` | Modules compris, retirés, en option |
| `apps` | Applications à votre nom comprises ou en option |
| `max_couriers` | Livreurs actifs compris |
| `extra_courier_price` | Prix d'un livreur en plus, pour 30 jours (ramené au jour pour le prorata) |
| `ai_points`, `ai_cost_cap` | Points IA et plafond de coût pour 30 jours, ramenés à la durée du pass |
| `max_monthly_orders` (nouveau) | Vide pour les formules payées : courses sans limite |

Ne servent plus et disparaissent de l'éditeur : `included_orders`, `overage_per_order`, la formule « À la livraison »
(`pricing = percent`, `percent_*`, `volume_*`, `cap_amount`, `min_invoice`).

Nouveaux réglages de la console (Factures) : **réduction du pass de 90 jours** (exemple : 10 %), **jours offerts à
l'inscription** (14) et **formule offerte** (Pro).

### Achat et dates
- L'entreprise choisit sa formule (comparaison des formules, existante) et la durée : 7, 30 ou 90 jours.
- Paiement par Wave comme les achats actuels (`Billing::purchase`), nouvelle sorte `PlatformInvoice::PASS` ; formule,
  durée et prix figés au moment de la commande.
- Sans pass en cours, la période commence **le jour où le paiement est validé** ; avec un pass en cours, **le lendemain
  de sa fin** : on peut prolonger en avance sans rien perdre.
- La formule est active tant que `aujourd'hui ≤ fin du pass` (fuseau de l'entreprise) : **arrêt toujours à minuit**,
  jamais en pleine journée.

### Livreurs en plus
- Pendant un pass, au-delà de `max_couriers` : bouton « Acheter un livreur en plus » (existant pour l'abonnement), prix
  = `extra_courier_price` ÷ 30 × **jours restants du pass** (aujourd'hui compris), payé tout de suite. Le livreur peut
  être activé dès le paiement validé.
- Ils valent jusqu'à la fin du pass en cours. **Au renouvellement**, l'écran propose d'office autant de livreurs en plus
  que de livreurs actifs au-delà de la formule, pour toute la durée du nouveau pass ; l'entreprise peut en prendre
  moins après avoir suspendu des livreurs. Tout reste payé d'avance.
- Une formule sans `extra_courier_price` n'en vend pas : il faut passer à la formule du dessus.

### Changer de formule
- **Vers une formule plus chère, pendant un pass** : tout de suite, en payant la différence pour les jours restants.
- **Vers une formule moins chère** : au prochain pass.

### Fin du pass
- Rappels (cloche des administrateurs, WhatsApp si branché) : J-5, J-1, jour de fin (« votre formule s'arrête ce
  soir »), lendemain (« vous êtes repassé à la formule Gratuit »).
- Retour au Gratuit à minuit : modules et options de la formule arrêtés, automatisation repassée en manuel, IA repassée
  aux règles, limite de courses du mois du Gratuit appliquée (courses du mois déjà créées comprises).
- **Livreurs au-delà de la limite du Gratuit** : on ne coupe personne en pleine journée. Les rappels J-5 et J-1 le
  signalent ; l'entreprise choisit dans « Mon abonnement » les livreurs qui restent actifs. Si elle n'a pas choisi, à
  minuit le jour de la fin, les livreurs ajoutés le plus récemment sont suspendus jusqu'à la limite (leurs courses en
  cours restent à leur nom pour la caisse, l'entreprise les réassigne). Un nouveau pass permet de les réactiver.
- **Pas de pause** : une fois payés, les jours d'un pass s'écoulent même si l'entreprise ne travaille pas (congés,
  fêtes, panne). On ne propose pas de « geler » un pass pour reprendre plus tard les jours non utilisés ; le pass de
  7 jours limite la perte. La console peut toujours offrir des jours en geste commercial.

### Essai offert
À l'inscription, un premier pass de **14 jours de la formule Pro** (`source = welcome`), une seule fois par entreprise ;
remplace `trial_ends_at` et les 100 courses de bienvenue. Console : « offrir des jours » (même mécanisme, `gift`).

### Jibiat IA
- Points du pass = `ai_points` × jours ÷ 30 (arrondi au-dessus) ; plafond de coût ramené de même. Prix en points
  inchangés (1 par commande WhatsApp écrite, 2 par photo).
- Points valables jusqu'à la fin du pass ; **reportés** sur le pass suivant s'il s'enchaîne sans interruption.
- En Gratuit : les points de la formule Gratuit (0 par défaut), par mois.
- Points épuisés : **seule l'IA s'arrête**, Jibiat continue avec l'analyse par règles (`HeuristicOrderParser`).
- Packs de points en plus (`AI_POINTS`), valables jusqu'à la fin du pass en cours.
- L'outil live ne change pas (fiches IA payées par l'e-commerçant dans ses packs live).

### Options payantes
Modules en option (`feature_options`) et applications à votre nom en option : prix du mois ramené à la durée, ajouté
au pass quand l'option est active ; une option prise en cours de pass se paie tout de suite pour les jours restants.

### Ce que la facture de période payait d'autre
La facture d'abonnement regroupe aussi aujourd'hui : cartes Membre Premium payées par l'entreprise, part de Jibiat sur
les lives non payés en ligne, petites factures reportées, et elle déduit le crédit de l'agence (sa part des paiements
en ligne de ses e-commerçants). Proposition :
- ces montants (déjà enregistrés au fil de l'eau) sont **ajoutés à la facture du pass suivant** ; le **crédit de
  l'agence est déduit** du prix du pass ;
- une entreprise en Gratuit qui a des montants en attente reçoit un **relevé mensuel** de ces seuls montants, sans
  restriction.

## Ce qui change dans le code

### Données
- `plans` : `is_free` (booléen, une seule formule), `max_monthly_orders` (entier, vide = sans limite). Migration qui
  crée la formule « Gratuit » (exemple de départ : 2 livreurs, 300 courses par mois, fonctionnalités de base, 0 point IA).
- Table `plan_passes` : `company_id`, `plan_id`, `plan_name`, `days`, `starts_on`, `ends_on`, `price`, `extra_couriers`,
  `options` (json), `ai_points`, `source` (`purchase`, `welcome`, `gift`, `upgrade`), `platform_invoice_id`,
  `created_by`. Le pass du jour et l'historique se lisent ici.
- `companies` : `plan_id` = formule du pass en cours ou dernière formule (proposée au renouvellement) ; `pass_until`
  (fin du dernier pass), `pass_reminded` (dernier rappel), `extra_couriers` (existant, remis à zéro à chaque pass selon
  ce qui a été acheté).
- `PlatformInvoice` : sortes `PASS` et `STATEMENT` (relevé).
- Supprimés (pas de données réelles à garder) : `pro_credits`, `pro_exhausted_on`, `pro_low_alerted_at`, `pro_enabled`,
  `pro_welcomed_at`, `orders.pro_billed_at`, `billing_mode`, `billing_mode_since`, `billing_cycle`, `billing_cycle_from`,
  `trial_ends_at`, `must_choose_plan`, `plan_started_at`, et les colonnes de courses des formules ; à vérifier une à une
  au moment de la migration (affichages, exports, tests).

### Services
- Nouveau `App\Services\Platform\Passes` : `current($company)`, `planFor($company)` (formule du pass en cours, sinon la
  formule Gratuit), `offers($company)` (formules, durées, prix, livreurs en plus proposés, options, montants en attente,
  crédit déduit), `grant(...)`, `upgrade(...)`, `extraCourier(...)`, `remind()`, `expire()` (minuit : suspension des
  livreurs au-delà du Gratuit), `state()`.
- `Billing` : achats `PASS` et livreur en plus au prorata du pass ; retrait de `prepare()`, `generate()`, de la
  restriction pour impayé et du quota de courses ; les calculs des montants en attente (`PremiumCards::billable`,
  `LiveStudio::billable`, crédit de l'agence, reportées) sont réutilisés pour la facture du pass et le relevé.
- `OrderService::create` : le refus « courses épuisées » lit la limite du mois de la formule Gratuit.
- `Subscription::ensureCourierRoom` : limite de `planFor($company)` + livreurs en plus du pass.
- `Features::state` : modes de `planFor($company)` ; la branche `BY_PRO` disparaît.
- `JibiatAi` : points et plafond du pass en cours, ou ceux du Gratuit par mois.
- `OrderWorkflow` (vers la ligne 478) : suppression du débit à la livraison ; `DeliveryBilling` supprimé.
- Commandes planifiées : `pass:remind` (08 h 20), `pass:expire` (00 h 05), relevé mensuel.

### Écrans
- Entreprise, « Mon abonnement » (`views/admin/Subscription.vue`, `components/pro/ProBalance.vue`, `ProIntro.vue`) :
  formule en cours et date de fin, ou « Gratuit : 3 livreurs sur 2… 240 courses sur 300 ce mois-ci » ; points IA
  restants ; « Prolonger » / « Prendre une formule » (durées, prix détaillé) ; « Acheter un livreur en plus » ;
  « Changer de formule » ; choix des livreurs gardés avant la fin ; historique.
- Inscription (`CompanySignup.vue`) et site (`MarketingController`) : « Gratuit (N livreurs, N courses par mois) »,
  formules « par 7 / 30 / 90 jours », « 14 jours de Pro offerts ».
- Console : éditeur de formules avec la formule Gratuit et ses deux limites, sans les champs de courses ; réglages
  (réduction 90 jours, jours et formule offerts) ; entreprises : formule, fin du pass, livreurs, courses du mois,
  « offrir des jours » ; suivi : pass vendus, revenus par formule, entreprises en Gratuit proches des limites.

### Jibiat Marchand
Pas de changement : le refus de création de course existe déjà (réponse 422 avec message, affichée par Jibiat
Marchand). Pas de changement du contrat de `habibou84/socle`.

## Étapes de mise en place
1. **Formule Gratuit et ses limites** : colonnes, éditeur de la console, refus des courses et des livreurs, alertes.
2. **Le pass** : `plan_passes`, `Passes`, achat, livreurs en plus au prorata, montée de formule, `Features`, IA, essai
   offert, rappels, expiration, tests.
3. **Écrans** entreprise, inscription et site.
4. **Nettoyage** : retrait de `DeliveryBilling`, des packs, de la facture d'avance, de la restriction, des colonnes
   inutiles ; mise à jour de `docs/PLATEFORME.md` et de `docs/JIBIAT-IA.md` (déjà en retard).

Chaque étape est une PR séparée ; préproduction d'abord, mise en production selon la procédure habituelle.

## Tests à prévoir
- Gratuit : refus de la N+1ᵉ course du mois (tableau de bord, e-commerçant, API publique, WhatsApp), remise à zéro au
  mois suivant, courses déjà créées non touchées ; refus du livreur au-delà ; alertes 80 % / 100 %.
- Pass : dates (sans pass, enchaîné), prix 7 / 30 / 90 jours, actif jusqu'à minuit du dernier jour, Gratuit le
  lendemain ; plus de limite de courses pendant le pass.
- Livreur en plus : prix au prorata des jours restants, activation après paiement, proposé au renouvellement.
- Fin de pass : livreurs choisis gardés, sinon suspension des plus récents à minuit, jamais en journée.
- Montée de formule (différence au prorata), descente au pass suivant.
- `Features` selon la formule en cours ou le Gratuit ; options payées.
- IA : points ramenés à la durée, report si enchaîné, arrêt de la seule IA à zéro.
- Essai Pro de 14 jours une seule fois ; jours offerts ; rappels envoyés une fois chacun.
- Montants en attente ajoutés au pass, crédit déduit, relevé mensuel en Gratuit.

## Questions ouvertes
1. **Limites de départ du Gratuit** (modifiables ensuite dans la console) : 2 livreurs et 300 courses par mois ?
2. **Fin d'un pass avec trop de livreurs pour le Gratuit** : choix par l'entreprise, sinon suspension des plus récents
   à minuit (proposé) ?
3. **Courses comptées pour la limite du Gratuit** : toutes les courses créées dans le mois (proposé), ou seulement
   celles livrées ?
