// E-commerçants (acte 1, gratuité) : tout ce que le marchand saisit lui-même est gratuit, et c'est simple
// (accueil par glissement, message du client collé). Puis la partie payante : les commandes prises automatiquement
// (live, récap WhatsApp, pubs Facebook), payées à la commande. On tutoie, comme jibiat-marchand.com.
// Captures : capture-marchand.cjs (écrans actuels, datés dans assets/captures.json).
window.SCENE = {
  brand: 'marchand',
  shots: [
    { type: 'hook', dur: 2.91, text: 'Une appli pour ta boutique… *à 0 F* ?' },
    {
      type: 'phone', dur: 3.57, app: 'marchand', src: 'assets/m-glisser.png',
      title: 'Simple : *tu glisses le doigt*', sub: 'Une page pour chaque chose : commandes, WhatsApp, live, livraisons, caisse…',
      zoom: [1, 1.15], focus: [195, 430], tap: { at: 1.6, x: 270, y: 338 },
    },
    {
      type: 'phone', dur: 4.69, app: 'marchand', src: 'assets/m-nouvelle-commande.png',
      title: 'Tes commandes, *notées en 10 secondes*', sub: 'Colle le message du client : numéro, nom et quartier se remplissent automatiquement.',
      zoom: [1, 1.5], focus: [195, 190], ring: { at: 1.3, x: 14, y: 136, w: 362, h: 94 },
      pill: { at: 2.4, text: 'Gratuit', x: 300, y: 270 },
    },
    {
      type: 'phone', dur: 2.17, app: 'marchand', src: 'assets/m-articles.png',
      title: 'Ton stock, *à jour automatiquement*', sub: 'Chaque vente retire la pièce. Les ruptures sautent aux yeux.',
      zoom: [1, 1.4], focus: [195, 380], ring: { at: 1.3, x: 14, y: 258, w: 362, h: 262 },
    },
    {
      type: 'phone', dur: 1.88, app: 'marchand', src: 'assets/m-livraisons.png',
      title: 'Tes livraisons, *en un toucher*', sub: 'Ton livreur ou une entreprise de livraison.',
      zoom: [1, 1.5], focus: [195, 180], ring: { at: 1.2, x: 14, y: 76, w: 362, h: 62 }, tap: { at: 2.4, x: 278, y: 106 },
    },
    {
      type: 'phone', dur: 9.04, app: 'marchand', src: 'assets/m-annuaire.png',
      title: 'Pas de livreur ? *L’annuaire*', sub: 'Leurs prix depuis ton quartier, leurs vrais résultats.',
      zoom: [1, 1.45], focus: [195, 320], ring: { at: 1.3, x: 14, y: 280, w: 362, h: 84 }, tap: { at: 5.6, x: 312, y: 322 },
      pill: { at: 3.2, text: 'Connecter en un toucher', x: 195, y: 460 },
    },
    {
      type: 'phone', dur: 3.18, app: 'boutique', src: 'assets/m-boutique-en-ligne.png',
      title: 'Ta boutique en ligne, *ouverte jour et nuit*', sub: 'À ton nom, sans frais.',
      zoom: [1, 1.3], focus: [195, 300], ring: { at: 1.3, x: 6, y: 142, w: 378, h: 323 },
    },
    { type: 'hook', dur: 2.33, size: 0.75, text: 'Ce que tu fais toi-même\n*ne te coûte rien.*' },
    { type: 'hook', dur: 3.6, size: 0.75, text: 'Pour aller plus loin :\nJibiat Marchand\n*prend les commandes à ta place*' },
    {
      type: 'phone', dur: 10.2, app: 'wa', src: 'assets/m-live-whatsapp-2.png',
      title: 'En live : *commande enregistrée automatiquement*', sub: 'Tu restes devant la caméra, et tu vends plus.',
      zoom: [1, 1.5], focus: [195, 220], ring: { at: 1.4, x: 8, y: 200, w: 300, h: 120 },
    },
    {
      type: 'phone', dur: 14.17, app: 'wa', src: 'assets/m-recap-whatsapp.png',
      title: 'Tu écris *« récap »*', sub: 'La cliente touche « Je confirme » : commande enregistrée.',
      zoom: [1, 1.25], focus: [230, 500], ring: { at: 3.3, x: 306, y: 309, w: 78, h: 52 }, tap: { at: 9.3, x: 230, y: 663 },
      pill: { at: 11.6, text: 'Plus rien à recopier', x: 195, y: 470 },
    },
    { type: 'hook', dur: 6.6, size: 0.7, text: 'Tes pubs Facebook :\ncommandes *enregistrées*\net tu vois *ce qui vend*' },
    { type: 'hook', dur: 3.41, size: 0.7, text: 'Tu paies seulement\nles commandes\n*enregistrées pour toi*' },
    { type: 'end', dur: 8.02, brands: ['marchand'], tagline: '*Sur le site*\nou *« Inscription »* sur WhatsApp', cta: 'WhatsApp +225 07 03 68 68 76' },
  ],
}
