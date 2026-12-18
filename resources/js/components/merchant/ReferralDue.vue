<template>
  <!-- Ancien parrainage : la part d'abonnement encore due par Jibiat Marchand reste affichée jusqu'à son versement -->
  <p v-if="due > 0" class="rounded-lg border border-blue-200 bg-blue-50 px-4 py-3 text-sm text-blue-900" role="status">
    Ancien parrainage : Jibiat Marchand vous doit encore <strong class="tabular-nums">{{ money(due) }}</strong>, qui vous seront versés.
  </p>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import http from '../../bootstrap/axios'
import { money } from '../../utils/format'

const due = ref(0)
onMounted(async () => {
  try {
    due.value = (await http.get('/jibiat-marchand/referrals')).data.meta?.due ?? 0
  } catch {
    // Jibiat Marchand injoignable : rien à afficher
  }
})
</script>
