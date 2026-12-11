// Entreprises de livraison (Pro) : le client est prévenu le matin et dit comment il paiera
window.SCENE = {
  brand: 'jibiat',
  shots: [
    { type: 'hook', dur: 2.8, text: 'Client absent, colis qui revient ? *Prévenez-le dès le matin.*' },
    {
      type: 'phone', dur: 4.8, app: 'jibiat', src: 'assets/pro-whatsapp.png',
      title: 'Chaque matin, *un WhatsApp annonce la livraison*', sub: 'Avec le montant à payer au livreur.',
      zoom: [1, 1.4], focus: [195, 250], ring: { at: 1.5, x: 6, y: 136, w: 320, h: 192 },
    },
    {
      type: 'phone', dur: 4.2, app: 'jibiat', src: 'assets/pro-whatsapp-2.png',
      title: 'Il répond : *mobile money ou espèces*',
      zoom: [1, 1.45], focus: [195, 400], ring: { at: 1.3, x: 248, y: 372, w: 136, h: 54 },
      tap: { at: 0.7, x: 86, y: 350 },
    },
    {
      type: 'phone', dur: 4.4, app: 'jibiat', src: 'assets/pro-mission.png',
      title: 'Le livreur sait *comment il sera payé*', sub: 'Et prévoit la monnaie quand il faut.',
      zoom: [1, 1.5], focus: [195, 460], ring: { at: 1.3, x: 34, y: 438, w: 322, h: 78 },
    },
    {
      type: 'phone', dur: 4, app: 'jibiat', src: 'assets/pro-course.png',
      title: 'L\'agence le voit *sur la course*',
      zoom: [1, 1.5], focus: [195, 330], ring: { at: 1.2, x: 38, y: 312, w: 334, h: 66 },
    },
    { type: 'end', dur: 3.8, brands: ['jibiat'], tagline: 'Moins d\'échecs, *plus de colis livrés*', cta: 'Espace gratuit · jibiat.com' },
  ],
}
