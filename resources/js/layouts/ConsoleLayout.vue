<template>
  <div class="min-h-screen bg-slate-100">
    <header class="bg-slate-950 text-white print:hidden">
      <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
        <div class="flex items-center gap-3">
          <button type="button" class="rounded bg-white/10 px-3 py-1.5 text-sm hover:bg-white/20 lg:hidden" :aria-expanded="menuOpen" aria-controls="console-menu" @click="menuOpen = !menuOpen">☰ Menu</button>
          <RouterLink to="/console" class="font-bold">🛰️ Console de la plateforme</RouterLink>
        </div>
        <!-- Téléphone : recherche sur toute la largeur, puis cloche, compte et déconnexion (rien ne dépasse de l'écran) -->
        <div class="flex w-full min-w-0 flex-wrap items-center gap-2 text-sm sm:w-auto sm:gap-3">
          <ConsoleSearch class="w-full sm:w-auto" />
          <NotificationBell class="[&>button]:hover:bg-white/10" />
          <RouterLink to="/console/compte" class="min-w-0 flex-1 truncate text-slate-300 hover:text-white hover:underline sm:flex-none" title="Mon compte">👤 {{ auth.user?.name }}<span class="hidden sm:inline"> · {{ ROLE_LABELS[auth.role] }}</span></RouterLink>
          <button class="shrink-0 rounded bg-white/10 px-3 py-1.5 hover:bg-white/20" @click="logout">Déconnexion</button>
        </div>
      </div>
    </header>
    <div class="lg:flex">
      <!-- Menu par espace de travail : toujours visible sur grand écran, replié derrière « Menu » sur téléphone -->
      <nav id="console-menu" :class="['bg-white border-b border-slate-200 px-3 py-3 text-sm print:hidden lg:block lg:w-60 lg:shrink-0 lg:border-b-0 lg:border-r lg:min-h-[calc(100vh-3.5rem)]', menuOpen ? 'block' : 'hidden']" aria-label="Menu de la console">
        <div v-for="group in menu" :key="group.label" class="mb-4 last:mb-0">
          <p class="px-3 pb-1 text-xs font-semibold uppercase tracking-wide text-slate-600">{{ group.label }}</p>
          <RouterLink
            v-for="item in group.items" :key="item.to" :to="item.to" :aria-current="isActive(item) ? 'page' : undefined"
            :class="['flex items-center justify-between gap-2 rounded-lg px-3 py-1.5', isActive(item) ? 'bg-slate-900 font-medium text-white' : 'hover:bg-slate-100']"
            @click="menuOpen = false"
          >
            <span>{{ item.label }}</span>
            <span v-if="item.badge && badge" class="rounded-full bg-red-600 px-2 text-xs font-semibold text-white" :title="`${badge} action(s) en attente`">{{ badge }}</span>
          </RouterLink>
        </div>
      </nav>
      <main class="min-w-0 flex-1 p-4 md:p-6">
        <div class="mx-auto max-w-6xl">
          <RouterView />
        </div>
      </main>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http from '../bootstrap/axios'
import ConsoleSearch from '../components/console/ConsoleSearch.vue'
import NotificationBell from '../components/NotificationBell.vue'
import { CONSOLE_ROLES } from '../roles'
import { useAuthStore } from '../stores/auth'
import { ROLE_LABELS } from '../utils/format'

const auth = useAuthStore()
const router = useRouter()
const route = useRoute()
const menuOpen = ref(false)
// Actions en attente (« À traiter ») : pastille du menu, relue à chaque changement de page
const badge = ref(0)

// Menu par espace de travail, selon le rôle (Propriétaire, Support, Comptable) ; le serveur refuse de toute façon le reste
const GROUPS = [
  { label: 'Pilotage', items: [
    { to: '/console', label: 'Tableau de bord', exact: true, roles: CONSOLE_ROLES.team },
    { to: '/console/a-traiter', label: 'À traiter', badge: true, roles: CONSOLE_ROLES.team },
  ] },
  { label: 'Clients', items: [
    { to: '/console/entreprises', label: 'Entreprises', roles: CONSOLE_ROLES.team },
    { to: '/console/inscriptions', label: 'Inscriptions', roles: CONSOLE_ROLES.team },
    { to: '/console/assistance', label: 'Assistance', roles: CONSOLE_ROLES.support },
  ] },
  { label: 'Offre', items: [
    { to: '/console/formules', label: 'Formules', roles: CONSOLE_ROLES.team },
    { to: '/console/fonctionnalites', label: 'Fonctionnalités', roles: CONSOLE_ROLES.team },
    { to: '/console/jibiat-ia', label: 'Jibiat IA', roles: CONSOLE_ROLES.team },
    { to: '/console/live', label: 'Outil live', roles: CONSOLE_ROLES.team },
    { to: '/console/premium', label: 'Cartes Premium', roles: CONSOLE_ROLES.team },
    { to: '/console/applications', label: 'Applications à leur nom', roles: CONSOLE_ROLES.team },
  ] },
  { label: 'Finance', items: [
    { to: '/console/facturation', label: 'Facturation', roles: CONSOLE_ROLES.accounting },
    { to: '/console/paiements', label: 'Paiements Wave', roles: CONSOLE_ROLES.accounting },
  ] },
  { label: 'Plateforme', items: [
    { to: '/console/whatsapp', label: 'WhatsApp', roles: CONSOLE_ROLES.support },
    { to: '/console/sante', label: 'Santé', roles: CONSOLE_ROLES.support },
    { to: '/console/journal', label: 'Journal', roles: CONSOLE_ROLES.owner },
    { to: '/console/equipe', label: 'Équipe', roles: CONSOLE_ROLES.owner },
    { to: '/console/reglages', label: 'Réglages', roles: CONSOLE_ROLES.team },
  ] },
]
const menu = computed(() => GROUPS
  .map((g) => ({ ...g, items: g.items.filter((i) => i.roles.includes(auth.role)) }))
  .filter((g) => g.items.length))

// Une fiche (entreprise, facture) garde son écran de liste allumé dans le menu
const isActive = (item) => route.path === item.to || (!item.exact && route.path.startsWith(`${item.to}/`))

async function loadBadge() {
  try {
    badge.value = (await http.get('/console/todo')).data.meta.badge
  } catch {
    // La pastille est un confort : le menu reste utilisable sans elle
  }
}

async function logout() {
  await auth.logout()
  router.push('/admin/connexion')
}

onMounted(loadBadge)
watch(() => route.path, loadBadge)
</script>
