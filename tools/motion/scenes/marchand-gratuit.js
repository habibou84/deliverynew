// E-commerçants (acte 1, gratuité) : tout ce que le marchand saisit lui-même est gratuit, et c'est simple
// (accueil par glissement, message du client collé). On tutoie, comme jibiat-marchand.com.
// Captures : capture-marchand.cjs (écrans actuels, datés dans assets/captures.json).
window.SCENE = {
  brand: 'marchand',
  shots: [
    { type: 'hook', dur: 2.84, text: 'Une appli pour ta boutique… *à 0 F* ?' },
    {
      type: 'phone', dur: 3.44, app: 'marchand', src: 'assets/m-glisser.png',
      title: 'Simple : *tu glisses le doigt*', sub: 'Une page pour chaque chose : commandes, WhatsApp, live, livraisons, caisse…',
      zoom: [1, 1.15], focus: [195, 430], tap: { at: 1.6, x: 270, y: 338 },
    },
    {
      type: 'phone', dur: 4.88, app: 'marchand', src: 'assets/m-nouvelle-commande.png',
      title: 'Tes commandes, *notées en 10 secondes*', sub: 'Colle le message du client : numéro, nom et quartier se remplissent seuls.',
      zoom: [1, 1.5], focus: [195, 190], ring: { at: 1.3, x: 14, y: 136, w: 362, h: 94 },
      pill: { at: 2.4, text: 'Gratuit', x: 300, y: 270 },
    },
    {
      type: 'phone', dur: 1.88, app: 'marchand', src: 'assets/m-articles.png',
      title: 'Ton stock, *à jour tout seul*', sub: 'Chaque vente retire la pièce. Les ruptures sautent aux yeux.',
      zoom: [1, 1.4], focus: [195, 380], ring: { at: 1.3, x: 14, y: 258, w: 362, h: 262 },
    },
    {
      type: 'phone', dur: 2.12, app: 'marchand', src: 'assets/m-livraisons.png',
      title: 'Tes livraisons, *en un toucher*', sub: 'Ton livreur ou une entreprise de livraison.',
      zoom: [1, 1.5], focus: [195, 180], ring: { at: 1.2, x: 14, y: 76, w: 362, h: 62 }, tap: { at: 2.4, x: 278, y: 106 },
    },
    {
      type: 'phone', dur: 3.08, app: 'boutique', src: 'assets/m-boutique-en-ligne.png',
      title: 'Ta boutique en ligne, *ouverte jour et nuit*', sub: 'À ton nom, sans frais.',
      zoom: [1, 1.3], focus: [195, 300], ring: { at: 1.3, x: 6, y: 142, w: 378, h: 323 },
    },
    { type: 'hook', dur: 2.6, size: 0.75, text: 'Ce que tu fais toi-même\n*ne te coûte rien.*' },
    { type: 'end', dur: 8.95, brands: ['marchand'], tagline: '*Sur le site*\nou *« Inscription »* sur WhatsApp', cta: 'WhatsApp +225 07 03 68 68 76' },
  ],
}
