// Entreprises de livraison : trois constats (une livraison, c'est aussi le ramassage et le retour ; des matinées
// perdues à ramasser ; sans suivi, des livreurs trichent), la solution (stocker plutôt que ramasser), puis Jibiat.
// Voix off « Virginie » d'ElevenLabs avec la musique (voix/entreprises/voix-et-musique-complete.mp3), sous-titrée ;
// chaque plan commence avec sa phrase (`at`, en secondes). Photos : assets/entreprises/ et assets/stockage/ ;
// écrans : capture-entreprises.cjs (écart de remise), captures des vidéos précédentes (pro-*, j-*, stockage-*).
// Rendu : node tools/motion/render.cjs entreprises v f w --audio=tools/motion/voix/entreprises/voix-et-musique-complete.mp3
;(function () {
  const END = 144.5
  const E = (n) => `assets/entreprises/photo-${String(n).padStart(2, '0')}.jpg`
  const S = (n) => `assets/stockage/photo-${String(n).padStart(2, '0')}.jpg`
  const shots = [
    // 1. Accroche
    { at: 0, type: 'photo', src: E(1), pos: '50% 40%', title: 'Il est *onze heures*',
      caption: 'Il est onze heures. Vos livreurs roulent depuis ce matin… et pas un seul colis n’est encore livré.' },
    { at: 6.08, type: 'photo', src: E(2), pos: '50% 45%', kb: [1.02, 1.12], title: 'Beaucoup d’entreprises *ont fermé*',
      caption: 'Nous avons accompagné beaucoup d’entreprises de livraison. Et nous en avons vu beaucoup fermer. Presque toujours pour les mêmes raisons.' },

    // 2. Premier constat
    { at: 13.68, type: 'hook', text: 'Premier constat :\n*une livraison, c’est trois trajets*',
      caption: 'Premier constat : une livraison, ce n’est pas seulement aller chez le client.' },
    { at: 17.97, type: 'photo', src: E(3), pos: '50% 45%', title: 'Le ramassage, *puis le retour*',
      caption: 'C’est aussi le ramassage chez le vendeur. Et le retour, quand le client ne prend pas.' },
    { at: 22.8, type: 'photo', src: S(5), pos: '50% 60%', title: 'Ramassage, retour : *personne ne paie*',
      caption: 'Le ramassage, personne ne le paie. Le retour, personne ne le paie.' },
    { at: 27.64, type: 'photo', src: S(3), pos: '50% 55%', title: 'Carburant, temps, livreur : *c’est vous qui payez*',
      caption: 'Mais c’est vous qui payez le carburant, le temps et le livreur.' },

    // 3. Deuxième constat
    { at: 32.06, type: 'hook', text: 'Deuxième constat :\n*des matinées à ramasser*',
      caption: 'Deuxième constat : presque toutes les entreprises passent la matinée à ramasser.' },
    { at: 36.94, type: 'photo', src: E(1), pos: '50% 60%', kb: [1.12, 1.02], title: 'Les livraisons *commencent l’après-midi*',
      caption: 'Résultat : les livraisons commencent l’après-midi.' },
    { at: 40.18, type: 'photo', src: S(4), pos: '40% 55%', title: 'Des clients *qui annulent*',
      caption: 'Les clients attendent, certains annulent.' },
    { at: 42.86, type: 'photo', src: E(2), pos: '50% 60%', kb: [1.1, 1.02], title: 'Au bout du jour, *peu de colis livrés*',
      caption: 'Le carburant part dans les ramassages, et la journée se termine avec peu de colis livrés.' },

    // 4. La solution
    { at: 48.5, type: 'hook', text: 'La solution :\n*stockez au lieu de ramasser*',
      caption: 'La solution : ne soyez plus l’entreprise qui ramasse. Soyez celle qui stocke.' },
    { at: 53.86, type: 'photo', src: S(7), pos: '50% 50%', title: 'Le vendeur dépose *son stock, une fois*',
      caption: 'Le vendeur dépose son stock chez vous, une fois.' },
    { at: 57.06, type: 'photo', src: E(5), pos: '50% 50%', title: 'Tout part *de votre entrepôt*',
      caption: 'Chaque commande part directement de votre entrepôt, dès le matin.' },
    { at: 60.9, type: 'photo', src: S(11), pos: '55% 45%', title: 'Client absent : *retour sur l’étagère*',
      caption: 'Et quand un client ne prend pas son colis, plus de retour à faire chez le vendeur : le colis revient simplement sur votre étagère.' },

    // 5. Troisième constat
    { at: 68.28, type: 'hook', text: 'Troisième constat :\n*sans suivi, on triche*',
      caption: 'Troisième constat, et soyons honnêtes : sans suivi, certains livreurs trichent.' },
    { at: 73.48, type: 'phone', app: 'livreur', src: 'assets/pro-sans-appel.png', title: '« Client absent »… *sans avoir appelé*',
      caption: 'Une course déclarée « client absent » sans avoir appelé.',
      zoom: [1, 1.35], zoomAt: [0.3, 1.6], focus: [195, 600], ring: { at: 1.4, x: 16, y: 714, w: 358, h: 96 } },
    { at: 76.88, type: 'phone', app: 'jibiat', src: 'assets/j-colis-livreurs.png', title: 'Un colis « rendu »… *jamais arrivé*',
      caption: 'Un colis « rendu » qui n’est jamais arrivé au dépôt.',
      zoom: [1, 1.4], zoomAt: [0.3, 1.6], focus: [195, 420], ring: { at: 1.3, x: 14, y: 168, w: 362, h: 180 } },
    { at: 80.12, type: 'photo', src: E(4), pos: '50% 50%', kb: [1.02, 1.14], title: 'De l’argent *qui ne revient pas*',
      caption: 'De l’argent encaissé qui revient en retard… ou ne revient pas.' },
    { at: 83.88, type: 'hook', text: 'Ce qu’on ne suit pas,\n*on le perd.*',
      caption: 'Ce qu’on ne suit pas, on le perd.' },

    // 6. Jibiat
    { at: 86.94, type: 'phone', app: 'jibiat', src: 'assets/stockage-j-a-preparer.png', title: 'Avec Jibiat, *le stock est chez vous*',
      caption: 'Avec Jibiat, le stock de vos vendeurs est rangé chez vous. Les commandes arrivent toutes seules…',
      zoom: [1, 1.6], zoomAt: [0.6, 2], focus: [195, 270], tap: { at: 3.4, x: 195, y: 318 } },
    { at: 92.39, type: 'photo', src: S(8), pos: '55% 40%', title: 'Préparé sur place, *prêt dès le matin*',
      caption: '… et les colis sont préparés sur place, prêts à partir dès le matin.' },
    { at: 96.26, type: 'phone', app: 'jibiat', src: 'assets/stockage-j-courses.png', title: 'Client absent ? *Remis en stock*',
      caption: 'Un client absent ? Le colis est remis en stock d’un toucher.',
      zoom: [1, 1.7], zoomAt: [0.2, 1.4], focus: [195, 545], ring: { at: 1.4, x: 30, y: 548, w: 132, h: 28 } },
    { at: 99.78, type: 'phone', app: 'marchand', src: 'assets/stockage-m-stock.png', title: 'Le stock à jour, *chez vous comme chez lui*',
      caption: 'Pas de trajet en plus, et le stock du vendeur est à jour, chez vous comme chez lui.',
      zoom: [1, 1.35], zoomAt: [0.3, 1.6], focus: [195, 580], ring: { at: 1.4, x: 16, y: 428, w: 358, h: 300 } },
    { at: 104.42, type: 'phone', app: 'jibiat', src: 'assets/pro-surveillance.png', title: 'Vos livreurs *sous les yeux*',
      caption: 'Vous voyez où sont vos livreurs.',
      zoom: [1, 1.35], zoomAt: [0, 1.2], focus: [195, 330], ring: { at: 0.6, x: 14, y: 156, w: 362, h: 316 } },
    { at: 106.34, type: 'phone', app: 'jibiat', src: 'assets/pro-course.png', title: 'Chaque appel *dans le journal*',
      caption: 'Chaque « client absent » est appuyé par une preuve d’appel.',
      zoom: [1, 1.5], zoomAt: [0.2, 1.2], focus: [195, 230], ring: { at: 1, x: 24, y: 162, w: 342, h: 112 } },
    { at: 109.94, type: 'phone', app: 'jibiat', src: 'assets/entreprises-ecart.png', title: 'Colis non reçu ? *Vous tranchez*',
      caption: 'Un colis qui devait revenir au dépôt n’est pas arrivé ? Jibiat le signale, le livreur s’explique, vous tranchez.',
      zoom: [1, 1.3], zoomAt: [0.3, 1.8], focus: [195, 640], ring: { at: 2.6, x: 16, y: 264, w: 358, h: 350 }, tap: { at: 5.2, x: 103, y: 529 } },
    { at: 116.38, type: 'phone', app: 'livreur', src: 'assets/pro-wave.png', title: 'Payé à la porte, *sur le compte de l’agence*',
      caption: 'L’argent aussi est suivi : paiement à la porte par Wave ou Orange Money…',
      zoom: [1, 1.35], zoomAt: [0.3, 1.6], focus: [195, 470], ring: { at: 1.6, x: 63, y: 380, w: 264, h: 260 } },
    { at: 120.9, type: 'phone', app: 'jibiat', src: 'assets/j-caisse-versement.png', title: 'Versements et caisse, *au franc près*',
      caption: '… versement de chaque livreur, caisse du jour avec ses écarts.',
      zoom: [1, 1.45], zoomAt: [0.2, 1.4], focus: [195, 470], ring: { at: 1, x: 14, y: 316, w: 362, h: 248 } },
    { at: 124.82, type: 'photo', src: E(6), pos: '50% 45%', title: 'Livrer *dès le matin*',
      caption: 'Plus de ramassages, plus de retours sur la route, des livraisons dès le matin, des livreurs suivis, un argent qui rentre.' },
    { at: 131.9, type: 'photo', src: S(9), pos: '45% 50%', title: 'Vos vendeurs *restent avec vous*',
      caption: 'Et vos vendeurs restent avec vous, parce que leurs colis partent plus vite.' },

    // 7. Fin
    { at: 136.36, type: 'end', brands: ['jibiat'], tagline: 'Ne ramassez plus.\n*Stockez, livrez, suivez.*',
      cta: 'Essai gratuit · jibiat.com', caption: 'Jibiat. Ne ramassez plus. Stockez, livrez, suivez.' },
  ]
  // Miniature : première image (voix off décalée d'autant au rendu)
  const cover = { type: 'cover', dur: 1, src: 'assets/entreprises/photo-02.jpg', pos: '50% 40%', posW: '50% 45%', lift: 1.3, brands: ['jibiat'],
    kicker: '3 constats', title: 'Pourquoi tant d’entreprises de livraison *ferment*' }
  window.SCENE = {
    brand: 'jibiat',
    shots: [cover, ...shots.map(({ at, ...shot }, i) => ({ ...shot, dur: +((shots[i + 1]?.at ?? END) - at).toFixed(3) }))],
  }
})()
