<template>
  <!-- Remontées terrain à traiter, en direct : les plus récentes en haut, « Traité » en un clic -->
  <section aria-labelledby="feed-title">
    <div class="flex items-center gap-2 px-5 pt-4">
      <h3 id="feed-title" class="flex-1 font-semibold">Remontées terrain</h3>
      <span v-if="store.open.total" class="rounded-full bg-critique-plein px-2 py-0.5 text-xs font-semibold text-white tabular-nums">{{ store.open.total }} à traiter</span>
    </div>
    <p v-if="!loaded" class="px-5 py-3 text-sm text-texte-secondaire">Chargement…</p>
    <p v-else-if="!reports.length" class="flex items-center gap-2 px-5 pb-4 pt-2 text-sm text-succes"><Icone nom="valider" taille="petite" /> Rien à traiter pour le moment.</p>
    <ul v-else class="divide-y divide-bordure">
      <li v-for="r in reports" :key="r.id" :class="['flex items-start gap-3 px-5 py-3.5', fresh.has(r.id) ? 'bg-attention-fond' : '']">
        <span :class="['mt-2 h-2 w-2 shrink-0 rounded-full', (KINDS[r.kind]?.tone || 'info') === 'critique' ? 'bg-critique-plein' : (KINDS[r.kind]?.tone === 'attention' ? 'bg-amber-600' : 'bg-blue-600')]" aria-hidden="true" />
        <div class="min-w-0 flex-1">
          <p class="font-semibold">{{ title(r) }}<span v-if="fresh.has(r.id)" class="ml-2 rounded-full bg-critique-plein px-2 py-0.5 text-xs font-semibold text-white">Nouveau</span></p>
          <p class="text-sm text-texte-secondaire">
            {{ r.courier.name }}<template v-if="r.order"> · <RouterLink :to="`/admin/courses/${r.order.id}`" class="font-medium text-lien hover:underline">{{ r.order.tracking_code }}</RouterLink></template> · {{ ago(r.created_at) }}<template v-if="r.photos"> · {{ r.photos }} photo(s)</template>
          </p>
          <p v-if="r.note" class="mt-0.5 text-sm">« {{ r.note }} »</p>
          <p v-if="r.order" class="text-sm text-texte-secondaire">{{ r.order.recipient_name || 'Client' }} · {{ r.order.zone }} · {{ r.order.merchant }}</p>
        </div>
        <button type="button" class="btn-secondary !min-h-9 shrink-0 !px-3" :disabled="busy === r.id" @click="handle(r)"><Icone nom="valider" taille="petite" /> Traité</button>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { useFieldReportStore } from '../../stores/fieldReports'
import { useToastStore } from '../../stores/toasts'
import Icone from '../ui/Icone.vue'

const KINDS = {
  incident: { label: 'Problème', tone: 'critique' },
  note: { label: 'Note', tone: 'info' },
  refusal: { label: 'Mission refusée', tone: 'attention' },
  expense: { label: 'Frais déclarés', tone: 'info' },
}
const store = useFieldReportStore()
const toasts = useToastStore()
const reports = ref([])
const loaded = ref(false)
const busy = ref(null)
// Arrivées depuis l'ouverture de l'écran : mises en évidence
const fresh = ref(new Set())

const title = (r) => (r.kind === 'incident' ? r.incident || r.status_label || 'Problème' : KINDS[r.kind]?.label || 'Remontée')
function ago(at) {
  const min = Math.round((Date.now() - new Date(at).getTime()) / 60000)
  if (min < 1) return 'à l\'instant'
  if (min < 60) return `il y a ${min} min`
  if (min < 1440) return `il y a ${Math.floor(min / 60)} h`
  return `il y a ${Math.floor(min / 1440)} j`
}

async function load() {
  try {
    const { data } = await http.get('/field-reports', { params: { state: 'open', per_page: 8 } })
    const known = new Set(reports.value.map((r) => r.id))
    if (loaded.value) fresh.value = new Set([...fresh.value, ...data.data.filter((r) => !known.has(r.id)).map((r) => r.id)])
    reports.value = data.data
    store.setCounts(data.open)
  } finally {
    loaded.value = true
  }
}

async function handle(r) {
  busy.value = r.id
  try {
    const { data } = await http.post(`/field-reports/${r.id}/handle`, { comment: null })
    store.setCounts(data.open)
    reports.value = reports.value.filter((x) => x.id !== r.id)
    toasts.success('Remontée marquée comme traitée.')
    load()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = null
  }
}

// Nouvelle remontée en direct (store) ou toutes les 30 s
watch(() => store.version, load)
let timer
onMounted(() => {
  load()
  timer = setInterval(() => !document.hidden && load(), 30000)
})
onBeforeUnmount(() => clearInterval(timer))
</script>
