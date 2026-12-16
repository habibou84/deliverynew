# Proposition : les formules payées à la période (Pass Pro)

> Statut : **proposition, rien n'est encore codé.** Les montants cités sont ceux des formules proposées par défaut
> (`Plan::suggestions()`) ; les vrais prix restent ceux de la console.

## En bref

On garde **les formules d'abonnement existantes** (console › Formules) et on change **la façon de les payer** :

- **Gratuit** : tout le travail manuel, sans limite, comme aujourd'hui en mode « à la course livrée ».
- **Une formule payée pour une période** de 7, 30 ou 90 jours, à partir du jour du paiement (le « Pass Pro ») :
  les modules de la formule, ses points Jibiat IA, ses options.
- À la fin de la période, **seuls les modules de la formule s'arrêtent, à minuit** ; le gratuit continue. Pas de
  facture qui court, pas de dette, pas de blocage des courses, pas de solde de courses à surveiller.

Disparaissent : le mode « à la course livrée » (`DeliveryBilling`, packs de courses Pro, débit à chaque livraison) et,
dans l'abonnement, la facture émise d'avance au rythme du calendrier, la restriction des courses en cas d'impayé, les
courses comprises, le dépassement et les packs de courses. On passe de deux systèmes à un seul.

## Pourquoi

Le Pro à la course (`DeliveryBilling`) oblige à laisser le solde passer sous zéro (le Pro « tient jusqu'au soir » pour
ne pas couper l'automatisation en pleine tournée), rend la dépense imprévisible et fait surveiller un compteur.
L'abonnement, lui, bloque les nouvelles courses trois jours après une facture impayée et compte les courses comprises.
Or le seul poste dont l'usage coûte vraiment à Jibiat est l'IA ; les autres modules ne coûtent presque rien de plus à
l'usage. On peut donc vendre les formules **à la durée** et ne compter que les points IA (qui existent déjà).

## Ce qu'on reprend des formules (sans changement)

| Champ de la formule | Rôle dans le pass |
|---|---|
| `name`, `description`, `position`, `is_active` | La formule proposée (Essentiel, Pro, Entreprise…) |
| `price_monthly` | Prix du pass de **30 jours** |
| `weeklyPrice()` (déjà calculé : mois × 12 / 52, arrondi à 5 F) | Prix du pass de **7 jours** |
| `features`, `features_off`, `feature_options` | Modules compris, retirés, en option, pendant le pass |
| `apps` (applications à votre nom) | Comprises ou en option, pendant le pass |
| `max_couriers`, `extra_courier_price` | Taille prévue de la formule, livreurs au-delà (voir plus bas) |
| `ai_points`, `ai_cost_cap` | Points IA et plafond de coût, ramenés à la durée du pass |

Ce qui ne sert plus pour un pass (gardé en base pour l'historique, masqué dans l'éditeur) : `included_orders`,
`overage_per_order` et toute la formule « À la livraison » (`pricing = percent`, `percent_*`, `volume_*`, `cap_amount`,
`min_invoice`), déjà fermée aux nouvelles inscriptions. Une formule « À la livraison » n'est pas vendue en pass.

Nouveau réglage de la console (Factures) : **réduction du pass de 90 jours** (exemple : 10 %, soit 3 mois au prix de
2,7) et **jours offerts à l'inscription** (exemple : 14).

## Règles du pass

### Achat et dates
- L'entreprise choisit **sa formule** (comme aujourd'hui, avec la comparaison des formules) et **une durée** :
  7 jours (`weeklyPrice`), 30 jours (`price_monthly`), 90 jours (3 × `price_monthly` moins la réduction).
- Paiement par Wave comme les achats actuels (`Billing::purchase`), nouvelle sorte `PlatformInvoice::PASS`. Prix,
  formule et durée sont figés dans la facture au moment de la commande.
- Sans pass en cours, la période commence **le jour où le paiement est validé** ; avec un pass en cours, **le lendemain
  de sa fin** (on peut prolonger en avance sans rien perdre).
