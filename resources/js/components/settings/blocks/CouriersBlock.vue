<template>
  <SettingsBlock title="Livreurs" :panel="panel">
    <label class="flex items-start gap-2 text-sm">
      <input v-model="form.require_delivery_code" type="checkbox" class="mt-1">
      <span>Exiger le code de livraison du destinataire<span class="block text-slate-600">Le destinataire reçoit son code sur WhatsApp quand le livreur part livrer, ou par le marchand.</span></span>
    </label>
    <label class="flex items-start gap-2 text-sm">
      <input v-model="form.offline_courier_actions" type="checkbox" class="mt-1">
      <span>Mode hors connexion des livreurs
        <span class="block text-slate-600">Sans réseau, le livreur enregistre quand même ses étapes ; l'application les envoie au retour du réseau.</span>
      </span>
    </label>
    <!-- Relais entre livreurs : coupés, possibles ou obligatoires (deux réglages : relays_enabled et relay_required) -->
    <fieldset>
      <legend class="label flex items-center gap-2">Relais entre livreurs<ProBadge feature="relays" /></legend>
      <p class="text-xs text-slate-600 mb-2">Quand le colis est chez un livreur et que la livraison est confiée à un autre.</p>
      <p v-if="!auth.hasFeature('relays')" class="mb-2 rounded bg-amber-50 p-2 text-xs text-amber-900">
        {{ auth.pro ? 'Les relais font partie du Pro, à l\'arrêt pour le moment.' : 'Les relais ne sont pas compris dans votre formule.' }}
        <RouterLink v-if="auth.can('settings.manage')" to="/admin/abonnement" class="font-semibold underline">Voir mon abonnement</RouterLink>
      </p>
      <div v-else :class="['grid gap-2', panel ? '' : 'sm:grid-cols-3']">
        <label v-for="m in RELAY_MODES" :key="m.value" :class="['rounded-lg border p-3 text-sm cursor-pointer', relayMode === m.value ? 'border-slate-900 ring-1 ring-slate-900' : 'border-slate-200']">
          <input v-model="relayMode" type="radio" :value="m.value" :name="`relay-mode${uid}`" class="mr-1">
          <strong>{{ m.label }}</strong>
          <span class="block text-xs text-slate-600 mt-1">{{ m.help }}</span>
        </label>
      </div>
    </fieldset>
    <label class="flex items-start gap-2 text-sm">
      <input v-model="form.return_confirmation" type="checkbox" class="mt-1">
      <span>Faire confirmer chaque retour par le marchand
        <span class="block text-slate-600">
          À la remise, le livreur affiche un QR code : le marchand le scanne, WhatsApp s'ouvre sur votre numéro avec le message déjà écrit,
          il touche Envoyer. Sans scan, il écrit « retour » à votre numéro ou confirme dans son application. Sans téléphone : signature ou
          photo et motif, l'agence vérifie (Courses › Retours marchands). Aucun message payant : c'est le marchand qui écrit en premier.
        </span>
      </span>
    </label>
    <label class="flex items-start gap-2 text-sm">
      <input v-model="form.parcel_self_drop" type="checkbox" class="mt-1">
      <span>Dépôt des colis en libre-service
        <span class="block text-slate-600">
          Le livreur rend ses colis au dépôt sans agent : il scanne la borne du dépôt (Activité des livreurs › Colis chez les livreurs › Borne de dépôt),
          chaque colis, et prend une photo du bac. Un agent contrôle le bac ensuite ; sans contrôle, le dépôt est confirmé au bout de 24 h.
        </span>
      </span>
    </label>
    <MoreHelp>
      Hors connexion, le livreur peut enregistrer « récupéré », « en route », « livré » (avec l'encaissement), un échec, un report ou une note,
      à l'heure où ils ont été faits. Une livraison avec un code client faux est gardée mais signalée (file « Codes à vérifier »).
      Les WhatsApp au client et au marchand partent au retour du réseau.
    </MoreHelp>
    <div>
      <p class="label">Après une mission ramassage, les colis…</p>
      <div :class="['grid gap-2', panel ? '' : 'sm:grid-cols-3']">
        <label v-for="m in CUSTODY_MODES" :key="m.value" :class="['rounded-lg border p-3 text-sm cursor-pointer', form.pickup_mission_custody === m.value ? 'border-slate-900 ring-1 ring-slate-900' : 'border-slate-200']">
          <input v-model="form.pickup_mission_custody" type="radio" :value="m.value" class="mr-1">
          <strong>{{ m.label }}</strong>
          <span class="block text-xs text-slate-600 mt-1">{{ m.help }}</span>
        </label>
      </div>
    </div>
    <div v-if="form.pickup_mission_custody !== 'keep'">
      <label class="label" :for="`depot-closes${uid}`">Heure de fermeture du dépôt</label>
      <input :id="`depot-closes${uid}`" v-model="form.depot_closes_at" type="time" class="input w-32">
      <p class="text-xs text-slate-600 mt-1">Passé cette heure, le livreur garde les colis d'une mission ramassage jusqu'à leur livraison. Vide = dépôt toujours ouvert.</p>
    </div>
  </SettingsBlock>
</template>

<script setup>
import SettingsBlock from '../SettingsBlock.vue'
import ProBadge from '../../pro/ProBadge.vue'
import { useAuthStore } from '../../../stores/auth'
import MoreHelp from '../MoreHelp.vue'
import { computed } from 'vue'
import { CUSTODY_MODES, RELAY_MODES, relayMode as modeOf } from '../../../views/admin/settings/options'

const props = defineProps({ form: { type: Object, required: true }, panel: Boolean })
const auth = useAuthStore()
const uid = props.panel ? '-panel' : ''

// Un seul choix pour l'utilisateur, deux réglages enregistrés
const relayMode = computed({
  get: () => modeOf(props.form),
  set: (v) => {
    props.form.relays_enabled = v !== 'off'
    if (v !== 'off') props.form.relay_required = v === 'required'
  },
})
</script>
