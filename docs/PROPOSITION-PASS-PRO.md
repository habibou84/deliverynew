# Proposition : le Pass Pro (Pro payé à la durée)

> Statut : **proposition, rien n'est encore codé.** Les montants sont des exemples à calibrer (voir « Calibrage »).

## Pourquoi

Aujourd'hui (`DeliveryBilling`), le Pro se paie en packs de courses : une unité retirée à chaque course livrée.
Conséquences :

- le solde peut tomber à zéro en pleine journée ; pour ne pas couper l'automatisation en pleine tournée, le Pro
  « tient jusqu'au soir » et le solde passe sous zéro (dette reprise sur la recharge suivante, perdue si elle ne vient
  jamais) ;
- la dépense est imprévisible pour l'entreprise et augmente avec son activité ;
- le gérant doit surveiller un compteur qui baisse chaque jour ;
- deux systèmes coexistent (abonnement + à la course), lourds à expliquer et à maintenir.

Le seul poste dont chaque utilisation coûte vraiment à Jibiat est **l'IA** (appels à Claude). Les autres modules Pro
(assignation automatique, paiement à la porte, statistiques avancées, API…) ne coûtent pratiquement rien de plus à
l'usage. On peut donc vendre le Pro **à la durée** et ne garder un compteur que pour l'IA.

## L'offre en une phrase

**Gratuit** (tout le travail manuel, sans limite, comme aujourd'hui) **+ Pass Pro** : tous les modules Pro ouverts
jusqu'à une date connue d'avance, avec un quota de points Jibiat IA ; prix selon la taille de l'entreprise.

## Règles

### Durées et paliers
- Durées : **7 jours**, **30 jours**, **90 jours** (le 90 jours avec une réduction, par exemple 10 %).
  Le 7 jours garde l'accès facile aux petites trésoreries.
- Paliers selon la **taille de l'entreprise = livreurs actifs** (le plus haut des 30 derniers jours, déjà relevé chaque
  heure dans `courier_counts` par `billing:couriers`). Exemple : **S** 1 à 5 livreurs, **M** 6 à 15, **L** 16 et plus.
  Seuils, prix et points réglables dans la console.
- Le palier est calculé **au moment de l'achat**, et affiché avant le paiement. L'entreprise ne le choisit pas.
- Une entreprise qui grandit pendant son pass **n'est jamais bloquée** : ajouter des livreurs reste libre, le nouveau
  palier s'applique au pass suivant (message : « au prochain pass, votre entreprise passe au palier M »).

Exemple de grille (à calibrer) :

| Palier | 7 jours | 30 jours | 90 jours | Points IA / jour |
|---|---|---|---|---|
| S (1–5 livreurs) | 3 000 F | 10 000 F | 27 000 F | 30 |
| M (6–15) | 7 000 F | 25 000 F | 67 500 F | 80 |
| L (16 et +) | 14 000 F | 50 000 F | 135 000 F | 200 |

### Début, fin, renouvellement
- Pass payé (paiement Wave validé, comme les achats actuels) : il commence **aujourd'hui** si aucun pass n'est en cours,
  sinon **le lendemain de la fin du pass en cours** (les pass s'enchaînent, rien n'est perdu en achetant en avance).
