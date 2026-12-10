<template>
  <!-- Courses en retard › À décider : colis ramassés dont la date est passée ; une carte, une ligne par e-commerçant -->
  <section class="card overflow-hidden" aria-labelledby="picked-late-title">
    <div class="flex flex-wrap items-center gap-3 px-4 py-4 sm:px-6">
      <div class="min-w-[16rem] flex-1">
        <h2 id="picked-late-title" class="text-lg font-semibold">{{ orders.length }} colis ramassé{{ orders.length > 1 ? 's' : '' }}, date dépassée</h2>
        <p class="text-sm text-texte-secondaire">Ils sont chez un livreur ou au dépôt. Reporter : nouvelle date de livraison. Renvoyer : le colis repart chez l'e-commerçant.</p>
      </div>
      <label class="flex min-h-10 w-full items-center gap-2 rounded-lg border border-bordure-champ bg-white px-3 text-texte-secondaire focus-within:border-focus focus-within:ring-2 focus-within:ring-focus/30 sm:w-64">
        <Icone nom="chercher" />
        <span class="sr-only">Chercher un e-commerçant</span>
        <input v-model="search" type="search" class="min-w-0 flex-1 bg-transparent text-sm text-texte placeholder:text-texte-indice focus:outline-none" placeholder="Chercher un e-commerçant">
      </label>
    </div>

    <p v-if="!loaded" class="border-t border-bordure p-8 text-center text-texte-secondaire">Chargement…</p>
    <p v-else-if="!groups.length" class="flex items-center justify-center gap-2 border-t border-bordure p-8 text-succes"><Icone nom="valider" /> {{ orders.length ? 'Aucun e-commerçant ne correspond.' : 'Aucun colis ramassé en retard : tout est décidé.' }}</p>

    <div v-for="g in groups" :key="g.id" class="border-t border-bordure" role="group" :aria-label="g.name">
      <div :class="['flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-4 sm:px-6', opened[g.id] ? 'bg-fond-discret' : '']">
        <button type="button" class="flex min-w-[14rem] flex-1 items-center gap-3 text-left" :aria-expanded="!!opened[g.id]" @click="opened[g.id] = !opened[g.id]">
          <span :class="['text-texte-secondaire transition-transform', opened[g.id] ? 'rotate-90' : '']"><Icone nom="ouvrir" /></span>
          <span>
            <span class="block text-base font-semibold">{{ g.name }} <span class="font-normal text-texte-secondaire">· {{ g.orders.length }} colis</span></span>
            <span class="block text-sm text-texte-secondaire">
              {{ g.phone }}<template v-if="g.phone"> · </template>le plus ancien <span class="font-semibold text-critique">prévu le {{ shortDay(g.oldest) }}</span> ({{ daysAgo(g.oldest) }})
            </span>
          </span>
        </button>
        <button type="button" class="btn-secondary" :disabled="!checkedOf(g).length" @click="decide('return', checkedOf(g))"><Icone nom="retourner" taille="petite" /> Renvoyer ({{ checkedOf(g).length }})</button>
        <button type="button" class="btn-primary" :disabled="!checkedOf(g).length" @click="decide('reschedule', checkedOf(g))"><Icone nom="planning" taille="petite" /> Reporter ({{ checkedOf(g).length }})</button>
      </div>

      <ul v-if="opened[g.id]" class="divide-y divide-bordure border-t border-bordure bg-fond-discret">
        <li v-for="o in g.orders" :key="o.id" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3 pl-6 pr-4 text-sm sm:pl-[3.75rem] sm:pr-6">
          <input type="checkbox" class="h-[18px] w-[18px]" :checked="!unchecked[o.id]" :aria-label="`Inclure ${o.tracking_code}`" @change="unchecked[o.id] = !$event.target.checked">
          <span class="min-w-[12rem] flex-1">
            <RouterLink :to="`/admin/courses/${o.id}`" class="font-medium text-lien tabular-nums hover:underline">{{ o.tracking_code }}</RouterLink>
            <span class="ml-2">{{ o.recipient?.name || o.recipient?.phone }}<template v-if="o.delivery?.zone_name"> · {{ o.delivery.zone_name }}</template></span>
            <span class="block text-texte-secondaire">{{ o.last_incident?.label || o.status_label }}</span>
          </span>
          <span :class="['inline-flex items-center gap-1 whitespace-nowrap rounded-full border px-2.5 py-0.5 text-xs font-medium', o.held_by ? 'border-attention-bordure bg-attention-fond text-attention' : 'border-neutre-bordure bg-neutre-fond text-neutre']">
            <Icone :nom="o.held_by ? 'en-main' : 'depot'" taille="petite" /> {{ o.held_by ? `Chez ${o.held_by.name}` : 'Au dépôt' }}
          </span>
          <span class="min-w-[8rem] font-semibold text-critique">prévue le {{ shortDay(dayOf(o)) }}</span>
          <span class="ml-auto flex gap-2">
            <button type="button" class="btn-secondary !min-h-9 !px-3" @click="decide('return', [o])">Renvoyer</button>
            <button type="button" class="btn-secondary !min-h-9 !px-3" @click="decide('reschedule', [o])">Reporter</button>
          </span>
        </li>
      </ul>
    </div>

    <PickedLateDialog :orders="dialog.orders" :mode="dialog.mode" :couriers="couriers" @close="dialog.orders = []" @done="decided" />
  </section>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import http from '../bootstrap/axios'
