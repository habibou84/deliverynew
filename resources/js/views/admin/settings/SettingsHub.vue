<template>
  <div class="max-w-4xl space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
      <div>
        <h1 class="text-xl font-bold">⚙️ Réglages</h1>
        <p class="text-sm text-slate-600">Tous les réglages de l'entreprise, rangés par thème.</p>
      </div>
      <input v-model="query" type="search" class="input sm:w-72" placeholder="Chercher un réglage (heure limite, logo…)" aria-label="Chercher un réglage">
    </div>

    <!-- Parcours de mise en route -->
    <RouterLink v-if="setup && !query" to="/admin/mise-en-route" :class="['card p-4 flex items-center gap-3 hover:border-slate-400 transition', setup.ready && !setup.health.length ? '' : 'border-amber-300 bg-amber-50']">
      <span class="text-2xl leading-none" aria-hidden="true">🧭</span>
      <span class="min-w-0 flex-1">
        <span class="block font-semibold">Mise en route</span>
        <span class="block text-sm text-slate-600">
          {{ setup.ready ? 'Étapes essentielles faites' : `Étapes essentielles : ${setup.essentials.done} sur ${setup.essentials.total}` }}
          · conseillées : {{ setup.recommended.done }} sur {{ setup.recommended.total }}
        </span>
        <span v-if="setup.health.length" class="block text-sm font-medium text-red-700">Bilan de santé : {{ setup.health.length }} point(s) à corriger</span>
      </span>
      <span class="text-sm font-medium text-blue-600 whitespace-nowrap">{{ setup.ready ? 'Revoir' : 'Continuer' }} →</span>
    </RouterLink>

    <!-- Les réglages en vidéo -->
    <GuideVideo
      v-if="!query" compact name="reglages" title="Bien démarrer : les réglages" duration="2 min"
      text="Où trouver chaque réglage et comment le faire, en vidéo."
    />

    <p v-if="!cards.length" class="card p-6 text-center text-slate-600">Aucun réglage ne correspond à « {{ query }} ».</p>

    <section v-for="g in groups" :key="g.key" class="space-y-2">
      <h2 class="text-sm font-semibold uppercase tracking-wide text-slate-600">{{ g.label }}</h2>
      <div class="grid gap-3 sm:grid-cols-2">
      <component
        :is="card.to ? 'RouterLink' : 'div'"
        v-for="card in g.cards"
        :key="card.key"
        :to="card.to"
        :class="['card p-4 flex gap-3', card.to ? 'hover:border-slate-400 transition' : '']"
      >
        <span class="text-2xl leading-none" aria-hidden="true">{{ card.icon }}</span>
        <span class="min-w-0 flex-1 space-y-1">
          <span class="flex flex-wrap items-center gap-2 font-semibold">{{ card.title }}<ProBadge v-if="card.pro" :feature="card.pro" /></span>
          <span class="block text-sm text-slate-600">{{ card.description }}</span>
          <span v-if="card.summary" class="block text-xs font-medium text-slate-700">{{ card.summary }}</span>
          <!-- Aussi réglable depuis ces pages, par leur bouton ⚙️ -->
          <span v-if="card.also" class="flex flex-wrap gap-1 pt-1">
            <button v-for="a in card.also" :key="a.to" type="button" class="rounded-full bg-sky-50 px-2 py-0.5 text-xs text-sky-800 hover:bg-sky-100" @click.prevent.stop="router.push(a.to)">aussi dans : {{ a.label }}</button>
          </span>
          <span v-if="card.links" class="flex flex-wrap gap-x-3 gap-y-1 pt-1">
            <RouterLink v-for="l in card.links" :key="l.to" :to="l.to" class="inline-flex items-center gap-1.5 text-sm font-medium text-blue-600">{{ l.label }} →<ProBadge v-if="l.feature" :feature="l.feature" /></RouterLink>
          </span>
        </span>
      </component>
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import http from '../../../bootstrap/axios'
import GuideVideo from '../../../components/GuideVideo.vue'
import ProBadge from '../../../components/pro/ProBadge.vue'
import { useAuthStore } from '../../../stores/auth'
import { ACCEPT_MODES, AUTO_MODES, DELIVERY_MODES, delay, VALIDATION_MODES } from './options'

