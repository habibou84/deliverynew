# Vidéos en motion design (Jibiat et Jibiat Marchand)

Vidéos courtes pour TikTok, Facebook et les deux sites, faites avec les **vrais écrans** des deux applications,
filmés de près, avec de gros textes lisibles sans le son. Plan de publication : document « Plan de publication
Jibiat · Facebook et TikTok ».

| Scène | Cible | Durée |
|---|---|---|
| `deux-applications` | Les deux : l'espace marchand et le livreur reliés (réseaux sociaux, pas sur jibiat.com) | 23 s |
| `entreprise-productivite` | Entreprises de livraison : trouver des clients, puis la productivité (haut de jibiat.com) | 31 s |
| `entreprise-assignation-auto` | Entreprises de livraison : l'assignation automatique par le planning | 24 s |
| `entreprise-alertes` | Entreprises de livraison : les alertes | 23 s |
| `entreprise-points` | Entreprises de livraison : les points de caisse en deux minutes | 20 s |
| `entreprise-suivi` | Entreprises de livraison : chaque colis suivi en direct | 19 s |
| `entreprise-clients-autonomes` | Entreprises de livraison : les clients saisissent eux-mêmes | 23 s |
| `entreprise-nouveaux-clients` | Entreprises de livraison : des clients déjà sur Jibiat Marchand les trouvent | 24 s |
| `entreprise-livreur` | Entreprises de livraison : l'application des livreurs | 19 s |
| `entreprise-paiement-porte` | Entreprises de livraison (Pro) : Wave ou Orange Money à la porte, vérifié tout seul | 24 s |
| `entreprise-controle-livreurs` | Entreprises de livraison (Pro) : preuve d'appel et surveillance des livreurs | 25 s |
| `entreprise-confirmation-client` | Entreprises de livraison (Pro) : le message du matin au client et sa réponse | 24 s |
| `entreprise-chiffres` | Entreprises de livraison : statistiques et rapport de la semaine | 15 s |
| `entreprise-presentation` | Entreprises de livraison : présentation générale, voix off et sous-titres | 2 min 11 |
| `bascule` | Entreprises de livraison : le ménage après la reprise de l'ancienne application, puis le jour de la bascule (voix off, formats w et v, voir docs/VIDEO-BASCULE.md) | 4 min 06 |
| `live-comment-ca-marche` | E-commerçantes d'une agence Jibiat : le live en 4 étapes et ses avantages, agence en avant, voix off (`voix/live/`) et sous-titres, format v seulement (montrée dans « Préparer mon live » : `public/videos/live/`, captures par `capture-live.cjs` et `capture-live-props.cjs`) | 1 min 24 |
| `live-etiquette` | E-commerçantes d'une agence Jibiat : l'étiquette du live (télécharger, épingler, lien dans la bio, numéro en commentaire), voix off (`voix/etiquette/`) et sous-titres, format v seulement (montrée à l'étape « L'étiquette » : `public/videos/live/`, images par `capture-etiquette.cjs` et `props/live/reseau.html`) | 52 s |
| `marchand-livreur-fiable` | E-commerçants : un livreur fiable en un clic | 24 s |
| `marchand-suivi-argent` | E-commerçants clients d'une entreprise Jibiat : colis et argent | 20 s |
| `marchand-boutique` | E-commerçants : la boutique en ligne, de l'achat du client à la commande chez le marchand | 38 s |
| `marchand-assistant` | E-commerçants : l'assistant en un coup d'œil (vidéo principale) | 25 s |
| `marchand-ia-commande` | E-commerçants : un message WhatsApp devient une commande | 24 s |
| `marchand-ia-photo` | E-commerçants : une photo devient une fiche produit | 20 s |
| `marchand-ia-reponses` | E-commerçants : les réponses aux clients préparées | 19 s |
| `marchand-ia-reseaux` | E-commerçants : publications écrites, ce que rapporte chaque réseau | 20 s |
| `marchand-ia-chiffres` | E-commerçants : une question sur ses chiffres, les conseils du jour | 15 s |
| `marchand-presentation` | E-commerçants : présentation générale de Jibiat Marchand, voix off et sous-titres (jibiat-marchand.com) | 1 min 33 |
| `marchand-essai-pro` | E-commerçants : un mois de l'offre Pro offert | 19 s |
| `stockage`, `stockage-court` | E-commerçants : stocker chez son entreprise de livraison, puis Jibiat Marchand et Jibiat (voix off, photos) | 1 min 55 · 38 s |
| `marchands`, `marchands-court` | E-commerçants : mesurer ses pubs (Boost) et déposer son stock (voix off, photos) | 1 min 21 · 27 s |
| `entreprises`, `entreprises-court` | Entreprises de livraison : trois constats, stocker au lieu de ramasser, puis Jibiat (voix off, photos) | 2 min 25 · 30 s |
| `stockage-conseils`, `marchands-conseils`, `entreprises-conseils` | Les trois vidéos en simples conseils, sans publicité (photos seulement, mention discrète à la fin) | 57 s · 59 s · 1 min 27 |
| `stockage-3d`, `marchands-3d`, `entreprises-3d` | Les versions « conseils » en animations 3D (ville miniature), mêmes voix | 57 s · 59 s · 1 min 27 |
| `boost-whatsapp`, `boost-whatsapp-court` | E-commerçants : le Boost WhatsApp (la pub ouvre une discussion, la vente automatique prend la commande, « Mes boosts » compte), avec appel | 59 s · 24 s |
| `boost-whatsapp-conseil` | Conseils sans publicité : répondre vite et complètement aux clients venus d'une pub | 59 s |

