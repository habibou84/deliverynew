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
| `marchand-gratuit` | E-commerçants (campagne, acte « gratuit ») : ce que tu saisis toi-même ne te coûte rien | 25 s |
| `marchand-live-auto` | E-commerçants (campagne, acte « automatiser ») : le live TikTok, les codes sur WhatsApp, les commandes toutes seules | 35 s |
| `entreprise-gratuit` | Entreprises de livraison (campagne, acte « gratuit ») : 0 F, pour toujours | 26 s |
| `entreprise-dispatch-main` | Entreprises de livraison (campagne, acte « ce que vous perdez ») : le dispatch à la main, puis l'assignation automatique du Pro | 26 s |

Trois formats par scène, dans `out/` (non versionné) :

- `-v` : 1080 × 1920, TikTok, Reels, Stories (textes hors des zones couvertes par les boutons de TikTok) ;
- `-f` : 1080 × 1350, fil Facebook et Instagram ;
- `-w` : 1920 × 1080, sites.

## Fichiers

- `scenes/<scène>.js` : les plans (accroche, téléphone, fin). Un plan téléphone donne la capture, le titre
  (`*mots*` en couleur de la marque, `_mots_` en couleur de l'autre), l'approche (`zoom`, `focus`), un cadre
  (`ring`), un toucher (`tap`) et des pastilles (`pill`/`pills`), en coordonnées de la capture (390 × 844).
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
- `capture-marchand.cjs` : écrans actuels de Jibiat Marchand sur téléphone (accueil par glissement, page par page,
  et son aide « Glissez pour passer d'une page à l'autre », nouvelle commande, boutique en ligne) dans `assets/m-*`,
  et la conversation WhatsApp du live au nom de la boutique.
- `captures.cjs` : date de chaque capture (`assets/captures.json`). Les scripts `capture*.cjs` l'écrivent ; `render.cjs`
  **refuse** une scène dont une capture est plus ancienne que la dernière modification des écrans de son application
  (`resources/js` du dépôt Jibiat, ou de Jibiat Marchand dans `MARCHAND_REPO`, par défaut le dossier `ecommerce`
  voisin). Les anciennes captures n'ont pas de date : refaites-les avant de remonter une vidéo
  (`--anciennes-captures` seulement pour remonter une ancienne vidéo telle quelle).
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

Voix de campagne : la voix reste d'un seul tenant (jamais coupée entre deux phrases) ; chaque plan commence au
début de sa phrase, d'après les temps des mots donnés par ElevenLabs. On dit « automatiquement », jamais « tout seul ».

**marchand-gratuit** (voix « Tony », `voix/campagne/marchand-gratuit.mp3` → `voix/campagne/marchand-gratuit-voix.m4a` ; gratuit, puis la partie payante)
1. Une appli pour ta boutique, à zéro franc ?
2. C'est simple : tu glisses le doigt, une page pour chaque chose.
3. Tes commandes, notées en dix secondes : tu colles le message du client, et tout se remplit.
4. Ton stock se met à jour automatiquement.
5. Tes livraisons partent en un toucher.
6. Pas de livreur ? Des entreprises de livraison t'attendent dans l'annuaire : tu vois leurs prix depuis ton quartier et leurs vrais résultats, et tu te connectes en un toucher.
7. Ta boutique en ligne, ouverte jour et nuit, à ton nom.
8. Tout ce que tu fais toi-même ne te coûte rien.
9. Et si tu veux aller plus loin, Jibiat Marchand prend les commandes à ta place.
10. Pendant ton live, le client envoie le code de l'article sur WhatsApp : la pièce est gardée et la commande enregistrée automatiquement. Tu restes devant la caméra, et tu vends plus en un seul live.
11. Sur WhatsApp, tu discutes avec ta cliente, puis tu écris « récap ». Le récapitulatif part automatiquement, avec les photos et le total. Elle touche « Je confirme » : la commande est enregistrée. Plus rien à recopier, plus d'erreur de commande.
12. Les commandes de tes pubs Facebook arrivent enregistrées, et tu vois combien chaque pub t'a rapporté. Ton argent va sur ce qui vend.
13. Tu paies seulement les commandes enregistrées pour toi. (Pas de prix dans la vidéo.)
14. Crée ta boutique gratuitement : sur le site Jibiat Marchand point com, ou en écrivant « Inscription » sur WhatsApp, au numéro à l'écran.

**marchand-live-auto** (voix « Tony », `voix/campagne/marchand-live-auto.mp3` → `voix/campagne/marchand-live-auto-voix.m4a`)
1. (3,64 s) Deux cents messages pendant ton live, et tu n'en notes aucun.
2. (3,92 s) Ton live en cinq étapes simples : Jibiat Marchand te guide.
3. (2,96 s) Le client envoie le code de l'article sur ton WhatsApp.
4. (2,72 s) Jibiat Marchand lui répond, et garde la pièce.
5. (2,08 s) Il donne son quartier : c'est noté.
6. La commande s'enregistre automatiquement, pendant que tu restes devant la caméra.
7. (3,28 s) À la fin du live, tout part au livreur, en un toucher.
8. (7,51 s) Toi, tu fais ton live : Jibiat Marchand enregistre les commandes, et tes cinquante premières sont offertes.

**entreprise-gratuit** (voix « Tony », `voix/campagne/entreprise-gratuit.mp3` → `voix/campagne/entreprise-gratuit-voix.m4a` ; gratuit, puis le Pro et ce que l'entreprise y gagne)
1. Gérer votre entreprise de livraison : zéro franc.
2. Des courses illimitées, saisies par votre équipe ou par vos e-commerçants.
3. L'application de vos livreurs : itinéraire, missions et argent, tout est clair.
4. La caisse, les reversements et la paie, au franc près.
5. Le client suit son colis, et aide le livreur à le trouver.
6. Et de nouveaux clients viennent à vous : les e-commerçants de Jibiat Marchand trouvent votre entreprise dans l'annuaire, se connectent en un toucher, et leurs commandes arrivent chez vous. (Annuaire : gratuit.)
7. Zéro franc, pour toujours. Rien à installer : un téléphone suffit.
8. Et si vous voulez aller plus loin, passez au Pro.
9. Vos e-commerçants écrivent à votre numéro WhatsApp : la commande est prise et la course enregistrée automatiquement. Vous traitez beaucoup plus de commandes, sans personne de plus pour les saisir.
10. Chaque course est confiée automatiquement au bon livreur, ou à son remplaçant s'il ne répond pas. Vous n'avez rien à faire, et vos livreurs partent plus tôt.
11. Le matin, chaque client confirme sa livraison sur WhatsApp et dit comment il paiera. Moins de clients absents, moins de courses échouées.
12. Prenez les paiements Wave et Orange Money directement à la porte : ils sont vérifiés automatiquement. Moins de cash dans la main de vos livreurs, moins d'argent qui manque le soir.
13. Les appels du livreur au client sont notés sur la course, avec l'heure et la durée réelles. Un client « injoignable » a-t-il vraiment été appelé ? Vous le savez. Moins de courses échouées pour rien, et des livreurs plus sérieux. (Phrases ajoutées après coup (annuaire, preuve d'appel) : voix/campagne/entreprise-gratuit.mp3 est déjà monté.)
14. En fin de tournée, le chemin retour confie à vos livreurs des colis à livrer en rentrant. Chaque trajet rapporte : plus de livraisons par jour, avec la même équipe.
14 bis. Avec le relais, vos livreurs se passent les colis sur le terrain : celui qui a ramassé le colis le remet à celui qui va le livrer, en scannant un QR code. Plus besoin de repasser par la base. Moins de trajets, et des colis livrés plus tôt. (Pro ; démo : php tools/motion/demo-relais.php, capture j-relais.)
15. Enregistrez vos courses vous-même : c'est gratuit, pour toujours. Le Pro, en abonnement au mois, automatise tout le reste. Commencez sur jibiat point com.