/**
 * Page d'entrée des réglages : une carte par thème, avec l'essentiel de l'état actuel, et une recherche.
 * Une carte ou un lien sans le droit ou le module correspondant n'apparaît pas.
 */
const auth = useAuthStore()
const router = useRouter()
const company = ref(null)
const query = ref('')
const setup = ref(null)

// Un module du Pro à l'arrêt reste visible : sa page dit comment le rallumer
const allowed = (item) => (!item.permission || auth.can(item.permission)) && (!item.feature || auth.hasFeature(item.feature) || auth.isPro(item.feature))
const onOff = (v) => (v ? 'oui' : 'non')

const ALL = computed(() => {
  const c = company.value
  const mode = VALIDATION_MODES.find((m) => m.value === c?.validation_mode)
  return [
    {
      key: 'company', group: 'company', icon: '🏢', title: 'Entreprise et marque', to: '/admin/reglages/entreprise', permission: 'settings.manage',
      description: 'Nom, coordonnées, logo, couleurs et icônes des applications, adresse de l\'espace.',
      summary: c && `${c.name}${c.logo_url ? ' · logo en place' : ' · sans logo'}`,
      keywords: 'nom téléphone adresse accroche logo couleurs apparence icône application domaine',
    },
    {
      key: 'automation', group: 'orders', icon: '⚡', title: 'Automatisation', to: '/admin/automatisation', permission: 'settings.manage', pro: 'automation',
      also: [{ to: '/admin/planning', label: 'Planning' }, { to: '/admin/courses', label: 'Courses' }],
      description: 'Validation des courses, heure limite et conseil de la journée, ramassage et livraison automatiques, chemin retour, acceptation des missions.',
      summary: c && `Validation ${mode?.short || '—'} · heure limite ${c.daily_cutoff_time?.slice(0, 5) || 'aucune'} · ramassage automatique ${AUTO_MODES.find((m) => m.value === c.auto_pickup)?.short || 'désactivé'} · livraison automatique ${DELIVERY_MODES.find((m) => m.value === c.auto_delivery)?.short || 'désactivée'} · missions ${ACCEPT_MODES.find((m) => m.value === c.mission_acceptance)?.short || 'au choix du livreur'}`,
      keywords: 'chemin retour communes retour automatisation automatique validation heure limite journée ouvrir fermer conseil tentatives assignation planning acceptation missions refus empêchement injoignable retard livraison jour même plafond',
    },
    {
      key: 'orders', group: 'orders', icon: '📦', title: 'Règles de livraison', to: '/admin/reglages/courses', permission: 'settings.manage',
      also: [{ to: '/admin/livreurs', label: 'Livreurs' }, { to: '/admin/planning', label: 'Planning' }],
      description: 'Relais entre livreurs, code de livraison, hors connexion, retours, garde ou dépôt, fermeture du dépôt, message du soir pour les courses pas ramassées.',
      summary: c && `${c.default_max_attempts} tentatives · code de livraison ${c.require_delivery_code ? 'exigé' : 'non'}`,
      keywords: 'courses et livreurs report message du soir pas ramassées code livraison hors connexion offline garde dépôt fermeture relais',
    },
    {
      key: 'pricing', group: 'orders', icon: '🗺️', title: 'Zones et tarifs', permission: 'settings.manage',
      description: 'Zones desservies, grilles de prix, suppléments, frais des colis retournés.',
      summary: c && `Frais d'un retour : ${c.return_fee_percent} % des frais de livraison`,
      links: [{ to: '/admin/livraison', label: 'Zones et prix' }, { to: '/admin/livraison?onglet=supplements', label: 'Suppléments et retours' }, { to: '/admin/livraison?onglet=grilles', label: 'Grilles négociées' }],
      keywords: 'zones communes quartiers tarifs grille prix suppléments express fragile poids frais retour',
    },
    {
      key: 'alerts', group: 'orders', icon: '⏰', title: 'Alertes et rappels', to: '/admin/reglages/alertes', permission: 'settings.manage',
      also: [{ to: '/admin/planning', label: 'Planning' }, { to: '/admin/disponibilites', label: 'Livreurs disponibles' }, { to: '/admin/colis-livreurs', label: 'Colis chez les livreurs' }, { to: '/admin/terrain', label: 'Remontées terrain' }, { to: '/admin/statistiques', label: 'Statistiques' }],
      description: 'Quand prévenir le dispatch : courses sans livreur, colis gardés, remontées terrain, point de la semaine.',
      summary: c && `Ramassage ${delay(c.pickup_assign_alert_minutes)} · livraison ${delay(c.delivery_assign_alert_minutes)} · point de la semaine : ${onOff(c.weekly_report)}`,
      keywords: 'alerte délai sans livreur colis gardé livreur relance remontées terrain point semaine rapport',
    },
    {
      key: 'messages', group: 'messages', icon: '💬', title: 'Messages', permission: 'orders.dispatch',
      description: 'Dans le menu Messages : la messagerie avec les clients, les e-commerçants et les livreurs, et WhatsApp (connexion du numéro, messages automatiques, options d\'envoi).',
      links: [
        { to: '/admin/messages', label: 'Messages', permission: 'orders.dispatch' },
        { to: '/admin/whatsapp', label: 'Connexion WhatsApp', permission: 'settings.manage' },
        { to: '/admin/whatsapp/messages', label: 'Messages automatiques', permission: 'settings.manage' },
        { to: '/admin/whatsapp/options', label: 'Options d\'envoi', permission: 'settings.manage' },
      ],
      keywords: 'whatsapp connecter connexion numéro qr code meta messages reçus envoyés journal modèles prédéfinis clients e-commerçant marchand livreurs sms notification push réponse conversation',
    },
    {
      key: 'cancellations', group: 'orders', icon: '🚫', title: 'Annulations', to: '/admin/reglages/annulations', permission: 'settings.manage',
      also: [{ to: '/admin/statistiques?onglet=cancellations', label: 'Point des annulations' }],
      description: 'Limite d\'annulations par jour pour l\'équipe, validation d\'un administrateur et alertes.',
      keywords: 'annulation annuler limite validation alerte refus motif',
    },
    auth.merchantSpace ? {
      key: 'merchants', group: 'merchants', icon: '🏪', title: 'Réglages clients', to: '/admin/reglages/e-commercants', permission: 'settings.manage',
      also: [{ to: '/admin/marchands', label: 'E-commerçants' }],
      description: 'Inscriptions en ligne des e-commerçants, vérification du numéro, annuaire, modifications de leurs courses, invitation sur Jibiat Marchand.',
      summary: c && (c.merchant_signup ? `Inscriptions en ligne ouvertes${c.merchant_signup_verify === false ? ', sans vérification du numéro' : ''}` : 'Inscriptions en ligne fermées'),
      keywords: 'inscription en ligne créer compte e-commerçant marchand client vérification sms code otp annuaire modification approbation invitation lien jibiat marchand',
    } : {
      // Sans espace e-commerçant : ils viennent par Jibiat Marchand, réglé depuis la page E-commerçants
      key: 'merchants', group: 'merchants', icon: '🏪', title: 'Arrivée des e-commerçants', to: '/admin/marchands', permission: 'settings.manage',
      description: 'Lien d\'invitation sur Jibiat Marchand, e-commerçants qui vous y choisissent, annuaire. Réglages de la page E-commerçants.',
      summary: c && (c.merchant_signup ? 'Venus de Jibiat Marchand : acceptés tout seuls' : 'Venus de Jibiat Marchand : demande à valider'),
      keywords: 'inscription e-commerçant marchand client annuaire invitation inviter lien jibiat marchand demande accepter',
    },
    {
      key: 'team', group: 'company', icon: '🛵', title: 'Équipe et paie',
      description: 'Rémunération des livreurs, comptes et rôles de l\'équipe.',
      links: [{ to: '/admin/paie-livreurs', label: 'Règles de paie des livreurs', permission: 'settings.manage' }, { to: '/admin/utilisateurs', label: 'Utilisateurs et rôles', permission: 'users.view' }, { to: '/admin/reglages/assistance', label: "Accès de l'assistance Jibiat", permission: 'settings.manage' }],
      keywords: 'paie salaire plan rémunération primes utilisateurs rôles équipe assistance support jibiat accès',
    },
    {
      key: 'integrations', group: 'merchants', icon: '🔌', title: 'Intégrations',
      description: 'Clés API et webhooks pour les boutiques en ligne.',
      links: [{ to: '/admin/integrations', label: 'API et webhooks', permission: 'integrations.manage', feature: 'api' }],
      keywords: 'api clé webhook boutique',
    },
    {
      key: 'legacy', group: 'tools', icon: '📥', title: 'Reprise de l\'ancienne application', to: '/admin/reglages/reprise', permission: 'settings.manage',
      description: 'Brancher l\'ancienne application, reprendre comptes et commandes, contrôler l\'argent, basculer.',
      keywords: 'import reprise ancienne application bascule migration commandes soldes argent livreurs supprimées recomparaison',
    },
    ...(auth.user?.company?.plan ? [{
      key: 'billing', group: 'company', icon: '🧾', title: 'Abonnement', to: '/admin/abonnement', permission: 'settings.manage',
      description: 'Votre formule et vos factures.',
      summary: `Formule ${auth.user.company.plan.name}`,
      keywords: 'abonnement formule facture paiement',
    }] : []),
    // À la course livrée : l'offre gratuite, le Pro et son solde
    ...(auth.pro ? [{
      key: 'billing', group: 'company', icon: '🧾', title: 'Mon abonnement', to: '/admin/abonnement', permission: 'settings.manage',
      description: 'Votre offre gratuite, le Pro, votre solde de courses et vos factures.',
      summary: auth.pro.active ? `Pro en marche · ${auth.pro.credits} course(s) au solde` : (auth.pro.enabled ? 'Pro à l\'arrêt : solde épuisé' : 'Pro éteint'),
      keywords: 'abonnement offre gratuit pro solde pack courses recharger facture paiement',
    }] : []),
  ]
})

