<template>
  <SettingsBlock title="Ramassage automatique" pro="auto_pickup" :panel="panel">
    <p v-if="!auth.hasFeature('auto_pickup')" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
      L'assignation automatique est à l'arrêt : {{ auth.user?.company?.billing_mode === 'delivery' ? 'elle fait partie du Pro. Allumez le Pro ou rechargez votre solde dans' : 'elle n\'est pas comprise dans votre formule. Voir' }}
      <RouterLink to="/admin/abonnement" class="font-semibold underline">Mon abonnement</RouterLink>. Votre réglage est gardé.
    </p>
    <p class="text-sm text-slate-600">
      Les ramassages des courses validées vont au livreur prévu par le
      <RouterLink to="/admin/planning" class="text-blue-600 underline">planning des livreurs</RouterLink>
      (ou à son remplaçant). Sans règle pour la course, rien ne change : l'équipe la confie.
    </p>
    <div :class="['grid gap-2', panel ? '' : 'sm:grid-cols-3']" role="radiogroup" aria-label="Ramassage automatique">
      <label v-for="m in AUTO_MODES" :key="m.value" :class="['rounded-lg border p-3 text-sm cursor-pointer', form.auto_pickup === m.value ? 'border-slate-900 ring-1 ring-slate-900' : 'border-slate-200']">
        <input v-model="form.auto_pickup" type="radio" :value="m.value" class="mr-1">
        <strong>{{ m.label }}</strong>
        <span class="block text-xs text-slate-600 mt-1">{{ m.help }}</span>
      </label>
    </div>
  </SettingsBlock>
</template>

<script setup>
import SettingsBlock from '../SettingsBlock.vue'
import { useAuthStore } from '../../../stores/auth'
import { AUTO_MODES } from '../../../views/admin/settings/options'

const auth = useAuthStore()
defineProps({ form: { type: Object, required: true }, panel: Boolean })
</script>
