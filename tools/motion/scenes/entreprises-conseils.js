// Version « conseils » de la vidéo des entreprises de livraison, sans publicité : aucune application ni logo,
// seulement la mention discrète « Les conseils Jibiat » à la fin. Photos : assets/entreprises/ et assets/stockage/.
// Rendu : node tools/motion/render.cjs entreprises-conseils v f w --audio=tools/motion/voix/conseils/voix-et-musique-entreprises.mp3
;(function () {
  const END = 86.4
  const E = (n) => `assets/entreprises/photo-${String(n).padStart(2, '0')}.jpg`
  const S = (n) => `assets/stockage/photo-${String(n).padStart(2, '0')}.jpg`
  const shots = [
    { at: 0, type: 'photo', src: E(1), pos: '50% 40%', title: 'Il est *onze heures*',
      caption: 'Il est onze heures. Vos livreurs roulent depuis ce matin… et pas un seul colis n’est encore livré.' },
    { at: 6.39, type: 'photo', src: E(2), pos: '50% 45%', kb: [1.02, 1.12], title: 'Beaucoup d’entreprises *ont fermé*',
      caption: 'On a vu beaucoup d’entreprises de livraison fermer. Presque toujours pour les mêmes raisons.' },
    { at: 12.54, type: 'hook', text: 'Premier constat :\n*une livraison, c’est trois trajets*',
      caption: 'Premier constat : une livraison, c’est trois trajets.' },
    { at: 16.27, type: 'photo', src: E(3), pos: '50% 45%', title: 'Ramassage, livraison, *retour*',
      caption: 'Le ramassage, la livraison, et le retour quand le client ne prend pas.' },
    { at: 20.84, type: 'photo', src: S(5), pos: '50% 60%', title: 'Ramassage, retour : *personne ne paie*',
      caption: 'Le ramassage et le retour, personne ne les paie.' },
    { at: 24.12, type: 'photo', src: S(3), pos: '50% 55%', title: 'Carburant, temps, livreur : *c’est vous qui payez*',
      caption: 'Le carburant, le temps et le livreur, c’est vous qui les payez.' },
    { at: 28.99, type: 'hook', text: 'Deuxième constat :\n*des matinées à ramasser*',
      caption: 'Deuxième constat : les matinées passent à ramasser, et les livraisons commencent l’après-midi.' },
    { at: 34.59, type: 'photo', src: E(1), pos: '50% 60%', kb: [1.12, 1.02], title: 'Des clients *qui annulent*',
      caption: 'Les clients attendent, certains annulent…' },
    { at: 37.26, type: 'photo', src: E(2), pos: '50% 60%', kb: [1.1, 1.02], title: 'Au bout du jour, *peu de colis livrés*',
      caption: '… et la journée se termine avec peu de colis livrés.' },
    { at: 41.15, type: 'hook', text: 'La solution :\n*stockez au lieu de ramasser*',
      caption: 'La solution : ne soyez plus l’entreprise qui ramasse. Soyez celle qui stocke.' },
    { at: 46.6, type: 'photo', src: S(7), pos: '50% 50%', title: 'Le vendeur dépose *son stock, une fois*',
      caption: 'Le vendeur dépose son stock chez vous une fois.' },
    { at: 49.76, type: 'photo', src: E(5), pos: '50% 50%', title: 'Tout part *de votre entrepôt*',
      caption: 'Chaque commande part de votre entrepôt dès le matin.' },
    { at: 53.15, type: 'photo', src: S(11), pos: '55% 45%', title: 'Client absent : *retour sur l’étagère*',
      caption: 'Et un client absent, c’est un colis qui revient sur l’étagère.' },
    { at: 57.48, type: 'hook', text: 'Troisième constat :\n*sans suivi, on triche*',
      caption: 'Troisième constat : sans suivi, certains livreurs trichent.' },
    { at: 61.77, type: 'photo', src: S(4), pos: '40% 55%', title: '« Client absent »… *sans avoir appelé*',
      caption: 'Un « client absent » sans avoir appelé.' },
    { at: 64.6, type: 'photo', src: S(5), pos: '50% 50%', kb: [1.02, 1.12], title: 'Un colis « rendu »… *jamais arrivé*',
      caption: 'Un colis « rendu » qui n’est jamais arrivé.' },
    { at: 67.59, type: 'photo', src: E(4), pos: '50% 50%', kb: [1.02, 1.14], title: 'De l’argent *qui ne revient pas*',
      caption: 'De l’argent qui ne revient pas.' },
    { at: 69.83, type: 'hook', text: 'Ce qu’on ne suit pas,\n*on le perd.*',
      caption: 'Ce qu’on ne suit pas, on le perd.' },
    { at: 72.19, type: 'hook', text: 'Suivez vos livreurs,\nchaque colis, *chaque franc.*',
      caption: 'Suivez vos livreurs, suivez chaque colis, suivez chaque franc.' },
    { at: 76.72, type: 'photo', src: E(6), pos: '50% 45%', title: 'Livrer *dès le matin*',
      caption: 'Moins de ramassages, des livraisons dès le matin, un argent qui rentre.' },
    { at: 79.72, type: 'photo', src: S(9), pos: '45% 50%', title: 'Vos vendeurs *restent avec vous*',
      caption: 'Et vos vendeurs restent avec vous.' },
    { at: 82.9, type: 'end', brands: [], tagline: 'Ne ramassez plus.\n*Stockez, livrez, suivez.*', signature: 'Les conseils Jibiat' },
  ]
  const cover = { type: 'cover', dur: 1, src: 'assets/entreprises/photo-02.jpg', pos: '50% 40%', posW: '50% 45%', lift: 1.3, brands: [],
    kicker: '3 constats', title: 'Pourquoi tant d’entreprises de livraison *ferment*' }
  window.SCENE = {
    brand: 'jibiat',
    shots: [cover, ...shots.map(({ at, ...shot }, i) => ({ ...shot, dur: +((shots[i + 1]?.at ?? END) - at).toFixed(3) }))],
  }
})()
