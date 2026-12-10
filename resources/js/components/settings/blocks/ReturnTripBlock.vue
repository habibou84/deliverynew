<template>
  <SettingsBlock title="Chemin retour" pro="return_trips" :panel="panel">
    <p v-if="!auth.hasFeature('return_trips')" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
      L'assignation automatique est à l'arrêt : {{ auth.user?.company?.billing_mode === 'delivery' ? 'elle fait partie du Pro. Allumez le Pro ou rechargez votre solde dans' : 'elle n\'est pas comprise dans votre formule. Voir' }}
      <RouterLink to="/admin/abonnement" class="font-semibold underline">Mon abonnement</RouterLink>. Votre réglage est gardé.
    </p>
    <p class="text-sm text-slate-600">
      Quand un livreur termine ses livraisons, il récupère près de là où il se trouve les colis qu'il peut livrer le
      jour même sur son chemin retour. Les autres colis attendent le ramassage habituel. Les communes retour se
      règlent sur la fiche de chaque <RouterLink to="/admin/livreurs" class="text-blue-600 underline">livreur</RouterLink>.
    </p>
    <div :class="['grid gap-2', panel ? '' : 'sm:grid-cols-3']" role="radiogroup" aria-label="Chemin retour">
      <label v-for="m in RETURN_MODES" :key="m.value" :class="['rounded-lg border p-3 text-sm cursor-pointer', form.return_trips === m.value ? 'border-slate-900 ring-1 ring-slate-900' : 'border-slate-200']">
        <input v-model="form.return_trips" type="radio" :value="m.value" class="mr-1">
        <strong>{{ m.label }}</strong>
        <span class="block text-xs text-slate-600 mt-1">{{ m.help }}</span>
      </label>
    </div>
    <div v-if="form.return_trips !== 'off'" :class="['grid gap-3', panel ? '' : 'sm:grid-cols-3']">
      <div>
        <label class="label" :for="`rt-remaining${uid}`">Le retour commence quand il lui reste</label>
        <div class="flex items-center gap-2">
          <input :id="`rt-remaining${uid}`" v-model.number="form.return_trips_remaining" type="number" min="0" max="10" class="input w-24">
          <span class="text-sm text-slate-600">livraisons ou moins</span>
        </div>
        <p class="text-xs text-slate-600 mt-1">0 = seulement quand il a tout livré.</p>
      </div>
      <div>
        <label class="label" :for="`rt-min${uid}`">Colis au minimum pour se déplacer</label>
        <input :id="`rt-min${uid}`" v-model.number="form.return_trips_min_parcels" type="number" min="1" max="20" class="input w-24">
        <p class="text-xs text-slate-600 mt-1">En dessous, les colis attendent le ramassage habituel.</p>
      </div>
      <div>
        <label class="label" :for="`rt-max${uid}`">Colis retour au plus par livreur</label>
        <input :id="`rt-max${uid}`" v-model.number="form.return_trips_max_parcels" type="number" min="1" max="100" class="input w-24" placeholder="Sans limite">
        <p class="text-xs text-slate-600 mt-1">Par jour. Vide = sans limite.</p>
      </div>
    </div>
    <p v-if="form.return_trips !== 'off'" class="text-xs text-slate-600">
      Il prend les ramassages sans livreur et ceux du planning pas encore commencés ; ceux que l'équipe a confiés à la
      main ne bougent pas. Seuls partent les colis livrables aujourd'hui : avant l'heure limite, téléphone valable,
      montant sous le plafond de la livraison automatique.
    </p>
  </SettingsBlock>
</template>

<script setup>
import { RouterLink } from 'vue-router'
import SettingsBlock from '../SettingsBlock.vue'
import { useAuthStore } from '../../../stores/auth'
import { RETURN_MODES } from '../../../views/admin/settings/options'

const auth = useAuthStore()
const props = defineProps({ form: { type: Object, required: true }, panel: Boolean })
const uid = props.panel ? '-panel' : ''
</script>