- La formule est active tant que `aujourd'hui ≤ fin du pass` (fuseau de l'entreprise) : **arrêt toujours à minuit**,
  jamais en pleine journée.

### Changer de formule
- **Vers une formule plus chère, pendant un pass** : tout de suite ; l'entreprise paie la différence pour les jours
  restants (prix du mois des deux formules ramené au jour).
- **Vers une formule moins chère** : au prochain pass (pas de remboursement).

### Livreurs
Recommandé : **ne jamais bloquer l'ajout d'un livreur pendant un pass** (aujourd'hui `ensureCourierRoom` refuse au-delà
de `max_couriers`). Les livreurs au-delà de la formule (le plus haut des 30 derniers jours, déjà relevé chaque heure
dans `courier_counts`) sont ajoutés au **prix du pass suivant**, au prix `extra_courier_price` ramené à la durée ; la
page propose la formule du dessus quand elle revient moins cher. Une formule sans `extra_courier_price` impose la
formule du dessus au renouvellement.

### Fin du pass
- Rappels (cloche des administrateurs, WhatsApp si branché) : J-5, J-1, jour de fin (« votre formule s'arrête ce
  soir »), lendemain (« votre formule est arrêtée, le gratuit continue »).
- Après la fin : le gratuit. Les modules et options de la formule s'arrêtent, l'automatisation repasse en manuel, l'IA
  repasse aux règles. Rien n'est bloqué : pas de restriction des courses, pas de livreur suspendu (pas de limite de
  livreurs en gratuit, comme aujourd'hui en « à la course livrée »).
- Pas de pause : le temps court même sans activité ; le pass de 7 jours limite la perte (à confirmer, voir
  « Questions ouvertes »).

### Bienvenue
Les **14 jours d'essai** (`trial_ends_at`) deviennent un premier pass offert (formule choisie par Jibiat dans la
console, par exemple « Pro »), une seule fois par entreprise. Console : « offrir des jours » (même mécanisme).

### Jibiat IA
- Points du pass = `ai_points` de la formule × jours ÷ 30 (arrondi au-dessus) ; plafond de coût réel ramené de même.
  Prix en points inchangés (1 par commande WhatsApp écrite, 2 par photo).
- Points valables jusqu'à la fin du pass ; **reportés** sur le pass suivant s'il s'enchaîne sans interruption.
- Points épuisés : **seule l'IA s'arrête**, Jibiat continue avec l'analyse par règles (`HeuristicOrderParser`).
- Packs de points en plus (`AI_POINTS`), valables jusqu'à la fin du pass en cours.
- L'outil live ne change pas (fiches IA payées par l'e-commerçant dans ses packs live).