Trois formats par scène, dans `out/` (non versionné) :

- `-v` : 1080 × 1920, TikTok, Reels, Stories (textes hors des zones couvertes par les boutons de TikTok) ;
- `-f` : 1080 × 1350, fil Facebook et Instagram ;
- `-w` : 1920 × 1080, sites.

## Fichiers

- `scenes/<scène>.js` : les plans (accroche, téléphone, fin). Un plan téléphone donne la capture, le titre
  (`*mots*` en couleur de la marque, `_mots_` en couleur de l'autre), l'approche (`zoom`, `focus`), un cadre
  (`ring`), un toucher (`tap`) et des pastilles (`pill`/`pills`), en coordonnées de la capture (390 × 844).
- Miniature : un plan `cover` en tête (photo, étiquette `kicker`, accroche `title`, marques `brands`) est montré
  entier dès la première image, celle que Facebook et TikTok prennent comme miniature ; au rendu, la voix off est
  décalée de sa durée et l'image est aussi enregistrée seule (`out/<scène>-<format>-miniature.jpg`).
- `motion.js`, `motion.css`, `player.html` : le moteur ; `player.html?scene=<scène>&f=v&play` montre la scène
  dans un navigateur.
- `capture.cjs` : captures des deux applications (téléphone, échelle 3) dans `assets/` ; `probe.cjs` : position
  des éléments à montrer (`assets/positions.json`).
- `demo-jour.php` : une journée en cours dans Jibiat (planning et assignation automatique en marche, courses à
  toutes les étapes, alertes, livreurs sur la carte), après `tools/videos/demo-data.php`.
- `capture-jibiat.cjs` : écrans de Jibiat côté entreprise de livraison (`assets/j-*`, positions dans
  `assets/positions-jibiat.json`), et l'annuaire du site public servi en local.
- `demo-pro.php` puis `capture-pro.cjs` : les fonctions Pro en marche (paiement à la porte, preuve d'appel, réponse
  du client) et leurs écrans (`assets/pro-*`, positions dans `assets/positions-pro.json`) ; le message WhatsApp du
  matin est dessiné dans `props/pro/whatsapp.html`, avec le texte envoyé par l'application.
- `capture-ia.cjs` : écrans de l'assistant de Jibiat Marchand et écrans « vendre plus » (`assets/ia-*`,
  `assets/vendre-*`, positions dans `assets/positions-ia.json`). Le serveur local est lancé avec une clé factice
  (`ANTHROPIC_API_KEY=demo-local`) pour afficher l'assistant ; ses réponses sont jouées dans le navigateur, aucun
  appel n'atteint Claude. La photo du produit est `props/sac-wax.jpg` (dessinée dans `props/sac-wax.html`).
- `render.cjs` : rendu image par image puis MP4 (H.264, 30 images/s) ; `render-all.sh` : tout.

