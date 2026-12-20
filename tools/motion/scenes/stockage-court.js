// Version courte (37 s) de scenes/stockage.js : le conseil du stock, puis Jibiat Marchand et Jibiat.
// Rendu : node tools/motion/render.cjs stockage-court v f w --audio=tools/motion/voix/stockage/voix-et-musique-courte.mp3
;(function () {
  const END = 37.12
  const P = (n) => `assets/stockage/photo-${String(n).padStart(2, '0')}.jpg`
  const shots = [
    { at: 0, type: 'photo', src: P(2), pos: '60% 40%', title: '2 commandes par jour, *et pas de livreur* ?',
      caption: 'Deux commandes par jour, et un livreur qui ne passe pas pour si peu ?' },
    { at: 4.14, type: 'photo', src: P(4), pos: '40% 55%', title: 'Pour lui aussi, *c’est une perte*',
      caption: 'Pour lui aussi, c’est une perte : déplacements, clients injoignables, retours non payés.' },
    { at: 9.8, type: 'photo', src: P(7), pos: '50% 50%', title: 'Notre conseil : *déposez votre stock* chez votre livreur',
      caption: 'Notre conseil : déposez votre stock chez votre livreur.' },
    { at: 13.51, type: 'photo', src: P(8), pos: '55% 40%', title: 'Préparé *sur place*',
      caption: 'Vos colis sont préparés sur place, sans ramassage…' },
    { at: 16.3, type: 'photo', src: P(11), pos: '55% 45%', title: 'Retour *sur l’étagère*',
      caption: '… et les retours vont simplement sur l’étagère.' },
    { at: 19.56, type: 'phone', app: 'marchand', src: 'assets/stockage-m-entreprises.png', title: 'Choisissez une entreprise *qui utilise Jibiat*',
      caption: 'Avec Jibiat Marchand, choisissez une entreprise de livraison qui utilise Jibiat.',
      zoom: [1, 1.6], zoomAt: [0.5, 1.8], focus: [195, 400], ring: { at: 2, x: 18, y: 290, w: 354, h: 230 }, tap: { at: 3.6, x: 311, y: 322 } },
    { at: 24.71, type: 'phone', app: 'marchand', src: 'assets/stockage-m-conversation.png', title: 'L’assistant *répond et prend la commande*',
      caption: 'Votre assistant répond à vos clients, prend les commandes et les envoie à votre livreur.',
      zoom: [1, 1.35], zoomAt: [0.5, 1.8], focus: [195, 520], ring: { at: 2, x: 66, y: 566, w: 314, h: 140 } },
    { at: 29.52, type: 'end', brands: ['marchand', 'jibiat'], tagline: 'Vendez avec *Jibiat Marchand*\nLivrez avec _Jibiat_',
      cta: 'jibiat-marchand.com · jibiat.com', caption: 'Vendez avec Jibiat Marchand. Livrez avec Jibiat.' },
  ]
  // Miniature : première image (voix off décalée d'autant au rendu)
  const cover = { type: 'cover', dur: 1, src: 'assets/stockage/photo-07.jpg', pos: '50% 40%', posW: '50% 35%', brands: ['marchand', 'jibiat'],
    kicker: 'Le conseil qui change tout', title: 'Déposez votre stock *chez votre livreur*' }
  window.SCENE = {
    brand: 'marchand',
    shots: [cover, ...shots.map(({ at, ...shot }, i) => ({ ...shot, dur: +((shots[i + 1]?.at ?? END) - at).toFixed(3) }))],
  }
})()
