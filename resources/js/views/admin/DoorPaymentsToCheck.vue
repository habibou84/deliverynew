<template>
  <div class="space-y-4">
    <div>
      <RouterLink to="/admin/caisse" class="text-sm text-blue-600">← Caisse</RouterLink>
      <h1 class="text-xl font-bold mt-1">Paiements à la porte à vérifier</h1>
      <p class="text-sm text-slate-600">
        Un livreur indique que le client a payé par Wave ou Orange Money, mais la confirmation n'est pas arrivée.
        Vérifiez sur le téléphone des paiements, puis répondez : le livreur attend à la porte.
      </p>
    </div>

    <p v-if="error" class="card p-3 text-sm text-red-700">{{ error }}</p>
    <p v-else-if="loaded && !payments.length" class="card p-6 text-center text-slate-600">Aucun paiement à vérifier. Cette page se met à jour toute seule.</p>

    <div v-for="payment in payments" :key="payment.id" class="card space-y-3 border-2 border-amber-300 p-4">
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <p class="text-3xl font-bold">{{ money(payment.amount_to_receive) }}</p>
        <span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900">
          {{ payment.method === 'orange_money' ? 'Orange Money' : 'Wave' }} · attend depuis {{ waiting(payment) }}
        </span>
      </div>
      <p v-if="payment.fee" class="text-sm text-slate-600">{{ money(payment.amount) }} pour la course + {{ money(payment.fee) }} de frais</p>
      <p class="text-sm">
        <b>{{ payment.courier || 'Livreur' }}</b> · course
        <RouterLink :to="`/admin/courses/${payment.order.id}`" class="text-blue-600 underline">{{ payment.order.tracking_code }}</RouterLink>
        <span v-if="payment.order.recipient_name"> · client : {{ payment.order.recipient_name }}<span v-if="payment.order.recipient_phone"> ({{ payment.order.recipient_phone }})</span></span>
      </p>
      <div class="grid grid-cols-2 gap-3">
        <button type="button" class="btn-primary !py-3 !text-base" :disabled="busy === payment.id" @click="decide(payment, 'received')">✓ Reçu</button>
        <button type="button" class="btn-secondary !py-3 !text-base !text-red-700" :disabled="busy === payment.id" @click="decide(payment, 'missing')">✗ Non reçu</button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { confirmDialog } from '../../composables/useDialog'
import { useToastStore } from '../../stores/toasts'
import { money } from '../../utils/format'

const toasts = useToastStore()
const payments = ref([])
const loaded = ref(false)
const error = ref('')
const busy = ref(null)
const now = ref(Date.now())
let timer = null

function waiting(payment) {
  const minutes = Math.max(0, Math.round((now.value - new Date(payment.claimed_at).getTime()) / 60000))
  return minutes < 1 ? 'moins d\'une minute' : `${minutes} min`
}

async function load() {
  try {
    payments.value = (await http.get('/door-payments/pending')).data.data
    error.value = ''
  } catch (e) {
    error.value = apiErrorMessage(e)
  } finally {
    loaded.value = true
    now.value = Date.now()
  }
}

async function decide(payment, decision) {
  if (decision === 'missing' && !await confirmDialog(`Répondre « Non reçu » pour ${money(payment.amount_to_receive)} ? Le livreur devra encaisser autrement.`)) return
  busy.value = payment.id
  try {
    await http.post(`/door-payments/${payment.id}/decide`, { decision })
    toasts.success(decision === 'received' ? 'Paiement confirmé : le livreur est prévenu.' : 'Paiement non reçu : le livreur est prévenu.')
    await load()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = null
  }
}

onMounted(() => {
  load()
  timer = setInterval(load, 10000)
})
onBeforeUnmount(() => clearInterval(timer))
</script>
