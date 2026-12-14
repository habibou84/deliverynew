<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h1 class="text-xl font-bold">WhatsApp de Jibiat</h1>
      <span v-if="state" :class="['rounded-full px-2 py-0.5 text-xs font-medium', STATUS[state.status]?.[1]]">
        {{ STATUS[state.status]?.[0] }}<template v-if="state.status === 'connected'"> · {{ state.channel === 'official' ? 'connexion officielle' : 'QR code' }}</template>
      </span>
    </div>

    <!-- Deux onglets : les conversations d'abord (téléphone), les réglages de connexion à part -->
    <div class="flex gap-2 border-b" role="tablist" aria-label="WhatsApp de Jibiat">
      <button
        v-for="t in TABS" :key="t.id" type="button" role="tab" :aria-selected="tab === t.id"
        :class="['-mb-px min-h-11 border-b-2 px-4 text-sm font-semibold', tab === t.id ? 'border-slate-900 text-slate-900' : 'border-transparent text-slate-600 hover:text-slate-900']"
        @click="tab = t.id"
      >
        {{ t.label }}
        <span v-if="t.id === 'messages' && state?.unread" class="ml-1 rounded-full bg-red-600 px-2 text-xs font-semibold text-white">{{ state.unread }}</span>
      </button>
    </div>

    <div v-show="tab === 'connexion'" class="space-y-4">
    <!-- Connexion officielle (API Cloud de Meta) : en un clic (fenêtre de Meta) ou saisie à la main -->
    <section v-if="state && can('owner')" class="card p-4 space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <h2 class="font-semibold">Connexion officielle (Meta)</h2>
        <span v-if="state.official" :class="['rounded-full px-2 py-0.5 text-xs font-medium', OFFICIAL[state.official.status]?.[1] || 'bg-slate-100 text-slate-700']">{{ OFFICIAL[state.official.status]?.[0] || state.official.status }}</span>
      </div>
      <p class="text-sm text-slate-600">
        Le numéro de Jibiat sur l'API WhatsApp Business de Meta. Une fois vérifiée, elle est utilisée en priorité pour la messagerie
        de la console et les codes de vérification ; le QR code reste en secours.
      </p>
      <p v-if="state.official?.live" class="text-sm text-emerald-800">
        ✅ Numéro <strong>{{ state.official.display_phone }}</strong><span v-if="state.official.verified_name"> ({{ state.official.verified_name }})</span> vérifié par Meta<span v-if="state.official.quality_rating"> · qualité {{ QUALITY[state.official.quality_rating] || state.official.quality_rating }}</span>.
        <span v-if="!state.official.webhook_subscribed" class="text-amber-700">Abonnement aux messages reçus à vérifier.</span>
      </p>
      <p v-if="state.official?.error" class="rounded-lg bg-red-50 p-3 text-sm text-red-800">{{ state.official.error }}</p>
      <!-- Numéro enregistré (vérifié ou en erreur) : vérification et déconnexion toujours visibles -->
      <div v-if="state.official" class="flex flex-wrap gap-2">
        <button type="button" class="btn-secondary" :disabled="busy" @click="verifyOfficial">Vérifier auprès de Meta</button>
        <button type="button" class="btn-secondary text-red-700" :disabled="busy" @click="removeOfficial">Déconnecter ce numéro</button>
      </div>
      <p v-if="signupError" class="rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert">{{ signupError }}</p>
      <p v-if="tokenExpiry" :class="['rounded-lg p-3 text-sm', tokenExpiry.soon ? 'bg-amber-50 text-amber-800' : 'bg-slate-50 text-slate-700']">
        Accès Meta valable jusqu'au {{ tokenExpiry.date }} : reconnectez le numéro en un clic avant cette date.
      </p>

      <!-- Bouton « Connecter WhatsApp » : la fenêtre de Meta s'ouvre sur jibiat.com (seule adresse déclarée chez Facebook) -->
      <div class="flex flex-wrap items-center gap-3 rounded-xl bg-emerald-50 p-3 ring-1 ring-emerald-200">
        <button type="button" class="btn-success" :disabled="busy || signingUp || !state.signup_available" @click="oneClick">
          {{ signingUp ? 'Ouverture de Facebook…' : (state.official?.live ? 'Reconnecter WhatsApp en un clic' : 'Connecter WhatsApp en un clic') }}
        </button>
        <p class="flex-1 text-xs text-emerald-900">
          <template v-if="state.signup_available">
            Connectez-vous à Facebook, choisissez le compte WhatsApp Business de Jibiat et son numéro : identifiants, jeton,
            abonnement aux messages et modèles sont réglés tout seuls.
          </template>
          <template v-else>
            Pas encore disponible : renseignez l'application Meta sur le serveur (WHATSAPP_APP_ID, WHATSAPP_APP_SECRET,
            WHATSAPP_SIGNUP_CONFIG_ID), ou utilisez la saisie à la main ci-dessous.
          </template>
        </p>
      </div>

      <details :open="!state.signup_available || (!!state.official && state.official.connected_via !== 'embedded_signup')">
        <summary class="cursor-pointer text-sm font-medium text-slate-700">Saisie à la main (jeton d'un utilisateur système)</summary>
      <form class="mt-3 grid gap-3 md:grid-cols-2" @submit.prevent="saveOfficial">
        <div>
          <label class="label" for="wa-phone">Numéro WhatsApp</label>
          <input id="wa-phone" v-model="official.display_phone" class="input" inputmode="tel" placeholder="+225 07 00 00 00 00">
        </div>
        <div>
          <label class="label" for="wa-pnid">Identifiant du numéro (Phone number ID)</label>
          <input id="wa-pnid" v-model="official.phone_number_id" class="input font-mono" inputmode="numeric" required>
        </div>
        <div>
          <label class="label" for="wa-waba">Identifiant du compte WhatsApp Business (WABA ID)</label>
          <input id="wa-waba" v-model="official.waba_id" class="input font-mono" inputmode="numeric" required>
        </div>
        <div>
          <label class="label" for="wa-token">Jeton d'accès permanent</label>
          <input id="wa-token" v-model="official.access_token" class="input font-mono" type="password" autocomplete="off" :required="!state.official?.has_token" :placeholder="state.official?.has_token ? 'Jeton enregistré : laisser vide pour le garder' : 'Jeton d\'un utilisateur système'">
        </div>
        <div class="md:col-span-2 flex flex-wrap gap-2">
          <button class="btn-primary" :disabled="busy">Enregistrer et vérifier</button>
        </div>
      </form>
      <details class="text-xs text-slate-600">
        <summary class="cursor-pointer font-medium">Où trouver ces informations ?</summary>
        <ol class="mt-2 list-decimal space-y-1 pl-5">
          <li>Meta Business Suite › WhatsApp Manager : l'identifiant du numéro et celui du compte WhatsApp Business.</li>
          <li>Paramètres de l'entreprise › Utilisateurs système : créez un jeton sans expiration avec les autorisations whatsapp_business_management et whatsapp_business_messaging.</li>
          <li>Dans l'application Meta, webhook WhatsApp : <code class="break-all">{{ state.webhook_url }}</code> (champ « messages »).</li>
        </ol>
      </details>
      </details>

      <!-- Modèles du numéro officiel : messages que Jibiat envoie en premier -->
      <div v-if="state.official" class="space-y-2 border-t pt-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h3 class="text-sm font-semibold">Modèles de messages du numéro de Jibiat</h3>
          <div class="flex flex-wrap gap-2">
            <button type="button" class="btn-secondary text-sm" :disabled="busy || !state.official.live" @click="templatesCall('submit')">Soumettre les modèles</button>
            <button type="button" class="btn-secondary text-sm" :disabled="busy || !state.official.live" @click="templatesCall('sync')">Actualiser l'état</button>
          </div>
        </div>
        <p class="text-xs text-slate-600">
          Au-delà de 24 heures après le dernier message d'une personne, WhatsApp n'accepte que des modèles approuvés par Meta.
          Ils partent d'eux-mêmes chez Meta à la vérification du numéro ; sans modèle approuvé, Jibiat envoie le texte libre.
        </p>
        <ul class="divide-y rounded-lg border">
          <li v-for="t in state.templates" :key="t.name" class="flex flex-wrap items-start justify-between gap-2 p-3">
            <div class="min-w-0 flex-1">
              <p class="text-sm font-medium">{{ t.description }}</p>
              <p class="mt-0.5 text-xs text-slate-600"><code>{{ t.name }}</code> · {{ t.category === 'authentication' ? 'authentification' : 'utilitaire' }}</p>
              <p class="mt-1 text-xs text-slate-600">{{ t.body }}</p>
              <p v-if="t.rejected_reason" class="mt-1 text-xs text-red-700">Refusé : {{ t.rejected_reason }}</p>
            </div>
            <span :class="['shrink-0 rounded-full px-2 py-0.5 text-xs font-medium', TEMPLATE[t.status]?.[1] || 'bg-slate-100 text-slate-700']">{{ TEMPLATE[t.status]?.[0] || t.status }}</span>
          </li>
        </ul>
      </div>
    </section>

    <!-- Connexion du numéro de Jibiat par QR code (secours de la connexion officielle) -->
    <section v-if="state && can('owner') && state.qr_state.status !== 'connected'" class="card p-4 space-y-3">
      <h2 class="font-semibold">Connexion par QR code<span v-if="state.channel === 'official'" class="font-normal text-slate-600"> (secours)</span></h2>
      <p class="text-sm text-slate-600">
        Reliez le numéro WhatsApp de Jibiat comme WhatsApp Web : les messages des entreprises et des prospects arrivent ici,
        et vous leur répondez depuis la console, avec ce numéro.
      </p>
      <p class="rounded-lg bg-amber-50 p-3 text-xs text-amber-900">
        Connexion non officielle : gardez des échanges normaux (pas d'envois en masse), et le téléphone allumé avec Internet.
      </p>
      <div v-if="state.qr" class="flex flex-wrap items-start gap-4">
        <img :src="state.qr" alt="QR code WhatsApp à scanner" class="h-64 w-64 rounded-lg border bg-white p-2">
        <ol class="list-decimal space-y-1 pl-5 text-sm text-slate-700">
          <li>Sur le téléphone du numéro de Jibiat, ouvrez WhatsApp.</li>
          <li>Touchez ⋮ (ou Réglages), puis « Appareils connectés ».</li>
          <li>Touchez « Connecter un appareil » et scannez ce QR code.</li>
        </ol>
      </div>
      <p v-if="state.qr_state.error" class="text-sm text-amber-700">{{ state.qr_state.error }}</p>
      <button v-if="!state.qr" type="button" class="btn-success" :disabled="busy || !state.available" @click="connect">
        {{ state.qr_state.status === 'disconnected' ? 'Reconnecter par QR code' : 'Afficher le QR code' }}
      </button>
      <p v-if="!state.available" class="text-xs text-slate-600">Le service WhatsApp n'est pas encore installé sur le serveur.</p>
    </section>

    <p v-else-if="state && state.qr_state.status === 'connected'" class="text-sm text-slate-600">
      ✅ Numéro <strong>{{ state.qr_state.phone }}</strong><span v-if="state.qr_state.name"> ({{ state.qr_state.name }})</span> relié par QR code<span v-if="state.channel === 'official'"> (secours)</span>.
      <button v-if="can('owner')" type="button" class="ml-2 text-red-700 underline" :disabled="busy" @click="disconnect">Déconnecter</button>
    </p>

    <!-- SMS : coût à surveiller, secours à n'activer qu'en connaissance de cause -->
    <section v-if="state?.sms && can('owner')" class="card flex flex-wrap items-center justify-between gap-3 p-4 text-sm">
      <div>
        <p class="font-semibold">SMS envoyés (payants)</p>
        <p class="text-slate-600">
          Ce mois : <strong>{{ state.sms.month }}</strong> · mois dernier : {{ state.sms.last_month }}.
          <span v-if="!state.sms.ready" class="text-amber-700">Les SMS sont simulés sur ce serveur (aucun envoi réel).</span>
          <span v-else-if="state.status === 'connected'">Avec le numéro relié, les inscriptions et connexions passent par WhatsApp : aucun SMS, sauf si le secours est activé.</span>
          <span v-else class="text-amber-700">Sans numéro WhatsApp relié, chaque vérification de numéro part par SMS.</span>
        </p>
      </div>
      <label class="flex items-center gap-2">
        <input type="checkbox" class="h-4 w-4 rounded border-slate-300" :checked="state.sms.fallback" :disabled="busy" @change="setSmsFallback($event.target.checked)">
        <span>Proposer aussi le SMS quand WhatsApp est possible</span>
      </label>
    </section>
    </div>

    <!-- Messagerie -->
    <div v-show="tab === 'messages'" class="space-y-4">
    <p v-if="state && state.status !== 'connected'" class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
      Aucun numéro relié : les messages n'arrivent pas encore.
      <button type="button" class="font-semibold underline" @click="tab = 'connexion'">Relier le numéro</button>
    </p>

    <!-- Notifications de ce téléphone (ou de cet ordinateur) : un message reçu sonne, console fermée -->
    <div v-if="push.checked && push.serverEnabled" class="card flex flex-wrap items-center justify-between gap-3 p-3 text-sm">
      <div class="min-w-0 flex-1">
        <p class="font-semibold">Notifications sur cet appareil</p>
        <p class="text-slate-600">{{ pushStatus }}</p>
        <p v-if="push.error" class="text-red-700">{{ push.error }}</p>
      </div>
      <button v-if="push.subscribed" type="button" class="btn-secondary min-h-11" :disabled="testing" @click="sendTest">{{ testing ? 'Envoi…' : 'Essai' }}</button>
      <button
        v-if="push.supported && push.permission !== 'denied'" type="button" :class="[push.subscribed ? 'btn-secondary' : 'btn-primary', 'min-h-11']"
        :disabled="push.busy" @click="push.subscribed ? disablePush() : enablePush()"
      >
        {{ push.subscribed ? 'Désactiver' : 'Activer' }}
      </button>
    </div>

    <!-- Téléphone : la liste, puis la conversation sur tout l'écran (retour par la flèche) ; ordinateur : côte à côte -->
    <div class="grid gap-4 md:grid-cols-[18rem_1fr]">
      <aside :class="['card flex-col overflow-hidden md:flex md:max-h-[70vh]', thread ? 'hidden' : 'flex']">
        <div class="space-y-2 border-b p-2">
          <input v-model="search" class="input" placeholder="Rechercher (nom, numéro, entreprise)" @input="loadConversations">
          <form class="flex gap-1" @submit.prevent="openNumber">
            <input v-model="newPhone" class="input" placeholder="Écrire à un numéro" inputmode="tel">
            <button class="btn-secondary min-h-11 min-w-11 px-2" :disabled="!newPhone.trim()" aria-label="Écrire à ce numéro" title="Écrire à ce numéro">＋</button>
          </form>
        </div>
        <ul class="flex-1 divide-y overflow-y-auto">
          <li v-for="c in conversations" :key="c.id">
            <button type="button" :class="['w-full px-3 py-3 text-left hover:bg-slate-50 md:py-2', currentId === c.id ? 'bg-slate-100' : '']" @click="openConversation(c.id)">
              <span class="flex items-center justify-between gap-2">
                <span class="truncate font-medium">{{ c.company?.name || c.name || c.phone }}</span>
                <span v-if="c.unread" class="rounded-full bg-emerald-700 px-2 text-sm font-semibold text-white md:px-1.5 md:text-xs">{{ c.unread }}</span>
              </span>
              <span :class="['block truncate text-sm md:text-xs', c.unread ? 'font-semibold text-slate-900' : 'text-slate-600']">{{ c.last_message || c.phone }}</span>
            </button>
          </li>
          <li v-if="!conversations.length" class="p-3 text-sm text-slate-600">Aucune conversation pour l'instant.</li>
        </ul>
      </aside>

      <section :class="['card flex-col overflow-hidden md:flex md:h-auto md:max-h-[70vh]', thread ? 'flex max-md:fixed max-md:inset-0 max-md:z-50 max-md:rounded-none max-md:border-0' : 'hidden']">
        <template v-if="thread">
          <header class="flex items-start gap-2 border-b p-3">
            <button type="button" class="-ml-1 flex min-h-11 min-w-11 items-center justify-center rounded-lg text-xl hover:bg-slate-100 md:hidden" aria-label="Retour aux conversations" @click="closeConversation">←</button>
            <div class="min-w-0">
            <p class="truncate font-medium">{{ thread.conversation.company?.name || thread.conversation.name || thread.conversation.phone }}</p>
            <p class="text-sm text-slate-600 md:text-xs">
              {{ thread.conversation.phone }}
              <RouterLink v-if="thread.conversation.company" :to="`/console/entreprises/${thread.conversation.company.id}`" class="ml-2 underline">fiche de l'entreprise</RouterLink>
              <a :href="`https://wa.me/${thread.conversation.phone.replace(/\D/g, '')}`" target="_blank" rel="noopener" class="ml-2 underline">ouvrir dans WhatsApp</a>
            </p>
            </div>
          </header>
          <div ref="scroller" class="flex-1 space-y-2 overflow-y-auto bg-slate-50 p-3">
            <div v-for="m in thread.messages" :key="m.id" :class="['flex', m.direction === 'out' ? 'justify-end' : 'justify-start']">
              <div :class="['max-w-[85%] whitespace-pre-wrap break-words rounded-lg px-3 py-2 text-base shadow-sm md:max-w-[80%] md:text-sm', m.direction === 'out' ? 'bg-emerald-100' : 'bg-white']">
                {{ m.body }}
                <span class="mt-1 block text-right text-xs text-slate-600">
                  {{ m.by ? m.by + ' · ' : '' }}{{ dateTime(m.at) }}{{ m.direction === 'out' ? ' · ' + (SENT[m.status] || m.status) : '' }}
                </span>
                <span v-if="m.error" class="block text-xs text-red-700">{{ m.error }}</span>
              </div>
            </div>
          </div>
          <form class="flex items-end gap-2 border-t p-2" @submit.prevent="send">
            <textarea v-model="reply" class="input min-h-[2.75rem]" rows="2" maxlength="4000" placeholder="Votre réponse…" @keydown.enter.exact.prevent="reply.trim() && !sending && send()" />
            <button class="btn-primary min-h-11" :disabled="sending || !reply.trim() || state?.status !== 'connected'">Envoyer</button>
          </form>
        </template>
        <p v-else class="p-6 text-sm text-slate-600">Choisissez une conversation.</p>
      </section>
    </div>
    </div>
  </div>
</template>

<script setup>
import { computed, nextTick, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { consoleCan } from '../../roles'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'
import { dateTime } from '../../utils/format'
import { confirmDialog } from '../../composables/useDialog'
import { disablePush, enablePush, initPush, needsInstallFirst, push, testPush } from '../../composables/usePush'

/**
 * Console › WhatsApp : numéro de Jibiat (connexion officielle de Meta en un clic ou saisie à la main, ou QR code), conversations avec les entreprises et les prospects,
 * réponses depuis la console. Tout se rafraîchit toutes les cinq secondes.
 */
const toasts = useToastStore()
const auth = useAuthStore()
const can = (group) => consoleCan(auth.role, group)
const state = ref(null)
const conversations = ref([])
const thread = ref(null)
const currentId = ref(null)
const search = ref('')
const newPhone = ref('')
const reply = ref('')
const busy = ref(false)
const sending = ref(false)
const scroller = ref(null)
let timer = null
const route = useRoute()
const router = useRouter()
const TABS = [{ id: 'messages', label: 'Messages' }, { id: 'connexion', label: 'Connexion' }]
const tab = ref('messages')
const testing = ref(false)

const pushStatus = computed(() => {
  if (!push.supported) return needsInstallFirst() ? 'Installez d\'abord la console sur l\'écran d\'accueil (Partager → Sur l\'écran d\'accueil).' : 'Ce navigateur ne gère pas les notifications.'
  if (push.permission === 'denied') return 'Bloquées : autorisez les notifications dans les réglages du navigateur pour ce site.'
  return push.subscribed ? 'Activées : chaque message reçu sonne ici, même console fermée.' : 'Désactivées : vous ne voyez les messages qu\'en ouvrant la console.'
})

async function sendTest() {
  testing.value = true
  try {
    await testPush()
    toasts.success('Notification envoyée : elle arrive dans quelques secondes.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    testing.value = false
  }
}

const STATUS = {
  none: ['Non relié', 'bg-slate-100 text-slate-700'],
  pending: ['QR code à scanner', 'bg-amber-100 text-amber-800'],
  connected: ['Connecté', 'bg-emerald-100 text-emerald-800'],
  disconnected: ['Déconnecté', 'bg-red-100 text-red-800'],
}
const OFFICIAL = {
  pending: ['À vérifier', 'bg-amber-100 text-amber-800'],
  connected: ['Vérifiée par Meta', 'bg-emerald-100 text-emerald-800'],
  error: ['Erreur', 'bg-red-100 text-red-800'],
}
const QUALITY = { green: 'bonne', yellow: 'moyenne', red: 'faible' }
const TEMPLATE = {
  none: ['Pas encore soumis', 'bg-slate-100 text-slate-700'],
  pending: ['En validation', 'bg-amber-100 text-amber-800'],
  approved: ['Approuvé', 'bg-emerald-100 text-emerald-800'],
  rejected: ['Refusé', 'bg-red-100 text-red-800'],
  paused: ['En pause', 'bg-amber-100 text-amber-800'],
  disabled: ['Désactivé', 'bg-red-100 text-red-800'],
}
const official = reactive({ display_phone: '', phone_number_id: '', waba_id: '', access_token: '' })
let officialFilled = false
const signingUp = ref(false)
const signupError = ref('')
// Jeton remis par la fenêtre de Meta (60 jours), sauf si l'utilisateur système de Jibiat a pris le relais
const tokenExpiry = computed(() => {
  const at = state.value?.official?.token_expires_at
  if (!at) return null
  const date = new Date(at)
  return { date: date.toLocaleDateString('fr-FR'), soon: date - Date.now() < 14 * 86400000 }
})
const SENT = { queued: 'en attente', sent: 'envoyé', delivered: 'reçu', read: 'lu', failed: 'échec' }

// Bouton « Connecter WhatsApp » : la page de connexion de jibiat.com s'ouvre dans le même onglet et revient ici
// avec le résultat dans le fragment de l'adresse (#whatsapp=connecte, ou #whatsapp=erreur&message=…)
async function oneClick() {
  signupError.value = ''
  signingUp.value = true
  try {
    const { data } = await http.post('/console/whatsapp/signup-ticket')
    window.location.assign(data.data.url)
  } catch (e) {
    signupError.value = apiErrorMessage(e, 'Connexion à WhatsApp impossible.')
    signingUp.value = false
  }
}

function takeSignupResult() {
  const params = new URLSearchParams(window.location.hash.slice(1))
  if (!params.has('whatsapp')) return
  window.history.replaceState(null, '', window.location.pathname + window.location.search)
  if (params.get('whatsapp') === 'connecte') toasts.success('WhatsApp de Jibiat connecté : les modèles de messages sont envoyés à Meta pour approbation.')
  else if (params.get('message')) signupError.value = params.get('message')
}

async function loadState() {
  state.value = (await http.get('/console/whatsapp')).data.data
  // Formulaire rempli une seule fois (pas à chaque rafraîchissement, pour ne pas effacer la saisie)
  if (!officialFilled) {
    const o = state.value.official
    Object.assign(official, { display_phone: o?.display_phone || '', phone_number_id: o?.phone_number_id || '', waba_id: o?.waba_id || '', access_token: '' })
    officialFilled = true
  }
}

async function officialCall(request, done) {
  busy.value = true
  try {
    state.value = (await request()).data.data
    official.access_token = ''
    const o = state.value.official
    if (o?.live) toasts.success(done)
    else if (o?.error) toasts.error(o.error)
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

const saveOfficial = () => officialCall(() => http.put('/console/whatsapp/official', { ...official, access_token: official.access_token || null }), 'Connexion officielle vérifiée.')
const verifyOfficial = () => officialCall(() => http.post('/console/whatsapp/official/verify'), 'Connexion officielle vérifiée.')

async function removeOfficial() {
  if (!await confirmDialog('Déconnecter ce numéro de Jibiat ? La console repassera par le QR code s\'il est relié. Le numéro reste chez Meta : supprimez-le aussi dans WhatsApp Manager si vous ne l\'utilisez plus avec l\'API.')) return
  await officialCall(() => http.delete('/console/whatsapp/official'), '')
  if (!state.value.official) toasts.success('Numéro déconnecté de Jibiat.')
  Object.assign(official, { display_phone: '', phone_number_id: '', waba_id: '', access_token: '' })
}

async function templatesCall(action) {
  busy.value = true
  try {
    const { data } = await http.post(`/console/whatsapp/templates/${action}`)
    state.value = data.data
    const failed = Object.entries(data.results || {}).filter(([, r]) => r !== 'ok')
    if (failed.length) toasts.error(`${failed.length} modèle(s) non soumis : ${failed[0][1]}`)
    else toasts.success(action === 'submit' ? 'Modèles envoyés à Meta pour validation.' : 'État des modèles actualisé.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

async function loadConversations() {
  conversations.value = (await http.get('/console/whatsapp/conversations', { params: { q: search.value || undefined } })).data.data
}

async function openConversation(id, scroll = true) {
  currentId.value = id
  const count = thread.value?.messages.length
  thread.value = (await http.get(`/console/whatsapp/conversations/${id}`)).data.data
  const c = conversations.value.find((x) => x.id === id)
  if (c) c.unread = 0
  if (scroll || thread.value.messages.length !== count) {
    await nextTick()
    if (scroller.value) scroller.value.scrollTop = scroller.value.scrollHeight
  }
}

// Téléphone : retour à la liste des conversations
function closeConversation() {
  currentId.value = null
  thread.value = null
  if (route.query.conversation) router.replace({ query: {} })
}

// Conversation désignée dans l'adresse (notification touchée sur le téléphone, cloche de la console)
async function openFromAddress() {
  const id = Number(route.query.conversation)
  if (!id) return
  tab.value = 'messages'
  try {
    await openConversation(id)
  } catch {
    closeConversation()
  }
}
watch(() => route.query.conversation, openFromAddress)

async function openNumber() {
  try {
    const { data } = await http.post('/console/whatsapp/conversations', { phone: newPhone.value })
    newPhone.value = ''
    await loadConversations()
    await openConversation(data.data.id)
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

async function send() {
  sending.value = true
  try {
    const { data } = await http.post(`/console/whatsapp/conversations/${currentId.value}/messages`, { body: reply.value })
    if (data.data.status === 'failed') toasts.error(data.data.error || 'Message non envoyé.')
    reply.value = ''
    await openConversation(currentId.value)
    await loadConversations()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    sending.value = false
  }
}

async function connect() {
  busy.value = true
  try {
    state.value = (await http.post('/console/whatsapp/connect')).data.data
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

async function disconnect() {
  if (!await confirmDialog('Déconnecter le numéro de Jibiat ? Les messages n\'arriveront plus dans la console.')) return
  busy.value = true
  try {
    state.value = (await http.delete('/console/whatsapp/connect')).data.data
  } finally {
    busy.value = false
  }
}

async function setSmsFallback(on) {
  if (on && !await confirmDialog('Chaque SMS coûte. Proposer le SMS même quand WhatsApp est possible ?')) {
    await loadState()
    return
  }
  busy.value = true
  try {
    state.value = (await http.put('/console/whatsapp/sms', { fallback: on })).data.data
    toasts.success(on ? 'SMS proposé en secours.' : 'SMS réservé aux numéros sans WhatsApp.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
    await loadState()
  } finally {
    busy.value = false
  }
}

async function tick() {
  try {
    await Promise.all([loadState(), loadConversations()])
    if (currentId.value) await openConversation(currentId.value, false)
  } catch {
    // réseau passager : nouvel essai au prochain tour
  }
}

onMounted(async () => {
  takeSignupResult()
  initPush()
  await tick()
  // Propriétaire sans numéro relié : la connexion d'abord
  if (state.value && state.value.status !== 'connected' && can('owner') && !route.query.conversation) tab.value = 'connexion'
  await openFromAddress()
  timer = setInterval(tick, 5000)
})
onUnmounted(() => clearInterval(timer))
</script>
