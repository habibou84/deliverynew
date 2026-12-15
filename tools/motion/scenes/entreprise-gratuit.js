// Entreprises de livraison (acte 1, gratuité) : gérer courses, livreurs, caisse et e-commerçants est gratuit,
// sans limite de durée (offre « Gratuit » de jibiat.com), et simple : un téléphone suffit.
// Captures : capture-jibiat.cjs (écrans actuels, datés dans assets/captures.json).
window.SCENE = {
  brand: 'jibiat',
  shots: [
    { type: 'hook', dur: 3.6, text: 'Gérer votre entreprise de livraison : *0 F.*' },
    {
      type: 'phone', dur: 4.33, app: 'jibiat', src: 'assets/j-courses.png',
      title: 'Courses *illimitées*', sub: 'Saisies par votre équipe ou par vos e-commerçants.',
      zoom: [1, 1.4], focus: [195, 640], ring: { at: 1.3, x: 14, y: 588, w: 362, h: 160 },
    },
    {
      type: 'phone', dur: 5.09, app: 'livreur', src: 'assets/j-livreur.png',
      title: 'L’application *de vos livreurs*', sub: 'Son itinéraire, ses missions, son argent : tout est clair.',
      zoom: [1, 1.4], focus: [195, 380], ring: { at: 1.3, x: 14, y: 286, w: 362, h: 200 },
      pill: { at: 2.4, text: 'Livreurs illimités', x: 195, y: 540 },
    },
    {
      type: 'phone', dur: 3.72, app: 'jibiat', src: 'assets/j-caisse.png',
      title: 'Caisse, reversements *et paie*', sub: 'L’argent chez chaque livreur, au franc près.',
      zoom: [1, 1.45], focus: [195, 380], ring: { at: 1.3, x: 14, y: 305, w: 362, h: 148 },
    },
    {
      type: 'phone', dur: 3.58, app: 'suivi', src: 'assets/j-suivi.png',
      title: 'Le client *suit son colis*', sub: 'Et aide le livreur à le trouver.',
      zoom: [1, 1.4], focus: [195, 420], ring: { at: 1.3, x: 14, y: 368, w: 362, h: 164 },
    },
    { type: 'hook', dur: 3.78, size: 0.6, text: '*0 F*, pour toujours\n*Rien* à installer\n*Un téléphone* suffit' },
    { type: 'end', dur: 4.7, brands: ['jibiat'], tagline: 'Gérez vos livraisons *gratuitement*', cta: 'Créer mon espace gratuit · jibiat.com' },
  ],
}