## Refaire les vidéos

```bash
# Les deux applications en local avec les données de démonstration (jamais la production)
php artisan migrate:fresh --seed && php tools/videos/demo-data.php && php tools/videos/prepare.php courier
APP_URL=http://127.0.0.1:8001 php artisan serve --port=8001          # Jibiat
# Jibiat Marchand : php artisan migrate:fresh --seed, puis
# DELIVERY_APP_DOMAINS=127.0.0.1 DELIVERY_APP_SCHEME=http DELIVERY_APP_DIRECTORY_URL=http://127.0.0.1:8001/api/public/directory php artisan serve --port=8000

node tools/motion/capture.cjs                 # captures (ou seulement certaines : node … marchand-commandes)
node tools/motion/render.cjs deux-applications v f w
tools/motion/render-all.sh                    # tout (environ 3 minutes par vidéo et par format)
```

### Vidéo du stockage (`stockage`, `stockage-court`)

Conseil aux e-commerçants (stocker chez son entreprise de livraison), puis Jibiat Marchand et les entreprises qui
utilisent Jibiat. Photos de situation dans `assets/stockage/`, voix off et musique dans `voix/stockage/`. Les deux
applications tournent en local avec plusieurs entreprises (sous-domaines `*.jibiat.test`) :

```bash
echo "127.0.0.1 jibiat.test baobab-express.jibiat.test lagune-colis.jibiat.test sika-livraison.jibiat.test" >> /etc/hosts
# Jibiat
export PLATFORM_DOMAIN=jibiat.test PLATFORM_SCHEME=http
php artisan migrate:fresh --seed && php artisan demo:stockage
APP_URL=http://jibiat.test BROADCAST_CONNECTION=log QUEUE_CONNECTION=sync CONNECT_JIBIAT_MARCHAND_SECRET=demo \
  CONNECT_JIBIAT_MARCHAND_HOSTS=localhost,*.localhost JIBIAT_MARCHAND_URL=http://localhost:8000 \
  php artisan serve --host=0.0.0.0 --port=80
# Jibiat Marchand : php artisan migrate:fresh --seed && php artisan demo:stockage, puis
# APP_URL=http://localhost:8000 BROADCAST_CONNECTION=log QUEUE_CONNECTION=sync DELIVERY_APP_DOMAINS=jibiat.test \
#   DELIVERY_APP_SCHEME=http DELIVERY_APP_DIRECTORY_URL=http://jibiat.test/api/public/directory \
#   CONNECT_JIBIAT_MARCHAND_SECRET=demo php artisan serve --host=0.0.0.0 --port=8000

node tools/motion/capture-stockage.cjs      # connecte vraiment la boutique à Baobab Express : demo:stockage avant de recommencer
node tools/motion/render.cjs stockage v f w --audio=tools/motion/voix/stockage/voix-et-musique.mp3
node tools/motion/render.cjs stockage-court v f w --audio=tools/motion/voix/stockage/voix-et-musique-courte.mp3
```

### Vidéo des e-commerçants (`marchands`, `marchands-court`)

Deux conseils aux e-commerçants : mesurer ses pubs (Boost de Jibiat Marchand : lien suivi par produit, commandes et
ventes de chaque pub, pixel) et déposer son stock chez son entreprise de livraison. Photos dans `assets/marchands/` et
`assets/stockage/`, voix off et musique dans `voix/marchands/`. Écrans Boost : `demo:stockage` de Jibiat Marchand
(compte publicitaire, pixel, boosts et commandes de démonstration, sans appel à Meta), servi comme ci-dessus avec
`php artisan storage:link` pour les photos des produits ; la partie stock reprend les captures du stockage.

```bash
node tools/motion/capture-marchands.cjs
node tools/motion/render.cjs marchands v f w --audio=tools/motion/voix/marchands/voix-et-musique-complete.mp3
node tools/motion/render.cjs marchands-court v f w --audio=tools/motion/voix/marchands/voix-et-musique-courte.mp3
```

### Vidéo des entreprises de livraison (`entreprises`, `entreprises-court`)

