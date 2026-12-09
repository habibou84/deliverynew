// Choix proposés dans les réglages (pages et résumés de la page Réglages)
export const VALIDATION_MODES = [
  { value: 'manual', label: 'Manuelle', short: 'manuelle', help: 'Chaque course attend la validation d\'un dispatcher (file « À valider »).' },
  { value: 'auto', label: 'Automatique', short: 'automatique', help: 'Toutes les courses sont validées dès leur enregistrement.' },
  {
    value: 'rules',
    label: 'Automatique avec règles',
    short: 'automatique avec règles',
    help: 'Validées dès leur enregistrement ; après l\'heure limite du jour, ou quand le dispatch ferme la journée, les courses du jour sont validées pour le lendemain (ramassage le jour même) et le marchand est prévenu.',
  },
]

export const CUSTODY_MODES = [
  { value: 'choose', label: 'Au choix du dispatch', help: 'Le dispatch choisit à chaque mission : garde ou dépôt.' },
  { value: 'keep', label: 'Restent chez le livreur', help: 'Il les garde jusqu\'à leur jour de livraison, qui lui est alors confiée automatiquement.' },
  { value: 'depot', label: 'Reviennent au dépôt', help: 'Il les rapporte au dépôt le soir même ; n\'importe quel livreur pourra les livrer.' },
]

// Assignation automatique selon le planning
export const AUTO_MODES = [
  { value: 'off', label: 'Désactivée', short: 'désactivée', help: 'L\'équipe confie chaque course, comme avant.' },
  { value: 'trial', label: 'À l\'essai', short: 'à l\'essai', help: 'Rien n\'est envoyé : le choix du planning est noté sur chaque course, pour vérifier.' },
  { value: 'on', label: 'Active', short: 'active', help: 'Les courses validées vont au livreur du planning, ou à son remplaçant.' },
]

// Livraison automatique
export const DELIVERY_MODES = [
  { value: 'off', label: 'Désactivée', short: 'désactivée', help: 'L\'équipe confie chaque livraison.' },
  { value: 'trial', label: 'À l\'essai', short: 'à l\'essai', help: 'Rien n\'est envoyé : le livreur qui aurait été choisi est noté sur la course, avec la raison.' },
  { value: 'on', label: 'Active', short: 'active', help: 'Dès que le colis est récupéré ou au dépôt, la livraison du jour part au livreur choisi.' },
]

// Chemin retour
export const RETURN_MODES = [
  { value: 'off', label: 'Désactivé', short: 'désactivé', help: 'Les ramassages suivent seulement le planning.' },
  { value: 'trial', label: 'À l\'essai', short: 'à l\'essai', help: 'Rien n\'est envoyé : le livreur qui aurait pris le colis sur son retour est noté sur la course.' },
  { value: 'on', label: 'Actif', short: 'actif', help: 'En fin de tournée, le livreur reçoit les colis à récupérer puis à livrer en rentrant.' },
]

export const WEEKDAYS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche']

// Acceptation des missions par le livreur
export const ACCEPT_MODES = [
  { value: 'choose', label: 'Le livreur accepte ou refuse', short: 'au choix du livreur', help: 'Chaque mission attend sa réponse. Un refus la rend à l\'équipe (ou au remplaçant du planning).' },
  { value: 'report', label: 'Acceptées d\'office, empêchement possible', short: 'd\'office, empêchement possible', help: 'Pas de réponse à donner. Avant de partir, il peut signaler un empêchement : la mission passe au remplaçant ou revient à l\'équipe.' },
  { value: 'auto', label: 'Acceptées d\'office', short: 'd\'office', help: 'Le livreur ne peut pas refuser. En cas de problème, il appelle l\'agence.' },
]

// « 30 min », « 2 h », « jamais »
export function delay(minutes) {
  if (!minutes) return 'jamais'
  return minutes % 60 === 0 ? `${minutes / 60} h` : `${minutes} min`
}

// Modifications des courses par les e-commerçants (réglage merchant_edit_approval)
export const EDIT_APPROVAL_MODES = [
  { value: 'never', label: 'Toujours appliquées tout de suite', short: 'tout de suite', help: 'L\'e-commerçant modifie sa course sans validation, même si le prix change.' },
  { value: 'price', label: 'À valider par l\'équipe si le prix change', short: 'à valider si le prix change', help: 'Téléphone, adresse dans la même zone, repère, date : tout de suite. Nouvelle zone, montant ou option qui changent le prix : file « Modifications à valider ».' },
  { value: 'always', label: 'Toujours à valider par l\'équipe', short: 'toujours à valider', help: 'Chaque modification de l\'e-commerçant attend l\'équipe dans la file « Modifications à valider ».' },
]

// Colis non ramassés : canal du message du soir, et ce qui se passe sans réponse
export const RESCHEDULE_CHANNELS = [
  { value: 'app_first', label: 'Jibiat Marchand d\'abord, WhatsApp s\'il n\'a pas répondu en 30 min', short: 'Jibiat Marchand d\'abord' },
  { value: 'whatsapp', label: 'WhatsApp pour tous', short: 'WhatsApp' },
]
export const RESCHEDULE_NO_ANSWER = [
  { value: 'remind', label: 'Rappel le lendemain à 08:00, puis file « À reporter » pour le dispatch', short: 'rappel' },
  { value: 'auto_next_day', label: 'Reporter tout seul au lendemain et le prévenir', short: 'report auto' },
]

// Relais entre livreurs (colis chez un livreur, livraison confiée à un autre)
export const RELAY_MODES = [
  { value: 'off', label: 'Désactivés', short: 'désactivés', help: 'Pas de relais : celui qui livre part sans scanner, le colis passe chez lui au départ. Les livreurs se le remettent comme ils veulent (ou par le dépôt).' },
  { value: 'free', label: 'Possibles', short: 'possibles', help: 'Les livreurs peuvent se remettre le colis par QR code, mais celui qui livre peut partir sans.' },
  { value: 'required', label: 'Obligatoires', short: 'obligatoires', help: 'Celui qui livre doit d\'abord recevoir le colis en scannant le QR code de l\'autre livreur avant de partir livrer.' },
]

/** Mode de relais à partir des deux réglages de l'entreprise */
export const relayMode = (f) => (f.relays_enabled === false ? 'off' : (f.relay_required ? 'required' : 'free'))
