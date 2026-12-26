// Fonction (avec appel) : le Boost WhatsApp de Jibiat Marchand. La pub ouvre une discussion WhatsApp, la vente
// automatique envoie l'article, prend la taille et le quartier, puis le récapitulatif « Je confirme » ; « Mes boosts »
// compte les discussions et les commandes. Voix off « Virginie » d'ElevenLabs avec la musique
// (voix/boost-whatsapp/voix-et-musique-fonction.mp3), sous-titrée. Écrans : capture-boost-whatsapp.cjs (assistant Boost
// et Mes boosts dans la démonstration ; pub Facebook et WhatsApp du client reconstitués d'après les messages du bot).
// Rendu : node tools/motion/render.cjs boost-whatsapp v f w --audio=tools/motion/voix/boost-whatsapp/voix-et-musique-fonction.mp3
;(function () {
  const END = 59.2
  const A = (n) => `assets/boostwa-${n}.png`
  const shots = [
    { at: 0, type: 'phone', src: 'assets/conseilwa-flood.png', title: 'Trop de messages *à la fois* ?',
      caption: 'Votre pub fait écrire des clients sur WhatsApp… mais vous n’arrivez pas à répondre à tout le monde ?',
      zoom: [1, 1.15], zoomAt: [0.3, 4.5], focus: [195, 300] },
    { at: 5.32, type: 'phone', app: 'marchand', src: A('but'), title: 'La pub, *depuis votre téléphone*',
      caption: 'Avec Jibiat Marchand, vous créez la pub depuis votre téléphone.',
      zoom: [1, 1.25], zoomAt: [0.4, 3], focus: [195, 600] },
    { at: 9.27, type: 'phone', app: 'marchand', src: A('but-choisi'), title: 'But : *messages WhatsApp*',
      caption: 'Choisissez « Recevoir des messages WhatsApp »…',
      zoom: [1, 1.4], zoomAt: [0.2, 1.4], focus: [195, 516], ring: { at: 0.6, x: 20, y: 480, w: 350, h: 72 } },
    { at: 11.4, type: 'phone', app: 'marchand', src: A('produit-choisi'), title: 'Puis *votre article*',
      caption: '… puis votre article.',
      zoom: [1, 1.4], zoomAt: [0.2, 1.4], focus: [195, 758], ring: { at: 0.6, x: 20, y: 724, w: 350, h: 68 } },
    { at: 13.48, type: 'phone', app: 'marchand', src: A('ia-choisi'), title: 'L’IA *écrit le texte*',
      caption: 'L’IA vous propose le texte.',
      zoom: [1, 1.3], zoomAt: [0.2, 1.6], focus: [195, 300], ring: { at: 0.5, x: 20, y: 262, w: 350, h: 76 } },
    { at: 15.53, type: 'phone', app: 'marchand', src: A('budget'), title: 'Votre budget, *modifiable à tout moment*',
      caption: 'Vous choisissez votre budget par jour, et vous pouvez le changer à tout moment.',
      zoom: [1, 1.4], zoomAt: [0.3, 2], focus: [195, 311], ring: { at: 0.9, x: 20, y: 278, w: 350, h: 66 }, tap: { at: 0.6, x: 195, y: 310 } },
    { at: 19.67, type: 'phone', src: A('pub-tap'), title: 'Le client touche *« Envoyer un message »*',
      caption: 'Le client touche « Envoyer un message »…',
      zoom: [1, 1.45], zoomAt: [0.2, 1.5], focus: [195, 659], ring: { at: 0.8, x: 182, y: 637, w: 198, h: 44 }, tap: { at: 0.5, x: 281, y: 659 } },
    { at: 22.22, type: 'phone', src: A('wa-2'), title: 'La discussion *s’ouvre avec vous*',
      caption: '… la discussion s’ouvre avec vous.',
      zoom: [1, 1.3], zoomAt: [0.2, 1.6], focus: [195, 274], ring: { at: 0.6, x: 72, y: 204, w: 312, h: 140 } },
    { at: 24.25, type: 'phone', src: A('wa-2'), title: 'Photo, prix, *tailles en stock*',
      caption: 'Tout de suite, il reçoit l’article de la pub, avec la photo, le prix et les tailles en stock.',
      zoom: [1.2, 1.5], zoomAt: [0, 4], focus: [195, 606], ring: { at: 2.5, x: 6, y: 556, w: 311, h: 100 } },
    { at: 29.77, type: 'phone', src: A('wa-3'), title: 'Il touche *« Commander »*',
      caption: 'Il touche « Commander »…',
      zoom: [1.2, 1.4], zoomAt: [0, 1.2], focus: [195, 674], ring: { at: 0.3, x: 6, y: 652, w: 311, h: 45 }, tap: { at: 0.2, x: 161, y: 674 } },
    { at: 31.34, type: 'phone', src: A('wa-5'), title: 'Sa *taille*…',
      caption: '… choisit sa taille…',
      zoom: [1.2, 1.4], zoomAt: [0, 1], focus: [195, 714], ring: { at: 0.2, x: 6, y: 692, w: 311, h: 45 }, tap: { at: 0.1, x: 161, y: 714 } },
    { at: 32.3, type: 'phone', src: A('wa-9'), title: '… et *son quartier*',
      caption: '… et son quartier…',
      zoom: [1.2, 1.4], zoomAt: [0, 1], focus: [195, 748], ring: { at: 0.2, x: 228, y: 720, w: 156, h: 57 } },
    { at: 33.53, type: 'phone', src: A('wa-11'), title: 'Le récap, *frais de livraison compris*',
      caption: '… puis il reçoit le récapitulatif avec les frais de livraison, et touche « Je confirme ».',
      zoom: [1.1, 1.35], zoomAt: [0, 3], focus: [195, 547], ring: { at: 0.6, x: 6, y: 437, w: 311, h: 220 }, tap: { at: 3.6, x: 161, y: 674 } },
    { at: 38.96, type: 'phone', src: A('wa-12'), title: 'Commande *enregistrée*',
      caption: 'La commande est enregistrée.',
      zoom: [1.1, 1.35], zoomAt: [0, 1.5], focus: [195, 687], ring: { at: 0.5, x: 6, y: 598, w: 311, h: 179 } },
    { at: 40.92, type: 'phone', app: 'marchand', src: A('mes-boosts-wa'), title: 'Ce que la pub *vous a rapporté*',
      caption: 'Dans « Mes boosts », vous voyez combien de discussions la pub a ouvertes, ce qu’elles ont coûté, et les commandes qu’elle vous a vraiment apportées.',
      zoom: [1, 1.45], zoomAt: [0.4, 2.5], focus: [195, 327], ring: { at: 1.6, x: 40, y: 282, w: 310, h: 90 } },
    { at: 48.74, type: 'end', brands: ['marchand'], tagline: 'La pub fait écrire,\n*Jibiat Marchand prend la commande*',
      cta: 'jibiat-marchand.com', signature: '1 mois de l’offre Pro offert · sans carte bancaire',
      caption: 'Jibiat Marchand. Créez votre espace marchand gratuit, en cinq minutes, depuis votre téléphone. Un mois de l’offre Pro offert, sans carte bancaire.' },
  ]
  const cover = { type: 'cover', dur: 1, src: 'props/boost-wa/ensemble.jpg', pos: '50% 35%', posW: '50% 30%', brands: ['marchand'],
    kicker: 'Nouveau · Boost WhatsApp', title: 'Votre pub ouvre WhatsApp, *la commande se prend toute seule*' }
  window.SCENE = {
    brand: 'marchand',
    focusLift: { v: 230, f: 90 },
    shots: [cover, ...shots.map(({ at, ...shot }, i) => ({ ...shot, dur: +((shots[i + 1]?.at ?? END) - at).toFixed(3) }))],
  }
})()