Trois constats (une livraison, c'est aussi le ramassage et le retour, que personne ne paie ; des matinées perdues à
ramasser ; sans suivi, des livreurs trichent), la solution (stocker au lieu de ramasser), puis Jibiat. Photos dans
`assets/entreprises/` et `assets/stockage/`, voix off et musique dans `voix/entreprises/` (la musique est bouclée sur
ses phrases pour changer d'ambiance sur « Avec Jibiat »). Nouvel écran : les colis non reçus (écart de remise à
trancher), avec Jibiat servie comme ci-dessus ; les autres écrans viennent des vidéos précédentes.

```bash
node tools/motion/capture-entreprises.cjs   # ajoute deux écarts de démonstration s'il n'y en a pas
node tools/motion/render.cjs entreprises v f w --audio=tools/motion/voix/entreprises/voix-et-musique-complete.mp3
node tools/motion/render.cjs entreprises-court v f w --audio=tools/motion/voix/entreprises/voix-et-musique-courte.mp3
```

### Versions « conseils » (`stockage-conseils`, `marchands-conseils`, `entreprises-conseils`)

Les mêmes idées en simples conseils, sans publicité : aucun écran d'application, aucun logo, seulement la mention
discrète « Les conseils Jibiat Marchand » (« Les conseils Jibiat » pour les entreprises) sous le slogan de fin
(carte de fin `brands: []` et `signature`). Voix off et musique dans `voix/conseils/`.

```bash
node tools/motion/render.cjs stockage-conseils v f w --audio=tools/motion/voix/conseils/voix-et-musique-stockage.mp3
node tools/motion/render.cjs marchands-conseils v f w --audio=tools/motion/voix/conseils/voix-et-musique-marchands.mp3
node tools/motion/render.cjs entreprises-conseils v f w --audio=tools/motion/voix/conseils/voix-et-musique-entreprises.mp3
```

### Animations 3D (`stockage-3d`, `marchands-3d`, `entreprises-3d`)

Plan `scene3d` : un monde three.js (`three/<monde>.js`, three.js 0.149 dans `vendor/`, licence MIT) rendu dans
Chromium, image par image. `three/ville.js` est une ville miniature (entrepôt en coupe, boutique, clients, routes,
motos qui tracent leur trajet, cartons, pièces, balance, téléphone des pubs…) ; chaque plan choisit un temps
(`beat: 'trajets'`, `'depot'`, `'matin'`…), fonction pure du temps local. Les étiquettes sont du HTML projeté
depuis la 3D. Les scènes reprennent les voix et le minutage des versions « conseils ».

```bash
node tools/motion/render.cjs stockage-3d v f w --audio=tools/motion/voix/conseils/voix-et-musique-stockage.mp3
node tools/motion/render.cjs marchands-3d v f w --audio=tools/motion/voix/conseils/voix-et-musique-marchands.mp3
node tools/motion/render.cjs entreprises-3d v f w --audio=tools/motion/voix/conseils/voix-et-musique-entreprises.mp3
```

### Boost WhatsApp (`boost-whatsapp`, `boost-whatsapp-court`, `boost-whatsapp-conseil`)

