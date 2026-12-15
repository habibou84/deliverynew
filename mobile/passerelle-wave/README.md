# Passerelle Wave

Petite application Android (native, sans bibliothèque) à installer sur le téléphone où **Wave Business** reçoit les
paiements de la plateforme. Elle lit la notification « Paiement réussi! … a payé 200F … » et la transmet à Jibiat
(`POST /api/webhooks/wave-notifications`), qui valide seul le paiement annoncé du même numéro et du même montant
(`app/Services/Platform/WaveNotifications.php`). Les notifications des autres applications ne sont pas lues, et
seuls les paiements reçus sont transmis : les autres notifications de Wave (achats, transferts, soldes) restent sur le
téléphone.

## Protections
- **Clé du téléphone** : à la liaison, l'application crée une clé dans le coffre d'Android (Android Keystore), d'où elle
  ne peut pas sortir, et signe chaque envoi (heure et contenu, en-têtes `X-Passerelle-*`). Le serveur retient la
  première clé reçue avec le code de liaison (`App\Services\Payments\GatewayDevice`) : le code recopié ailleurs ne
  permet ni d'annoncer un paiement ni de répondre à la place du téléphone.
- **Vraie application Wave seulement** (`WaveSource`) : nom exact (`com.wave.business`, `com.wave.personal`) et
  signature retenue la première fois. Une application dont le nom contient seulement « wave », ou une fausse Wave
  installée à la place de la vraie, n'est pas écoutée.
- **Code de validation** (étape 7) : 4 à 8 chiffres choisis sur le téléphone, gardés hachés par le serveur, demandés
  avant chaque « Reçu » ou « Non reçu ». Cinq codes faux : réponse bloquée 15 minutes (la console répond toujours).
  Code oublié : relier de nouveau le téléphone.
- **Version finale signée par une clé privée** (voir « Clé de signature ») : pas de mode débogage, et personne d'autre
  ne peut fabriquer une mise à jour qui s'installe par-dessus.
- Sur le téléphone : verrouillage d'écran, débogage USB désactivé, aucune autre application que Wave Business et la
  Passerelle.

## Passer de la version 2 à la version 3
La version 3 n'est plus signée avec l'ancienne clé (qui était dans le dépôt) : elle ne s'installe pas par-dessus la
version 2. Sur chaque téléphone : désinstaller Passerelle Wave, installer la version 3, refaire les étapes, puis
**relier de nouveau** le téléphone (nouveau code de liaison dans la console ou les réglages de l'agence) et choisir le
code de validation. Tant qu'un téléphone reste en version 2, il transmet encore les paiements, mais la console le
signale (« Ancienne application ») et il ne peut plus répondre « Reçu » depuis l'alarme.

## Installer
1. Télécharger l'APK depuis le téléphone : console Jibiat › Paiements Wave › « Télécharger l'application Passerelle »
   (agences : Réglages › Courses › Paiement à la porte). Adresse directe : `<serveur>/app/passerelle.apk`. Le workflow
   GitHub « Passerelle Wave » dépose chaque nouvelle version sur le serveur (préproduction pour `main`, production
   pour `production`) ; elle reste aussi dans GitHub › Actions › Artifacts.
2. L'installer sur le téléphone (autoriser l'installation depuis cette source).
3. Dans l'application : autoriser l'accès aux notifications. Si Android refuse (« paramètre restreint », Android 13 et
   plus) : Paramètres › Applications › Passerelle Wave › menu ⋮ › Autoriser les paramètres restreints, puis recommencer.
4. Console Jibiat › Paiements Wave › Validation automatique › « Relier le téléphone » : copier le code de liaison
   (montré une seule fois) et le coller dans l'application.
