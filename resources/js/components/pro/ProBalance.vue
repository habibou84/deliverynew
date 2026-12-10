<template>
  <!-- Menu : solde du Pro, sous les yeux de qui gère l'abonnement (entreprise facturée à la course livrée) -->
  <RouterLink
    v-if="pro && auth.can('settings.manage')"
    to="/admin/abonnement"
    :class="['mx-3 mb-3 block rounded-lg px-3 py-2.5 text-sm print:hidden', tone]"
  >
    <span class="flex items-center justify-between gap-2">
      <span class="font-semibold">{{ title }}</span>
      <span class="font-semibold underline">{{ action }}</span>
    </span>
    <span v-if="detail" class="mt-0.5 block text-xs opacity-90">{{ detail }}</span>
  </RouterLink>
</template>

<script setup>
import { computed } from 'vue'
import { useAuthStore } from '../../stores/auth'

const auth = useAuthStore()
const pro = computed(() => auth.pro)
const courses = (n) => `${n.toLocaleString('fr-FR')} course${n > 1 ? 's' : ''}`

// Éteint par l'entreprise, solde épuisé (à l'arrêt, ou jusqu'à ce soir), solde bas, ou tout va bien
const stage = computed(() => {
  const p = pro.value
  if (!p.enabled) return 'off'
  if (!p.active) return 'stopped'
  if (p.credits <= 0) return 'evening'
  return p.low ? 'low' : 'ok'
})
const title = computed(() => ({
  off: 'Pro éteint',
  stopped: 'Pro à l\'arrêt',
  evening: 'Pro · solde épuisé',
}[stage.value] ?? `Pro · ${courses(pro.value.credits)}`))
const detail = computed(() => {
  const p = pro.value
  if (stage.value === 'off') return p.credits > 0 ? `Solde gardé : ${courses(p.credits)}` : 'Les modules du Pro sont à l\'arrêt'
  if (stage.value === 'stopped') return 'Solde épuisé : les modules du Pro sont à l\'arrêt'
  if (stage.value === 'evening') return 'Le Pro marche encore jusqu\'à ce soir'
  if (p.days_left === null) return stage.value === 'low' ? 'Solde bientôt épuisé' : ''
  return p.days_left < 1 ? 'Moins d\'un jour à ce rythme' : `Environ ${p.days_left} jour${p.days_left > 1 ? 's' : ''} à ce rythme`
})
const action = computed(() => (stage.value === 'off' ? 'Allumer' : 'Recharger'))
const tone = computed(() => ({
  ok: 'bg-white/10 text-white hover:bg-white/20',
  low: 'bg-amber-400 text-slate-900 hover:bg-amber-300',
  evening: 'bg-amber-400 text-slate-900 hover:bg-amber-300',
  stopped: 'bg-red-600 text-white hover:bg-red-500',
  off: 'bg-white/10 text-white hover:bg-white/20',
}[stage.value]))
</script>