**entreprise-dispatch-main** (voix « Tony », `voix/campagne/entreprise-dispatch-main.mp3` → `voix/campagne/entreprise-dispatch-main-voix.m4a`)
1. (4,04 s) De huit heures à vingt heures au téléphone, pour dire qui livre quoi ?
2. (2,44 s) Cent courses confiées à la main, c'est votre journée.
3. (3,36 s) Avec le Pro, le planning dit qui ramasse et qui livre où.
4. Chaque course est confiée automatiquement au bon livreur.
5. (2,84 s) Au moindre souci, Jibiat vous prévient tout de suite.
6. (1,4 s) Récupérez vos journées.
7. Le Pro, c'est un abonnement au mois. Et la saisie de vos courses reste gratuite, pour toujours.

**entreprise-chiffres**
1. (2,6 s) Votre entreprise, en vrais chiffres.
2. (4,6 s) Courses, réussite, chiffre d'affaires.
3. (4,2 s) Par livreur, par client, par zone, et le rapport chaque lundi sur WhatsApp.
4. (3,8 s) Pilotez avec les vrais chiffres. Jibiat.

**marchand-aveugle** (M2, voix d'un seul tenant, 52 s)
Tu vends tous les jours… mais tu sais vraiment combien tu gagnes ? / Une commande oubliée dans WhatsApp, c'est un client parti chez quelqu'un d'autre. / Tu vends une robe que tu n'as plus : tu t'excuses, et tu perds la vente. / L'argent reste chez le livreur, et le soir, tu ne sais pas qui te doit quoi. / Ton meilleur client de l'an dernier ? Tu ne t'en souviens même plus. / Et tu paies des pubs sans savoir lesquelles te ramènent des commandes. / Avec Jibiat Marchand, chaque commande est enregistrée : plus rien ne se perd entre deux messages. / Ton stock se met à jour automatiquement : tu ne vends que ce que tu as. / Tu vois l'argent chez chaque livreur. Le soir, tes comptes tombent juste. / Chaque client a sa fiche : tu sais qui revient, et tu relances ceux qui ne reviennent plus. / Et tu sais quelles pubs vendent vraiment : ton argent va au bon endroit. / Arrête de vendre à l'aveugle. Crée ta boutique gratuitement : sur le site Jibiat Marchand point com, ou en écrivant « Inscription » sur WhatsApp, au numéro à l'écran.
(Démo : `demo-argent-marchand.php` met de l'argent chez le livreur de la boutique avant les captures.)

**entreprise-aveugle** (J3, voix d'un seul tenant, 70 s ; la preuve d'appel est annoncée comme Pro)
Vingt-trois heures. Il manque encore de l'argent dans la caisse. / Sans outil, vous ne savez pas combien chaque livreur a encaissé : l'argent manque, et personne ne sait où. / Un colis oublié, un client prévenu trop tard : la course échoue, et vous ne la faites pas payer. / Un client « injoignable »… mais l'a-t-on vraiment appelé ? / Vos e-commerçants attendent leur argent et vous appellent sans arrêt. Un jour, ils partent chez un autre. / Et vous passez vos journées au téléphone, au lieu de faire grandir votre entreprise. / Avec Jibiat, vous voyez l'argent chez chaque livreur, au franc près. Le point de caisse prend deux minutes, et les écarts sautent aux yeux. / Chaque course est suivie, de la prise en charge à la livraison : rien ne se perd. / Avec le Pro, les appels du livreur sont notés sur la course : vous savez qui a vraiment appelé. / Ce que vous devez à chaque e-commerçant est calculé automatiquement : il vous fait confiance, et il reste. / Vos chiffres par livreur, par client et par zone : vous savez où vous gagnez, et où vous perdez. / Arrêtez de livrer à l'aveugle. Enregistrez vos courses vous-même : c'est gratuit, pour toujours. Et pour aller plus loin, le Pro automatise le reste, avec un abonnement au mois. Sur jibiat point com.
