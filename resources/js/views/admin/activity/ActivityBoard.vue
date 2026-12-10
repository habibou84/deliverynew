<template>
  <!-- Activité des livreurs en un écran : les livreurs (liste ou carte) à gauche, ce qui demande l'attention à droite -->
  <div class="grid items-start gap-5 xl:grid-cols-[minmax(0,1.9fr)_minmax(20rem,1fr)]">
    <div class="min-w-0 space-y-4">
      <div class="flex flex-wrap items-center gap-2">
        <h2 class="flex-1 text-lg font-semibold">Les livreurs</h2>
        <div class="inline-flex gap-0.5 rounded-[10px] bg-slate-200 p-[3px] text-sm" role="group" aria-label="Affichage des livreurs">
          <RouterLink to="/admin/activite" :class="['inline-flex min-h-9 items-center rounded-lg px-4', view === 'liste' ? 'bg-white font-semibold text-texte shadow-sm' : 'font-medium text-neutre']" :aria-current="view === 'liste' ? 'page' : undefined">Liste</RouterLink>
          <RouterLink :to="{ path: '/admin/activite/carte', query: $route.query }" :class="['inline-flex min-h-9 items-center rounded-lg px-4', view === 'carte' ? 'bg-white font-semibold text-texte shadow-sm' : 'font-medium text-neutre']" :aria-current="view === 'carte' ? 'page' : undefined">Carte</RouterLink>
        </div>
      </div>
      <DailyTracking v-if="view === 'liste'" embedded stacked />
      <CourierMap v-else embedded />
    </div>
    <!-- Une seule carte « À surveiller » : remontées à traiter, colis gardés trop longtemps, livreurs libres près de colis -->
    <aside class="card divide-y divide-bordure overflow-hidden" aria-labelledby="watch-title">
      <h2 id="watch-title" class="px-5 py-4 text-lg font-semibold">À surveiller</h2>
      <FieldReportsFeed />
      <HeldOverdueCard />
      <FreeCouriersCard />
      <p class="flex flex-wrap gap-x-4 gap-y-1 px-5 py-3 text-sm">
        <RouterLink to="/admin/activite/remontees" class="font-medium text-lien hover:underline">Toutes les remontées</RouterLink>
        <RouterLink to="/admin/activite/colis" class="font-medium text-lien hover:underline">Colis chez les livreurs</RouterLink>
        <RouterLink to="/admin/activite/disponibles" class="font-medium text-lien hover:underline">Livreurs disponibles</RouterLink>
      </p>
    </aside>
  </div>
</template>

<script setup>
import { RouterLink } from 'vue-router'
import FieldReportsFeed from '../../../components/activity/FieldReportsFeed.vue'
import FreeCouriersCard from '../../../components/activity/FreeCouriersCard.vue'
import HeldOverdueCard from '../../../components/activity/HeldOverdueCard.vue'
import CourierMap from '../CourierMap.vue'
import DailyTracking from './DailyTracking.vue'

/**
 * Courses › Activité des livreurs : les chiffres de l'équipe et les livreurs (liste du jour ou carte), avec à côté les
 * remontées terrain à traiter en direct, les colis gardés trop longtemps et les livreurs libres près de colis à ramasser.
 */
defineProps({ view: { type: String, default: 'liste' }, embedded: { type: Boolean, default: false } })
</script>