- Le Pro est actif tant que `aujourd'hui ≤ pro_until` (fuseau de l'entreprise). **Il s'arrête toujours à minuit**, jamais
  en pleine journée. Pas de dette, pas de solde négatif, pas de délai de grâce à gérer.
- Rappels (cloche des administrateurs, WhatsApp si branché) : J-5, J-1, jour de fin (« votre Pro s'arrête ce soir »),
  puis le lendemain (« votre Pro est arrêté, le gratuit continue »).
- À la fin : le gratuit continue, exactement comme aujourd'hui quand le Pro s'arrête.
- Pas de pause : le temps court même sans activité. Le pass de 7 jours limite la perte pour une entreprise qui
  s'arrête quelques jours. (À confirmer, voir « Questions ouvertes ».)

### Jibiat IA dans le pass
- Chaque pass donne **jours × points IA/jour du palier** (exemple : 30 jours en palier S = 900 points).
- Prix en points inchangés : 1 point par commande WhatsApp écrite, 2 par photo (`JibiatAi::FEATURES`).
- Points valables jusqu'à la fin du pass ; les points restants sont **reportés** sur le pass suivant s'il s'enchaîne
  sans interruption (sinon perdus).
- Points épuisés : **seule l'IA s'arrête**, Jibiat continue avec l'analyse par règles (`HeuristicOrderParser`), comme
  aujourd'hui. Packs de points en plus (`AI_POINTS`, aujourd'hui 500 points pour 5 000 F), valables jusqu'à la fin du pass.
- Le plafond de coût réel interne (`ai_cost_cap`) est gardé, proportionnel aux points du pass.
- L'outil live (fiches produit par IA) ne change pas : il est payé par l'e-commerçant dans ses packs live.

### Bienvenue et gestes
- Nouvelle entreprise : **14 jours de Pro offerts** (au palier S), une seule fois (`pro_welcomed_at`, déjà là),
  à la place des 100 courses.
- Console : « offrir des jours » à une entreprise (remplace l'ajout de courses à la main).

## Transition des entreprises existantes

### Entreprises « à la course livrée »
Commande `pro:convert` (avec `--dry-run` qui affiche le résultat entreprise par entreprise avant de l'appliquer) :

- **Solde positif → jours de pass**, en valeur : `courses restantes × prix moyen payé par course ÷ prix d'un jour du
  palier`, arrondi **au-dessus** (au profit du client), au moins 7 jours.
- **Solde négatif → effacé** (on repart propre, aucune dette n'est reportée).
- **Actions IA restantes (`ai_credits`) → points du pass** converti, un pour un.
- Achats de packs Pro pas encore payés : annulés avec un message invitant à prendre un pass ; ceux payés pendant la
  bascule sont convertis en jours par la même règle.
- Message dans l'application (comme `ProIntro`) : « Votre solde de X courses devient un Pass Pro jusqu'au … ».

### Entreprises à l'abonnement
Pas touchées dans un premier temps. Les nouvelles entreprises arrivent directement en Gratuit + Pass Pro
(`default_mode`). Ensuite, quand le Pass Pro a fait ses preuves, on propose la bascule (formule → palier équivalent,
période payée restante convertie en jours) puis on retire l'abonnement. C'est l'étape qui allégera vraiment `Billing`.

## Ce qui change dans le code

### Données
- Table `pro_passes` : `company_id`, `tier`, `days`, `starts_on`, `ends_on`, `price`, `ai_points`, `source`
  (`purchase`, `welcome`, `gift`, `conversion`), `platform_invoice_id`, `created_by`. C'est l'historique lisible.
- `companies` : `pro_until` (date, fin du dernier pass), `pro_tier` (palier du pass en cours), `pro_reminded` (dernier
  rappel envoyé). On garde `pro_welcomed_at` et `ai_credits` (points restants du pass).
- `billing_mode` : nouvelle valeur `pass` ; les entreprises `delivery` y passent à la conversion. `isPerDelivery()` est
  remplacé par `isPass()` (une dizaine de fichiers l'utilisent).
- Restent pour l'historique, plus utilisés ensuite : `pro_credits`, `pro_exhausted_on`, `pro_low_alerted_at`,
  `orders.pro_billed_at`.
- Réglages console `billing.pass` (remplace `billing.delivery`) : seuils des paliers, prix par durée, points IA/jour,
  jours de bienvenue, réduction 90 jours, jours des rappels.

### Services
- Nouveau `App\Services\Platform\ProPass` (remplace `DeliveryBilling`) : `settings()`, `tierFor($company)`,
  `offers($company)` (durées et prix pour son palier), `active($company)`, `grant($company, $days, $source)` (achat,
  bienvenue, geste, conversion : enchaîne les dates, ajoute les points), `remind()`, `state()` et `glance()` pour les écrans.
- `Billing::purchaseOptions` / `purchase` / `applyPurchase` : nouveau `PlatformInvoice::PRO_PASS` (prix et palier figés
  dans `purchase` au moment de la commande ; un pass payé après un changement de palier garde le prix affiché).
- `Features::state` : `BY_PRO` dépend de `ProPass::active()` au lieu de `DeliveryBilling::proActive()`.
- `JibiatAi` : `monthlyPoints` / `isOn` / `record` en mode pass lisent les points du pass ; plafond de coût du pass.
- `OrderWorkflow` (vers la ligne 478) : **plus rien n'est retiré à la livraison** ; on supprime l'appel à `delivered()`.
- Commande planifiée `pro:remind` (chaque jour, 08 h 20) : rappels J-5, J-1, J0, J+1 ; ajoute aussi le message
  « nouveau palier au prochain pass ».
- Commande `pro:convert` (une fois, avec `--dry-run`).

### Écrans
- Entreprise : `views/admin/Subscription.vue` et `components/pro/ProBalance.vue` → « Pro actif jusqu'au 15 janvier
  (12 jours) », palier, points IA restants, bouton « Prolonger » avec les trois durées et leur prix ; historique des pass.
  `ProIntro.vue` : nouveau texte de présentation et texte de conversion.
- Inscription (`CompanySignup.vue`) et site (`MarketingController`) : « Gratuit + Pass Pro, 14 jours offerts ».
- Console : `views/console/Settings.vue` ou `Billing.vue` (grille des paliers), `Companies.vue` / `Company.vue`
  (fin du pass, palier, « offrir des jours »), suivi : pass vendus, revenus par palier, entreprises qui ne
  renouvellent pas.

### Jibiat Marchand
Rien ne change : le Pass Pro ne concerne que la facturation des entreprises de livraison, pas l'API publique ni le
contrat de `habibou84/socle`.

## Calibrage des prix
Avant de fixer la grille, un rapport console (ou une commande `pro:calibrate`) sur les 90 derniers jours, pour chaque
entreprise « à la course livrée » : livreurs actifs (max), courses Pro livrées par mois, montant payé en packs par mois,
points IA consommés et coût réel IA. On place les prix des paliers pour qu'une entreprise moyenne de chaque palier paie
à peu près ce qu'elle paie aujourd'hui, et on vérifie que les points IA/jour couvrent l'usage observé avec de la marge,
sans dépasser le coût réel.

## Étapes de mise en place
1. **Calibrage** : rapport sur les données de production, validation de la grille.
2. **Socle du pass** : migration (`pro_passes`, colonnes, mode `pass`), `ProPass`, achat `PRO_PASS`, `Features`, IA,
   commande de rappels, tests. Mode `pass` disponible mais pas encore par défaut.
3. **Écrans** entreprise et console, textes, inscription et site.
4. **Bascule** : `default_mode = pass` pour les nouvelles entreprises, `pro:convert --dry-run` relu, puis conversion
   des entreprises « à la course livrée », retrait du débit à la livraison.
5. **Nettoyage** : retrait de `DeliveryBilling` et des packs Pro, mise à jour de `docs/PLATEFORME.md` et de
   `docs/JIBIAT-IA.md` (déjà en retard : il décrit l'ancien abonnement IA séparé).
6. **Plus tard** : bascule des entreprises à l'abonnement, puis retrait de l'abonnement.

Chaque étape est une PR séparée ; préproduction d'abord, mise en production selon la procédure habituelle.

## Tests à prévoir
- Achat d'un pass : dates (sans pass en cours, avec pass en cours → enchaîné), palier et prix figés, points ajoutés.
- Le Pro est actif jusqu'à minuit du dernier jour (fuseau de l'entreprise) et inactif le lendemain ; jamais coupé
  en cours de journée.
- Aucune unité retirée à la livraison ; aucune dette possible.
- Changement de palier pendant un pass : rien n'est bloqué, nouveau prix au pass suivant.
- IA : points du pass, report en cas d'enchaînement, arrêt de la seule IA à zéro avec retour aux règles, packs IA.
- Bienvenue une seule fois ; jours offerts par la console.
- Rappels J-5, J-1, J0, J+1 envoyés une fois chacun.
- Conversion : solde positif, négatif, actions IA, achats en attente ; `--dry-run` ne modifie rien.

## Questions ouvertes
1. **Base des paliers** : livreurs actifs (proposé : stable et facile à comprendre) ou volume de courses du mois
   précédent (plus juste, mais revient à compter les courses) ?
2. **Durées** : 7 / 30 / 90 jours, ou seulement 30 jours + 7 jours ?
3. **Pause** : pas de pause (proposé, plus simple), ou une pause limitée (par exemple une fois par mois, au plus 7 jours) ?
4. **Conversion** des soldes actuels : en valeur payée (proposé) ou au rythme d'usage (`days_left`) ?
5. **Abonnement** : le garder un temps pour les entreprises existantes (proposé) ou basculer tout le monde en même temps ?
