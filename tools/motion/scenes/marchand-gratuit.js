// E-commerçants (acte 1, gratuité) : tout ce que le marchand saisit lui-même est gratuit
// (commandes à la main, stock, livraisons, boutique en ligne). On tutoie, comme jibiat-marchand.com.
window.SCENE = {
  brand: 'marchand',
  shots: [
    { type: 'hook', dur: 2.8, text: 'Une appli pour ta boutique… *à 0 F* ?' },
    {
      type: 'phone', dur: 4.2, app: 'marchand', src: 'assets/marchand-commandes.png',
      title: 'Tes commandes, *notées par toi*', sub: 'Saisies à la main : gratuites, sans limite de durée.',
      zoom: [1, 1.6], focus: [195, 560], ring: { at: 1.4, x: 16, y: 456, w: 358, h: 196 },
      pill: { at: 2.4, text: '0 F', x: 300, y: 420 },
    },
    {
      type: 'phone', dur: 3.8, app: 'marchand', src: 'assets/marchand-catalogue.png',
      title: 'Ton stock, *à jour tout seul*', sub: 'Chaque vente retire la pièce du stock.',
      zoom: [1, 1.5], focus: [195, 440], ring: { at: 1.3, x: 14, y: 322, w: 362, h: 222 },
    },
    {
      type: 'phone', dur: 4, app: 'marchand', src: 'assets/marchand-commandes.png',
      title: 'Tes livraisons, *en un toucher*', sub: 'Ton livreur ou une entreprise de livraison.',
      zoom: [1, 1.6], focus: [195, 560], ring: { at: 1.3, x: 16, y: 456, w: 358, h: 196 }, tap: { at: 2.6, x: 243, y: 624 },
    },
    {
      type: 'phone', dur: 3.8, app: 'boutique', src: 'assets/marchand-boutique.png',
      title: 'Ta boutique en ligne, *ouverte jour et nuit*', sub: 'À ton nom, sans frais.',
      zoom: [1, 1.4], focus: [195, 330], ring: { at: 1.3, x: 16, y: 220, w: 358, h: 230 },
    },
    { type: 'hook', dur: 3, size: 0.75, text: 'Ce que tu fais toi-même\n*ne te coûte rien.*' },
    { type: 'end', dur: 3.8, brands: ['marchand'], tagline: 'Gratuit · 5 minutes · *depuis ton téléphone*', cta: 'Créer mon espace gratuit' },
  ],
}
