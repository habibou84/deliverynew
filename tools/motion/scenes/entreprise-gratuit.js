// Entreprises de livraison (acte 1, gratuité) : gérer courses, livreurs, caisse et e-commerçants est gratuit,
// sans limite de durée (offre « Gratuit » de jibiat.com), et simple : un téléphone suffit. Fin : ce que le Pro ajoute, et ce que l'entreprise y gagne.
// Captures : capture-jibiat.cjs (écrans actuels, datés dans assets/captures.json).
window.SCENE = {
  brand: 'jibiat',
  shots: [
    { type: 'hook', dur: 3.25, text: 'Gérer votre entreprise de livraison : *0 F.*' },
    {
      type: 'phone', dur: 3.92, app: 'jibiat', src: 'assets/j-courses.png',
      title: 'Courses *illimitées*', sub: 'Saisies par votre équipe ou par vos e-commerçants.',
      zoom: [1, 1.4], focus: [195, 640], ring: { at: 1.3, x: 14, y: 588, w: 362, h: 160 },
    },
    {
      type: 'phone', dur: 4.7, app: 'livreur', src: 'assets/j-livreur.png',
      title: 'L’application *de vos livreurs*', sub: 'Son itinéraire, ses missions, son argent : tout est clair.',
      zoom: [1, 1.4], focus: [195, 380], ring: { at: 1.3, x: 14, y: 286, w: 362, h: 200 },
      pill: { at: 2.4, text: 'Livreurs illimités', x: 195, y: 540 },
    },
    {
      type: 'phone', dur: 3.39, app: 'jibiat', src: 'assets/j-caisse.png',
      title: 'Caisse, reversements *et paie*', sub: 'L’argent chez chaque livreur, au franc près.',
      zoom: [1, 1.45], focus: [195, 380], ring: { at: 1.3, x: 14, y: 305, w: 362, h: 148 },
    },
    {
      type: 'phone', dur: 2.88, app: 'suivi', src: 'assets/j-suivi.png',
      title: 'Le client *suit son colis*', sub: 'Et aide le livreur à le trouver.',
      zoom: [1, 1.4], focus: [195, 420], ring: { at: 1.3, x: 14, y: 368, w: 362, h: 164 },
    },
    {
      type: 'phone', dur: 7.36, app: 'marchand', src: 'assets/m-annuaire.png',
      title: 'De *nouveaux clients* viennent à vous', sub: 'Les e-commerçants de Jibiat Marchand vous trouvent dans l’annuaire.',
      zoom: [1, 1.45], focus: [195, 320], ring: { at: 1.3, x: 14, y: 280, w: 362, h: 84 }, tap: { at: 4.6, x: 312, y: 322 },
    },
    {
      type: 'phone', dur: 2.21, app: 'jibiat', src: 'assets/j-reglages-annuaire.png',
      title: 'Leurs commandes *arrivent chez vous*', sub: 'Gratuit : cochez « Figurer dans l’annuaire ».',
      zoom: [1, 1.4], focus: [195, 330], ring: { at: 0.6, x: 33, y: 270, w: 324, h: 110 },
    },
    { type: 'hook', dur: 4.29, size: 0.6, text: '*0 F*, pour toujours\n*Rien* à installer\n*Un téléphone* suffit' },
    { type: 'hook', dur: 2.41, text: 'Pour aller plus loin :\n*le Pro*' },
    {
      type: 'phone', dur: 9.51, app: 'wa-pro', src: 'assets/pro-commande-whatsapp.png',
      title: 'Commande WhatsApp *enregistrée automatiquement*', sub: 'Beaucoup plus de commandes, sans personne pour les saisir.',
      zoom: [1, 1.25], focus: [195, 420], ring: { at: 2.4, x: 10, y: 586, w: 300, h: 104 },
      pill: { at: 4.5, text: 'Course enregistrée', x: 195, y: 730 },
    },
    {
      type: 'phone', dur: 7.84, app: 'jibiat', src: 'assets/j-course-auto.png',
      title: 'Chaque course confiée *automatiquement*', sub: 'Au bon livreur, ou à son remplaçant. Vous n’avez rien à faire.',
      zoom: [1, 1.45], focus: [195, 330], ring: { at: 1.4, x: 14, y: 230, w: 362, h: 200 },
      pill: { at: 3, text: 'Les livreurs partent plus tôt', x: 195, y: 470 },
    },
    {
      type: 'phone', dur: 7.06, app: 'jibiat', src: 'assets/pro-whatsapp-2.png',
      title: 'Le client *confirme le matin*', sub: 'Et dit comment il paiera.',
      zoom: [1, 1.4], focus: [195, 300], ring: { at: 1.4, x: 6, y: 136, w: 320, h: 192 },
      pill: { at: 3.5, text: 'Moins de courses échouées', x: 195, y: 520 },
    },
    {
      type: 'phone', dur: 8.5, app: 'livreur', src: 'assets/pro-wave-recu.png',
      title: 'Wave et Orange Money *à la porte*', sub: 'Vérifiés automatiquement : moins de cash chez les livreurs.',
      zoom: [1, 1.4], focus: [195, 610], ring: { at: 1.4, x: 28, y: 640, w: 342, h: 96 },
      pill: { at: 4, text: 'Moins d’argent qui manque', x: 195, y: 520 },
    },
    {
      type: 'phone', dur: 13.63, app: 'jibiat', src: 'assets/pro-course.png',
      title: 'La *preuve d’appel*', sub: 'Chaque appel du livreur noté sur la course : heure et durée réelles.',
      zoom: [1, 1.5], focus: [195, 240], ring: { at: 1.3, x: 38, y: 166, w: 334, h: 142 },
      pill: { at: 4, text: 'Des livreurs plus sérieux', x: 195, y: 400 },
    },
    {
      type: 'phone', dur: 8.35, app: 'livreur', src: 'assets/j-retour-mission-2.png',
      title: 'Le *chemin retour*', sub: 'Des colis à livrer en rentrant : chaque trajet rapporte.',
      zoom: [1, 1.5], focus: [195, 160], ring: { at: 1.4, x: 16, y: 74, w: 358, h: 100 },
      pill: { at: 4, text: 'Plus de livraisons, même équipe', x: 195, y: 300 },
    },
    {
      type: 'phone', dur: 12.97, app: 'livreur', src: 'assets/j-relais.png',
      title: 'Le *relais* entre livreurs', sub: 'Le colis passe d’un livreur à l’autre : un QR code à scanner.',
      zoom: [1, 1.3], focus: [195, 480], ring: { at: 1.4, x: 30, y: 318, w: 330, h: 378 },
      pill: { at: 6.5, text: 'Sans repasser par la base', x: 195, y: 260 },
    },
    { type: 'end', dur: 10.42, brands: ['jibiat'], tagline: 'Gratuit en saisie manuelle\n*Pro* : abonnement mensuel', cta: 'Créer mon espace gratuit · jibiat.com' },
  ],
}
