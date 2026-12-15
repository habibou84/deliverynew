// E-commerçants (acte 3, automatiser) : pendant le live TikTok, les codes envoyés sur WhatsApp deviennent des
// commandes toutes seules. Slogan du site : « Toi, tu fais ton live sur TikTok. Jibiat Marchand enregistre les commandes. »
window.SCENE = {
  brand: 'marchand',
  shots: [
    { type: 'hook', dur: 3, text: '200 messages pendant ton live. *Tu n’en notes aucun.*' },
    {
      type: 'phone', dur: 4.2, app: 'marchand', src: 'assets/live-carte.png',
      title: 'Chaque article *a son code*', sub: 'A1, A2… sur la carte affichée pendant ton live TikTok.',
      zoom: [1, 1.4], focus: [195, 480], ring: { at: 1.6, x: 186, y: 350, w: 162, h: 208 },
    },
    {
      type: 'phone', dur: 3.6, app: 'wa', src: 'assets/live-whatsapp-1.png',
      title: 'Le client envoie *« A2 »*', sub: 'Sur ton WhatsApp, c’est tout.',
      zoom: [1, 1.6], focus: [260, 200], ring: { at: 1.6, x: 304, y: 136, w: 80, h: 58 },
    },
    {
      type: 'phone', dur: 4, app: 'wa', src: 'assets/live-whatsapp-2.png',
      title: 'Jibiat Marchand *répond et garde la pièce*',
      zoom: [1, 1.5], focus: [195, 220], ring: { at: 1.4, x: 8, y: 168, w: 300, h: 122 },
    },
    {
      type: 'phone', dur: 4, app: 'wa', src: 'assets/live-whatsapp-4.png',
      title: 'Il donne son quartier, *c’est noté*', sub: 'Prix, livraison et total : la réponse part toute seule.',
      zoom: [1, 1.3], focus: [195, 360], ring: { at: 1.4, x: 8, y: 386, w: 300, h: 164 },
    },
    {
      type: 'phone', dur: 4, app: 'marchand', src: 'assets/live-commandes.png',
      title: 'Les commandes *arrivent toutes seules*',
      zoom: [1, 1.3], focus: [195, 330], ring: { at: 1.3, x: 16, y: 198, w: 358, h: 118 },
      pill: { at: 2.2, text: 'Rien à recopier', x: 195, y: 360 },
    },
    {
      type: 'phone', dur: 4, app: 'marchand', src: 'assets/live-ecran.png',
      title: 'Toi, tu restes *devant la caméra*', sub: 'Ventes, commandes et stock en direct.',
      zoom: [1, 1.4], focus: [195, 200], ring: { at: 1.3, x: 14, y: 76, w: 362, h: 152 },
    },
    {
      type: 'phone', dur: 3.8, app: 'marchand', src: 'assets/marchand-commandes.png',
      title: 'À la fin du live, *tout part au livreur*',
      zoom: [1, 1.6], focus: [195, 560], ring: { at: 1.3, x: 16, y: 456, w: 358, h: 196 }, tap: { at: 2.4, x: 243, y: 624 },
    },
    { type: 'end', dur: 4.2, brands: ['marchand'], tagline: 'Toi, tu fais ton live. *Jibiat Marchand enregistre les commandes.*', cta: '50 commandes offertes pour commencer' },
  ],
}
