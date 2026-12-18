<template>
  <!-- Avantages d'une formule proposée, affichés d'emblée sur sa carte : modules compris, options, points IA -->
  <div class="space-y-1 text-xs">
    <ul v-if="offer.features?.length || offer.ai_points" class="space-y-0.5">
      <li v-for="f in offer.features" :key="f.key" class="flex items-start gap-1.5">
        <span class="text-emerald-700" aria-hidden="true">✓</span>
        <span>{{ f.label }}<span v-if="current && !current.includes(f.key)" class="ml-1 rounded bg-amber-100 px-1 font-semibold text-amber-900">en plus</span></span>
      </li>
      <li v-if="offer.ai_points" class="flex items-start gap-1.5">
        <span class="text-emerald-700" aria-hidden="true">✓</span><span>{{ offer.ai_points }} points Jibiat IA par mois</span>
      </li>
    </ul>
    <p v-else class="text-slate-600">Les fonctions de base : courses, livreurs, caisse, reversements, étiquettes et suivi.</p>
    <ul v-if="offer.options?.length" class="space-y-0.5 text-slate-600">
      <li v-for="f in offer.options" :key="f.key" class="flex items-start gap-1.5">
        <span aria-hidden="true">+</span><span>{{ f.label }} en option ({{ money(f.price) }} / mois)</span>
      </li>
    </ul>
    <p v-if="offer.extra_courier_price" class="text-slate-600">Livreur en plus : {{ money(offer.extra_courier_price) }} / mois</p>
  </div>
</template>

<script setup>
import { money } from '../utils/format'

defineProps({
  offer: { type: Object, required: true },
  // Modules déjà compris dans la formule actuelle : les autres sont marqués « en plus »
  current: { type: Array, default: null },
})
</script>