5. Batterie : « Ne pas optimiser » pour Passerelle Wave, sinon Android peut l'endormir.
6. « Essayer la liaison » : la console affiche « Téléphone relié, vu … ».
7. Facultatif, agences qui encaissent par **Orange Money** à la porte : étape « Orange Money : autoriser les SMS ».
   La carte SIM du numéro Orange Money de l'agence doit être dans ce téléphone. Seuls les SMS d'Orange Money
   (« Transfert de … recu de … »), envoyés par le numéro court **+454** ou sous le nom Orange Money, sont transmis ; les
   autres SMS, et ceux d'un numéro de téléphone ordinaire, ne sont ni lus ni envoyés. Même
   remarque que l'étape 3 si Android refuse l'autorisation (« paramètre restreint »).

8. Étape « Sonnerie des paiements à valider » : autoriser les notifications (et l'affichage plein écran sur
   Android 14 et plus), puis « Essayer la sonnerie ».
9. Étape « Code de validation » : choisir le code demandé avant chaque réponse donnée sur le téléphone.

## Téléphone dédié aux paiements (version 2.0)
- **Écran principal** : il reste allumé. Le dernier paiement reçu s'affiche en grand (vert : validé ; orange : reçu
  mais aucun paiement annoncé ne correspond), avec un son bref.
- **Service permanent** (`Watch`) : il repart seul quand le téléphone se rallume. Toutes les 30 secondes il envoie à
  Jibiat un signe de vie (batterie, branchement, accès aux notifications). Téléphone muet depuis 10 minutes, débranché
  sous 20 % de batterie ou accès aux notifications retiré : Jibiat prévient par e-mail (et WhatsApp pour la plateforme).
- **Alarme** (`AlarmActivity`) : un paiement déclaré payé attend une décision (facture de la plateforme, ou paiement à
  la porte déclaré par un livreur). Le téléphone sonne comme un réveil, au volume maximum du canal « alarme », même en
  silencieux, et affiche l'écran rouge : **Reçu**, **Non reçu** (à confirmer) ou **Je m'en occupe** (silence de cinq
  minutes, puis la sonnerie reprend). Reçu et Non reçu demandent le code de validation ; la réponse est envoyée à
  Jibiat.
- Le téléphone doit rester branché : le service empêche le processeur de s'endormir.

## À savoir
- Le téléphone doit rester allumé et connecté. Réseau coupé : les notifications sont gardées et renvoyées (nouvel
  essai après 5 secondes, 15 secondes, puis toutes les minutes).
- Les notifications de Wave Business doivent rester activées (l'annonce vocale n'est pas nécessaire).
- Téléphone perdu ou changé : console › « Délier », ou « Relier un autre téléphone » (l'ancien code ne marche plus).
- Application interne : elle n'est pas publiée sur Google Play.

## Clé de signature
La clé qui signe l'application n'est pas dans le dépôt. Elle est donnée au workflow « Passerelle Wave » par deux secrets
du dépôt (GitHub › Settings › Secrets and variables › Actions) :
- `PASSERELLE_KEYSTORE_BASE64` : le fichier de clés (`.jks`), en base64 ;
- `PASSERELLE_KEYSTORE_PASSWORD` : son mot de passe (alias `passerelle`).

Créer la clé (une seule fois, à garder en lieu sûr : sans elle, la version suivante ne s'installe plus par-dessus) :
```bash
keytool -genkeypair -v -keystore passerelle.jks -alias passerelle -keyalg RSA -keysize 3072 -validity 10000 \
  -dname "CN=Passerelle Jibiat" -storepass "<mot de passe>"
base64 -w0 passerelle.jks   # valeur du secret PASSERELLE_KEYSTORE_BASE64
```
Sans ces secrets, le workflow compile l'application pour vérification mais ne la dépose pas sur le serveur.

## Compiler
```bash
cd mobile/passerelle-wave && ./gradlew assembleDebug   # essai local : app/build/outputs/apk/debug/app-debug.apk
PASSERELLE_KEYSTORE=/chemin/passerelle.jks PASSERELLE_KEYSTORE_PASSWORD=… ./gradlew assembleRelease   # version signée
```
