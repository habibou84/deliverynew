<template>
  <!-- Colis gardés trop longtemps par les livreurs : la rubrique n'apparaît que s'il y en a -->
  <section v-if="loaded && couriers.length" aria-labelledby="held-title">
    <div class="flex items-center gap-2 px-5 pt-4">
      <h3 id="held-title" class="flex-1 font-semibold">Colis gardés trop longtemps<template v-if="alertHours">&nbsp;<span class="font-normal text-texte-secondaire">(plus de {{ alertHours }} h)</span></template></h3>
      <span v-if="store.counts.overdue" class="rounded-full bg-critique-plein px-2 py-0.5 text-xs font-semibold text-white tabular-nums">{{ store.counts.overdue }}</span>
    </div>
    <ul class="divide-y divide-bordure">
      <li v-for="c in couriers.slice(0, 5)" :key="c.courier_id" class="flex items-start gap-3 px-5 py-3.5">
        <span class="mt-2 h-2 w-2 shrink-0 rounded-full bg-amber-600" aria-hidden="true" />
        <div class="min-w-0 flex-1">
          <p class="font-semibold">{{ c.name }} <span class="font-normal">· {{ c.overdue }} colis<template v-if="c.oldest"> depuis {{ heldFor(c.oldest) }}</template></span></p>
          <p class="text-sm text-texte-secondaire">{{ c.count }} colis en main au total</p>
        </div>
        <RouterLink to="/admin/activite/colis" class="btn-secondary !min-h-9 shrink-0 !px-3">Voir</RouterLink>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import http from '../../bootstrap/axios'
import { useHeldParcelStore } from '../../stores/heldParcels'

const store = useHeldParcelStore()
const couriers = ref([])
const alertHours = ref(null)
const loaded = ref(false)

function heldFor(at) {
  const h = Math.round((Date.now() - new Date(at).getTime()) / 3600000)
  return h < 48 ? `${h} h` : `${Math.floor(h / 24)} jours`
}

async function load() {
  try {
    const { data } = await http.get('/parcels/held', { params: { overdue: 1 } })
    couriers.value = data.data.filter((c) => c.overdue)
    alertHours.value = data.meta.alert_hours
    store.setCounts(data.meta)
  } finally {
    loaded.value = true
  }
}

let timer
onMounted(() => {
  load()
  timer = setInterval(() => !document.hidden && load(), 60000)
})
onBeforeUnmount(() => clearInterval(timer))
</script>
