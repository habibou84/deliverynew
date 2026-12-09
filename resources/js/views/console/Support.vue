<template>
  <div class="space-y-4">
    <div>
      <h1 class="text-xl font-bold">Assistance</h1>
      <p class="text-sm text-slate-600">Les dernières ouvertures de l'espace d'une entreprise par l'équipe de la console. Pour en ouvrir une : fiche de l'entreprise, onglet Assistance.</p>
    </div>
    <p v-if="error" class="field-error">{{ error }}</p>
    <p v-else-if="!sessions" class="text-slate-600">Chargement…</p>
    <p v-else-if="!sessions.length" class="card p-4 text-slate-600">Aucune session d'assistance pour l'instant.</p>
    <div v-else class="card overflow-x-auto">
      <table class="w-full min-w-[640px] text-sm">
        <thead class="bg-slate-50 text-left text-slate-600">
          <tr><th class="p-2">Date</th><th class="p-2">Entreprise</th><th class="p-2">Ouverte par</th><th class="p-2">Compte utilisé</th><th class="p-2">Motif</th><th class="p-2">État</th></tr>
        </thead>
        <tbody class="divide-y">
          <tr v-for="s in sessions" :key="s.id">
            <td class="p-2 whitespace-nowrap">{{ dateTime(s.created_at) }}</td>
            <td class="p-2"><RouterLink v-if="s.company" :to="`/console/entreprises/${s.company.id}`" class="text-blue-600">{{ s.company.name }}</RouterLink><span v-else>—</span></td>
            <td class="p-2">{{ s.opened_by || '—' }}</td>
            <td class="p-2">{{ s.user || '—' }}</td>
            <td class="p-2">{{ s.reason || '—' }}</td>
            <td class="p-2"><span :class="['rounded-full px-2 py-0.5 text-xs font-medium', s.open ? 'bg-red-100 text-red-700' : 'bg-slate-100 text-slate-600']">{{ s.open ? 'En cours' : 'Fermée' }}</span></td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { dateTime } from '../../utils/format'

/** Console › Assistance : historique des sessions d'assistance, toutes entreprises confondues */
const sessions = ref(null)
const error = ref('')

onMounted(async () => {
  try {
    sessions.value = (await http.get('/console/support-sessions')).data.data
  } catch (e) {
    error.value = apiErrorMessage(e)
  }
})
</script>