### Options payantes de la formule
Modules en option (`feature_options`) et applications à votre nom en option (`apps`) : leur prix du mois, ramené à la
durée, est **ajouté au pass** quand l'option est active. Une option prise en cours de pass se paie tout de suite pour
les jours restants (comme le livreur en plus aujourd'hui).

### Ce que la facture de période payait d'autre
La facture d'abonnement regroupe aujourd'hui, en plus de la formule : cartes Membre Premium payées par l'entreprise,
part de Jibiat sur les lives non payés en ligne, recharges des anciens abonnements IA, petites factures reportées, et
elle déduit le crédit de l'agence (sa part des paiements en ligne de ses e-commerçants). Proposition :

- ces montants (déjà enregistrés au fil de l'eau, sans facture) sont **ajoutés à la facture du pass suivant**, comme
  aujourd'hui sur la facture de période ;
- le **crédit de l'agence est déduit** du prix du pass, comme aujourd'hui ;
- une entreprise qui ne prend plus de pass mais a des montants en attente (lives, cartes Premium) reçoit un
  **relevé mensuel** de ces seuls montants (même mécanisme qu'aujourd'hui, réduit à ces lignes ; sans restriction).

## Passage des entreprises existantes

### Entreprises à l'abonnement
Elles **gardent leur formule**. La période en cours, déjà facturée, va jusqu'à son terme ; elle est enregistrée comme
un pass (`source = conversion`) qui finit à la fin de cette période. Au lieu de la facture d'avance suivante
(`Billing::prepare`), elles reçoivent les rappels du pass et renouvellent par l'achat d'un pass de leur formule.
Factures déjà émises et impayées : toujours dues, avec la restriction actuelle jusqu'à leur paiement (pour ces
factures seulement, puis retirée).

### Entreprises « à la course livrée »
Commande `pass:convert --dry-run` (affiche le résultat entreprise par entreprise), puis `pass:convert` :

- formule attribuée : celle choisie dans la console pour la conversion (le Pro à la course ouvrait tous les modules :
  une formule qui les comprend tous, par exemple « Pro ») ;
- **solde positif → jours de cette formule**, en valeur : `courses restantes × prix moyen payé par course ÷ prix d'un
  jour de la formule`, arrondi au-dessus, au moins 7 jours ;
- **solde négatif → effacé** ;
- **actions IA restantes (`ai_credits`) → points du pass**, un pour un ;
- achats de packs Pro pas encore payés : annulés, avec un message invitant à prendre un pass ;
- message dans l'application : « Votre solde de X courses devient la formule Pro jusqu'au … ».

## Ce qui change dans le code

### Données
- Table `plan_passes` : `company_id`, `plan_id`, `plan_name`, `days`, `starts_on`, `ends_on`, `price`, `extra_couriers`,
  `options` (json), `ai_points`, `source` (`purchase`, `welcome`, `gift`, `conversion`, `upgrade`),
  `platform_invoice_id`, `created_by`. Historique lisible ; le pass du jour se lit dans cette table.
- `companies` : `plan_id` garde la formule (celle du pass en cours, ou la dernière, proposée au renouvellement) ;
  ajout de `pass_until` (fin du dernier pass, pour lire vite) et `pass_reminded` (dernier rappel envoyé).
  `billing_mode` : nouvelle valeur `pass` pour tout le monde au terme de la transition.
- `PlatformInvoice` : sorte `PASS` (achat) et `STATEMENT` (relevé des montants en attente sans pass).
- Restent pour l'historique, plus utilisés ensuite : `pro_credits`, `pro_exhausted_on`, `pro_low_alerted_at`,
  `pro_enabled`, `orders.pro_billed_at`, `billing_cycle`, `billing_cycle_from`, `trial_ends_at`, `must_choose_plan`.

### Services
- Nouveau `App\Services\Platform\Passes` : `current($company)` (pass du jour ou null), `offers($company)` (formules,
  durées, prix avec livreurs en plus, options et montants en attente, crédit déduit), `grant(...)` (achat, bienvenue,
  geste, conversion, montée de formule : enchaîne les dates, ajoute les points), `upgrade(...)`, `remind()`, `state()`.
- `Billing` : `purchaseOptions` / `purchase` / `applyPurchase` gagnent `PASS` ; `prepare()` et `generate()` ne
  concernent plus que les entreprises encore à l'abonnement pendant la transition ; `isRestricted()` ne regarde plus
  que les anciennes factures impayées ; les calculs « montants en attente » (`PremiumCards::billable`,
  `LiveStudio::billable`, crédit de l'agence, reportées) sont réutilisés tels quels pour la facture du pass.
- `Features::state` : pour une entreprise en mode `pass`, la formule s'applique **seulement si un pass est en cours** ;
  sinon, règles du gratuit (fonctionnalités de base ouvertes, modules fermés), et la branche `BY_PRO` disparaît.
- `Subscription::ensureCourierRoom` : plus de refus en mode `pass` ; `recordCouriers` sert au calcul du pass suivant.
- `JibiatAi` : `monthlyPoints`, `costCap`, `isOn`, `record` lisent les points et le plafond du pass en cours.
- `OrderWorkflow` (vers la ligne 478) : suppression du débit à la livraison (`DeliveryBilling::delivered`).
- Commandes : `pass:remind` (chaque jour, 08 h 20), `pass:convert` (une fois), relevé mensuel des montants en attente.

### Écrans
- Entreprise, « Mon abonnement » (`views/admin/Subscription.vue`, `components/pro/ProBalance.vue`, `ProIntro.vue`) :
  « Formule Pro active jusqu'au 15 janvier (12 jours) », points IA restants, bouton « Prolonger » (durées et prix, avec
  le détail : formule, livreurs en plus, options, montants en attente, crédit déduit), « Changer de formule »,
  historique des pass.
- Inscription (`CompanySignup.vue`) et site (`MarketingController`) : formules affichées « par 7 jours / 30 jours /
  90 jours », « Gratuit pour toujours, 14 jours de [formule] offerts ».
- Console : éditeur de formules (`views/console/Plans.vue`) sans les champs de courses ; réglages (réduction 90 jours,
  jours offerts, formule de bienvenue et de conversion) ; entreprises (`Companies.vue`, `Company.vue`) : formule, fin
  du pass, « offrir des jours » ; suivi : pass vendus, revenus par formule, entreprises qui ne renouvellent pas.

### Jibiat Marchand
Rien ne change : il s'agit de la facturation des entreprises de livraison par la plateforme, pas de l'API publique ni du
contrat de `habibou84/socle`.

## Vérification des prix
Avant la bascule, un rapport (commande `pass:calibrate`) sur les 90 derniers jours : pour chaque entreprise, sa formule
ou son mode, livreurs actifs (max), ce qu'elle a payé par mois (factures ou packs Pro), points IA consommés et coût réel.
Il montre ce que chacune paierait en pass avec les prix actuels des formules, pour ajuster ces prix dans la console si
une entreprise « à la course livrée » se retrouverait à payer beaucoup plus qu'aujourd'hui.

## Étapes de mise en place
1. **Vérification des prix** : rapport, ajustement éventuel des formules dans la console.
2. **Socle du pass** : migration (`plan_passes`, colonnes, sortes de facture), `Passes`, achat, `Features`, IA,
   livreurs, rappels, tests. Le mode `pass` existe mais personne n'y est encore.
3. **Écrans** entreprise et console, textes, inscription et site.
4. **Nouvelles entreprises** en mode `pass` (`default_mode`).
5. **Conversion des entreprises « à la course livrée »** (`pass:convert --dry-run` relu, puis réel) ; suppression du
   débit à la livraison.
6. **Entreprises à l'abonnement** : passage au pass à la fin de leur période en cours.
7. **Nettoyage** : retrait de `DeliveryBilling`, des packs Pro et de courses, de la facture d'avance et de la
   restriction ; mise à jour de `docs/PLATEFORME.md` et de `docs/JIBIAT-IA.md` (déjà en retard : il décrit l'ancien
   abonnement IA séparé).

Chaque étape est une PR séparée ; préproduction d'abord, mise en production selon la procédure habituelle.

## Tests à prévoir
- Achat : dates (sans pass, pass en cours → enchaîné), prix figé (7 / 30 / 90 jours, réduction), points IA ramenés
  à la durée, montants en attente ajoutés, crédit de l'agence déduit.
- Formule active jusqu'à minuit du dernier jour (fuseau de l'entreprise), gratuit le lendemain ; jamais coupée en
  cours de journée ; aucune restriction des courses.
