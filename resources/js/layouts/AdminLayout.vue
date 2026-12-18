<template>
  <div class="flex h-screen bg-slate-100">
    <aside
      :class="[
        'fixed md:relative z-40 w-64 h-full text-white transition-all duration-300 flex flex-col print:hidden',
        sidebarOpen ? 'left-0' : '-left-64 md:left-0'
      ]"
      :style="{ backgroundColor: spaceColor('admin') }"
    >
      <div class="p-4 text-lg font-bold border-b border-white/15 flex items-center gap-2 min-w-0">
        <img v-if="branding.logo_url" :src="branding.logo_url" alt="" class="h-8 w-8 object-contain shrink-0 rounded bg-white p-0.5">
        <Icone v-else nom="vehicule" taille="grande" />
        <span class="truncate">{{ auth.user?.company?.name || 'Administration' }}</span>
      </div>
      <nav class="p-3 space-y-1 flex-1 overflow-y-auto" @click="sidebarOpen = false">
        <RouterLink
          v-if="auth.can('orders.create')"
          to="/admin/courses/nouvelle"
          data-guide="menu:new-order" data-guide-label="Nouvelle course" data-guide-button
          class="mb-3 flex min-h-11 items-center justify-center gap-2 rounded-lg bg-emerald-700 px-3 py-2 font-semibold hover:bg-emerald-600"
        >
          <Icone nom="ajouter" /> Nouvelle course
        </RouterLink>
        <!-- Toujours là : le lien Jibiat Marchand de l'entreprise, à envoyer à un e-commerçant -->
        <button
          v-if="canInvite"
          type="button"
          data-guide="menu:invite" data-guide-label="Inviter un e-commerçant" data-guide-button
          class="mb-3 flex min-h-11 w-full items-center justify-center gap-2 whitespace-nowrap rounded-lg border border-white/30 px-3 py-2 text-sm font-semibold hover:bg-white/10"
          @click="openInvite"
        >
          <Icone nom="inviter" /> Inviter un e-commerçant
        </button>
        <SidebarItem v-for="item in menu.top" :key="item.to" :icon="item.icon" :label="item.label" :to="item.to" :badge="item.badge || 0" :prefix="!!item.prefix" :also="item.active || []" />
        <SidebarGroup
          v-for="group in menu.groups"
          :id="group.id"
          :key="group.id"
          :label="group.label"
          :items="group.items"
          :default-open="!group.closed"
        />
      </nav>
      <ProBalance @click="sidebarOpen = false" />
      <!-- Téléphone : le profil (Mon compte, Mon abonnement, Déconnexion), détaché du menu -->
      <div class="md:hidden border-t border-white/15 px-3 pb-4 pt-4">
        <AccountMenu sidebar @logout="logout" @navigate="sidebarOpen = false" />
      </div>
    </aside>

    <div v-if="sidebarOpen" class="fixed inset-0 bg-black/40 z-30 md:hidden" @click="sidebarOpen = false" />

    <div class="flex-1 flex flex-col min-w-0">
      <header class="flex items-center justify-between bg-white shadow px-4 py-2 gap-2 print:hidden">
        <div class="flex items-center gap-2">
          <button class="md:hidden grid h-11 w-11 place-items-center rounded-lg bg-[var(--admin-color,#0f172a)] text-white" data-guide="menu-toggle" aria-label="Menu" @click="sidebarOpen = true"><Icone nom="menu" /></button>
          <button
            v-if="auth.can('orders.view')"
            class="md:hidden p-2 rounded hover:bg-black/5 text-lg"
            aria-label="Rechercher une course"
            :aria-expanded="searchOpen"
            @click="searchOpen = !searchOpen"
          ><Icone nom="chercher" /></button>
          <form class="hidden md:block" @submit.prevent="quickSearch">
            <input v-model="search" type="search" placeholder="Code, téléphone…" class="input w-64" aria-label="Rechercher une course">
          </form>
        </div>
        <div class="flex items-center gap-3">
          <!-- Téléphone : invitation à un toucher, sans ouvrir le menu -->
          <button v-if="canInvite" type="button" class="md:hidden grid h-11 w-11 place-items-center rounded-lg text-slate-700 hover:bg-black/5" aria-label="Inviter un e-commerçant" title="Inviter un e-commerçant" @click="openInvite"><Icone nom="inviter" /></button>
          <AlertSoundToggle v-if="isDispatch" />
          <NotificationBell />
          <!-- Profil : Mon compte, Mon abonnement, Déconnexion -->
          <AccountMenu class="hidden md:block" @logout="logout" />
        </div>
      </header>
      <!-- Téléphone : recherche de course sous l'en-tête -->
      <form v-if="searchOpen" class="md:hidden bg-white border-b px-4 py-2 flex gap-2 print:hidden" @submit.prevent="quickSearch">
        <input ref="searchInput" v-model="search" type="search" placeholder="Code, téléphone, nom…" class="input" aria-label="Rechercher une course">
        <button class="btn-primary shrink-0">Chercher</button>
      </form>

      <div v-if="auth.user?.support_session" class="bg-red-600 text-white text-sm px-4 py-2 flex flex-wrap items-center justify-between gap-2" role="status">
        <span>
          <Icone nom="assistance" taille="petite" class="inline align-[-3px]" /> Session d'assistance ouverte par {{ auth.user.support_session.opened_by || 'le super administrateur' }}
          avec le compte de {{ auth.user.name }}<template v-if="auth.user.support_session.expires_at"> · fin à {{ new Date(auth.user.support_session.expires_at).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }) }}</template>
        </span>
        <button class="rounded bg-white/20 px-3 py-1 font-medium hover:bg-white/30" @click="logout">Terminer la session</button>
      </div>

      <!-- Assistance Jibiat en cours dans l'espace (vue par les administrateurs, hors session d'assistance) -->
      <RouterLink
        v-if="supportActive && !auth.user?.support_session"
        to="/admin/reglages/assistance"
        class="block bg-blue-600 px-4 py-2 text-sm text-white print:hidden"
        role="status"
      >
        <Icone nom="assistance" taille="petite" class="inline align-[-3px]" /> L'assistance Jibiat ({{ supportActive.opened_by }}) a accès à votre espace jusqu'à
        {{ new Date(supportActive.expires_at).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }) }}<template v-if="supportActive.reason"> · {{ supportActive.reason }}</template>.
        <span class="font-medium underline">Voir l'historique</span>
      </RouterLink>

      <!-- Abonnement : facture de la plateforme en retard (administrateurs) -->
      <RouterLink
        v-if="billingBanner"
        to="/admin/abonnement"
        :class="['block px-4 py-2 text-sm print:hidden', billingBanner.cls]"
      >
        {{ billingBanner.text }} <span class="font-medium underline">Voir mon abonnement</span>
      </RouterLink>

      <!-- WhatsApp en mode sans carte : les messages automatiques (payants chez Meta) ne partent plus ; bandeau calme, masquable -->
      <div v-if="auth.user?.company?.whatsapp_without_card && !cardHidden" class="flex items-center gap-3 bg-blue-50 px-4 py-2 text-sm text-blue-900 print:hidden">
        <RouterLink to="/admin/whatsapp" class="min-w-0 flex-1">
          WhatsApp sans carte chez Meta : les réponses marchent, mais les messages automatiques (colis en route, course reçue) ne partent plus par WhatsApp. <span class="font-medium underline">Ajouter une carte</span>
        </RouterLink>
        <button type="button" class="shrink-0 rounded px-2 py-1 text-blue-700 hover:bg-blue-100" aria-label="Masquer pour aujourd'hui" @click="hideCard"><Icone nom="fermer" taille="petite" /></button>
      </div>

      <!-- Mise en route : étapes essentielles qui restent (tableau de bord) -->
      <RouterLink
        v-if="setupBanner"
        to="/admin/mise-en-route"
        class="flex flex-wrap items-center justify-between gap-2 bg-amber-50 px-4 py-2 text-sm text-amber-900 print:hidden"
      >
        <span>
          <Icone nom="mise-en-route" taille="petite" class="inline align-[-3px]" /> Mise en route : {{ setup.essentials.done }} étape(s) essentielle(s) sur {{ setup.essentials.total }}.
          <template v-if="setupNext">Prochaine : {{ setupNext.title }}.</template>
        </span>
        <span class="font-medium underline">Continuer la mise en route</span>
      </RouterLink>


      <main :class="['flex-1 overflow-y-auto p-4 md:p-6 print:overflow-visible', tabs.length ? 'pb-20 md:pb-6' : '']">
        <RouterView />
      </main>
    </div>

    <!-- Téléphone : nouvelle course depuis n'importe quel écran -->
    <RouterLink
      v-if="auth.can('orders.create') && route.path !== '/admin/courses/nouvelle' && !route.path.startsWith('/admin/reglages')"
      to="/admin/courses/nouvelle"
      class="md:hidden fixed right-4 bottom-20 z-20 grid h-14 w-14 place-items-center rounded-full bg-emerald-700 text-3xl leading-none text-white shadow-lg print:hidden"
      aria-label="Nouvelle course"
    >+</RouterLink>

    <!-- Téléphone : barre d'onglets ; les écrans les plus utilisés à un toucher -->
    <nav v-if="tabs.length" class="md:hidden fixed inset-x-0 bottom-0 z-30 border-t bg-white pb-safe print:hidden" aria-label="Navigation principale">
      <div class="grid" :style="{ gridTemplateColumns: `repeat(${tabs.length + 1}, minmax(0, 1fr))` }">
        <RouterLink
          v-for="t in tabs"
          :key="t.to"
          :to="t.to"
          :class="['tap relative flex flex-col items-center gap-0.5 py-2 text-xs font-medium', isActive(t) ? 'text-slate-900' : 'text-slate-600']"
          :aria-current="isActive(t) ? 'page' : undefined"
        >
          <Icone :nom="t.icon" taille="grande" />
          <span class="truncate max-w-full">{{ t.label }}</span>
          <span v-if="t.badge" class="absolute top-1 left-1/2 ml-2 min-w-5 h-5 px-1 rounded-full bg-red-600 text-white text-xs grid place-items-center">{{ t.badge > 99 ? '99+' : t.badge }}</span>
          <span v-if="isActive(t)" class="absolute inset-x-4 top-0 h-0.5 rounded-full bg-[var(--admin-color,#0f172a)]" aria-hidden="true" />
        </RouterLink>
        <button class="tap flex flex-col items-center gap-0.5 py-2 text-xs font-medium text-slate-600" aria-label="Menu complet" @click="sidebarOpen = true">
          <Icone nom="menu" taille="grande" />
          <span>Menu</span>
        </button>
      </div>
    </nav>
    <ProIntro />
    <!-- Mise en route : réglage ouvert depuis le guide (mini-panneau) et visite animée « Montre-moi » -->
    <GuideDock v-if="setupReturn" @close="closeSetupReturn" />
    <GuideTour v-if="auth.can('settings.manage')" />
    <InviteMerchant v-if="canInvite" />
    <Toasts />
  </div>