import { useDispatchCountStore } from '../stores/dispatchCounts'
import PickedLateDialog from './PickedLateDialog.vue'
import Icone from './ui/Icone.vue'

const counts = useDispatchCountStore()
const orders = ref([])
const couriers = ref([])
const loaded = ref(false)
const search = ref('')
// Groupes dépliés (le premier l'est d'office) et colis décochés (exclus de « Tout renvoyer / reporter »)
const opened = reactive({})
const unchecked = reactive({})
const dialog = reactive({ mode: 'return', orders: [] })

const norm = (s) => (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const dayOf = (o) => o.delivery?.scheduled_date || (o.created_at || '').slice(0, 10)
const shortDay = (d) => (d ? new Date(`${d}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' }) : '')
function daysAgo(d) {
  const n = Math.round((Date.now() - new Date(`${d}T12:00:00`).getTime()) / 86400000)
  return n <= 1 ? 'hier' : `il y a ${n} jours`
}

// Par e-commerçant, le plus ancien colis d'abord
const groups = computed(() => {
  const map = new Map()
  for (const o of orders.value) {
    const id = o.merchant?.id ?? o.merchant_id ?? 0
    if (!map.has(id)) map.set(id, { id, name: o.merchant?.business_name || 'E-commerçant', phone: o.merchant?.phone, orders: [] })
    map.get(id).orders.push(o)
  }
  return [...map.values()]
    .map((g) => ({ ...g, orders: g.orders.sort((a, b) => dayOf(a).localeCompare(dayOf(b))), oldest: g.orders.map(dayOf).sort()[0] }))
    .filter((g) => !search.value || norm(g.name).includes(norm(search.value)))
    .sort((a, b) => a.oldest.localeCompare(b.oldest))
})
const checkedOf = (g) => g.orders.filter((o) => !unchecked[o.id])

function decide(mode, list) {
  dialog.mode = mode
  dialog.orders = list
}

async function load() {
  const { data } = await http.get('/orders', { params: { queue: 'picked_late', per_page: 200 } })
  orders.value = data.data
  loaded.value = true
  const first = groups.value[0]
  if (first && Object.keys(opened).length === 0) opened[first.id] = true
}

function decided() {
  load()
  counts.fetchCounts().catch(() => {})
}

onMounted(async () => {
  load()
  couriers.value = (await http.get('/couriers').catch(() => ({ data: { data: [] } }))).data.data
})
</script>
