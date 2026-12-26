// Version courte (TikTok, stories) du Boost WhatsApp : mêmes écrans que scenes/boost-whatsapp.js.
// Rendu : node tools/motion/render.cjs boost-whatsapp-court v f w --audio=tools/motion/voix/boost-whatsapp/voix-et-musique-courte.mp3
;(function () {
  const END = 23.7
  const A = (n) => `assets/boostwa-${n}.png`
  const shots = [
    { at: 0, type: 'phone', src: A('pub-tap'), title: 'Votre pub fait écrire *sur WhatsApp* ?',
      caption: 'Votre pub fait écrire des clients sur WhatsApp ?',
      zoom: [1, 1.3], zoomAt: [0.3, 2.4], focus: [195, 659], ring: { at: 1.2, x: 182, y: 637, w: 198, h: 44 }, tap: { at: 1, x: 281, y: 659 } },
    { at: 2.69, type: 'phone', src: A('wa-2'), title: 'Photo, prix, *tailles*, tout de suite',
      caption: 'Avec Jibiat Marchand, ils reçoivent tout de suite la photo, le prix et les tailles.',
      zoom: [1, 1.4], zoomAt: [0.3, 4], focus: [195, 606], ring: { at: 2.8, x: 6, y: 556, w: 311, h: 100 } },
    { at: 7.76, type: 'phone', src: A('wa-3'), title: '*« Commander »*…',
      caption: 'Ils touchent « Commander »…',
      zoom: [1.2, 1.4], zoomAt: [0, 1], focus: [195, 674], ring: { at: 0.3, x: 6, y: 652, w: 311, h: 45 }, tap: { at: 0.2, x: 161, y: 674 } },
    { at: 9.08, type: 'phone', src: A('wa-11'), title: '… puis *« Je confirme »*',
      caption: '… puis « Je confirme »…',
      zoom: [1.2, 1.4], zoomAt: [0, 1], focus: [195, 674], ring: { at: 0.4, x: 6, y: 652, w: 311, h: 45 }, tap: { at: 0.3, x: 161, y: 674 } },
    { at: 10.77, type: 'phone', src: A('wa-12'), title: 'Commande *enregistrée*',
      caption: '… la commande est enregistrée.',
      zoom: [1.1, 1.35], zoomAt: [0, 1.4], focus: [195, 687], ring: { at: 0.4, x: 6, y: 598, w: 311, h: 179 } },
    { at: 12.68, type: 'phone', app: 'marchand', src: A('mes-boosts-wa'), title: 'Ce que la pub *vous a rapporté*',
      caption: 'Et vous voyez ce que la pub vous a vraiment rapporté.',
      zoom: [1, 1.45], zoomAt: [0.2, 1.8], focus: [195, 327], ring: { at: 1.2, x: 40, y: 282, w: 310, h: 90 } },
    { at: 15.84, type: 'end', brands: ['marchand'], tagline: 'La pub fait écrire,\n*Jibiat Marchand prend la commande*',
      cta: 'jibiat-marchand.com', signature: '1 mois de l’offre Pro offert · sans carte bancaire',
      caption: 'Créez votre espace marchand gratuit sur jibiat-marchand.com : un mois de l’offre Pro offert.' },
  ]
  const cover = { type: 'cover', dur: 1, src: 'props/boost-wa/ensemble.jpg', pos: '50% 35%', posW: '50% 30%', brands: ['marchand'],
    kicker: 'Nouveau · Boost WhatsApp', title: 'Votre pub ouvre WhatsApp, *la commande se prend toute seule*' }
  window.SCENE = {
    brand: 'marchand',
    focusLift: { v: 230, f: 90 },
    shots: [cover, ...shots.map(({ at, ...shot }, i) => ({ ...shot, dur: +((shots[i + 1]?.at ?? END) - at).toFixed(3) }))],
  }
})()
