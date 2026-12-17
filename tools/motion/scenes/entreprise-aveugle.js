// Entreprises de livraison (J3) : livrer « à l'aveugle » (sans outil), ce qu'on perd, puis ce que Jibiat change, avec
// ce qu'on y gagne ; la preuve d'appel est annoncée comme Pro. Voix d'un seul tenant (voix/campagne/entreprise-aveugle.mp3).
// Captures : capture-jibiat.cjs et capture-pro.cjs.
window.SCENE = {
  brand: 'jibiat',
  shots: [
    { type: 'hook', dur: 3.56, text: '23 h. Point de caisse.\n~−45 000 F~' },
    { type: 'hook', dur: 6.2, size: 0.72, text: 'Qui a encaissé combien ?\n~Personne ne sait.~' },
    { type: 'hook', dur: 5.51, size: 0.72, text: 'Un colis oublié :\n~course échouée, pas payée~' },
    { type: 'hook', dur: 3.55, size: 0.72, text: 'Client « injoignable »…\n~vraiment appelé ?~' },
    { type: 'hook', dur: 5.76, size: 0.72, text: 'Des e-commerçants qui attendent…\n~puis qui partent~' },
    { type: 'hook', dur: 4.23, size: 0.72, text: 'Vos journées\n~au téléphone~' },
    {
      type: 'phone', dur: 7.14, app: 'jibiat', src: 'assets/j-caisse.png',
      title: 'L’argent chez chaque livreur, *au franc près*', sub: 'Le point de caisse en deux minutes.',
      zoom: [1, 1.3], focus: [195, 460], ring: { at: 1.2, x: 196, y: 458, w: 180, h: 150 },
      pill: { at: 2.8, text: 'Les écarts sautent aux yeux', x: 195, y: 660 },
    },
    {
      type: 'phone', dur: 4.48, app: 'jibiat', src: 'assets/j-suivi.png',
      title: 'Chaque course *suivie*', sub: 'De la prise en charge à la livraison : rien ne se perd.',
      zoom: [1, 1.3], focus: [195, 440], ring: { at: 1.2, x: 60, y: 530, w: 300, h: 100 },
    },
    {
      type: 'phone', dur: 5.02, app: 'jibiat', src: 'assets/pro-course.png',
      title: '*Pro* : la preuve d’appel', sub: 'Les appels du livreur notés sur la course.',
      zoom: [1, 1.5], focus: [195, 240], ring: { at: 1.3, x: 38, y: 166, w: 334, h: 142 },
      pill: { at: 3, text: 'Qui a vraiment appelé', x: 195, y: 400 },
    },
    {
      type: 'phone', dur: 5.76, app: 'jibiat', src: 'assets/j-courses.png',
      title: 'Les e-commerçants *payés juste*', sub: 'Ce que vous leur devez, calculé automatiquement.',
      zoom: [1, 1.3], focus: [195, 640], ring: { at: 1.2, x: 190, y: 690, w: 186, h: 100 },
      pill: { at: 2.8, text: 'Ils restent', x: 195, y: 560 },
    },
    {
      type: 'phone', dur: 5.51, app: 'jibiat', src: 'assets/j-stats.png',
      title: 'Vos chiffres, *clairs*', sub: 'Par livreur, par client et par zone.',
      zoom: [1, 1.3], focus: [195, 640], ring: { at: 1.2, x: 12, y: 640, w: 366, h: 150 },
    },
    { type: 'hook', dur: 1.64, text: 'Arrêtez de livrer\n*à l’aveugle*' },
    { type: 'end', dur: 11.1, brands: ['jibiat'], tagline: 'Gratuit en saisie manuelle\n*Pro* : abonnement mensuel', cta: 'Créer mon espace gratuit · jibiat.com' },
  ],
}
