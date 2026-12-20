// Version « conseils » de la vidéo des e-commerçants, sans publicité : aucune application ni logo, seulement la
// mention discrète « Les conseils Jibiat Marchand » à la fin. Photos : assets/marchands/ et assets/stockage/.
// Rendu : node tools/motion/render.cjs marchands-conseils v f w --audio=tools/motion/voix/conseils/voix-et-musique-marchands.mp3
;(function () {
  const END = 58.3
  const M = (n) => `assets/marchands/photo-${String(n).padStart(2, '0')}.jpg`
  const S = (n) => `assets/stockage/photo-${String(n).padStart(2, '0')}.jpg`
  const shots = [
    { at: 0, type: 'photo', src: M(1), pos: '50% 40%', title: 'Vous payez *des pubs* sur Facebook',
      caption: 'Vous payez des pubs sur Facebook.' },
    { at: 2.06, type: 'hook', text: 'Des « j’aime », des messages…\n*mais combien de commandes ?*',
      caption: 'Des « j’aime », des messages… mais combien de vraies commandes ?' },
    { at: 6.67, type: 'photo', src: M(3), pos: '50% 50%', title: 'Emballer, appeler, *attendre le livreur*',
      caption: 'Et quand les commandes arrivent, il faut emballer, appeler le livreur, attendre qu’il passe.' },
    { at: 12.94, type: 'hook', text: 'Conseil n° 1 :\n*mesurez vos pubs*',
      caption: 'Premier conseil : ne payez plus une pub sans savoir ce qu’elle vous rapporte.' },
    { at: 17.83, type: 'photo', src: M(1), pos: '50% 35%', kb: [1.1, 1.02], title: 'Demandez : *comment m’avez-vous trouvé ?*',
      caption: 'Demandez à chaque client comment il vous a trouvés.' },
    { at: 20.68, type: 'photo', src: M(2), pos: '50% 45%', title: 'Ce qu’elle coûte, *ce qu’elle rapporte*',
      caption: 'Comparez ce que la pub vous coûte, et ce qu’elle vous rapporte.' },
    { at: 24.4, type: 'hook', text: 'Elle ne vend pas ? *Arrêtez-la.*\nElle vend ? *Mettez-y plus.*',
      caption: 'Celle qui ne vend pas, arrêtez-la. Celle qui vend, mettez-y plus.' },
    { at: 29.52, type: 'photo', src: S(7), pos: '50% 50%', title: 'Conseil n° 2 : *déposez votre stock* chez votre livreur',
      caption: 'Deuxième conseil : déposez votre stock chez votre entreprise de livraison.' },
    { at: 34.42, type: 'photo', src: S(8), pos: '55% 40%', title: 'Préparé *sur place*, parti *tout de suite*',
      caption: 'Une commande arrive : le colis est préparé sur place, et part tout de suite.' },
    { at: 39.14, type: 'hook', text: '*Plus de ramassage,*\nplus d’attente.',
      caption: 'Plus de ramassage, plus d’attente.' },
    { at: 41.64, type: 'photo', src: S(11), pos: '55% 45%', title: 'Client absent : *retour sur l’étagère*',
      caption: 'Un client absent ? Le colis retourne sur l’étagère.' },
    { at: 44.86, type: 'photo', src: S(9), pos: '45% 50%', title: 'Votre livreur *livre plus, et plus vite*',
      caption: 'Votre livreur n’a plus de petits ramassages : il livre plus, et plus vite.' },
    { at: 48.87, type: 'photo', src: M(5), pos: '50% 45%', title: 'Vous vendez, *il livre*',
      caption: 'Vous vendez, il livre…' },
    { at: 51.08, type: 'photo', src: M(6), pos: '50% 45%', kb: [1.04, 1.12], title: 'Des clients *servis plus vite*',
      caption: '… vos clients sont servis plus vite.' },
    { at: 53.85, type: 'end', brands: [], tagline: '*Tout le monde*\ny gagne', signature: 'Les conseils Jibiat Marchand' },
  ]
  const cover = { type: 'cover', dur: 1, src: 'assets/marchands/photo-01.jpg', pos: '50% 35%', posW: '50% 30%', brands: [],
    kicker: '2 conseils aux e-commerçants', title: 'Vos pubs Facebook *rapportent-elles vraiment* ?' }
  window.SCENE = {
    brand: 'marchand',
    shots: [cover, ...shots.map(({ at, ...shot }, i) => ({ ...shot, dur: +((shots[i + 1]?.at ?? END) - at).toFixed(3) }))],
  }
})()
