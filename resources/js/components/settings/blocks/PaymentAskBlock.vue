<template>
  <SettingsBlock title="Confirmation du client le matin" pro="client_confirmation" :panel="panel">
    <p class="text-xs text-slate-600">
      Le matin de la livraison, chaque client qui a un colis à payer reçoit un WhatsApp : le montant, « vous payez après avoir vu le colis », et deux boutons,
      Mobile money ou Espèces. Sa réponse s'affiche chez le livreur. Sans réponse, le colis est livré comme d'habitude.
    </p>
    <p v-if="!auth.hasFeature('client_confirmation')" class="rounded-lg bg-amber-50 p-2 text-sm text-amber-900">
      Fait partie du Pro. <RouterLink to="/admin/abonnement" class="font-semibold underline">Voir mon abonnement</RouterLink>
    </p>
    <MessageSettingLink :on="!!form.payment_ask && auth.hasFeature('client_confirmation')" label="Message « Livraison aujourd'hui »" />
    <div>
      <label class="label" :for="`pa-time${uid}`">Heure d'envoi</label>
      <input :id="`pa-time${uid}`" v-model="form.payment_ask_time" type="time" max="18:59" class="input w-32">
      <p class="mt-1 text-xs text-slate-600">Les courses enregistrées après cette heure reçoivent le message dans les minutes qui suivent, jusqu'à 19 h.</p>
    </div>
  </SettingsBlock>
</template>

<script setup>
import SettingsBlock from '../SettingsBlock.vue'
import MessageSettingLink from '../MessageSettingLink.vue'
import { useAuthStore } from '../../../stores/auth'

const auth = useAuthStore()
const props = defineProps({ form: { type: Object, required: true }, panel: Boolean })
const uid = props.panel ? '-panel' : ''
</script>
