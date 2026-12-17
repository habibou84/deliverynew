<template>
  <!-- Pastille « PRO » : ce module ou ce réglage dépend du Pro (entreprise facturée à la course livrée) ou d'une
       formule payante (entreprise à l'abonnement) -->
  <span
    v-if="auth.isPro(feature)"
    :class="['inline-flex shrink-0 items-center rounded px-1.5 py-0.5 align-middle text-[10px] font-bold leading-none tracking-wide', on ? 'bg-amber-400 text-slate-900' : (dark ? 'bg-white/20 text-white' : 'bg-slate-200 text-slate-700')]"
    :title="title"
  >PRO<span class="sr-only"> : {{ title }}</span></span>
</template>

<script setup>
import { computed } from 'vue'
import { useAuthStore } from '../../stores/auth'

const props = defineProps({
  // Clé du module (automation, stock, door_payment…)
  feature: { type: String, required: true },
  // Sur le fond sombre du menu
  dark: Boolean,
})
const auth = useAuthStore()
const on = computed(() => auth.hasFeature(props.feature))
const title = computed(() => {
  if (auth.pro) return on.value ? 'Compris dans le Pro' : 'Fait partie du Pro, à l\'arrêt pour le moment'
  const plan = auth.planPro?.plans?.[props.feature]
  return on.value ? 'Compris dans votre formule' : (plan ? `Avec la formule ${plan}` : 'Avec une formule payante')
})
</script>
