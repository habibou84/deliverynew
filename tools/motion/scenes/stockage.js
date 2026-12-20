// E-commerçants et entreprises de livraison : « stockez chez votre entreprise de livraison », puis Jibiat Marchand
// (annuaire, connexion en un clic, assistant des réponses) et les entreprises qui utilisent Jibiat.
// Voix off « Virginie » d'ElevenLabs avec la musique (voix/stockage/voix-et-musique.mp3), sous-titrée ; chaque plan
// commence avec sa phrase (`at`, en secondes). Photos : assets/stockage/photo-*.jpg ; écrans : capture-stockage.cjs.
// Rendu : node tools/motion/render.cjs stockage v f w --audio=tools/motion/voix/stockage/voix-et-musique.mp3
;(function () {
  const END = 113.97
  const P = (n) => `assets/stockage/photo-${String(n).padStart(2, '0')}.jpg`
  const shots = [
    // 1. Le problème
    { at: 0, type: 'photo', src: P(1), pos: '50% 60%', title: 'Vous vendez *en ligne* ?',
      caption: 'Vous vendez en ligne ? Deux commandes aujourd’hui. Cinq demain. Dix, les bons jours.' },
    { at: 7.96, type: 'hook', text: '« Deux colis,\n*ce n’est pas assez.* »',
      caption: 'Et chaque fois, la même attente : quand le livreur va-t-il passer ? « Deux colis, ce n’est pas assez. »' },
    { at: 12.28, type: 'photo', src: P(3), pos: '50% 55%', title: 'Pour le livreur : *carburant et temps*',
      caption: 'Mais mettez-vous à la place du livreur. Traverser la ville pour un ou deux colis, c’est du carburant et du temps.' },
    { at: 19.33, type: 'photo', src: P(4), pos: '40% 55%', title: 'Client injoignable : *course non payée*',
      caption: 'Et quand le client ne décroche plus, la course n’est pas payée. Il faut encore rapporter le colis.' },
    { at: 24.72, type: 'photo', src: P(5), pos: '50% 60%', kb: [1.12, 1.02], title: 'Un retour *que personne ne paie*',
      caption: 'Un retour que personne ne paie.' },
    { at: 27.06, type: 'photo', src: P(2), pos: '60% 40%', title: 'Chacun *de son côté*',
      caption: 'Alors le livreur pose ses conditions. Le vendeur se retrouve seul.' },
    { at: 31.4, type: 'photo', src: P(6), pos: '60% 60%', kb: [1.02, 1.1], title: 'Et parfois, *l’entreprise ferme*',
      caption: 'Et parfois, l’entreprise de livraison ferme.' },
    { at: 34.61, type: 'hook', text: 'Pourtant, ils avaient\n*besoin l’un de l’autre.*',
      caption: 'Pourtant, ils avaient besoin l’un de l’autre.' },

    // 2. Le conseil
    { at: 38, type: 'photo', src: P(7), pos: '50% 50%', title: 'Notre conseil : *déposez votre stock* chez votre livreur',
      caption: 'Voici notre conseil : déposez votre stock, une seule fois, chez votre entreprise de livraison.' },
    { at: 43.51, type: 'photo', src: P(8), pos: '55% 40%', title: '*Plus de ramassage* : préparé sur place',
      caption: 'Plus de ramassage. Dès qu’une commande arrive, le colis est préparé sur place.' },
    { at: 48.65, type: 'photo', src: P(9), pos: '45% 50%', title: 'Livré *plus vite*, même pour une commande',
      caption: 'Et il part tout de suite. Vos clients sont livrés plus vite, même pour une seule commande.' },
    { at: 53.7, type: 'photo', src: P(11), pos: '55% 45%', title: 'Client absent : *retour sur l’étagère*',
      caption: 'Le client ne répond pas ? Le colis retourne simplement sur l’étagère.' },
    { at: 57.66, type: 'phone', app: 'jibiat', src: 'assets/stockage-j-courses.png', title: '*Remis en stock*, pas de perte',
      caption: 'Pas de retour à payer, pas de perte.',
      zoom: [1, 1.7], zoomAt: [0.2, 1.2], focus: [195, 545], ring: { at: 1, x: 30, y: 548, w: 132, h: 28 } },
    { at: 60.1, type: 'photo', src: P(12), pos: '50% 45%', title: 'Vous arrêtez ? *Vous récupérez votre stock*',
      caption: 'Et si un jour vous voulez arrêter, vous récupérez votre stock. Sans préjudice, ni pour vous, ni pour votre livreur.' },

    // 3. Jibiat Marchand et les entreprises qui utilisent Jibiat
    { at: 67.65, type: 'hook', text: 'Pour aller plus loin :\n*Jibiat Marchand*',
      caption: 'Pour aller encore plus loin, il y a Jibiat Marchand.' },
    { at: 70.82, type: 'phone', app: 'marchand', src: 'assets/stockage-m-entreprises.png', title: 'Les entreprises qui livrent *avec Jibiat*',
      caption: 'Vous y trouvez les entreprises de livraison qui utilisent Jibiat, avec leurs vrais chiffres : colis livrés, taux de réussite, délais…',
      zoom: [1, 1.6], zoomAt: [0.8, 2.2], focus: [195, 400], ring: { at: 2.4, x: 18, y: 290, w: 354, h: 230 },
      pills: [{ at: 2.9, text: '95 % livrés', x: 120, y: 250 }, { at: 3.4, text: 'Des prix dès 1 000 F', x: 260, y: 560 }] },
    { at: 75.65, type: 'phone', app: 'marchand', src: 'assets/stockage-m-entreprises-attente.png', title: 'Leurs *vrais prix*',
      caption: '… et prix.',
      zoom: [1, 1.5], zoomAt: [0.3, 1.5], focus: [195, 500], ring: { at: 1.4, x: 22, y: 322, w: 346, h: 34 } },
    { at: 79.22, type: 'phone', app: 'marchand', src: 'assets/stockage-m-entreprises.png', title: 'Touchez *Connecter*',
      caption: 'Vous choisissez la vôtre, vous touchez « Connecter »…',
      zoom: [1, 1.6], zoomAt: [0.2, 1.2], focus: [195, 330], tap: { at: 1.6, x: 311, y: 322 } },
    { at: 81.97, type: 'phone', app: 'marchand', src: 'assets/stockage-m-entreprises-connectee.png', title: '*C’est fait*',
      caption: '… et c’est fait.',
      zoom: [1.3, 1.7], zoomAt: [0, 0.8], focus: [250, 310], ring: { at: 0.4, x: 266, y: 294, w: 104, h: 32 } },
    { at: 83.32, type: 'photo', src: P(10), pos: '45% 40%', title: 'Vous êtes *à votre autre travail*',
      caption: 'Et pendant que vous êtes à votre autre travail…' },
    { at: 86.4, type: 'phone', app: 'marchand', src: 'assets/stockage-m-conversation.png', title: 'L’assistant *répond à vos clients*',
      caption: '… l’assistant de Jibiat Marchand répond à vos clients : le prix, les frais de livraison, la disponibilité.',
      zoom: [1, 1.35], zoomAt: [0.6, 2], focus: [195, 430], ring: { at: 2.2, x: 66, y: 386, w: 314, h: 118 } },
    { at: 92.01, type: 'phone', app: 'marchand', src: 'assets/stockage-m-commandes.png', title: 'Il prend *la commande*',
      caption: 'Il prend la commande et l’envoie directement à votre entreprise de livraison.',
      zoom: [1, 1.6], zoomAt: [0.3, 1.4], focus: [195, 600], ring: { at: 1.5, x: 16, y: 515, w: 358, h: 186 } },
    { at: 96.07, type: 'phone', app: 'marchand', src: 'assets/stockage-m-commandes-confirmee.png', title: 'Vous n’avez *rien à faire*',
      caption: 'Vous n’avez rien à faire.',
      zoom: [1.2, 1.6], zoomAt: [0, 0.8], focus: [195, 560], ring: { at: 0.5, x: 16, y: 466, w: 358, h: 40 } },
    { at: 97.74, type: 'phone', app: 'jibiat', src: 'assets/stockage-j-a-preparer.png', title: 'Il part *de l’entrepôt*',
      caption: 'Votre colis part de l’entrepôt…',
      zoom: [1, 1.6], zoomAt: [0.2, 1.2], focus: [195, 270], tap: { at: 1.5, x: 195, y: 318 } },
    { at: 99.9, type: 'phone', app: 'jibiat', src: 'assets/stockage-j-courses.png', title: 'Suivi *jusqu’au bout*',
      caption: '… et vous suivez la livraison jusqu’au bout.',
      zoom: [1.2, 1.7], zoomAt: [0, 0.8], focus: [195, 700], ring: { at: 0.5, x: 30, y: 694, w: 102, h: 28 } },

    // 4. Fin
    { at: 101.96, type: 'end', brands: ['marchand', 'jibiat'], tagline: 'Vendeurs : *Jibiat Marchand*\nLivreurs : _Jibiat_',
      caption: 'Vendeurs : vendez avec Jibiat Marchand. Livreurs : rejoignez Jibiat.' },
    { at: 107.27, type: 'end', brands: ['marchand', 'jibiat'], tagline: 'Petites ventes,\n*grande tranquillité*',
      cta: 'jibiat-marchand.com · jibiat.com', caption: 'Petites ventes, grande tranquillité.' },
  ]
  // Miniature : première image (voix off décalée d'autant au rendu)
  const cover = { type: 'cover', dur: 1, src: 'assets/stockage/photo-07.jpg', pos: '50% 40%', posW: '50% 35%', brands: ['marchand', 'jibiat'],
    kicker: 'Le conseil qui change tout', title: 'Déposez votre stock *chez votre livreur*' }
  window.SCENE = {
    brand: 'marchand',
    shots: [cover, ...shots.map(({ at, ...shot }, i) => ({ ...shot, dur: +((shots[i + 1]?.at ?? END) - at).toFixed(3) }))],
  }
})()
