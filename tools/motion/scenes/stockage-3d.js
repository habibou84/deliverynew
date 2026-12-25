// Version « conseils » en animations 3D (ville miniature, three/ville.js) de la vidéo du stockage, sans publicité : aucune application ni logo, seulement la mention
// discrète « Les conseils Jibiat Marchand » à la fin. Photos : assets/stockage/ et assets/marchands/.
// Rendu : node tools/motion/render.cjs stockage-3d v f w --audio=tools/motion/voix/conseils/voix-et-musique-stockage.mp3
;(function () {
  const END = 55.6
  const P = (n) => `assets/stockage/photo-${String(n).padStart(2, '0')}.jpg`
  const M = (n) => `assets/marchands/photo-${String(n).padStart(2, '0')}.jpg`
  const shots = [
    { at: 0, type: 'scene3d', world: 'ville', beat: 'boutique', title: 'Vous vendez *en ligne* ?',
      caption: 'Vous vendez en ligne ? Alors vous connaissez ça.' },
    { at: 2.96, type: 'hook', text: '« Deux colis,\n*ce n’est pas assez.* »',
      caption: 'Vous appelez le livreur pour deux colis. Il vous répond : « Deux colis, ce n’est pas assez. »' },
    { at: 8.5, type: 'scene3d', world: 'ville', beat: 'carburant', title: 'Pour lui : *carburant et temps*',
      caption: 'Pour lui, chaque ramassage, c’est du carburant et du temps.' },
    { at: 12.36, type: 'scene3d', world: 'ville', beat: 'injoignable', title: 'Client injoignable : *course non payée*',
      caption: 'Si le client ne répond pas, la course n’est pas payée.' },
    { at: 15.48, type: 'scene3d', world: 'ville', beat: 'retour', title: 'Un retour *que personne ne paie*',
      caption: 'Le colis revient, et ce retour, personne ne le paie.' },
    { at: 19.12, type: 'scene3d', world: 'ville', beat: 'separes', title: 'Chacun *de son côté*',
      caption: 'Alors chacun reste de son côté.' },
    { at: 21.28, type: 'scene3d', world: 'ville', beat: 'ferme', title: 'Et parfois, *l’entreprise ferme*',
      caption: 'Et parfois, l’entreprise de livraison finit par fermer.' },
    { at: 24.85, type: 'hook', text: 'Pourtant, ils avaient\n*besoin l’un de l’autre.*',
      caption: 'Pourtant, ils avaient besoin l’un de l’autre.' },
    { at: 28.5, type: 'scene3d', world: 'ville', beat: 'depot', title: 'Notre conseil : *déposez votre stock* chez votre livreur',
      caption: 'Notre conseil : déposez votre stock chez votre livreur.' },
    { at: 32.44, type: 'scene3d', world: 'ville', beat: 'prepa', title: '*Plus de ramassage* : préparé sur place',
      caption: 'Plus de ramassage : chaque commande est préparée sur place…' },
    { at: 36.08, type: 'scene3d', world: 'ville', beat: 'depart', title: 'Parti *tout de suite*, même pour une commande',
      caption: '… et part tout de suite, même s’il n’y en a qu’une.' },
    { at: 38.76, type: 'scene3d', world: 'ville', beat: 'etagere', title: 'Client absent : *retour sur l’étagère*',
      caption: 'Un client absent ? Le colis retourne simplement sur l’étagère. Pas de trajet en plus, pas de perte.' },
    { at: 44.88, type: 'scene3d', world: 'ville', beat: 'recup', title: 'Vous arrêtez ? *Vous récupérez votre stock*',
      caption: 'Et si vous arrêtez, vous récupérez votre stock.' },
    { at: 47.84, type: 'scene3d', world: 'ville', beat: 'matin', title: 'Vous vendez, *il livre*',
      caption: 'Vous vendez, il livre.' },
    { at: 49.84, type: 'end', brands: [], tagline: 'Petites ventes,\n*grande tranquillité*', signature: 'Les conseils Jibiat Marchand' },
  ]
  const cover = { type: 'cover', dur: 1, src: 'assets/stockage/photo-07.jpg', pos: '50% 40%', posW: '50% 35%', brands: [],
    kicker: 'Le conseil qui change tout', title: 'Déposez votre stock *chez votre livreur*' }
  window.SCENE = {
    brand: 'marchand',
    shots: [cover, ...shots.map(({ at, ...shot }, i) => ({ ...shot, dur: +((shots[i + 1]?.at ?? END) - at).toFixed(3) }))],
  }
})()
