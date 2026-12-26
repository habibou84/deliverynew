// Conseils (sans publicité) : « une pub qui fait écrire, c'est bien ; répondre dans la minute, c'est mieux ».
// Voix off « Virginie » d'ElevenLabs avec la musique (voix/boost-whatsapp/voix-et-musique-conseil.mp3), sous-titrée ;
// chaque plan commence avec sa phrase (`at`, en secondes). Photos : assets/marchands/ et assets/stockage/ ; discussions
// neutres (aucune application) : props/boost-wa/conseil.html, rendues par capture-boost-whatsapp.cjs.
// Rendu : node tools/motion/render.cjs boost-whatsapp-conseil v f w --audio=tools/motion/voix/boost-whatsapp/voix-et-musique-conseil.mp3
;(function () {
  const END = 59.6
  const M = (n) => `assets/marchands/photo-${String(n).padStart(2, '0')}.jpg`
  const S = (n) => `assets/stockage/photo-${String(n).padStart(2, '0')}.jpg`
  const shots = [
    { at: 0, type: 'photo', src: M(1), pos: '50% 40%', title: 'Vous payez *une pub*',
      caption: 'Vous payez une pub.' },
    { at: 1.68, type: 'phone', src: 'assets/conseilwa-flood.png', title: 'Des messages… *peu de ventes*',
      caption: 'Des gens vous écrivent sur WhatsApp… et pourtant, peu de ventes.',
      zoom: [1, 1.15], zoomAt: [0.3, 4], focus: [195, 300] },
    { at: 6.0, type: 'hook', text: '*Pourquoi ?*', caption: 'Pourquoi ?' },
    { at: 7.12, type: 'photo', src: M(5), pos: '50% 45%', title: 'Il vous écrit *maintenant*',
      caption: 'Le client qui écrit depuis une pub est chaud maintenant.' },
    { at: 10.24, type: 'hook', text: 'Dans une heure,\nil a vu *dix autres vendeuses*',
      caption: 'Dans une heure, il a vu dix autres vendeuses.' },
    { at: 13.28, type: 'hook', text: 'Conseil n° 1 :\n*répondez vite*',
      caption: 'Premier conseil : répondez vite. Même la nuit, même pendant un live.' },
    { at: 18.48, type: 'phone', src: 'assets/conseilwa-combien.png', title: '« C’est combien ? »… *puis plus rien*',
      caption: 'Beaucoup demandent juste « C’est combien ? »… puis disparaissent.',
      zoom: [1, 1.25], zoomAt: [0.3, 2.5], focus: [195, 732], ring: { at: 1.6, x: 197, y: 688, w: 187, h: 89 } },
    { at: 22.4, type: 'hook', text: 'Conseil n° 2 :\n*tout, d’un coup*',
      caption: 'Deuxième conseil : répondez avec tout, d’un coup.' },
    { at: 26.24, type: 'phone', src: 'assets/conseilwa-complet.png', title: 'Photo, prix, tailles, *livraison*',
      caption: 'La photo, le prix, les tailles disponibles, et le prix de la livraison dans son quartier.',
      zoom: [1, 1.25], zoomAt: [0.3, 3], focus: [195, 647], ring: { at: 2.4, x: 73, y: 575, w: 311, h: 144 } },
    { at: 31.52, type: 'hook', text: 'Conseil n° 3 :\n*un récapitulatif*',
      caption: 'Troisième conseil : finissez par un récapitulatif.' },
    { at: 35.36, type: 'phone', src: 'assets/conseilwa-recap.png', title: 'Récap, puis *« Je confirme »*',
      caption: 'Article, taille, quartier, total. Et demandez-lui de confirmer.',
      zoom: [1, 1.25], zoomAt: [0.3, 3], focus: [195, 747], ring: { at: 3.3, x: 6, y: 718, w: 166, h: 59 } },
    { at: 40.56, type: 'photo', src: S(7), pos: '50% 45%', title: 'Moins de colis *refusés*',
      caption: 'Un client qui a confirmé refuse beaucoup moins le colis.' },
    { at: 44.24, type: 'hook', text: 'Conseil n° 4 :\n*comptez*', caption: 'Dernier conseil : comptez.' },
    { at: 46.48, type: 'hook', text: 'Discussions ouvertes…\n*commandes livrées et payées*',
      caption: 'Combien de discussions la pub a ouvertes… et combien de commandes livrées et payées.' },
    { at: 51.68, type: 'photo', src: M(6), pos: '50% 45%', kb: [1.04, 1.12], title: 'Le *vrai résultat* de la pub',
      caption: 'C’est ça, le vrai résultat de la pub.' },
    { at: 54.16, type: 'end', brands: [], tagline: 'Une pub fait écrire.\n*Votre réponse fait vendre.*',
      signature: 'Les conseils Jibiat Marchand', caption: 'Une pub fait écrire. C’est votre réponse qui fait vendre.' },
  ]
  const cover = { type: 'cover', dur: 1, src: M(1), pos: '50% 35%', posW: '50% 30%', brands: [],
    kicker: '4 conseils aux e-commerçants', title: 'Votre pub fait écrire… *mais peu de ventes* ?' }
  window.SCENE = {
    brand: 'marchand',
    focusLift: { v: 150, f: 60 },
    shots: [cover, ...shots.map(({ at, ...shot }, i) => ({ ...shot, dur: +((shots[i + 1]?.at ?? END) - at).toFixed(3) }))],
  }
})()
