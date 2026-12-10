<template>
  <!-- Courses : quatre onglets de texte (Courses, Activité des livreurs, Retours marchands, Courses en retard) ; la pastille rouge signale ce qui demande une action -->
  <Onglets label="Courses" :items="tabs" />
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import http from '../bootstrap/axios'
import { useDispatchCountStore } from '../stores/dispatchCounts'
import { useFieldReportStore } from '../stores/fieldReports'
import { useHeldParcelStore } from '../stores/heldParcels'
import Onglets from './ui/Onglets.vue'

/**
 * Onglets de Courses : la pastille rouge compte ce qui demande une action dans l'écran (courses du jour à assigner
 * ou à valider, remontées et colis gardés, retours à confier, retards à décider ou à reporter).
 */
const counts = useDispatchCountStore()
const fieldReports = useFieldReportStore()
const heldParcels = useHeldParcelStore()
const returns = ref(null)

const todayIso = new Date().toLocaleDateString('sv-SE')
const plural = (n, one, many) => `${n} ${n > 1 ? many : one}`

const tabs = computed(() => {
  const day = counts.dayCounts
  const toAssign = (day?.pickup_unassigned ?? 0) + (day?.delivery_unassigned ?? 0)
  const toConfirm = day?.to_confirm ?? 0
  const ex = counts.counts.exceptions || {}
  // Courses en retard : jamais ramassées (à reporter) et ramassées à la date dépassée (à décider)
  const late = (counts.counts.to_reschedule || 0) + (ex.picked_late || 0)
  const watch = fieldReports.open.total + heldParcels.counts.overdue
  const badge = (count, countTitle) => ({ count, urgent: true, countTitle })
  return [
    { to: '/admin/courses', exact: true, label: 'Courses', ...badge(toAssign + toConfirm, [toAssign ? `${toAssign} à assigner` : '', toConfirm ? `${toConfirm} à valider` : ''].filter(Boolean).join(' · ')) },
    { to: '/admin/activite', label: 'Activité des livreurs', ...badge(watch, [fieldReports.open.total ? plural(fieldReports.open.total, 'remontée à traiter', 'remontées à traiter') : '', heldParcels.counts.overdue ? plural(heldParcels.counts.overdue, 'colis gardé trop longtemps', 'colis gardés trop longtemps') : ''].filter(Boolean).join(' · ')) },
    { to: '/admin/retours', exact: true, label: 'Retours marchands', ...badge(returns.value?.to_assign || 0, 'colis à confier à un livreur') },
    { to: '/admin/courses/en-retard', exact: true, label: 'Courses en retard', ...badge(late, 'à décider ou à reporter') },
  ]
})

async function load() {
  // Compteurs du jour : ceux de la liste des courses, sinon aujourd'hui
  if (!counts.day) counts.day = todayIso
  const [r] = await Promise.allSettled([
    http.get('/return-slips/count'),
    counts.fetchCounts(),
    fieldReports.fetchCounts(),
    heldParcels.fetchCounts(),
  ])
  if (r.status === 'fulfilled') returns.value = r.value.data.data
}

let timer
onMounted(() => {
  load()
  timer = setInterval(() => !document.hidden && load(), 60000)
})
onBeforeUnmount(() => clearInterval(timer))
</script>
