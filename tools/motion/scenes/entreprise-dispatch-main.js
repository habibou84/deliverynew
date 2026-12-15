// Entreprises de livraison (acte 2, ce qu'on perd sans automatiser) : le patron qui confie chaque course à la main,
// puis l'assignation automatique du Pro (planning, remplaçant), payée seulement à la course livrée.
// Captures : capture-jibiat.cjs (écrans actuels, datés dans assets/captures.json).
window.SCENE = {
  brand: 'jibiat',
  shots: [
    { type: 'hook', dur: 4.04, text: 'De 8 h à 20 h *au téléphone*, pour dire qui livre quoi ?' },
    { type: 'hook', dur: 2.44, text: '100 courses confiées à la main, *c’est votre journée.*' },
    {
      type: 'phone', dur: 3.36, app: 'jibiat', src: 'assets/j-planning-2.png',
      title: 'Le planning dit *qui ramasse et qui livre où*', sub: 'Une règle par livreur, avec son remplaçant.',
      zoom: [1, 1.4], focus: [195, 580], ring: { at: 1.4, x: 14, y: 442, w: 362, h: 300 },
    },
    {
      type: 'phone', dur: 2.36, app: 'jibiat', src: 'assets/j-course-auto.png',
      title: 'Chaque course part *seule au bon livreur*', sub: '« Ramassage → Serge Kouassi », ajouté automatiquement.',
      zoom: [1, 1.45], focus: [195, 330], ring: { at: 1.4, x: 14, y: 230, w: 362, h: 200 },
      pill: { at: 2.5, text: 'Personne n’a touché à rien', x: 195, y: 470 },
    },
    {
      type: 'phone', dur: 2.84, app: 'jibiat', src: 'assets/j-alertes.png',
      title: 'Un souci ? *Jibiat vous prévient*', sub: 'Course sans livreur, échec, colis qui traîne.',
      zoom: [1, 1.45], focus: [195, 440], ring: { at: 1.3, x: 14, y: 382, w: 362, h: 113 },
    },
    { type: 'hook', dur: 1.4, size: 0.75, text: 'Récupérez *vos journées.*' },
    { type: 'end', dur: 5.51, brands: ['jibiat'], tagline: 'Pro : payé seulement *à la course livrée*', cta: 'Une course échouée ne coûte rien' },
  ],
}
