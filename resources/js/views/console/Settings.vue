<template>
  <div class="space-y-4">
    <div>
      <h1 class="text-xl font-bold">Réglages de la plateforme</h1>
      <p class="text-sm text-slate-600">Les réglages qui valent pour toutes les entreprises. Pour allumer ou éteindre une fonctionnalité : <RouterLink to="/console/fonctionnalites" class="text-blue-600">Fonctionnalités</RouterLink>.</p>
    </div>
    <p v-if="error" class="field-error">{{ error }}</p>

    <div class="card divide-y text-sm">
      <div class="flex flex-wrap items-center justify-between gap-2 p-4">
        <div class="min-w-0">
          <p class="font-medium">Inscription en ligne des entreprises</p>
          <p class="text-slate-600">
            <template v-if="signupOpen === null">…</template>
            <template v-else-if="signupOpen">Ouverte sur <a :href="signupUrl" target="_blank" rel="noopener" class="text-blue-600">{{ signupUrl.replace(/^https?:\/\//, '') }}</a>.</template>
            <template v-else>Fermée : les entreprises sont créées depuis la console.</template>
          </p>
        </div>
        <button v-if="owner" class="btn-secondary" :disabled="signupOpen === null" @click="toggle('company_signup')">{{ signupOpen ? 'Fermer' : 'Ouvrir' }}</button>
      </div>
      <!-- Reprise de l'ancienne application : un seul interrupteur pour masquer tous ses menus (anciennes adresses comprises) -->
      <div class="flex flex-wrap items-center justify-between gap-2 p-4">
        <div class="min-w-0">
          <p class="font-medium">Reprise de l'ancienne application</p>
          <p class="text-slate-600">
            <template v-if="legacyOn === null">…</template>
            <template v-else-if="legacyOn">Ouverte : anciennes adresses visibles pour les entreprises qui l'ont faite.</template>
            <template v-else>Fermée : anciennes adresses masquées partout.</template>
          </p>
        </div>
        <button v-if="owner" class="btn-secondary" :disabled="legacyOn === null" @click="toggle('legacy_enabled')">{{ legacyOn ? 'Fermer' : 'Rouvrir' }}</button>
      </div>
    </div>

    <div class="card divide-y text-sm">
      <p class="p-4 font-medium">Réglages rangés avec leur écran</p>
      <RouterLink v-for="link in links" :key="link.to" :to="link.to" class="flex items-center justify-between gap-3 p-4 hover:bg-slate-50">
        <span class="min-w-0"><span class="block font-medium">{{ link.title }}</span><span class="block text-slate-600">{{ link.text }}</span></span>
        <span class="shrink-0 text-slate-600" aria-hidden="true">›</span>
      </RouterLink>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { CONSOLE_ROLES, consoleCan } from '../../roles'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'

/** Console › Réglages : inscription en ligne, reprise de l'ancienne application, et renvois vers les réglages de chaque écran */
const auth = useAuthStore()
const toasts = useToastStore()
const owner = computed(() => consoleCan(auth.role, 'owner'))
const signupOpen = ref(null)
const legacyOn = ref(null)
const error = ref('')
const signupUrl = `${window.location.origin}/creer-mon-entreprise`

const LINKS = [
  { to: '/console/facturation', roles: CONSOLE_ROLES.accounting, title: 'Factures et prépayé', text: 'Émetteur des factures, instructions de paiement, délais, packs de courses, facturation à la course livrée.' },
  { to: '/console/paiements', roles: CONSOLE_ROLES.accounting, title: 'Paiements Wave et e-mail', text: 'Compte Wave de Jibiat, Passerelle, envoi des e-mails par Gmail ou par un serveur.' },
  { to: '/console/whatsapp', roles: CONSOLE_ROLES.support, title: 'WhatsApp et SMS en secours', text: 'Numéro WhatsApp de la plateforme, modèles de messages, repli par SMS.' },
  { to: '/console/jibiat-ia', roles: CONSOLE_ROLES.team, title: 'Jibiat IA', text: 'Interrupteur, prix des actions en points, plafonds.' },
  { to: '/console/live', roles: CONSOLE_ROLES.team, title: 'Outil live', text: 'Offre, packs et réglages des ventes en direct.' },
  { to: '/console/premium', roles: CONSOLE_ROLES.team, title: 'Cartes Premium', text: 'Quotas, niveaux et prix des cartes Membre Premium.' },
  { to: '/console/reglages/jibiat-marchand', roles: CONSOLE_ROLES.owner, title: 'Liaison avec Jibiat Marchand', text: 'Secrets partagés (cartes Premium, connexion directe) et adresses de Jibiat Marchand.' },
  { to: '/console/equipe', roles: CONSOLE_ROLES.owner, title: 'Équipe de la console', text: 'Invitations, rôles (Propriétaire, Support, Comptable), suspension.' },
]
const links = computed(() => LINKS.filter((l) => l.roles.includes(auth.role)))

function apply(settings) {
  signupOpen.value = settings.company_signup
  legacyOn.value = settings.legacy_enabled
}

async function toggle(key) {
  const next = key === 'company_signup' ? !signupOpen.value : !legacyOn.value
  try {
    apply((await http.put('/console/settings', { [key]: next })).data.data)
    toasts.success(key === 'company_signup'
      ? (next ? 'Inscription en ligne ouverte.' : 'Inscription en ligne fermée.')
      : (next ? 'Reprise rouverte.' : 'Reprise fermée : ses menus sont masqués.'))
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

onMounted(async () => {
  try {
    apply((await http.get('/console/settings')).data.data)
  } catch (e) {
    error.value = apiErrorMessage(e)
  }
})
</script>
