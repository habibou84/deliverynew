// Version courte (29 s) de scenes/entreprises.js : ne plus ramasser, stocker, suivre ses livreurs.
// Rendu : node tools/motion/render.cjs entreprises-court v f w --audio=tools/motion/voix/entreprises/voix-et-musique-courte.mp3
;(function () {
  const END = 28.6
  const E = (n) => `assets/entreprises/photo-${String(n).padStart(2, '0')}.jpg`
  const S = (n) => `assets/stockage/photo-${String(n).padStart(2, '0')}.jpg`
  const shots = [
    { at: 0, type: 'photo', src: E(1), pos: '50% 40%', title: 'Toute la matinée *à ramasser* ?',
      caption: 'Vos livreurs passent la matinée à ramasser, et livrent l’après-midi ?' },
    { at: 3.9, type: 'photo', src: E(3), pos: '50% 45%', title: 'Ramassage et retour : *personne ne paie*',
      caption: 'Le ramassage et le retour, personne ne vous les paie.' },
    { at: 6.92, type: 'photo', src: E(5), pos: '50% 50%', title: 'Arrêtez de ramasser : *stockez*',
      caption: 'Alors arrêtez de ramasser : stockez les produits de vos vendeurs.' },
    { at: 11.0, type: 'phone', app: 'jibiat', src: 'assets/stockage-j-a-preparer.png', title: 'Livré *dès le matin*',
      caption: 'Vous livrez dès le matin depuis votre entrepôt,',
      zoom: [1, 1.6], zoomAt: [0.1, 1], focus: [195, 270], tap: { at: 1.3, x: 195, y: 318 } },
    { at: 13.48, type: 'photo', src: S(11), pos: '55% 45%', title: 'Refusé ? *Retour sur l’étagère*',
      caption: 'et un colis refusé revient simplement sur l’étagère.' },
    { at: 16.66, type: 'phone', app: 'jibiat', src: 'assets/pro-surveillance.png', title: 'Chaque livreur *suivi*',
      caption: 'Avec Jibiat, vous suivez chaque livreur,',
      zoom: [1, 1.35], zoomAt: [0, 1], focus: [195, 330], ring: { at: 0.8, x: 14, y: 156, w: 362, h: 316 } },
    { at: 19.24, type: 'phone', app: 'jibiat', src: 'assets/pro-course.png', title: 'Chaque *appel*',
      caption: 'chaque appel',
      zoom: [1.2, 1.5], zoomAt: [0, 0.6], focus: [195, 230], ring: { at: 0.2, x: 24, y: 162, w: 342, h: 112 } },
    { at: 20.02, type: 'phone', app: 'jibiat', src: 'assets/j-caisse-versement.png', title: 'Chaque *franc encaissé*',
      caption: 'et chaque franc encaissé.',
      zoom: [1.2, 1.45], zoomAt: [0, 0.8], focus: [195, 470], ring: { at: 0.3, x: 14, y: 316, w: 362, h: 248 } },
    { at: 21.7, type: 'end', brands: ['jibiat'], tagline: 'Ne ramassez plus.\n*Stockez, livrez, suivez.*',
      cta: 'Essai gratuit · jibiat.com', caption: 'Jibiat : stockez, livrez, suivez.' },
  ]
  // Miniature : première image (voix off décalée d'autant au rendu)
  const cover = { type: 'cover', dur: 1, src: 'assets/entreprises/photo-02.jpg', pos: '50% 40%', posW: '50% 45%', lift: 1.3, brands: ['jibiat'],
    kicker: '3 constats', title: 'Pourquoi tant d’entreprises de livraison *ferment*' }
  window.SCENE = {
    brand: 'jibiat',
    shots: [cover, ...shots.map(({ at, ...shot }, i) => ({ ...shot, dur: +((shots[i + 1]?.at ?? END) - at).toFixed(3) }))],
  }
})()
