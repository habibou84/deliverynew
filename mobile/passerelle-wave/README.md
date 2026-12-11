# Passerelle Wave

Petite application Android (native, sans bibliothèque) à installer sur le téléphone où **Wave Business** reçoit les
paiements de la plateforme. Elle lit la notification « Paiement réussi! … a payé 200F … » et la transmet à Jibiat
(`POST /api/webhooks/wave-notifications`), qui valide seul le paiement annoncé du même numéro et du même montant
(`app/Services/Platform/WaveNotifications.php`). Les notifications des autres applications ne sont pas lues, et
seuls les paiements reçus sont transmis : les autres notifications de Wave (achats, transferts, soldes) restent sur le
téléphone.

## Installer
1. Télécharger l'APK : GitHub › Actions › « Passerelle Wave » › dernière exécution › Artifacts.
2. L'installer sur le téléphone (autoriser l'installation depuis cette source).
3. Dans l'application : autoriser l'accès aux notifications. Si Android refuse (« paramètre restreint », Android 13 et
   plus) : Paramètres › Applications › Passerelle Wave › menu ⋮ › Autoriser les paramètres restreints, puis recommencer.
4. Console Jibiat › Paiements Wave › Validation automatique › « Relier le téléphone » : copier le code de liaison
   (montré une seule fois) et le coller dans l'application.
5. Batterie : « Ne pas optimiser » pour Passerelle Wave, sinon Android peut l'endormir.
6. « Essayer la liaison » : la console affiche « Téléphone relié, vu … ».
7. Facultatif, agences qui encaissent par **Orange Money** à la porte : étape « Orange Money : autoriser les SMS ».
   La carte SIM du numéro Orange Money de l'agence doit être dans ce téléphone. Seuls les SMS dont l'expéditeur est
   Orange Money (« Transfert de … recu de … ») sont transmis ; les autres SMS ne sont ni lus ni envoyés. Même
   remarque que l'étape 3 si Android refuse l'autorisation (« paramètre restreint »).

## À savoir
- Le téléphone doit rester allumé et connecté. Réseau coupé : les notifications sont gardées et renvoyées (nouvel
  essai après 5 secondes, 15 secondes, puis toutes les minutes).
- Les notifications de Wave Business doivent rester activées (l'annonce vocale n'est pas nécessaire).
- Téléphone perdu ou changé : console › « Délier », ou « Relier un autre téléphone » (l'ancien code ne marche plus).
- L'APK est signé avec la clé du dépôt (`app/passerelle.keystore`) pour qu'une nouvelle version s'installe par-dessus
  l'ancienne. Application interne : elle n'est pas publiée sur Google Play.

## Compiler
```bash
cd mobile/passerelle-wave && ./gradlew assembleDebug   # APK : app/build/outputs/apk/debug/app-debug.apk
```
