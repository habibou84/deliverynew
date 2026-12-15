// Entreprises de livraison (acte 1, gratuité) : gérer courses, livreurs, caisse et e-commerçants est gratuit,
// sans limite de durée (offre « Gratuit » de jibiat.com), et simple : un téléphone suffit. Fin : ce que le Pro ajoute.
// Captures : capture-jibiat.cjs (écrans actuels, datés dans assets/captures.json).
window.SCENE = {
  brand: 'jibiat',
  shots: [
    { type: 'hook', dur: 3.24, text: 'Gérer votre entreprise de livraison : *0 F.*' },
    {
      type: 'phone', dur: 3.79, app: 'jibiat', src: 'assets/j-courses.png',
      title: 'Courses *illimitées*', sub: 'Saisies par votre équipe ou par vos e-commerçants.',
      zoom: [1, 1.4], focus: [195, 640], ring: { at: 1.3, x: 14, y: 588, w: 362, h: 160 },
    },
    {
      type: 'phone', dur: 4.57, app: 'livreur', src: 'assets/j-livreur.png',
      title: 'L’application *de vos livreurs*', sub: 'Son itinéraire, ses missions, son argent : tout est clair.',
      zoom: [1, 1.4], focus: [195, 380], ring: { at: 1.3, x: 14, y: 286, w: 362, h: 200 },
      pill: { at: 2.4, text: 'Livreurs illimités', x: 195, y: 540 },
    },
    {
      type: 'phone', dur: 3.2, app: 'jibiat', src: 'assets/j-caisse.png',
      title: 'Caisse, reversements *et paie*', sub: 'L’argent chez chaque livreur, au franc près.',
      zoom: [1, 1.45], focus: [195, 380], ring: { at: 1.3, x: 14, y: 305, w: 362, h: 148 },
    },
    {
      type: 'phone', dur: 2.88, app: 'suivi', src: 'assets/j-suivi.png',
      title: 'Le client *suit son colis*', sub: 'Et aide le livreur à le trouver.',
      zoom: [1, 1.4], focus: [195, 420], ring: { at: 1.3, x: 14, y: 368, w: 362, h: 164 },
    },
    { type: 'hook', dur: 3.08, size: 0.6, text: '*0 F*, pour toujours\n*Rien* à installer\n*Un téléphone* suffit' },
    {
      type: 'phone', dur: 5.25, app: 'jibiat', src: 'assets/j-course-auto.png',
      title: 'Plus loin avec le Pro : *l’assignation automatique*', sub: 'Chaque course part toute seule au bon livreur.',
      zoom: [1, 1.45], focus: [195, 330], ring: { at: 1.4, x: 14, y: 230, w: 362, h: 200 },
      pill: { at: 2.5, text: 'Pro', x: 195, y: 470 },
    },
    { type: 'hook', dur: 6.95, size: 0.55, text: '*Pro*\nAssignation automatique\nCommandes par WhatsApp\nChemin retour\nPaiement à la porte vérifié' },
    { type: 'end', dur: 6.35, brands: ['jibiat'], tagline: 'Gratuit pour gérer · *Pro* payé à la course livrée', cta: 'Créer mon espace gratuit · jibiat.com' },
  ],
}
