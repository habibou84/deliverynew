// Entreprises de livraison (Pro) : preuve d'appel et surveillance des livreurs
window.SCENE = {
  brand: 'jibiat',
  shots: [
    { type: 'hook', dur: 2.8, text: 'Client « injoignable » ? *A-t-il vraiment été appelé ?*' },
    {
      type: 'phone', dur: 4.4, app: 'jibiat', src: 'assets/pro-mission.png',
      title: 'Chaque appel du livreur *est noté*', sub: 'Heure et durée lues dans le journal du téléphone.',
      zoom: [1, 1.5], focus: [195, 290], ring: { at: 1.4, x: 24, y: 296, w: 342, h: 64 },
      tap: { at: 0.8, x: 84, y: 260 },
    },
    {
      type: 'phone', dur: 4.4, app: 'jibiat', src: 'assets/pro-sans-appel.png',
      title: 'Aucun appel ? *Le livreur est prévenu*', sub: '« Appelez-le d\'abord : l\'agence voit vos appels. »',
      zoom: [1, 1.45], focus: [195, 700], ring: { at: 1.4, x: 16, y: 714, w: 358, h: 96 },
    },
    {
      type: 'phone', dur: 4.4, app: 'jibiat', src: 'assets/pro-course.png',
      title: 'L\'agence voit *décroché ou sans réponse*',
      zoom: [1, 1.5], focus: [195, 240], ring: { at: 1.3, x: 38, y: 166, w: 334, h: 142 },
    },
    {
      type: 'phone', dur: 4.8, app: 'jibiat', src: 'assets/pro-surveillance-2.png',
      title: 'Les signaux à traiter, *livreur par livreur*', sub: 'Injoignables sans appel, mobile money reçu sur son téléphone.',
      zoom: [1, 1.4], focus: [195, 330], ring: { at: 1.4, x: 18, y: 205, w: 354, h: 190 },
    },
    { type: 'end', dur: 3.8, brands: ['jibiat'], tagline: 'Vous savez *ce qui se passe sur le terrain*', cta: 'Espace gratuit · jibiat.com' },
  ],
}