</template>

<script setup>
import { refreshWhenVisible, visible as screenVisible } from '../composables/useVisibleRefresh'
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch, watchEffect } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http from '../bootstrap/axios'
import { useAuthStore } from '../stores/auth'
import AccountMenu from '../components/AccountMenu.vue'
import InviteMerchant from '../components/InviteMerchant.vue'
import { openInvite } from '../composables/useInviteMerchant'
import ProBalance from '../components/pro/ProBalance.vue'
import ProIntro from '../components/pro/ProIntro.vue'
import GuideDock from '../components/guide/GuideDock.vue'
import GuideTour from '../components/guide/GuideTour.vue'
import { registerTourHooks } from '../composables/useGuideTour'
import { useRealtime } from '../composables/useRealtime'
import SidebarGroup from '../components/SidebarGroup.vue'
import SidebarItem from '../components/SidebarItem.vue'
import Icone from '../components/ui/Icone.vue'
import NotificationBell from '../components/NotificationBell.vue'
import Toasts from '../components/Toasts.vue'
import AlertSoundToggle from '../components/AlertSoundToggle.vue'
import { useFieldReportStore } from '../stores/fieldReports'
import { useHeldParcelStore } from '../stores/heldParcels'
import { useDispatchCountStore } from '../stores/dispatchCounts'
import { branding, loadBranding, spaceColor } from '../composables/useBranding'