- `Features` : modules de la formule pendant le pass, règles du gratuit sans pass ; options actives payées.
- Montée de formule (différence au prorata) ; descente au pass suivant.
- Livreurs : jamais de refus en mode `pass` ; livreurs au-delà ajoutés au pass suivant.
- IA : points du pass, report si enchaîné, arrêt de la seule IA à zéro avec retour aux règles, packs IA.
- Aucune unité retirée à la livraison.
- Bienvenue une seule fois ; jours offerts par la console ; rappels envoyés une fois chacun.
- Conversion : abonnement (période en cours reprise), « à la course livrée » (solde positif, négatif, actions IA,
  achats en attente) ; `--dry-run` ne modifie rien.
- Relevé mensuel des montants en attente sans pass.

## Questions ouvertes
1. **Livreurs au-delà de la formule** : ajoutés au pass suivant (proposé), ou refus comme aujourd'hui ?
2. **Durées** : 7 / 30 / 90 jours, ou seulement 7 et 30 ?
3. **Pause** : pas de pause (proposé), ou une pause limitée ?
4. **Formule de bienvenue et de conversion** : laquelle (proposé : celle qui comprend tous les modules, « Pro ») ?
5. **Conversion des soldes « à la course livrée »** : en valeur payée (proposé) ou au rythme d'usage ?
6. **Entreprises à l'abonnement** : passage au pass à la fin de leur période (proposé) ou plus tard ?
