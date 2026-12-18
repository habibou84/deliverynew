// Blocs de réglages de l'entreprise : un même bloc s'affiche dans la page Réglages et dans le panneau ⚙️ de la page
// concernée. Chaque bloc déclare ses champs (chargés et enregistrés ensemble) et son résumé (étiquettes en haut de page).
import { ACCEPT_MODES, AUTO_MODES, DELIVERY_MODES, EDIT_APPROVAL_MODES, RELAY_MODES, RESCHEDULE_NO_ANSWER, RETURN_MODES, VALIDATION_MODES, relayMode } from '../../../views/admin/settings/options'
import AcceptanceBlock from './AcceptanceBlock.vue'
import AutoDeliveryBlock from './AutoDeliveryBlock.vue'
import AutoPickupBlock from './AutoPickupBlock.vue'
import CashAlertBlock from './CashAlertBlock.vue'
import CouriersBlock from './CouriersBlock.vue'
import DayBlock from './DayBlock.vue'
import DirectoryBlock from './DirectoryBlock.vue'
import EditApprovalBlock from './EditApprovalBlock.vue'
import FieldReminderBlock from './FieldReminderBlock.vue'
import HoldAlertBlock from './HoldAlertBlock.vue'
import MerchantSignupBlock from './MerchantSignupBlock.vue'
import DoorPaymentBlock from './DoorPaymentBlock.vue'
import PaymentAskBlock from './PaymentAskBlock.vue'
import RescheduleBlock from './RescheduleBlock.vue'
import ReturnTripBlock from './ReturnTripBlock.vue'
import UnassignedAlertsBlock from './UnassignedAlertsBlock.vue'
import ValidationBlock from './ValidationBlock.vue'
import { useAuthStore } from '../../../stores/auth'
import WeeklyReportBlock from './WeeklyReportBlock.vue'

const short = (list, value) => list.find((m) => m.value === value)?.short ?? list.find((m) => m.value === value)?.label ?? '—'
const minutes = (v) => (v ? `${v} min` : 'aucune')

