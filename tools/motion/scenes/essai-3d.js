// Essai des animations 3D (ville miniature, three/ville.js) : les cinq temps du monde, sans voix.
// Rendu : node tools/motion/render.cjs essai-3d v f w
;(function () {
  const END = 24
  const shots = [
    { at: 0, type: 'scene3d', world: 'ville', beat: 'quartier', title: 'Un quartier, *trois lieux*' },
    { at: 3, type: 'scene3d', world: 'ville', beat: 'trajets', title: 'Une livraison, *trois trajets*' },
    { at: 10.5, type: 'scene3d', world: 'ville', beat: 'depot', title: 'Le stock déposé *une seule fois*' },
    { at: 16, type: 'scene3d', world: 'ville', beat: 'matin', title: 'Tout part *de l’entrepôt*' },
    { at: 20.5, type: 'scene3d', world: 'ville', beat: 'etagere', title: 'Client absent : *retour sur l’étagère*' },
  ]
  window.SCENE = {
    brand: 'jibiat',
    shots: shots.map(({ at, ...shot }, i) => ({ ...shot, dur: +((shots[i + 1]?.at ?? END) - at).toFixed(3) })),
  }
})()