// Recherche sans accents ni majuscules
const norm = (s) => (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()

const cards = computed(() => ALL.value
  .filter(allowed)
  .map((card) => ({ ...card, links: card.links?.filter(allowed) }))
  .filter((card) => card.to || card.links?.length)
  .filter((card) => {
    const q = norm(query.value.trim())
    if (!q) return true
    const text = norm([card.title, card.description, card.summary, card.keywords, ...(card.links || []).map((l) => l.label)].join(' '))
    return q.split(/\s+/).every((word) => text.includes(word))
  }))

// Rubriques de la page, dans cet ordre
const GROUPS = [
  { key: 'company', label: 'Entreprise et équipe' },
  { key: 'orders', label: 'Courses et livraison' },
  { key: 'messages', label: 'WhatsApp et messages' },
  { key: 'merchants', label: 'E-commerçants' },
  { key: 'tools', label: 'Outils' },
]
const groups = computed(() => GROUPS
  .map((g) => ({ ...g, cards: cards.value.filter((c) => (c.group || 'tools') === g.key) }))
  .filter((g) => g.cards.length))

onMounted(async () => {
  if (!auth.can('settings.manage')) return
  const [c, guide] = await Promise.all([
    http.get(`/companies/${auth.user.company_id}`).catch(() => null),
    http.get('/setup').catch(() => null),
  ])
  company.value = c?.data?.data ?? null
  setup.value = guide?.data?.data ?? null
})
</script>
