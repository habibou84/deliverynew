<template>
  <!-- Livreurs libres (ou bientôt) et colis à ramasser près d'eux : de quoi leur confier une mission -->
  <section v-if="loaded && rows.length" aria-labelledby="free-title">
    <div class="flex items-center gap-2 px-5 pt-4">
      <h3 id="free-title" class="flex-1 font-semibold">Libres près de colis à ramasser</h3>
      <span class="rounded-full bg-neutre-fond px-2 py-0.5 text-xs font-semibold text-neutre tabular-nums">{{ rows.length }}</span>
    </div>
    <ul class="divide-y divide-bordure">
      <li v-for="c in rows.slice(0, 4)" :key="c.id" class="flex items-start gap-3 px-5 py-3.5">
        <span class="mt-2 h-2 w-2 shrink-0 rounded-full bg-succes" aria-hidden="true" />
        <div class="min-w-0 flex-1">
          <p class="font-semibold">{{ c.name }} <span class="font-normal">· {{ c.state === 'free' ? 'libre' : 'bientôt libre' }}</span></p>
          <p class="text-sm text-texte-secondaire">{{ c.nearby.count }} colis à ramasser près de lui ({{ c.nearby.stops }} boutique{{ c.nearby.stops > 1 ? 's' : '' }})</p>
        </div>
        <RouterLink to="/admin/activite/disponibles" class="btn-secondary !min-h-9 shrink-0 !px-3">Assigner</RouterLink>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import http from '../../bootstrap/axios'

const couriers = ref([])
const loaded = ref(false)
const rows = computed(() => couriers.value.filter((c) => ['free', 'soon'].includes(c.state) && c.nearby?.count))

async function load() {
  try {
    couriers.value = (await http.get('/couriers/availability')).data.data
  } catch {
    couriers.value = []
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
