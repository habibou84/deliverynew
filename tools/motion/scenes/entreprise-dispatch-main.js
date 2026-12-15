// Entreprises de livraison (acte 2, ce qu'on perd sans automatiser) : le patron qui confie chaque course à la main,
// puis l'assignation automatique du Pro (planning, remplaçant), payée seulement à la course livrée.
window.SCENE = {
  brand: 'jibiat',
  shots: [
    { type: 'hook', dur: 3, text: 'De 8 h à 20 h *au téléphone*, pour dire qui livre quoi ?' },
    { type: 'hook', dur: 3, text: '100 courses confiées à la main, *c’est votre journée.*' },
    {
      type: 'phone', dur: 4.4, app: 'jibiat', src: 'assets/j-planning.png',
      title: 'Le planning dit *qui ramasse et qui livre où*', sub: 'Une règle par livreur, avec son remplaçant.',
      zoom: [1, 1.5], focus: [195, 640], ring: { at: 1.4, x: 14, y: 538, w: 362, h: 302 },
    },
    {
      type: 'phone', dur: 4.4, app: 'jibiat', src: 'assets/j-course-auto.png',
      title: 'Chaque course part *seule au bon livreur*', sub: '« Ramassage confié automatiquement à Serge Kouassi. »',
      zoom: [1, 1.55], focus: [195, 330], ring: { at: 1.4, x: 46, y: 282, w: 316, h: 74 },
      pill: { at: 2.5, text: 'Personne n’a touché à rien', x: 195, y: 420 },
    },
    {
      type: 'phone', dur: 4.2, app: 'jibiat', src: 'assets/j-alertes.png',
      title: 'Injoignable ? *Le remplaçant prend le relais*',
      zoom: [1, 1.5], focus: [195, 520], ring: { at: 1.3, x: 18, y: 456, w: 354, h: 146 },
    },
    { type: 'hook', dur: 3, size: 0.75, text: 'Récupérez *vos journées.*' },
    { type: 'end', dur: 4, brands: ['jibiat'], tagline: 'Pro : payé seulement *à la course livrée*', cta: 'Une course échouée ne coûte rien' },
  ],
}
