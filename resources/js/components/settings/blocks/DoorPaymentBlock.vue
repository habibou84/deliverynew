<template>
  <SettingsBlock title="Paiement à la porte (Wave, Orange Money)" pro="door_payment" :panel="panel">
    <p class="text-xs text-slate-600">
      À la livraison, le livreur affiche un QR code vers le compte Wave de l'agence, ou le numéro Orange Money de l'agence, avec le montant de la course.
      Le client paie après avoir vu son colis ; le paiement est confirmé tout seul et validé à la caisse : le livreur n'a rien à verser pour cette course.
    </p>
    <p v-if="!auth.hasFeature('door_payment')" class="rounded-lg bg-amber-50 p-2 text-sm text-amber-900">
      Fait partie du Pro. <RouterLink to="/admin/abonnement" class="font-semibold underline">Voir mon abonnement</RouterLink>
    </p>
    <div>
      <label class="label" :for="`dp-link${uid}`">Lien marchand Wave de l'agence</label>
      <input :id="`dp-link${uid}`" v-model="form.wave_door_link" type="url" class="input" placeholder="https://pay.wave.com/m/…">
      <p class="mt-1 text-xs text-slate-600">Dans Wave Business › Recevoir un paiement › Lien de paiement. Le montant est ajouté tout seul. Vide : le paiement à la porte n'est pas proposé.</p>
    </div>

    <div class="grid gap-3 sm:grid-cols-2">
      <div>
        <label class="label" :for="`dp-om${uid}`">Numéro Orange Money de l'agence</label>
        <input :id="`dp-om${uid}`" v-model="form.orange_door_number" type="tel" class="input" placeholder="07 00 00 00 00">
        <p class="mt-1 text-xs text-slate-600">Le client y envoie le montant (transfert d'argent). Vide : Orange Money n'est pas proposé à la porte.</p>
      </div>
      <div>
        <label class="label" :for="`dp-om-fee${uid}`">Frais ajoutés au montant (%)</label>
        <input :id="`dp-om-fee${uid}`" v-model.number="form.orange_door_fee_percent" type="number" min="0" max="5" step="0.1" class="input w-28">
        <p class="mt-1 text-xs text-slate-600">Exemple : 1 % sur 10 000 F, le client envoie 10 100 F. 0 : le client envoie le montant de la course.</p>
      </div>
    </div>

    <div class="rounded-lg border border-slate-200 p-3 text-sm">
      <p class="font-semibold">Confirmation automatique</p>
      <p class="text-xs text-slate-600">
        Installez l'application « Passerelle Wave » sur le téléphone où Wave Business reçoit vos paiements et où arrivent les SMS d'Orange Money, puis collez-y le code de liaison.
        Le téléphone doit rester allumé et connecté. Sans lui, le livreur saisit la référence du paiement et la caisse vérifie, comme aujourd'hui.
      </p>
      <p class="mt-2">
        <span :class="['rounded-full px-2 py-0.5 text-xs font-medium ring-1', gateway.linked ? 'bg-emerald-50 text-emerald-800 ring-emerald-200' : 'bg-slate-100 text-slate-700 ring-slate-300']">
          {{ gateway.linked ? (gateway.seen_at ? `Téléphone relié, vu le ${dateTime(gateway.seen_at)}` : 'Code créé : en attente du téléphone') : 'Aucun téléphone relié' }}
        </span>
      </p>
      <GatewayHealth class="mt-2" :linked="gateway.linked && !!gateway.seen_at" :health="gateway.health" :app="gateway.app || form.wave_gateway?.app" />
      <div v-if="code" class="mt-2 rounded-lg bg-amber-50 p-2">
        <p class="text-xs text-amber-900">Code de liaison, montré une seule fois : copiez-le dans l'application Passerelle Wave.</p>
        <p class="mt-1 select-all break-all font-mono text-xs">{{ code }}</p>
        <button type="button" class="btn-secondary mt-2 !py-1 text-xs" @click="copy">Copier le code</button>
      </div>
      <div class="mt-2 flex flex-wrap gap-2">
        <button type="button" class="btn-secondary" :disabled="busy" @click="link">{{ gateway.linked ? 'Relier un autre téléphone' : 'Relier le téléphone' }}</button>
        <button v-if="gateway.linked" type="button" class="btn-secondary" :disabled="busy" @click="unlink">Délier</button>
      </div>
    </div>
  </SettingsBlock>
</template>

<script setup>
import GatewayHealth from '../../GatewayHealth.vue'
import { computed, ref } from 'vue'
import SettingsBlock from '../SettingsBlock.vue'
import http, { apiErrorMessage } from '../../../bootstrap/axios'
import { useAuthStore } from '../../../stores/auth'
import { useToastStore } from '../../../stores/toasts'
import { dateTime } from '../../../utils/format'

const auth = useAuthStore()
const toasts = useToastStore()
const props = defineProps({ form: { type: Object, required: true }, panel: Boolean })
const uid = props.panel ? '-panel' : ''
const busy = ref(false)
const code = ref('')
const state = ref(null)
const gateway = computed(() => state.value || props.form.wave_gateway || { linked: false, seen_at: null })

async function link() {
  if (gateway.value.linked && !window.confirm('L\'ancien téléphone ne sera plus relié. Continuer ?')) return
  busy.value = true
  try {
    const { data } = await http.post('/door-payments/gateway')
    code.value = data.data.code
    state.value = { linked: true, seen_at: null }
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

async function unlink() {
  if (!window.confirm('Délier le téléphone ? Les paiements ne seront plus confirmés tout seuls.')) return
  busy.value = true
  try {
    state.value = (await http.delete('/door-payments/gateway')).data.data
    code.value = ''
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

async function copy() {
  await navigator.clipboard?.writeText(code.value).catch(() => {})
  toasts.success('Code copié.')
}
</script>
