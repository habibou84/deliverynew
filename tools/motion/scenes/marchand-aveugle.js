// E-commerçants (M2) : vendre « à l'aveugle » (sans outil), ce qu'on perd, puis ce que Jibiat Marchand change, avec ce
// qu'on y gagne. On tutoie. Les durées viennent de la voix (voix/campagne/marchand-aveugle.mp3, voix d'un seul tenant).
// Captures : capture-marchand.cjs (démo remplie par demo-argent-marchand.php).
window.SCENE = {
  brand: 'marchand',
  shots: [
    { type: 'hook', dur: 4.3, text: 'Tu vends\n*à l’aveugle* ?' },
    { type: 'hook', dur: 3.65, size: 0.72, text: 'Une commande oubliée\ndans WhatsApp =\n~un client perdu~' },
    { type: 'hook', dur: 3.67, size: 0.72, text: 'Une robe que tu n’as plus :\n~la vente perdue~' },
    { type: 'hook', dur: 3.95, size: 0.72, text: 'L’argent chez le livreur :\n~qui te doit quoi ?~' },
    { type: 'hook', dur: 3.02, size: 0.72, text: 'Ton meilleur client ?\n~Oublié.~' },
    { type: 'hook', dur: 3.23, size: 0.72, text: 'Des pubs payées…\n~sans savoir ce qui vend~' },
    {
      type: 'phone', dur: 5.0, app: 'marchand', src: 'assets/m-commandes.png',
      title: 'Chaque commande *enregistrée*', sub: 'Plus rien ne se perd entre deux messages.',
      zoom: [1, 1.2], focus: [195, 300], ring: { at: 1.2, x: 12, y: 214, w: 366, h: 196 },
    },
    {
      type: 'phone', dur: 3.64, app: 'marchand', src: 'assets/m-articles.png',
      title: 'Ton stock *à jour automatiquement*', sub: 'Tu ne vends que ce que tu as.',
      zoom: [1, 1.3], focus: [195, 300], ring: { at: 1.2, x: 140, y: 212, w: 236, h: 40 },
    },
    {
      type: 'phone', dur: 4.13, app: 'marchand', src: 'assets/m-caisse.png',
      title: 'L’argent chez *chaque livreur*', sub: 'Le soir, tes comptes tombent juste.',
      zoom: [1, 1.35], focus: [195, 400], ring: { at: 1.2, x: 14, y: 342, w: 182, h: 96 },
      pill: { at: 2.6, text: 'Comptes justes', x: 195, y: 520 },
    },
    {
      type: 'phone', dur: 4.22, app: 'marchand', src: 'assets/m-clients.png',
      title: 'Tes clients *à relancer*', sub: 'Tu sais qui revient, et tu relances les autres.',
      zoom: [1, 1.25], focus: [195, 380], ring: { at: 1.2, x: 12, y: 270, w: 366, h: 206 },
    },
    { type: 'hook', dur: 3.76, size: 0.72, text: 'Tu sais quelles pubs\n*vendent vraiment*' },
    { type: 'hook', dur: 1.58, text: 'Arrête de vendre\n*à l’aveugle*' },
    { type: 'end', dur: 7.96, brands: ['marchand'], tagline: 'Gratuit · *Sur le site*\nou *« Inscription »* sur WhatsApp', cta: 'WhatsApp +225 07 03 68 68 76' },
  ],
}
