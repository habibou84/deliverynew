// Entreprises de livraison (Pro) : le client paie par Wave ou Orange Money à la porte, le paiement est vérifié tout seul
window.SCENE = {
  brand: 'jibiat',
  shots: [
    { type: 'hook', dur: 2.6, text: 'Payé par Wave à la porte ? *Vérifié tout seul.*' },
    {
      type: 'phone', dur: 4.2, app: 'jibiat', src: 'assets/pro-livre.png',
      title: 'Le livreur propose *Wave ou Orange Money*',
      zoom: [1, 1.45], focus: [195, 330], ring: { at: 1.3, x: 16, y: 262, w: 358, h: 142 },
    },
    {
      type: 'phone', dur: 4.6, app: 'jibiat', src: 'assets/pro-wave.png',
      title: 'Le client *scanne et paie*', sub: 'Sur le compte de l\'agence, pas sur le téléphone du livreur.',
      zoom: [1, 1.4], focus: [195, 500], ring: { at: 1.4, x: 63, y: 380, w: 264, h: 260 },
      pill: { at: 2.6, text: '10 500 F', x: 195, y: 350 },
    },
    {
      type: 'phone', dur: 4.4, app: 'jibiat', src: 'assets/pro-wave-recu.png',
      title: 'L\'écran passe au vert, *sans rien saisir*',
      zoom: [1, 1.5], focus: [195, 690], ring: { at: 1.3, x: 28, y: 640, w: 342, h: 96 },
      pill: { at: 2.4, text: 'Rien à verser à la caisse', x: 195, y: 600 },
    },
    {
      type: 'phone', dur: 4.2, app: 'jibiat', src: 'assets/pro-course.png',
      title: 'À la caisse, *c\'est déjà validé*', sub: '« Paiement Wave de 10 500 F confirmé par Wave Business. »',
      zoom: [1, 1.5], focus: [195, 150], ring: { at: 1.3, x: 29, y: 62, w: 332, h: 92 },
    },
    { type: 'end', dur: 3.8, brands: ['jibiat'], tagline: 'Fini les *« j\'ai payé par Wave »* à vérifier', cta: 'Espace gratuit · jibiat.com' },
  ],
}