const sidebarOpen = ref(false)
// Visite animée de la mise en route : elle ouvre le tiroir du menu (téléphone) et la page du réglage
registerTourHooks({ openMenu: (open) => { sidebarOpen.value = open }, navigate: (to) => router.push(to) })
const search = ref('')
const searchOpen = ref(false)
const searchInput = ref(null)
const auth = useAuthStore()
const router = useRouter()
const route = useRoute()

watch(searchOpen, async (open) => {
  if (open) { await nextTick(); searchInput.value?.focus() }
})

useRealtime()
loadBranding()

// Boutons principaux aux couleurs de l'espace équipe (Paramètres › Apparence)
watchEffect(() => document.documentElement.style.setProperty('--admin-color', spaceColor('admin')))
onBeforeUnmount(() => document.documentElement.style.removeProperty('--admin-color'))

// Remontées terrain à traiter : badge du menu, rafraîchi chaque minute
// Colis restés trop longtemps chez un livreur : badge du menu
const fieldReports = useFieldReportStore()
const heldParcels = useHeldParcelStore()
// Courses qui attendent un livreur au-delà du délai : badge du menu « Courses »
const dispatchCounts = useDispatchCountStore()
const isDispatch = computed(() => auth.can('orders.dispatch'))
// Invitation des e-commerçants sur Jibiat Marchand : toute l'équipe qui voit les e-commerçants
const canInvite = computed(() => auth.can('merchants.view') && !!auth.user?.company?.jibiat_marchand_url)

