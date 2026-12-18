<template>
  <SettingsBlock :title="panel ? (auth.merchantSpace ? 'Inscriptions en ligne' : 'E-commerçants venus de Jibiat Marchand') : ''" :panel="panel">
    <!-- Espace e-commerçant de l'entreprise : formulaire « Créer mon compte » sur sa page d'accueil -->
    <template v-if="auth.merchantSpace">
      <label class="flex items-start gap-2 text-sm">
        <input v-model="form.merchant_signup" type="checkbox" class="mt-1">
        <span>Inscriptions en ligne ouvertes<span class="block text-slate-600">Les e-commerçants créent leur compte depuis la page d'accueil (« Créer mon compte ») ; vous êtes prévenu à chaque inscription. Fermées : ils vous envoient une demande, que vous acceptez ou refusez dans E-commerçants.</span></span>
      </label>
      <label v-if="form.merchant_signup" class="ml-6 flex items-start gap-2 text-sm">
        <input v-model="form.merchant_signup_verify" type="checkbox" class="mt-1">
        <span>Vérifier le numéro par WhatsApp ou SMS<span class="block text-slate-600">{{ form.merchant_signup_verify === false
          ? 'Désactivé : le compte est ouvert dès l\'envoi du formulaire, sans code. Pensez à vérifier le numéro des nouveaux inscrits.'
          : 'Le compte est actif dès que le numéro est vérifié. Décochez pour que l\'inscription passe directement, sans code.' }}</span></span>
      </label>
    </template>
    <!-- Sans espace e-commerçant : ils s'inscrivent sur Jibiat Marchand (même réglage, seul effet qui reste) -->
    <label v-else class="flex items-start gap-2 text-sm">
      <input v-model="form.merchant_signup" type="checkbox" class="mt-1">
      <span>Accepter tout seuls ceux qui vous choisissent<span class="block text-slate-600">Un e-commerçant qui vous choisit dans Jibiat Marchand ou dans l'annuaire est relié tout de suite ; vous êtes prévenu. Décoché : il vous envoie une demande, que vous acceptez ou refusez dans E-commerçants. Avec votre lien d'invitation, il est toujours relié tout de suite.</span></span>
    </label>
  </SettingsBlock>
</template>

<script setup>
import SettingsBlock from '../SettingsBlock.vue'
import { useAuthStore } from '../../../stores/auth'

defineProps({ form: { type: Object, required: true }, panel: Boolean })
const auth = useAuthStore()
</script>
