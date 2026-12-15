// Entreprises de livraison (acte 1, gratuité) : gérer courses, livreurs, caisse et e-commerçants est gratuit,
// sans limite de durée (offre « Gratuit » de jibiat.com).
window.SCENE = {
  brand: 'jibiat',
  shots: [
    { type: 'hook', dur: 2.8, text: 'Gérer votre entreprise de livraison : *0 F.*' },
    {
      type: 'phone', dur: 4, app: 'jibiat', src: 'assets/j-courses.png',
      title: 'Courses *illimitées*', sub: 'Saisies par votre équipe ou par vos e-commerçants.',
      zoom: [1, 1.5], focus: [195, 450], ring: { at: 1.3, x: 14, y: 322, w: 362, h: 262 },
    },
    {
      type: 'phone', dur: 4, app: 'livreur', src: 'assets/j-livreur.png',
      title: 'L’application *de vos livreurs*', sub: 'Missions dans l’ordre, encaissements et gains.',
      zoom: [1, 1.4], focus: [195, 260], ring: { at: 1.3, x: 14, y: 240, w: 362, h: 160 },
      pill: { at: 2.4, text: 'Livreurs illimités', x: 195, y: 470 },
    },
    {
      type: 'phone', dur: 4, app: 'jibiat', src: 'assets/j-caisse.png',
      title: 'Caisse, reversements *et paie*', sub: 'L’argent chez chaque livreur, au franc près.',
      zoom: [1, 1.45], focus: [195, 400], ring: { at: 1.3, x: 14, y: 383, w: 362, h: 226 },
    },
    {
      type: 'phone', dur: 3.8, app: 'suivi', src: 'assets/j-suivi.png',
      title: 'Étiquettes et *suivi du colis*', sub: 'Le destinataire suit son colis en direct.',
      zoom: [1, 1.45], focus: [195, 400], ring: { at: 1.3, x: 14, y: 210, w: 362, h: 380 },
    },
    { type: 'hook', dur: 3.2, size: 0.6, text: '*0 F*, pour toujours\n*Sans* limite de durée\n*Sans* carte bancaire' },
    { type: 'end', dur: 3.8, brands: ['jibiat'], tagline: 'Gérez vos livraisons *gratuitement*', cta: 'Créer mon espace gratuit · jibiat.com' },
  ],
}
