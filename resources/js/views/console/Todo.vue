<template>
  <div class="space-y-4">
    <div>
      <h1 class="text-xl font-bold">À traiter</h1>
      <p class="text-sm text-slate-600">Tout ce qui attend une action, du plus urgent au moins urgent.</p>
    </div>
    <p v-if="error" class="field-error">{{ error }}</p>
    <p v-else-if="!items" class="text-slate-600">Chargement…</p>

    <template v-else>
      <div class="grid grid-cols-3 gap-3">
        <div class="card p-4"><p class="text-sm text-slate-600">Urgent</p><p :class="['text-2xl font-bold', meta.urgent ? 'text-red-700' : '']">{{ meta.urgent }}</p></div>
        <div class="card p-4"><p class="text-sm text-slate-600">Cette semaine</p><p :class="['text-2xl font-bold', meta.week ? 'text-amber-700' : '']">{{ meta.week }}</p></div>
        <div class="card p-4"><p class="text-sm text-slate-600">À voir</p><p class="text-2xl font-bold">{{ meta.info }}</p></div>
      </div>

      <p v-if="!items.length" class="card p-4 text-emerald-700">✓ Rien n'attend. Tout est à jour.</p>
      <div v-else class="card divide-y">
        <RouterLink v-for="item in items" :key="item.key" :to="item.href" class="flex items-center gap-3 p-3 hover:bg-slate-50">
          <span :class="['h-10 w-1.5 shrink-0 rounded-full', TONE[item.level].bar]" aria-hidden="true"></span>
          <span class="min-w-0 flex-1">
            <span class="block font-medium">{{ item.title }}</span>
            <span v-if="item.detail" class="block truncate text-sm text-slate-600">{{ item.detail }}</span>
          </span>
          <span :class="['shrink-0 rounded-full px-2 py-0.5 text-xs font-medium', TONE[item.level].pill]">{{ TONE[item.level].label }}</span>
          <span class="shrink-0 text-slate-600" aria-hidden="true">›</span>
        </RouterLink>
      </div>
    </template>

    <ConsolePlaceReports :can-decide="can('support')" />
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import ConsolePlaceReports from '../../components/ConsolePlaceReports.vue'
import { consoleCan } from '../../roles'
import { useAuthStore } from '../../stores/auth'

/** Console › À traiter : file des actions en attente (paiements, factures, demandes, fins d'essai, lieux signalés) */
const TONE = {
  urgent: { label: 'Urgent', bar: 'bg-red-600', pill: 'bg-red-100 text-red-700' },
  week: { label: 'Cette semaine', bar: 'bg-amber-500', pill: 'bg-amber-100 text-amber-800' },
  info: { label: 'À voir', bar: 'bg-sky-500', pill: 'bg-sky-100 text-sky-800' },
}

const auth = useAuthStore()
const can = (group) => consoleCan(auth.role, group)
const items = ref(null)
const meta = ref({})
const error = ref('')

onMounted(async () => {
  try {
    const { data } = await http.get('/console/todo')
    items.value = data.data
    meta.value = data.meta
  } catch (e) {
    error.value = apiErrorMessage(e)
  }
})
</script>
