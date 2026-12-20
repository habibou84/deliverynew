// E-commerçants : « mesurez vos pubs » (Boost de Jibiat Marchand : lien suivi par produit, commandes venues de chaque
// pub, pixel) puis « déposez votre stock chez votre entreprise de livraison » ; tout le monde y gagne.
// Voix off « Virginie » d'ElevenLabs avec la musique (voix/marchands/voix-et-musique-complete.mp3), sous-titrée ;
// chaque plan commence avec sa phrase (`at`, en secondes). Photos : assets/marchands/ et assets/stockage/ ;
// écrans : capture-marchands.cjs (Boost) et capture-stockage.cjs (stock).
// Rendu : node tools/motion/render.cjs marchands v f w --audio=tools/motion/voix/marchands/voix-et-musique-complete.mp3
;(function () {
  const END = 80.5
  const M = (n) => `assets/marchands/photo-${String(n).padStart(2, '0')}.jpg`
  const S = (n) => `assets/stockage/photo-${String(n).padStart(2, '0')}.jpg`
  const shots = [
    // 1. Le problème
    { at: 0, type: 'photo', src: M(1), pos: '50% 40%', title: 'Vous payez *des pubs* sur Facebook',
      caption: 'Vous payez des publicités sur Facebook.' },
    { at: 2.43, type: 'hook', text: 'Des « j’aime », des messages…\n*mais combien de commandes ?*',
      caption: 'Des « j’aime », des messages… mais combien de vraies commandes ?' },
    { at: 7.03, type: 'photo', src: M(3), pos: '50% 50%', title: 'Emballer, appeler, *attendre le livreur*',
      caption: 'Et quand les commandes arrivent, il faut emballer, appeler le livreur, attendre qu’il passe.' },
    { at: 12.43, type: 'photo', src: M(4), pos: '50% 45%', kb: [1.02, 1.12], title: 'Et votre stock ? *Vous ne savez plus*',
      caption: 'Un client ne répond pas, le colis revient… et vous ne savez plus ce qu’il vous reste en stock.' },

    // 2. Premier conseil : mesurer ses pubs
    { at: 18.44, type: 'hook', text: 'Conseil n° 1 :\n*mesurez vos pubs*',
      caption: 'Premier conseil : ne payez plus une pub sans savoir ce qu’elle vous rapporte.' },
    { at: 23.28, type: 'phone', app: 'marchand', src: 'assets/marchands-boost-lien.png', title: 'Chaque produit boosté *a son lien suivi*',
      caption: 'Avec Jibiat Marchand, chaque produit boosté a son lien suivi.',
      zoom: [1, 1.45], zoomAt: [0.4, 2], focus: [195, 520], ring: { at: 1.8, x: 34, y: 384, w: 322, h: 316 },
      tap: { at: 0.8, x: 84, y: 140 } },
    { at: 27.71, type: 'phone', app: 'marchand', src: 'assets/marchands-boost-mes-boosts.png', title: 'La pub qui *apporte des commandes*',
      caption: 'Vous voyez quelle pub a vraiment apporté des commandes…',
      zoom: [1, 1.45], zoomAt: [0.3, 1.6], focus: [195, 520], ring: { at: 1.2, x: 40, y: 450, w: 310, h: 210 } },
    { at: 30.79, type: 'phone', app: 'marchand', src: 'assets/marchands-boost-resultats.png', title: 'Et *combien elle rapporte*',
      caption: '… et combien elle vous a rapporté.',
      zoom: [1.1, 1.6], zoomAt: [0, 1], focus: [195, 500], ring: { at: 0.4, x: 28, y: 384, w: 334, h: 226 } },
    { at: 32.76, type: 'phone', app: 'marchand', src: 'assets/marchands-boost-pixel.png', title: 'Votre pixel *reçoit bien* vos ventes',
      caption: 'Et vous vérifiez que votre pixel Facebook reçoit bien vos visites et vos ventes.',
      zoom: [1, 1.4], zoomAt: [0.4, 2], focus: [195, 330], ring: { at: 2, x: 28, y: 100, w: 334, h: 228 } },

    // 3. Deuxième conseil : le stock chez l'entreprise de livraison
    { at: 38.19, type: 'photo', src: S(7), pos: '50% 50%', title: 'Conseil n° 2 : *déposez votre stock* chez votre livreur',
      caption: 'Deuxième conseil : déposez votre stock chez votre entreprise de livraison.' },
    { at: 43.13, type: 'phone', app: 'jibiat', src: 'assets/stockage-j-a-preparer.png', title: 'Préparé *sur place*',
      caption: 'Une commande arrive : le colis est préparé sur place, et il part tout de suite.',
      zoom: [1, 1.6], zoomAt: [0.2, 1.2], focus: [195, 270], tap: { at: 1.5, x: 195, y: 318 } },
    { at: 47.85, type: 'photo', src: S(8), pos: '55% 40%', title: '*Plus de ramassage*',
      caption: 'Plus de ramassage.' },
    { at: 49.11, type: 'phone', app: 'marchand', src: 'assets/stockage-m-stock.png', title: 'Le même stock *des deux côtés*',
      caption: 'Votre stock est le même dans votre application et chez votre livreur.',
      zoom: [1, 1.35], zoomAt: [0.3, 1.6], focus: [195, 580], ring: { at: 1.4, x: 16, y: 428, w: 358, h: 300 } },
    { at: 53.44, type: 'photo', src: S(11), pos: '55% 45%', title: 'Client absent : *retour sur l’étagère*',
      caption: 'Un client absent ? Le colis retourne sur l’étagère…' },
    { at: 56.61, type: 'phone', app: 'jibiat', src: 'assets/stockage-j-courses.png', title: '*Remis en stock*',
      caption: '… et le stock est remis à jour.',
      zoom: [1, 1.7], zoomAt: [0.1, 1], focus: [195, 545], ring: { at: 0.8, x: 30, y: 548, w: 132, h: 28 } },
    { at: 58.79, type: 'phone', app: 'jibiat', src: 'assets/stockage-j-courses.png', title: 'Suivi *jusqu’à la porte*',
      caption: 'Vous suivez chaque colis jusqu’à la porte du client.',
      zoom: [1.2, 1.7], zoomAt: [0, 0.8], focus: [195, 700], ring: { at: 0.5, x: 30, y: 694, w: 102, h: 28 } },
    { at: 62.09, type: 'photo', src: S(9), pos: '45% 50%', title: 'Votre livreur *livre plus, et plus vite*',
      caption: 'Votre livreur, lui, n’a plus de petits ramassages : il livre plus, et plus vite.' },
    { at: 67.63, type: 'photo', src: M(5), pos: '50% 45%', title: 'Vous vendez, *il livre*',
      caption: 'Vous vendez, il livre, vos clients sont servis plus vite.' },
    { at: 71.35, type: 'photo', src: M(6), pos: '50% 45%', kb: [1.04, 1.12], title: '*Tout le monde* y gagne',
      caption: 'Tout le monde y gagne.' },

    // 4. Fin
    { at: 72.69, type: 'end', brands: ['marchand', 'jibiat'], tagline: 'Des pubs *qui vendent*\nDes colis *qui partent tout seuls*',
      cta: 'jibiat-marchand.com', caption: 'Jibiat Marchand : des pubs qui vendent, des colis qui partent tout seuls.' },
  ]
  // Miniature : première image (voix off décalée d'autant au rendu)
  const cover = { type: 'cover', dur: 1, src: 'assets/marchands/photo-01.jpg', pos: '50% 35%', posW: '50% 30%', brands: ['marchand'],
    kicker: '2 conseils aux e-commerçants', title: 'Vos pubs Facebook *rapportent-elles vraiment* ?' }
  window.SCENE = {
    brand: 'marchand',
    shots: [cover, ...shots.map(({ at, ...shot }, i) => ({ ...shot, dur: +((shots[i + 1]?.at ?? END) - at).toFixed(3) }))],
  }
})()