// Bandeau « sans carte chez Meta » : masqué pour la journée sur cet appareil
const CARD_KEY = `whatsapp-sans-carte-${new Date().toISOString().slice(0, 10)}`
const cardHidden = ref((() => {
  try {
    return localStorage.getItem(CARD_KEY) === '1'
  } catch {
    return false
  }
})())
function hideCard() {
  cardHidden.value = true
  try {
    localStorage.setItem(CARD_KEY, '1')
  } catch {
    // stockage impossible : masqué jusqu'au rechargement
  }
}

// Bandeau d'impayé : échéance passée, alerte (J+7), création de courses suspendue (J+15)
const billingBanner = computed(() => ({
  due: { cls: 'bg-amber-50 text-amber-900', text: 'Une facture de votre abonnement est arrivée à échéance.' },
  warning: { cls: 'bg-amber-500 text-white', text: 'Facture d\'abonnement en retard : sans paiement, la création de courses sera bientôt suspendue.' },
  choose: { cls: 'bg-red-600 text-white', text: 'Création de courses suspendue : choisissez votre formule.' },
  restricted: { cls: 'bg-red-600 text-white', text: 'Création de courses suspendue : une facture de votre abonnement est impayée. Tout le reste reste consultable.' },
})[auth.user?.company?.billing_state] ?? null)
let countsTimer
function fetchCounts() {
  fieldReports.fetchCounts().catch(() => {})
  heldParcels.fetchCounts().catch(() => {})
  dispatchCounts.fetchCounts().catch(() => {})
}
// Mise en route (administrateurs) : bandeau du tableau de bord, ouverture à la première connexion, retour au parcours
const setup = ref(null)
const setupNext = computed(() => setup.value?.steps.find((s) => s.essential && s.status !== 'done'))
const setupBanner = computed(() => setup.value && !setup.value.ready && route.path === '/admin')
const RETURN_KEY = 'setup-return'
const setupReturnFlag = ref(sessionFlag())
const setupReturn = computed(() => setupReturnFlag.value && route.path !== '/admin/mise-en-route')

function sessionFlag(value) {
  try {
    if (value === undefined) return sessionStorage.getItem(RETURN_KEY) === '1'
    if (value) sessionStorage.setItem(RETURN_KEY, '1')
    else sessionStorage.removeItem(RETURN_KEY)
  } catch {
    // Stockage indisponible : la barre ne suit que cette page
  }
  return value
}
function closeSetupReturn() {
  setupReturnFlag.value = false
  sessionFlag(false)
}

// Messages WhatsApp reçus pas encore lus : badge du menu « Reçus », rafraîchi chaque minute
const inboxUnread = ref(0)
async function fetchInbox() {
  if (!auth.can('orders.dispatch')) return
  inboxUnread.value = (await http.get('/inbox/summary').catch(() => null))?.data?.data?.unread ?? inboxUnread.value
}
let inboxTimer
// Conversation ouverte ou réponse envoyée depuis Messages › Reçus
window.addEventListener('inbox-changed', fetchInbox)

// Colis à rendre aux e-commerçants : badge du menu « Retours marchands », rafraîchi avec la messagerie
const returnsCount = ref(0)
async function fetchReturns() {
  if (!auth.can('orders.dispatch')) return
  returnsCount.value = (await http.get('/return-slips/count').catch(() => null))?.data?.data?.to_assign ?? returnsCount.value
}
window.addEventListener('returns-changed', fetchReturns)

