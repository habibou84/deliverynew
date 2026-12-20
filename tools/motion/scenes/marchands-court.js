// Version courte (26 s) de scenes/marchands.js : mesurer ses pubs, déposer son stock chez son livreur.
// Rendu : node tools/motion/render.cjs marchands-court v f w --audio=tools/motion/voix/marchands/voix-et-musique-courte.mp3
;(function () {
  const END = 26.18
  const M = (n) => `assets/marchands/photo-${String(n).padStart(2, '0')}.jpg`
  const S = (n) => `assets/stockage/photo-${String(n).padStart(2, '0')}.jpg`
  const shots = [
    { at: 0, type: 'photo', src: M(1), pos: '50% 40%', title: 'Vos pubs, *ça rapporte* ?',
      caption: 'Vous payez des pubs sans savoir ce qu’elles rapportent ?' },
    { at: 2.99, type: 'phone', app: 'marchand', src: 'assets/marchands-boost-lien.png', title: 'Chaque produit boosté *a son lien suivi*',
      caption: 'Avec Jibiat Marchand, chaque produit boosté a son lien suivi :',
      zoom: [1, 1.45], zoomAt: [0.3, 1.8], focus: [195, 520], ring: { at: 1.6, x: 34, y: 384, w: 322, h: 316 } },
    { at: 6.6, type: 'phone', app: 'marchand', src: 'assets/marchands-boost-mes-boosts.png', title: 'La pub *qui vend vraiment*',
      caption: 'vous voyez la pub qui vend vraiment.',
      zoom: [1, 1.45], zoomAt: [0.1, 1.2], focus: [195, 520], ring: { at: 0.8, x: 40, y: 450, w: 310, h: 210 } },
    { at: 9.06, type: 'photo', src: S(7), pos: '50% 50%', title: 'Déposez votre stock *chez votre livreur*',
      caption: 'Et déposez votre stock chez votre livreur :' },
    { at: 11.45, type: 'phone', app: 'jibiat', src: 'assets/stockage-j-a-preparer.png', title: 'Il part *de l’entrepôt*',
      caption: 'vos colis partent de l’entrepôt sans ramassage,',
      zoom: [1, 1.6], zoomAt: [0.1, 1], focus: [195, 270], tap: { at: 1.2, x: 195, y: 318 } },
    { at: 14.15, type: 'photo', src: S(11), pos: '55% 45%', title: 'Retour *sur l’étagère*',
      caption: 'les retours reviennent sur l’étagère,' },
    { at: 16.28, type: 'phone', app: 'marchand', src: 'assets/stockage-m-stock.png', title: 'Stock à jour *des deux côtés*',
      caption: 'et votre stock est à jour des deux côtés.',
      zoom: [1, 1.35], zoomAt: [0.1, 1], focus: [195, 580], ring: { at: 0.6, x: 16, y: 428, w: 358, h: 300 } },
    { at: 18.68, type: 'photo', src: M(5), pos: '50% 45%', title: 'Vous vendez, il livre : *tout le monde y gagne*',
      caption: 'Vous vendez, il livre, tout le monde y gagne.' },
    { at: 21.65, type: 'end', brands: ['marchand', 'jibiat'], tagline: 'Des pubs *qui vendent*\nDes colis *qui partent tout seuls*',
      cta: 'jibiat-marchand.com', caption: 'Jibiat Marchand.' },
  ]
  // Miniature : première image (voix off décalée d'autant au rendu)
  const cover = { type: 'cover', dur: 1, src: 'assets/marchands/photo-01.jpg', pos: '50% 35%', posW: '50% 30%', brands: ['marchand'],
    kicker: '2 conseils aux e-commerçants', title: 'Vos pubs Facebook *rapportent-elles vraiment* ?' }
  window.SCENE = {
    brand: 'marchand',
    shots: [cover, ...shots.map(({ at, ...shot }, i) => ({ ...shot, dur: +((shots[i + 1]?.at ?? END) - at).toFixed(3) }))],
  }
})()