Une paire : la vidéo de fonction (écrans, appel « 1 mois de l'offre Pro offert ») et la vidéo de conseils (aucun
écran d'application, mention discrète). Écrans : `php artisan demo:stockage` dans Jibiat Marchand (boutique Aminata
Mode et sa pub « messages WhatsApp »), servie en local, puis `capture-boost-whatsapp.cjs` ; ce qui vient de Meta
(comptes, page, public estimé, textes de l'IA) est joué dans le navigateur. La pub Facebook et le WhatsApp du client
sont des maquettes (`props/boost-wa/`) qui reprennent les messages du bot (`ReplyBot`, `ModelsOnWhatsApp`,
`LiveCheckout`). Voix off et musique dans `voix/boost-whatsapp/`. `focusLift` remonte les zones filmées de près
au-dessus des sous-titres.

```bash
node tools/motion/capture-boost-whatsapp.cjs
node tools/motion/render.cjs boost-whatsapp v f w --audio=tools/motion/voix/boost-whatsapp/voix-et-musique-fonction.mp3
node tools/motion/render.cjs boost-whatsapp-court v f w --audio=tools/motion/voix/boost-whatsapp/voix-et-musique-courte.mp3
node tools/motion/render.cjs boost-whatsapp-conseil v f w --audio=tools/motion/voix/boost-whatsapp/voix-et-musique-conseil.mp3
```

Musique ou voix off : `node tools/motion/render.cjs <scène> v --audio=fichier.mp3` (le son est coupé à la fin
de la vidéo). Copies légères pour les sites (sans le son, avec leur image d'attente) :
`tools/motion/site-copies.sh public/marketing/videos deux-applications-v deux-applications-w …`.

## Textes de la voix off

À lire calmement, une phrase par plan. Les durées sont celles des plans.

**deux-applications**
1. (2,8 s) Vous vendez. Ils livrent. Et tout est relié.
2. (4,6 s) La commande arrive dans Jibiat Marchand, d'où qu'elle vienne.
3. (4,2 s) Elle part chez l'entreprise de livraison en un clic, sans rien ressaisir.
4. (3,8 s) Le livreur la reçoit sur son téléphone.
5. (4,2 s) Et les statuts et l'argent reviennent tout seuls.
6. (3,8 s) Jibiat Marchand et Jibiat. Essai gratuit.

**marchand-livreur-fiable**
1. (2,6 s) Votre livreur ne répond plus ?
2. (5 s) Choisissez une entreprise fiable, d'après ses vrais résultats.
3. (3,8 s) Touchez « Connecter ». Pas de clé, pas de technicien.
4. (4 s) Vous autorisez, c'est connecté.
5. (4,2 s) Vos commandes partent en un clic, et vous suivez chaque colis.
6. (3,8 s) Des livreurs fiables, en un clic. Jibiat Marchand.

**marchand-suivi-argent**
1. (2,8 s) Où est mon colis ? Où est mon argent ?
2. (4,4 s) Chaque colis, en direct : ramassé, en route, livré.
3. (4,6 s) Votre argent, au franc près.
4. (4 s) Payé par Wave ou Orange Money, avec son relevé.
5. (3,8 s) Demandez l'application Jibiat à votre livreur.

**marchand-boutique**
1. (2,6 s) Votre boutique vend même quand vous dormez.
2. (3,6 s) Votre boutique, à votre image : votre nom, vos photos, vos produits.
3. (3,4 s) Le client choisit, jour et nuit, depuis son téléphone.
4. (3,6 s) Photo, taille, couleur, prix clair.
5. (3,2 s) Ajouté au panier.
6. (3,2 s) Il commande en un toucher.
7. (3,6 s) Son nom, son quartier, c'est tout. Pas de compte à créer.
8. (3,6 s) Livraison calculée, paiement à la livraison.
9. (3,2 s) Commande reçue, même à 3 heures du matin.
10. (4,2 s) Le matin, elle vous attend : un toucher pour confirmer, et la livraison part.
11. (3,8 s) Elle vend même quand vous dormez. Un mois de Pro offert.

**marchand-assistant**
1. (2,6 s) Un assistant dans votre espace marchand.
2. (3,6 s) Un message WhatsApp devient une commande.
3. (3,6 s) Une photo devient une fiche produit.
4. (3,6 s) Il prépare vos réponses aux clients.
5. (3,6 s) Il écrit vos publications.
6. (3,6 s) Il répond sur vos chiffres.
7. (4 s) Vous vendez, il fait le reste. Un mois de Pro offert.

**marchand-ia-commande**
1. (2,6 s) Un client vous écrit sur WhatsApp ?
2. (4,6 s) Collez son message, même mal écrit.
3. (4,4 s) L'assistant remplit la commande : numéro, nom, quartier, article.
4. (4,2 s) Et les frais de livraison de son quartier.
5. (4,2 s) Vous vérifiez, c'est enregistré.
6. (3,8 s) Collez, vérifiez, c'est commandé. Jibiat Marchand.

**marchand-ia-photo**
1. (2,6 s) Une photo, une fiche produit.
2. (4,4 s) Prenez le produit en photo.
3. (4,6 s) L'assistant écrit le nom, la description et les mots-clés.
4. (4,2 s) Même les couleurs et les tailles. Vous fixez le prix.
5. (3,8 s) Votre catalogue en quelques minutes. Jibiat Marchand.

**marchand-ia-reponses**
1. (2,6 s) Cinquante messages sans réponse ?
2. (4,2 s) Le client demande la taille, le prix, la livraison.
3. (5 s) L'assistant prépare la réponse, avec vos vrais prix et votre stock.
4. (3,6 s) Vous relisez, vous envoyez.
5. (3,8 s) Répondez vite, vendez plus. Jibiat Marchand.

**marchand-ia-reseaux**
1. (2,6 s) Pas d'idée pour votre publication ?
2. (5 s) Trois textes prêts à publier, au bon prix, avec les hashtags.
3. (4,4 s) Facebook, Instagram, TikTok, en un clic.
4. (4,6 s) Et vous voyez ce que rapporte chaque réseau.
5. (3,8 s) Publiez mieux, sachez ce qui vend. Jibiat Marchand.

**marchand-ia-chiffres**
1. (2,6 s) Qu'est-ce qui se vend le mieux ?
2. (5 s) Posez la question, comme à un ami.
3. (4,6 s) Et chaque matin, vos conseils du jour.
4. (3,8 s) Vos chiffres vous parlent enfin. Jibiat Marchand.

**marchand-essai-pro**
1. (2,6 s) Un mois de Pro offert.
2. (4,4 s) Toute l'offre Pro, gratuite pendant un mois, sans carte bancaire.
3. (4,4 s) L'assistant, WhatsApp automatique, les statistiques.
4. (4 s) Vos commandes en dix secondes.
5. (4 s) Essayez Pro gratuitement, sur jibiat-marchand.com.

**entreprise-productivite**
1. (2,6 s) Trouvez des clients. Livrez plus.
2. (4 s) Les marchands de Jibiat Marchand cherchent un livreur, et ils vous trouvent.
3. (3,8 s) Leurs colis arrivent chez vous. Un toucher pour accepter.
4. (4,2 s) Les courses partent seules au bon livreur.
5. (4,2 s) Un problème ? Vous êtes prévenu tout de suite.
6. (4,2 s) Le point de caisse prend deux minutes.
7. (4 s) Et chaque colis est suivi en direct.
8. (4 s) Plus de clients, plus de colis. Jibiat, essai gratuit.

**entreprise-assignation-auto**
1. (2,6 s) Qui ramasse quoi ? Le planning décide.
2. (4,6 s) Une règle par livreur, avec son remplaçant.
3. (4 s) Les livraisons du jour aussi.
4. (4,6 s) La course part sans que vous touchiez à rien.
5. (4,4 s) Livreur injoignable ? Un autre prend le relais.
6. (3,8 s) Fini de tout répartir à la main. Jibiat.

**entreprise-alertes**
1. (2,6 s) Les problèmes, avant qu'ils coûtent.
2. (4,4 s) Les ramassages en retard, avant l'heure limite.
3. (4 s) Un livreur injoignable ? Vous le savez tout de suite.
4. (4,4 s) Les échecs se décident d'un toucher.
5. (4 s) Et les colis qui traînent chez un livreur sont signalés.
6. (3,8 s) Rien ne vous échappe. Jibiat.

**entreprise-points**
1. (2,8 s) Vos livreurs ont encaissé combien ?
2. (4,4 s) Jibiat le sait, au franc près, livreur par livreur.
3. (4,8 s) Il verse, vous cochez, c'est validé.
4. (4 s) Et le livreur voit ce qu'il doit.
5. (3,8 s) Le point de caisse en deux minutes. Jibiat.

**entreprise-suivi**
1. (2,8 s) Où est le colis ? Tout le monde le sait.
2. (4,2 s) Qui ramasse, qui livre, où il en est.
3. (4,4 s) Chaque étape est notée toute seule.
4. (4,2 s) Et le destinataire suit son colis.
5. (3,8 s) Fini les appels « il est où ? ». Jibiat.

**entreprise-clients-autonomes**
1. (2,8 s) Et si vos clients saisissaient eux-mêmes ?
2. (4,6 s) Ils collent un message, la course est prête.
3. (4 s) Ils suivent leurs colis tout seuls.
4. (4 s) Un fichier Excel ? Cent courses d'un coup.
5. (4,2 s) Leur boutique en ligne envoie les courses toute seule.
6. (3,8 s) Zéro ressaisie pour votre équipe. Jibiat.

**entreprise-nouveaux-clients**
1. (2,8 s) Vos prochains clients sont déjà sur Jibiat Marchand.
2. (4,2 s) Cochez « Figurer dans l'annuaire ». C'est compris dans toutes les formules.
3. (4,6 s) Les e-commerçants de Jibiat Marchand vous trouvent, avec vos vrais résultats.
4. (4,4 s) Ils vous contactent directement. Un toucher pour accepter.
5. (4 s) Et leurs colis arrivent tout seuls.
6. (3,8 s) Des clients qui vous trouvent, sans démarcher. Jibiat.

**entreprise-livreur**
1. (2,6 s) Une application pour vos livreurs.
2. (4,4 s) Ses missions dans l'ordre, même sans réseau.
3. (4 s) Ce qu'il doit verser, ce qu'il a gagné.
4. (4,2 s) Et vous voyez qui est libre.
5. (3,8 s) Des livreurs bien équipés. Jibiat.

**entreprise-presentation** (voix « Tony » d'ElevenLabs, fichiers dans `voix/` ; chaque plan dure le temps de sa phrase ;
rendu : `node tools/motion/render.cjs entreprise-presentation w v f --audio=tools/motion/voix/presentation-voix.m4a`,
copie du site : `AVEC_SON=1 tools/motion/site-copies.sh public/marketing/videos entreprise-presentation-w`)
1. (4,4 s) Vous dirigez une entreprise de livraison ? Les courses notées dans un cahier, les appels toute la journée…
2. (3,8 s) … et l’argent du soir qu’on recompte, livreur par livreur.
3. (3,8 s) Jibiat met tout ça dans une seule application. Voyons comment.
4. (5,2 s) Votre entreprise apparaît dans l’annuaire Jibiat, avec vos vrais résultats : les e-commerçants vous trouvent.
5. (4,8 s) Depuis Jibiat Marchand, ils se connectent à vous en un clic. Pas de clé, pas de technicien.
6. (4,4 s) Vous recevez leur demande, et un toucher suffit pour les accepter.
7. (5,4 s) Vos e-commerçants créent leurs courses eux-mêmes : un message WhatsApp collé, et la course est prête.
8. (5 s) Leur boutique en ligne vous envoie les commandes toute seule. Fini les appels pour noter une adresse.
9. (4,2 s) Et pour les gros volumes, un fichier Excel : cent courses d’un coup.
10. (5,4 s) Votre planning décide qui ramasse et qui livre, commune par commune, avec un remplaçant pour chacun.
11. (5 s) Chaque course est confiée au bon livreur, automatiquement. Et vous gardez la main à tout moment.
12. (5,4 s) Le livreur voit ses missions sur son téléphone, dans l’ordre. L’application marche même sans réseau.
13. (5,4 s) Le destinataire est prévenu sur WhatsApp, suit son colis, et donne son code à la livraison.
14. (4,8 s) Au bureau, vous suivez chaque course en temps réel : qui ramasse, qui livre, où il en est.
15. (5 s) Un ramassage en retard, un livreur injoignable : Jibiat vous alerte avant que ça coûte.
16. (4,8 s) Un colis refusé ? Relivrer, retourner ou reporter : vous décidez d’un toucher.
17. (5 s) Le soir, l’argent que chaque livreur doit verser est déjà calculé, au franc près.
18. (4,8 s) Il verse, vous vérifiez, vous validez. Le point de caisse prend deux minutes.
19. (5,4 s) L’argent des e-commerçants est prêt : payé par Wave ou Orange Money, avec un relevé course par course.
20. (5 s) Vos chiffres du jour et du mois : courses, réussite, chiffre d’affaires.
21. (5,2 s) Par livreur, par client, par zone. Et chaque lundi, le rapport de la semaine arrive sur WhatsApp.
22. (5,6 s) Jibiat : toute votre entreprise de livraison dans une seule application. Essayez-le gratuitement sur jibiat.com.

**entreprise-chiffres**
1. (2,6 s) Votre entreprise, en vrais chiffres.
2. (4,6 s) Courses, réussite, chiffre d'affaires.
3. (4,2 s) Par livreur, par client, par zone, et le rapport chaque lundi sur WhatsApp.
4. (3,8 s) Pilotez avec les vrais chiffres. Jibiat.
