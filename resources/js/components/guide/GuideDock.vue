<template>
  <!-- Réglage ouvert depuis la mise en route : le guide reste à portée, en bas à droite (au-dessus des onglets du téléphone) -->
  <aside class="guide-dock fixed bottom-24 right-4 z-30 w-[min(20rem,calc(100vw-2rem))] rounded-xl border border-slate-200 bg-white p-4 shadow-xl md:bottom-6 md:right-6 print:hidden" aria-label="Mise en route">
    <div class="flex items-start justify-between gap-2">
      <div class="min-w-0">
        <p class="text-[13px] font-medium text-slate-600">Mise en route</p>
        <p class="font-semibold text-slate-900">{{ step?.title || 'Réglage en cours' }}</p>
      </div>
      <button type="button" class="grid h-9 w-9 shrink-0 place-items-center rounded-lg text-slate-600 hover:bg-slate-100" aria-label="Fermer" @click="$emit('close')"><Icone nom="fermer" taille="petite" /></button>
    </div>
    <p class="mt-1 text-sm text-slate-600">Enregistrez : l'étape se coche toute seule.</p>
    <div class="mt-3 flex flex-wrap gap-2">
      <RouterLink :to="{ path: '/admin/mise-en-route', query: step?.key ? { etape: step.key } : {} }" class="btn-secondary min-h-10">← Revenir au guide</RouterLink>
      <button v-if="step?.field" type="button" class="min-h-10 rounded-lg px-3 text-sm font-semibold text-blue-700 hover:bg-blue-50" @click="replay">Remontrer</button>
    </div>
  </aside>
</template>

<script setup>
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import Icone from '../ui/Icone.vue'
import { guideStep } from '../../composables/useGuideStep'
import { startTour } from '../../composables/useGuideTour'

defineEmits(['close'])
const step = computed(() => guideStep.value)
// Sur la page du réglage : la bulle revient sur l'élément à régler
const replay = () => startTour({ ...step.value, menu: null })
</script>

<style scoped>
.guide-dock { animation: dock-in 0.3s ease-out; }
@keyframes dock-in { from { opacity: 0; transform: translateY(12px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) { .guide-dock { animation: none; } }
</style>