const supportActive = ref(null)
async function loadSupport() {
  if (!auth.can('settings.manage') || !auth.user?.company_id || auth.user?.support_session) return
  supportActive.value = (await http.get('/company/support-sessions').catch(() => null))?.data?.active ?? null
}

async function loadSetup() {
  if (!auth.can('settings.manage') || !auth.user?.company_id) return
  setup.value = (await http.get('/setup').catch(() => null))?.data?.data ?? null
  // Première connexion d'un administrateur, mise en route pas faite : on l'ouvre
  if (setup.value && !setup.value.seen && !setup.value.ready && route.path !== '/admin/mise-en-route') router.replace('/admin/mise-en-route')
}

watch(() => route.fullPath, (to, from) => {
  if (route.query.depuis === 'mise-en-route') {
    setupReturnFlag.value = true
    sessionFlag(true)
  } else if (route.path === '/admin/mise-en-route') {
    closeSetupReturn()
  }
  // Retour au tableau de bord : progression à jour
  if (route.path === '/admin' && from) loadSetup()
}, { immediate: true })

onMounted(() => {
  loadSetup()
  loadSupport()
  fetchInbox()
  fetchReturns()
  inboxTimer = setInterval(() => {
    if (!screenVisible()) return
    fetchInbox()
    fetchReturns()
  }, 60000)
  if (!isDispatch.value) return
  fetchCounts()
  countsTimer = setInterval(() => screenVisible() && fetchCounts(), 60000)
})
onBeforeUnmount(() => {
  clearInterval(countsTimer)
  clearInterval(inboxTimer)
  window.removeEventListener('inbox-changed', fetchInbox)
  window.removeEventListener('returns-changed', fetchReturns)
})

// Menu en rubriques ; une entrée sans droit ni module disparaît, une rubrique vide aussi. Un module du Pro à l'arrêt
// reste au menu : sa page dit qu'il fait partie du Pro et comment le rallumer
const visible = (item) => (!item.permission || auth.can(item.permission)) && (!item.feature || auth.hasFeature(item.feature) || auth.isPro(item.feature)) && item.show !== false
const menu = computed(() => {
  const groups = [
    {
      id: 'operations',
      label: 'Opérations',
      items: [
        // Poste de pilotage (accueil) : seulement sur /admin même, pas sur les pages en dessous
        { to: '/admin', icon: 'pilotage', label: isDispatch.value ? 'Poste de pilotage' : 'Tableau de bord', exact: true },
        // Courses : quatre cartes (la liste, l'activité des livreurs, les retours marchands, les courses en retard)
        { to: '/admin/courses', icon: 'course', label: 'Courses', permission: 'orders.view', active: ['/admin/activite', '/admin/retours', '/admin/courses/en-retard'], badge: isDispatch.value ? (dispatchCounts.counts.to_reschedule || 0) + (dispatchCounts.counts.exceptions?.picked_late || 0) + fieldReports.open.total + heldParcels.counts.overdue + returnsCount.value : 0 },
      ],
    },
    {
      // Livreurs : ce que la répartition utilise chaque jour
      id: 'livreurs',
      label: 'Livreurs',
      items: [
        { to: '/admin/livreurs', icon: 'livreur', label: 'Livreurs', permission: 'orders.dispatch' },
        { to: '/admin/planning', icon: 'planning', label: 'Planning', permission: 'orders.dispatch' },
        { to: '/admin/vehicules', icon: 'vehicule', label: 'Véhicules', permission: 'orders.dispatch' },
      ],
    },
    {
      // Livraison : où et à quel prix, et les règles réglées par l'administrateur
      id: 'livraison',
      label: 'Livraison',
      items: [
        { to: '/admin/livraison', icon: 'adresse', label: 'Zones et tarifs', permission: 'settings.manage' },
        // Relais entre livreurs, code de livraison, hors connexion, retours, dépôt, message du soir
        { to: '/admin/reglages/courses', icon: 'regles-livreurs', label: 'Règles de livraison', permission: 'settings.manage' },
        { to: '/admin/automatisation', icon: 'automatisation', label: 'Automatisation', permission: 'settings.manage', pro: 'automation' },
      ],
    },
    {
      id: 'finances',
      label: 'Finances',
      items: [
        { to: '/admin/caisse', icon: 'caisse', label: 'Caisse', permission: 'finance.view' },
        { to: '/admin/paie-livreurs', icon: 'paie', label: 'Règles de paie', permission: 'settings.manage' },
      ],
    },
    {
      id: 'clients',
      label: 'Clients',
      items: [
        { to: '/admin/marchands', icon: 'marchand', label: 'E-commerçants', permission: 'merchants.view' },
        // Éteint dans la console : caché (sauf niveaux déjà créés)
        { to: '/admin/premium', icon: 'premium', label: 'Programme Premium', permission: 'merchants.view', show: auth.user?.company?.premium_program !== false },
        { to: '/admin/stock', icon: 'stock', label: 'Stock', permission: 'stock.manage', feature: 'stock', pro: 'stock' },
        // Inscriptions en ligne, annuaire, modifications des courses par les e-commerçants : seulement avec l'espace
        // e-commerçant de l'entreprise (sans lui, ce qui reste utile est dans la page E-commerçants)
        { to: '/admin/reglages/e-commercants', icon: 'reglages-clients', label: 'Réglages clients', permission: 'settings.manage', show: auth.merchantSpace },
      ],
    },
    {
      // Messages : la messagerie (reçus et envoyés) ; WhatsApp : connexion du numéro et messages prédéfinis
      id: 'messages',
      label: 'Messages',
      items: [
        { to: '/admin/messages', icon: 'message', label: 'Messages', permission: 'orders.dispatch', badge: inboxUnread.value },
        { to: '/admin/whatsapp', icon: 'whatsapp', label: 'WhatsApp', permission: 'settings.manage', prefix: true },
      ],
    },
    {
      id: 'configuration',
      label: 'Configuration',
      // Intégrations, abonnement… : tout passe par la page Réglages, rangée par thèmes
      items: [
        // Point rouge : alertes du bilan de santé
        { to: '/admin/reglages', icon: 'reglages', label: 'Réglages', permission: ['settings.manage', 'integrations.manage', 'users.view'], badge: (setup.value?.health || []).filter((h) => h.level === 'alert').length },
        // Comptes et accès de l'équipe
        { to: '/admin/utilisateurs', icon: 'utilisateurs', label: 'Utilisateurs', permission: 'users.view' },
      ],
    },
  ]

  return {
    top: [
      { to: '/admin/statistiques', icon: 'statistiques', label: 'Statistiques', permission: 'orders.view' },
    ].filter(visible),
    groups: groups.map((g) => ({ ...g, items: g.items.filter(visible) })).filter((g) => g.items.length),
  }
})

