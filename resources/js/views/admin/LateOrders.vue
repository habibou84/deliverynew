<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center gap-3">
      <h1 class="flex-1 text-xl font-bold">Courses</h1>
      <RouterLink v-if="tab === 'pas-ramassees' && auth.can('settings.manage')" to="/admin/reglages/courses" class="inline-flex items-center gap-1 text-sm font-medium text-lien hover:underline"><Icone nom="reglages" taille="petite" /> Message du soir</RouterLink>
    </div>
    <!-- Courses, Activité des livreurs, Retours marchands, Courses en retard -->
    <CoursesTabs />

    <!-- À décider (ramassés, date dépassée) d'abord ; jamais ramassés ensuite -->
    <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
      <div class="inline-flex gap-0.5 rounded-[10px] bg-slate-200 p-[3px]" role="group" aria-label="Courses en retard">
        <button
          v-for="t in tabs" :key="t.key" type="button"
          :class="['inline-flex min-h-11 items-center gap-2 whitespace-nowrap rounded-lg px-4 text-sm md:min-h-10', tab === t.key ? 'bg-white font-semibold text-texte shadow-sm' : 'font-medium text-neutre hover:text-texte']"
          :aria-pressed="tab === t.key" :title="t.hint" @click="select(t.key)"
        >
          {{ t.label }}
          <span v-if="t.count" :class="['grid h-[22px] min-w-[22px] place-items-center rounded-full px-1.5 text-xs font-semibold tabular-nums text-white', t.key === 'a-decider' ? 'bg-critique-plein' : 'bg-slate-600']">{{ t.count > 99 ? '99+' : t.count }}</span>
        </button>
      </div>
      <p class="text-sm text-texte-secondaire">Date de livraison dépassée, pas encore livrées, retournées ni annulées.</p>
    </div>

    <PickedLateGroups v-if="tab === 'a-decider'" />

    <template v-else>
      <RescheduleOrders embedded :age="age">
        <!-- Âge du retard : hier et avant-hier (à reporter vite), plus de 2 jours -->
        <div role="group" aria-label="Âge du retard" class="flex flex-wrap gap-2">
          <button
            v-for="a in AGES" :key="a.value" type="button"
            :class="['min-h-9 rounded-full px-3.5 text-sm ring-1', age === a.value ? 'bg-[var(--admin-color,#0f172a)] font-semibold text-white ring-transparent' : 'bg-white font-medium text-texte ring-bordure-champ']"
            :aria-pressed="age === a.value" @click="selectAge(a.value)"
          >
            {{ a.label }}<span v-if="ageCount(a.value) !== null" class="tabular-nums"> · {{ ageCount(a.value) }}</span>
          </button>
        </div>
      </RescheduleOrders>
    </template>
  </div>
</template>

<script setup>
import CoursesTabs from '../../components/CoursesTabs.vue'
import PickedLateGroups from '../../components/PickedLateGroups.vue'
import Icone from '../../components/ui/Icone.vue'
import { computed, onMounted, ref } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../../stores/auth'
import { useDispatchCountStore } from '../../stores/dispatchCounts'
import RescheduleOrders from './RescheduleOrders.vue'

/** Courses en retard : un seul menu, trois onglets (pas ramassées, ramassées pas livrées, toutes) */
const auth = useAuthStore()
const dispatchCounts = useDispatchCountStore()
const route = useRoute()
const router = useRouter()

// Âge du retard (?age=) : toutes les dates, hier et avant-hier, plus de 2 jours
const AGES = [
  { value: '', label: 'Toutes les dates' },
  { value: 'recent', label: 'Hier et avant-hier' },
  { value: 'old', label: 'Plus de 2 jours' },
]
const age = ref(['recent', 'old'].includes(route.query.age) ? route.query.age : '')
// Jamais ramassées, par âge (null : pas encore chargés)
const ageCount = (value) => {
  const o = dispatchCounts.counts.overdue
  if (!o) return null
  return value ? o[value].to_reschedule : o.recent.to_reschedule + o.old.to_reschedule
}

const tabs = computed(() => {
  const c = dispatchCounts.counts
  const o = c.overdue
  return [
    { key: 'a-decider', label: 'À décider', hint: 'Colis ramassés, date de livraison dépassée', count: c.exceptions?.picked_late || 0 },
    { key: 'pas-ramassees', label: 'Jamais ramassés', hint: 'Colis jamais ramassés : nouvelle date à demander ou à choisir', count: age.value && o ? o[age.value].to_reschedule : (c.to_reschedule || 0) },
  ]
})
// Anciens onglets « ramassées » et « toutes » : À décider
const tab = ref(route.query.onglet === 'pas-ramassees' ? 'pas-ramassees' : 'a-decider')

const query = () => ({ onglet: tab.value, ...(age.value ? { age: age.value } : {}) })

function select(key) {
  tab.value = key
  router.replace({ query: query() })
}

function selectAge(value) {
  age.value = value
  router.replace({ query: query() })
}

onMounted(() => dispatchCounts.fetchCounts().catch(() => {}))
</script>
