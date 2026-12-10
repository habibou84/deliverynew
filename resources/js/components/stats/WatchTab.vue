<template>
  <div class="space-y-4">
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
      <KpiTile title="Livreurs à regarder" :value="data.totals.flagged" :higher-is-better="false" hint="Au moins un signal sur la période" />
      <KpiTile title="Clients dits injoignables ou absents" :value="data.totals.unreachable" :higher-is-better="false" />
      <KpiTile v-if="data.call_proof" title="… sans aucun appel noté" :value="data.totals.unreachable_no_call" :higher-is-better="false" hint="Preuve d'appel" />
      <KpiTile title="Mobile money sur le téléphone d'un livreur" :value="data.totals.mobile_own_phone" :higher-is-better="false" :hint="`${data.totals.mobile_company} sur le compte de l'agence`" />
    </div>

    <p v-if="!data.call_proof" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
      {{ auth.pro ? 'La preuve d\'appel fait partie du Pro, à l\'arrêt pour le moment' : 'La preuve d\'appel n\'est pas comprise dans votre formule' }} : les appels des livreurs ne sont pas comptés ici.
    </p>

    <!-- Signaux : un livreur par carte, les plus sérieux d'abord -->
    <section class="card space-y-3 p-4">
      <h2 class="font-semibold">Signaux à traiter</h2>
      <ul v-if="flagged.length" class="divide-y text-sm">
        <li v-for="r in flagged" :key="r.id" class="space-y-1 py-2">
          <RouterLink :to="`/admin/livreurs/${r.id}`" class="font-semibold text-blue-700 hover:underline">{{ r.name }}</RouterLink>
          <p v-for="(s, i) in r.signals" :key="i" class="flex items-start gap-2">
            <span :class="['mt-0.5 shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold', s.level === 'high' ? 'bg-red-100 text-red-800' : 'bg-amber-100 text-amber-800']">{{ s.level === 'high' ? 'important' : 'à surveiller' }}</span>
            <span>{{ s.text }}</span>
          </p>
        </li>
      </ul>
      <p v-else class="text-sm text-slate-600">Aucun signal sur la période. 👏</p>
    </section>

    <SortableTable :exportable="exportable" title="Tous les livreurs" :columns="columns" :rows="data.couriers" initial-sort="signal_score" :filename="`surveillance-livreurs_${period}.csv`" empty="Aucun livreur.">
      <template #success_rate="{ row }">{{ pct(row.success_rate) }}</template>
      <template #unreachable_no_call="{ row }"><span :class="row.unreachable_no_call >= 2 ? 'font-semibold text-red-700' : ''">{{ row.unreachable_no_call ?? '—' }}</span></template>
      <template #answered_rate="{ row }">{{ pct(row.answered_rate) }}</template>
      <template #mobile_own_phone="{ row }"><span :class="row.mobile_own_phone >= 3 ? 'font-semibold text-amber-700' : ''">{{ row.mobile_own_phone }}</span></template>
      <template #cash_gap="{ row }"><span :class="row.cash_gap < 0 ? 'font-semibold text-red-700' : ''">{{ money(row.cash_gap) }}</span></template>
      <template #signal_score="{ row }">{{ row.signals.length || '—' }}</template>
    </SortableTable>
    <p class="text-xs text-slate-600">
      « Sans appel » : le livreur a déclaré le client injoignable ou absent sans avoir touché « Appeler » pour cette course. « Décrochés » : parmi les appels lus
      dans le journal du téléphone (application Android). Un signal invite à en parler avec le livreur, ce n'est pas une preuve de faute.
    </p>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import KpiTile from './KpiTile.vue'
import SortableTable from './SortableTable.vue'
import { useAuthStore } from '../../stores/auth'
import { money } from '../../utils/format'

const auth = useAuthStore()

/**
 * Statistiques › Surveillance : ce que chaque livreur déclare, comparé à ce que l'application a constaté.
 */
const props = defineProps({
  data: { type: Object, required: true },
  exportable: { type: Boolean, default: true },
})

const period = computed(() => `${props.data.period.from}_${props.data.period.to}`)
const flagged = computed(() => props.data.couriers.filter((r) => r.signals.length))
const pct = (v) => (v === null || v === undefined ? '—' : `${String(v).replace('.', ',')} %`)
const columns = computed(() => [
  { key: 'name', label: 'Livreur', asc: true },
  { key: 'signal_score', label: 'Signaux', align: 'right' },
  { key: 'delivered', label: 'Livrées', align: 'right' },
  { key: 'success_rate', label: 'Réussite', align: 'right' },
  { key: 'unreachable', label: 'Injoignables', align: 'right' },
  ...(props.data.call_proof ? [
    { key: 'unreachable_no_call', label: 'Sans appel', align: 'right' },
    { key: 'calls', label: 'Appels', align: 'right' },
    { key: 'answered_rate', label: 'Décrochés', align: 'right' },
  ] : []),
  { key: 'cash_count', label: 'Espèces', align: 'right' },
  { key: 'mobile_company', label: 'Mobile money agence', align: 'right' },
  { key: 'mobile_own_phone', label: 'Sur son téléphone', align: 'right' },
  { key: 'cash_gap', label: 'Écart de caisse', align: 'right' },
  { key: 'rating', label: 'Avis', align: 'right' },
])
</script>