// Barre d'onglets du téléphone : dispatch (courses, carte, alertes) ou, sans dispatch, les écrans de ses droits
const tabs = computed(() => {
  const home = { to: '/admin', icon: 'accueil', label: 'Accueil', exact: true }
  const candidates = isDispatch.value
    ? [
        { to: '/admin/courses', icon: 'course', label: 'Courses', badge: dispatchCounts.counts.late.total },
        { to: '/admin/activite', icon: 'livreur', label: 'Livreurs', badge: heldParcels.counts.overdue },
        { to: '/admin/activite/remontees', icon: 'remontee', label: 'Alertes', badge: fieldReports.open.total },
      ]
    : [
        { to: '/admin/courses', icon: 'course', label: 'Courses', permission: 'orders.view' },
        { to: '/admin/caisse', icon: 'caisse', label: 'Caisse', permission: 'finance.view' },
        { to: '/admin/marchands', icon: 'marchand', label: 'Clients', permission: 'merchants.view' },
        { to: '/admin/statistiques', icon: 'statistiques', label: 'Stats', permission: 'orders.view' },
      ].filter(visible)
  return [home, ...candidates.slice(0, 3)]
})
const matches = (t) => (t.exact ? route.path === t.to : route.path === t.to || route.path.startsWith(`${t.to}/`))
// Onglet le plus précis seulement (« Alertes » = /admin/activite/remontees, pas aussi « Livreurs »)
const isActive = (t) => matches(t) && !tabs.value.some((o) => o !== t && o.to.length > t.to.length && matches(o))

function quickSearch() {
  router.push({ path: '/admin/courses', query: { search: search.value } })
  search.value = ''
  searchOpen.value = false
}

const logout = async () => {
  await auth.logout()
  router.push('/admin/connexion')
}
// Retour sur l'écran : compteurs à jour tout de suite
refreshWhenVisible(() => isDispatch.value && fetchCounts())
</script>
