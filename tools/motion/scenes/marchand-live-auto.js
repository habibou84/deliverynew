// E-commerçants (acte 3, automatiser) : pendant le live TikTok, les codes envoyés sur WhatsApp deviennent des
// commandes automatiquement. Slogan du site : « Toi, tu fais ton live sur TikTok. Jibiat Marchand enregistre les commandes. »
// Captures : capture-marchand.cjs (écrans actuels ; la conversation WhatsApp est une maquette au nom de la boutique).
window.SCENE = {
  brand: 'marchand',
  shots: [
    { type: 'hook', dur: 3.64, text: '200 messages pendant ton live. *Tu n’en notes aucun.*' },
    {
      type: 'phone', dur: 3.92, app: 'marchand', src: 'assets/m-live.png',
      title: 'Ton live *en 5 étapes simples*', sub: 'Jibiat Marchand te guide, de WhatsApp jusqu’à TikTok.',
      zoom: [1, 1.3], focus: [195, 400], ring: { at: 1.4, x: 14, y: 385, w: 362, h: 350 },
    },
    {
      type: 'phone', dur: 2.96, app: 'wa', src: 'assets/m-live-whatsapp-1.png',
      title: 'Le client envoie *« A2 »*', sub: 'Sur ton WhatsApp, c’est tout.',
      zoom: [1, 1.6], focus: [260, 200], ring: { at: 1.6, x: 304, y: 136, w: 80, h: 58 },
    },
    {
      type: 'phone', dur: 2.72, app: 'wa', src: 'assets/m-live-whatsapp-2.png',
      title: 'Jibiat Marchand *répond et garde la pièce*',
      zoom: [1, 1.5], focus: [195, 220], ring: { at: 1.4, x: 8, y: 200, w: 300, h: 120 },
    },
    {
      type: 'phone', dur: 2.08, app: 'wa', src: 'assets/m-live-whatsapp-4.png',
      title: 'Il donne son quartier, *c’est noté*', sub: 'Prix, livraison et total : la réponse part automatiquement.',
      zoom: [1, 1.3], focus: [195, 360], ring: { at: 1.4, x: 8, y: 386, w: 300, h: 164 },
    },
    {
      type: 'phone', dur: 4.38, app: 'marchand', src: 'assets/m-commandes.png',
      title: 'La commande *s’enregistre automatiquement*', sub: 'Rien à recopier : tu restes devant la caméra.',
      zoom: [1, 1.45], focus: [195, 620], ring: { at: 1.3, x: 14, y: 543, w: 362, h: 229 },
    },
    {
      type: 'phone', dur: 3.21, app: 'marchand', src: 'assets/m-livraisons.png',
      title: 'À la fin du live, *tout part au livreur*', sub: 'Un toucher sur « Faire livrer ».',
      zoom: [1, 1.5], focus: [195, 180], ring: { at: 1.2, x: 14, y: 76, w: 362, h: 62 }, tap: { at: 2.3, x: 278, y: 106 },
    },
    { type: 'end', dur: 7.28, brands: ['marchand'], tagline: 'Toi, tu fais ton live. *Jibiat Marchand enregistre les commandes.*', cta: '50 commandes offertes pour commencer' },
  ],
}