export const BLOCKS = {
  validation: { component: ValidationBlock, fields: ['validation_mode'], summary: (f) => [['Validation', short(VALIDATION_MODES, f.validation_mode)]] },
  editApproval: { component: EditApprovalBlock, fields: ['merchant_edit_approval'], summary: (f) => [['Modifications', short(EDIT_APPROVAL_MODES, f.merchant_edit_approval)]] },
  day: { component: DayBlock, fields: ['daily_cutoff_time', 'cutoff_by_day', 'default_max_attempts', 'day_advice'], summary: (f) => [['Heure limite', (f.daily_cutoff_time || '').slice(0, 5) || 'aucune']] },
  couriers: {
    component: CouriersBlock,
    fields: ['require_delivery_code', 'offline_courier_actions', 'relay_required', 'relays_enabled', 'return_confirmation', 'parcel_self_drop', 'pickup_mission_custody', 'depot_closes_at'],
    summary: (f) => [['Code de livraison', f.require_delivery_code ? 'exigé' : 'non'], ['Hors connexion', f.offline_courier_actions ? 'oui' : 'non'], ['Relais', short(RELAY_MODES, relayMode(f))], ['Retours', f.return_confirmation ? 'confirmés par le marchand' : 'sans confirmation'], ['Dépôt libre-service', f.parcel_self_drop ? 'activé' : 'non']],
  },
  autoPickup: { component: AutoPickupBlock, fields: ['auto_pickup'], summary: (f) => [['Ramassage auto', short(AUTO_MODES, f.auto_pickup)]] },
  autoDelivery: {
    component: AutoDeliveryBlock,
    fields: ['auto_delivery', 'auto_delivery_max_cod', 'same_courier_delivery'],
    summary: (f) => [['Livraison', short(DELIVERY_MODES, f.auto_delivery)]],
  },
  returnTrip: {
    component: ReturnTripBlock,
    fields: ['return_trips', 'return_trips_remaining', 'return_trips_min_parcels', 'return_trips_max_parcels'],
    summary: (f) => [['Chemin retour', short(RETURN_MODES, f.return_trips)]],
  },
  acceptance: {
    component: AcceptanceBlock,
    fields: ['mission_acceptance', 'unreachable_minutes', 'late_pickup_alert_minutes', 'courier_available_alert'],
    summary: (f) => [['Missions', short(ACCEPT_MODES, f.mission_acceptance)]],
  },
  reschedule: {
    component: RescheduleBlock,
    fields: ['reschedule_evening', 'reschedule_evening_time', 'reschedule_channel', 'reschedule_no_answer'],
    summary: (f) => [['Colis non ramassés', f.reschedule_evening ? `message à ${(f.reschedule_evening_time || '').slice(0, 5)}` : 'pas de message'], ['Sans réponse', short(RESCHEDULE_NO_ANSWER, f.reschedule_no_answer)]],
  },
  doorPayment: {
    component: DoorPaymentBlock,
    fields: ['wave_door_link', 'wave_gateway', 'orange_door_number', 'orange_door_fee_percent'],
    summary: (f) => [['Paiement à la porte', f.wave_door_link || f.orange_door_number ? `${[f.wave_door_link && 'Wave', f.orange_door_number && 'Orange Money'].filter(Boolean).join(' et ')}, ${f.wave_gateway?.linked ? 'confirmation automatique' : 'sans confirmation automatique'}` : 'non réglé']],
  },
  paymentAsk: {
    component: PaymentAskBlock,
    fields: ['payment_ask', 'payment_ask_time'],
    summary: (f) => [['Confirmation du client', f.payment_ask ? `message à ${(f.payment_ask_time || '').slice(0, 5)}` : 'pas de message']],
  },
  unassignedAlerts: {
    component: UnassignedAlertsBlock,
    fields: ['pickup_assign_alert_minutes', 'delivery_assign_alert_minutes'],
    summary: (f) => [['Alerte ramassage', minutes(f.pickup_assign_alert_minutes)], ['Alerte livraison', minutes(f.delivery_assign_alert_minutes)]],
  },
  holdAlert: { component: HoldAlertBlock, fields: ['parcel_hold_alert_hours'], summary: (f) => [['Alerte', f.parcel_hold_alert_hours ? `après ${f.parcel_hold_alert_hours} h` : 'aucune']] },
  fieldReminder: { component: FieldReminderBlock, fields: ['field_alert_reminder_minutes'], summary: (f) => [['Relance', minutes(f.field_alert_reminder_minutes)]] },
  weeklyReport: { component: WeeklyReportBlock, fields: ['weekly_report'], summary: (f) => [['Point de la semaine', f.weekly_report ? 'envoyé le lundi' : 'non envoyé']] },
  cashAlert: {
    component: CashAlertBlock,
    fields: ['cash_alert_hours', 'cash_alert_amount', 'cash_alert_courier', 'cash_close_reminder_at', 'cash_close_summary'],
    summary: (f) => [['Argent gardé', f.cash_alert_hours ? `alerte après ${f.cash_alert_hours} h` : 'pas d\'alerte']],
  },
  merchantSignup: {
    component: MerchantSignupBlock,
    fields: ['merchant_signup', 'merchant_signup_verify'],
    // Sans espace e-commerçant, le réglage ne décide plus que de l'arrivée des e-commerçants de Jibiat Marchand
    summary: (f) => (useAuthStore().merchantSpace
      ? [['Inscriptions', f.merchant_signup ? (f.merchant_signup_verify === false ? 'ouvertes, sans vérification' : 'ouvertes') : 'sur demande']]
      : [['Venus de Jibiat Marchand', f.merchant_signup ? 'acceptés tout seuls' : 'sur demande']]),
  },
  directory: { component: DirectoryBlock, fields: ['directory_listed', 'directory_pitch'], summary: (f) => [['Annuaire', f.directory_listed ? 'visible' : 'absent']] },
}

/** Champs de plusieurs blocs, sans doublon */
export const fieldsOf = (keys) => [...new Set(keys.flatMap((k) => BLOCKS[k].fields))]
