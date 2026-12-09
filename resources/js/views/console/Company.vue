<template>
  <div v-if="company" class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <div>
        <RouterLink to="/console/entreprises" class="text-sm text-blue-600">← Entreprises</RouterLink>
        <h1 class="text-xl font-bold">{{ company.name }}</h1>
        <a :href="company.url" target="_blank" rel="noopener" class="text-sm text-blue-600">{{ company.url.replace(/^https?:\/\//, '') }}</a>
        <p v-if="company.custom_domain_status === 'pending'" class="mt-1 max-w-xl rounded bg-amber-50 px-3 py-2 text-xs text-amber-900">
          Domaine <strong>{{ company.custom_domain }}</strong> en attente. Côté serveur : le nom d'hôte doit exister dans Cloudflare
          (Custom Hostnames, automatique si le jeton Cloudflare est configuré) et dans le site ISPConfig de l'application
          (<code>ServerAlias {{ company.custom_domain }}</code>). Voir docs/PLATEFORME.md.
        </p>
      </div>
      <div class="flex items-center gap-2">
        <span :class="['rounded-full px-3 py-1 text-sm font-medium', active ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700']">
          {{ active ? 'Active' : 'Suspendue' }}
        </span>
        <button v-if="can('owner')" :class="active ? 'btn-danger' : 'btn-success'" @click="toggleStatus">{{ active ? 'Suspendre' : 'Réactiver' }}</button>
      </div>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
      <StatCard title="Marchands" :value="company.merchants_count" icon="🏪" />
      <StatCard title="Livreurs" :value="company.couriers_count" icon="🛵" />
      <StatCard title="Courses ce mois" :value="company.orders_month_count" icon="📦" />
      <StatCard title="Courses au total" :value="company.orders_total_count" icon="📊" />
    </div>

    <!-- Onglets de la fiche : l'onglet ouvert est gardé dans l'adresse -->
    <div class="flex gap-1 overflow-x-auto border-b border-slate-200 text-sm" role="tablist">
      <button
        v-for="t in tabs" :key="t.key" type="button" role="tab" :aria-selected="tab === t.key"
        :class="['whitespace-nowrap border-b-2 px-3 py-2', tab === t.key ? 'border-blue-600 font-semibold text-blue-700' : 'border-transparent text-slate-600 hover:text-slate-900']"
        @click="openTab(t.key)"
      >{{ t.label }}</button>
    </div>

    <div class="grid lg:grid-cols-2 gap-4">
      <!-- Informations -->
      <form v-if="tab === 'resume'" class="card p-4 space-y-3" @submit.prevent="save">
        <h2 class="font-semibold">Informations</h2>
        <!-- Modifications : Propriétaire seulement (le serveur refuse aussi) -->
        <fieldset :disabled="!can('owner')" class="space-y-3">
        <div><label class="label" for="e-name">Nom</label><input id="e-name" v-model.trim="edit.name" class="input" required></div>
        <div>
          <label class="label" for="e-slug">Adresse</label>
          <div class="flex items-center rounded-lg border border-slate-300 focus-within:ring-2 focus-within:ring-blue-500">
            <input id="e-slug" v-model.trim="edit.slug" class="flex-1 min-w-0 bg-transparent px-3 py-2 focus:outline-none" required minlength="3" maxlength="40">
            <span v-if="domain" class="pr-3 text-sm text-slate-600 whitespace-nowrap">.{{ domain }}</span>
          </div>
          <p v-if="edit.slug !== company.slug" class="text-xs text-amber-700 mt-1">
            ⚠ L'ancienne adresse cessera de fonctionner : liens de suivi déjà envoyés, boutiques partagées et applications installées.
          </p>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div><label class="label" for="e-phone">Téléphone</label><input id="e-phone" v-model.trim="edit.phone" class="input"></div>
          <div><label class="label" for="e-email">E-mail</label><input id="e-email" v-model.trim="edit.email" type="email" class="input"></div>
        </div>
        <div><label class="label" for="e-tz">Fuseau horaire</label><input id="e-tz" v-model.trim="edit.timezone" class="input" placeholder="Africa/Abidjan"></div>
        <p v-if="editError" class="field-error">{{ editError }}</p>
        <button v-if="can('owner')" class="btn-primary" :disabled="saving">Enregistrer</button>
        </fieldset>
      </form>

      <!-- Abonnement : formule, essai, consommation du mois -->
      <div v-if="tab === 'abonnement'" class="card p-4 space-y-3 lg:col-span-2">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="font-semibold">🧾 Abonnement</h2>
          <div class="flex items-center gap-2 text-sm">
            <label for="s-mode" class="text-slate-600">Facturation</label>
            <select id="s-mode" :value="company.billing_mode" class="input w-auto" :disabled="!can('accounting')" @change="changeMode($event.target.value)">
              <option value="subscription">Abonnement (formule)</option>
              <option value="delivery">À la course livrée</option>
            </select>
          </div>
        </div>

        <!-- À la course livrée : solde de courses Pro -->
        <div v-if="company.billing_mode === 'delivery'" class="space-y-3 text-sm">
          <p class="text-slate-600">Travail manuel gratuit et sans limite. Pro payé d'avance en packs de courses, une course retirée du solde à chaque livraison réussie. La formule ci-dessous est gardée pour un retour à l'abonnement.</p>
          <div class="grid gap-3 sm:grid-cols-4">
            <div class="rounded-lg bg-slate-50 p-3"><p class="text-slate-600">Solde Pro</p><p :class="['text-xl font-bold', pro.credits <= 0 ? 'text-red-700' : '']">{{ pro.credits }}</p></div>
            <div class="rounded-lg bg-slate-50 p-3"><p class="text-slate-600">Pro</p><p class="text-xl font-bold">{{ !pro.enabled ? 'Éteint' : pro.active ? 'En service' : 'À l\'arrêt' }}</p></div>
            <div class="rounded-lg bg-slate-50 p-3"><p class="text-slate-600">Livrées ce mois-ci</p><p class="text-xl font-bold">{{ pro.billed_this_month }}</p></div>
            <div class="rounded-lg bg-slate-50 p-3"><p class="text-slate-600">Actions Jibiat IA</p><p class="text-xl font-bold">{{ pro.ai_credits }}</p></div>
          </div>
          <form v-if="can('accounting')" class="flex flex-wrap items-end gap-2" @submit.prevent="grantPro">
            <div><label class="label" for="s-grant">Offrir des courses Pro</label><input id="s-grant" v-model.number="grant" type="number" min="1" class="input w-32" required></div>
            <button class="btn-secondary" :disabled="granting">Ajouter au solde</button>
          </form>
        </div>

        <div :class="['grid md:grid-cols-2 gap-6', company.billing_mode === 'delivery' ? 'opacity-60' : '']">
          <div class="space-y-3">
            <SubscriptionSummary :summary="company.subscription" />
            <div v-if="company.subscription.plan" class="text-sm">
              <label class="label" for="s-cycle">Rythme de facturation</label>
              <select id="s-cycle" :value="company.subscription.billing_period.next_cycle ?? company.subscription.billing_period.cycle" class="input w-auto" :disabled="!can('accounting')" @change="changeCycle($event.target.value)">
                <option value="monthly">Au mois</option>
                <option value="weekly">À la semaine</option>
              </select>
              <p v-if="company.subscription.billing_period.next_cycle" class="mt-1 text-xs text-amber-700">Changement le lundi {{ company.subscription.billing_period.next_cycle_from }}.</p>
            </div>
          </div>
          <form v-if="can('owner')" class="space-y-3" @submit.prevent="saveSubscription">
            <div>
              <label class="label" for="s-plan">Formule</label>
              <select id="s-plan" v-model="sub.plan_id" class="input">
                <option value="unlimited">Illimité (aucune limite, aucune facture)</option>
                <option value="choose">Sans formule : l'entreprise choisit elle-même</option>
                <option v-for="p in plans" :key="p.id" :value="p.id" :disabled="!p.is_active && p.id !== company.plan?.id">
                  {{ p.name }} · {{ money(p.price_monthly) }} / mois{{ p.is_active ? '' : ' (retirée)' }}
                </option>
              </select>
              <p v-if="sub.plan_id === 'choose'" class="mt-1 text-xs text-amber-700">L'entreprise ne peut plus créer de courses tant qu'elle n'a pas choisi sa formule dans « Mon abonnement ».</p>
            </div>
            <div v-if="typeof sub.plan_id === 'number'">
              <label class="label" for="s-trial">Fin de l'essai gratuit</label>
              <input id="s-trial" v-model="sub.trial_ends_at" type="date" class="input">
              <p class="text-xs text-slate-600 mt-1">Vide : pas d'essai. Date incluse ; la facturation commence le lendemain.</p>
            </div>
            <p v-if="subError" class="field-error">{{ subError }}</p>
            <button class="btn-primary" :disabled="subSaving">Enregistrer</button>
          </form>
        </div>
        <div class="border-t pt-3">
          <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
            <h3 class="font-medium">Factures</h3>
            <span v-if="company.billing.amount_due" class="text-sm">
              Reste à payer : <strong>{{ money(company.billing.amount_due) }}</strong>
              <span v-if="company.billing.state === 'restricted'" class="ml-1 rounded-full bg-red-100 px-2 py-0.5 text-xs text-red-700">courses suspendues</span>
            </span>
          </div>
          <table v-if="company.invoices.length" class="w-full text-sm">
            <tbody class="divide-y">
              <tr v-for="i in company.invoices" :key="i.id">
                <td class="py-1 font-mono"><RouterLink :to="`/console/factures/${i.id}`" class="text-blue-600">{{ i.number }}</RouterLink></td>
                <td class="py-1">{{ i.period_label || i.period }}</td>
                <td class="py-1 text-right">{{ money(i.total) }}</td>
                <td class="py-1 text-right">{{ i.status === 'void' ? '—' : money(i.balance) }}</td>
                <td class="py-1 text-right"><InvoiceStatus :invoice="i" /></td>
              </tr>
            </tbody>
          </table>
          <p v-else class="text-sm text-slate-600">Aucune facture. Les factures sont créées le 1er de chaque mois pour le mois écoulé (Facturation).</p>
        </div>
      </div>

      <!-- Fonctionnalités : ce que l'entreprise a le droit d'utiliser, et les décisions de Jibiat -->
      <CompanyFeatures v-if="tab === 'fonctionnalites'" :company="company" class="lg:col-span-2" />

      <!-- Cartes Membre Premium Jibiat Marchand offertes par l'entreprise -->
      <div v-if="tab === 'abonnement' && company.premium" class="card p-4 space-y-2">
        <h2 class="font-semibold">💎 Cartes Premium Jibiat Marchand</h2>
        <p class="text-sm">{{ company.premium.used }} offerte(s) sur {{ company.premium.effective_quota }} · {{ company.premium.auto ? 'carte automatique activée' : 'offertes à la main' }}</p>
        <label v-if="can('owner')" class="flex flex-wrap items-center gap-2 text-sm">Nombre de cartes de cette entreprise
          <input v-model="premiumQuota" type="number" min="0" class="input w-24" placeholder="Console">
          <button type="button" class="btn-secondary" @click="savePremiumQuota">Enregistrer</button>
          <span class="w-full text-xs text-slate-600">Vide : le nombre réglé dans Cartes Premium.</span>
        </label>
      </div>

      <!-- Connexion WhatsApp par QR code (non officielle) : à autoriser entreprise par entreprise -->
      <div v-if="tab === 'fonctionnalites' && company.whatsapp_qr" class="card p-4 space-y-2">
        <h2 class="font-semibold">📱 WhatsApp par QR code</h2>
        <label class="flex items-start gap-2 text-sm">
          <input type="checkbox" class="mt-0.5 h-4 w-4" :checked="company.whatsapp_qr.enabled" :disabled="!can('support') || qrSaving" @change="toggleQr($event.target.checked)">
          <span>
            Autoriser la connexion par QR code
            <span class="block text-xs text-slate-600">
              Connexion non officielle, comme WhatsApp Web. Éteinte : l'entreprise ne voit que le bouton officiel « Connecter WhatsApp ».
            </span>
          </span>
        </label>
        <p v-if="company.whatsapp_qr.status === 'connected'" class="text-xs text-slate-600">Numéro relié par QR code : {{ company.whatsapp_qr.phone }}</p>
      </div>

      <!-- Mise en route de l'entreprise : pour l'accompagner au démarrage -->
      <div v-if="tab === 'resume' && company.setup" class="card p-4 space-y-3">
        <h2 class="font-semibold">🧭 Mise en route</h2>
        <p class="text-sm">
          {{ company.setup.ready ? 'Étapes essentielles faites.' : `Étapes essentielles : ${company.setup.essentials.done} sur ${company.setup.essentials.total}.` }}
          Conseillées : {{ company.setup.recommended.done }} sur {{ company.setup.recommended.total }}.
        </p>
        <ul class="text-sm space-y-1">
          <li v-for="st in company.setup.steps" :key="st.key" :class="st.status === 'done' ? 'text-slate-600' : ''">
            {{ st.status === 'done' ? '✅' : (st.status === 'partial' ? '🟠' : '⭕') }} {{ st.title }}<span v-if="!st.essential" class="text-xs text-slate-600"> · conseillée</span>
            <span v-if="st.status !== 'done'" class="block pl-6 text-xs text-slate-600">{{ st.lines.join(' ') }}</span>
          </li>
        </ul>
        <div v-if="company.setup.health.length" class="border-t pt-3 space-y-1">
          <h3 class="text-sm font-medium">Bilan de santé</h3>
          <p v-for="h in company.setup.health" :key="h.text" :class="['text-sm', h.level === 'alert' ? 'text-red-700' : 'text-amber-800']">{{ h.level === 'alert' ? '🔴' : '🟠' }} {{ h.text }}</p>
        </div>
      </div>

      <!-- Assistance : Propriétaire et Support -->
      <div v-if="tab === 'assistance' && can('support')" class="card p-4 space-y-3 lg:col-span-2">
        <h2 class="font-semibold">🛟 Assistance</h2>
        <p class="text-sm text-slate-600">
          Ouvre l'espace de l'entreprise avec le compte d'un membre de son équipe, pour une heure. Un bandeau rouge le signale
          pendant toute la session, et chaque ouverture est enregistrée ci-dessous.
        </p>
        <div>
          <label class="label" for="s-user">Compte utilisé</label>
          <SearchSelect
            id="s-user" v-model="support.user_id" placeholder="Le premier administrateur" :empty-value="null"
            :options="company.staff.map((u) => ({ value: u.id, label: u.name, hint: `${ROLES[u.role] || u.role}${u.status !== 'active' ? ' (suspendu)' : ''}`, search: u.phone, disabled: u.status !== 'active' }))"
          />
        </div>
        <div><label class="label" for="s-reason">Motif (obligatoire)</label><input id="s-reason" v-model.trim="support.reason" class="input" maxlength="255" placeholder="Ex. : réglage des tarifs à la demande du gérant"></div>
        <p v-if="supportError" class="field-error">{{ supportError }}</p>
        <button class="btn-secondary" :disabled="!active || opening" @click="openSupport">{{ opening ? 'Ouverture…' : 'Ouvrir son espace' }}</button>

        <div v-if="company.support_sessions.length" class="border-t pt-3">
          <h3 class="text-sm font-medium mb-1">Dernières sessions</h3>
          <ul class="text-xs text-slate-600 space-y-1">
            <li v-for="s in company.support_sessions" :key="s.id">
              {{ dateTime(s.created_at) }} · {{ s.opened_by }} → {{ s.user }}<span v-if="s.reason"> · {{ s.reason }}</span>
              <button v-if="s.open" type="button" class="ml-1 text-red-600 underline" @click="closeSupport(s)">Fermer maintenant</button>
            </li>
          </ul>
        </div>
      </div>
    </div>
  </div>
  <p v-else class="text-slate-600">Chargement…</p>
</template>

<script setup>
import SearchSelect from '../../components/SearchSelect.vue'
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import StatCard from '../../components/StatCard.vue'
import CompanyFeatures from '../../components/console/CompanyFeatures.vue'
import InvoiceStatus from '../../components/InvoiceStatus.vue'
import SubscriptionSummary from '../../components/SubscriptionSummary.vue'
import { consoleCan } from '../../roles'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'
import { dateTime, money } from '../../utils/format'
import { confirmDialog } from '../../composables/useDialog'

const ROLES = { admin: 'Administrateur', dispatcher: 'Dispatch', cashier: 'Caisse', hub_agent: 'Entrepôt' }

const route = useRoute()
const router = useRouter()
const toasts = useToastStore()
const auth = useAuthStore()
const can = (group) => consoleCan(auth.role, group)
const company = ref(null)
const domain = ref(null)
const edit = reactive({})
const editError = ref('')
const saving = ref(false)
const support = reactive({ user_id: null, reason: '' })
const supportError = ref('')
const opening = ref(false)
const plans = ref([])
const sub = reactive({ plan_id: null, trial_ends_at: '' })
const subError = ref('')
const subSaving = ref(false)

const active = computed(() => company.value?.status === 'active')

// Onglets : Assistance pour le Propriétaire et le Support, Journal pour le Propriétaire (il ouvre le journal filtré)
const TABS = [
  { key: 'resume', label: 'Résumé' },
  { key: 'abonnement', label: 'Abonnement et factures' },
  { key: 'fonctionnalites', label: 'Fonctionnalités' },
  { key: 'assistance', label: 'Assistance', group: 'support' },
  { key: 'journal', label: 'Journal', group: 'owner' },
]
const tabs = computed(() => TABS.filter((t) => !t.group || can(t.group)))
const tab = computed(() => (tabs.value.some((t) => t.key === route.query.onglet) ? route.query.onglet : 'resume'))

function openTab(key) {
  if (key === 'journal') {
    router.push({ path: '/console/journal', query: { company: company.value.id } })
    return
  }
  router.replace({ query: key === 'resume' ? {} : { onglet: key } })
}
const premiumQuota = ref('')

async function savePremiumQuota() {
  try {
    const quota = premiumQuota.value === '' || premiumQuota.value === null ? null : Number(premiumQuota.value)
    const { data } = await http.put(`/console/premium/companies/${company.value.id}`, { quota })
    company.value.premium = { ...company.value.premium, ...data.data }
    toasts.success('Nombre de cartes enregistré.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

const qrSaving = ref(false)

async function toggleQr(enabled) {
  const linked = company.value.whatsapp_qr.status === 'connected'
  if (!enabled && linked && !await confirmDialog(`Le numéro ${company.value.whatsapp_qr.phone} relié par QR code sera déconnecté. Continuer ?`)) {
    await load()
    return
  }
  qrSaving.value = true
  try {
    company.value = (await http.put(`/console/companies/${company.value.id}/whatsapp-qr`, { enabled })).data.data
    toasts.success(enabled ? 'Connexion par QR code autorisée.' : 'Connexion par QR code éteinte.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
    await load()
  } finally {
    qrSaving.value = false
  }
}

async function load() {
  company.value = (await http.get(`/console/companies/${route.params.id}`)).data.data
  domain.value = company.value.domain
  premiumQuota.value = company.value.premium?.quota ?? ''
  Object.assign(sub, { plan_id: company.value.plan?.id ?? (company.value.must_choose_plan ? 'choose' : 'unlimited'), trial_ends_at: company.value.trial_ends_at || '' })
  Object.assign(edit, {
    name: company.value.name, slug: company.value.slug, phone: company.value.phone || '',
    email: company.value.email || '', timezone: company.value.timezone || 'Africa/Abidjan',
  })
}

// Mode de facturation : abonnement ou à la course livrée, à partir d'aujourd'hui (réversible)
const pro = computed(() => company.value?.subscription?.pro ?? {})
const grant = ref(null)
const granting = ref(false)

async function changeMode(mode) {
  const question = mode === 'delivery'
    ? `Passer ${company.value.name} à la course livrée ? Dès aujourd'hui : plus de facture d'abonnement, plus de limite de courses ni de livreurs, et le Pro payé en packs de courses. Les courses de bienvenue sont offertes si elles ne l'ont jamais été.`
    : `Repasser ${company.value.name} à l'abonnement ? Sa formule reprend, facturée à partir d'aujourd'hui. Son solde Pro est gardé.`
  if (!await confirmDialog(question)) {
    await load()
    return
  }
  try {
    company.value = (await http.put(`/console/companies/${company.value.id}/billing-mode`, { billing_mode: mode })).data.data
    toasts.success('Mode de facturation enregistré.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
    await load()
  }
}

async function grantPro() {
  if (!await confirmDialog(`Offrir ${grant.value} course(s) Pro à ${company.value.name} ?`)) return
  granting.value = true
  try {
    company.value = (await http.post(`/console/companies/${company.value.id}/pro-credits`, { deliveries: grant.value })).data.data
    grant.value = null
    toasts.success('Courses ajoutées au solde.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    granting.value = false
  }
}

async function changeCycle(cycle) {
  if (!await confirmDialog(`Facturer ${company.value.name} ${cycle === 'weekly' ? 'chaque semaine' : 'chaque mois'} ? Le changement s'applique à la prochaine période.`)) {
    await load()
    return
  }
  try {
    company.value = (await http.put(`/console/companies/${company.value.id}/billing-cycle`, { billing_cycle: cycle })).data.data
    toasts.success('Rythme de facturation enregistré.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
    await load()
  }
}

async function save() {
  saving.value = true
  editError.value = ''
  try {
    // L'adresse n'est envoyée que si elle change
    const payload = { name: edit.name, phone: edit.phone || null, email: edit.email || null, timezone: edit.timezone }
    if (edit.slug !== company.value.slug) {
      if (!await confirmDialog(`Changer l'adresse de ${company.value.name} en « ${edit.slug} » ? L'ancienne adresse ne marchera plus : prévenez ses équipes, marchands et livreurs.`)) return
      payload.slug = edit.slug
    }
    await http.patch(`/companies/${company.value.id}`, payload)
    await load()
    toasts.success('Entreprise enregistrée.')
  } catch (e) {
    editError.value = apiErrorMessage(e)
  } finally {
    saving.value = false
  }
}

async function saveSubscription() {
  if (!await confirmDialog(`Enregistrer la formule et la fin d'essai de ${company.value.name} ? Ses prochaines factures en dépendent.`)) return
  subSaving.value = true
  subError.value = ''
  try {
    const hasPlan = typeof sub.plan_id === 'number'
    await http.patch(`/companies/${company.value.id}`, { plan_id: hasPlan ? sub.plan_id : null, must_choose_plan: sub.plan_id === 'choose', trial_ends_at: hasPlan ? (sub.trial_ends_at || null) : null })
    await load()
    toasts.success('Abonnement enregistré.')
  } catch (e) {
    subError.value = apiErrorMessage(e)
  } finally {
    subSaving.value = false
  }
}

async function toggleStatus() {
  const next = active.value ? 'suspended' : 'active'
  if (next === 'suspended' && !await confirmDialog(`Suspendre ${company.value.name} ? Ses équipes, marchands et livreurs ne pourront plus se connecter, et son adresse affichera « service suspendu ».`)) return
  try {
    await http.patch(`/companies/${company.value.id}`, { status: next })
    await load()
    toasts.success(next === 'active' ? 'Entreprise réactivée.' : 'Entreprise suspendue.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

async function closeSupport(session) {
  try {
    await http.delete(`/console/companies/${company.value.id}/support-sessions/${session.id}`)
    session.open = false
    toasts.success('Session d\'assistance fermée.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

async function openSupport() {
  opening.value = true
  supportError.value = ''
  // Fenêtre ouverte tout de suite (sinon bloquée comme fenêtre surgissante), puis dirigée vers l'espace
  const win = window.open('', '_blank')
  try {
    const { data } = await http.post(`/console/companies/${company.value.id}/support-session`, { user_id: support.user_id, reason: support.reason })
    if (win) win.location.href = data.data.url
    else window.location.href = data.data.url
    support.reason = ''
    await load()
  } catch (e) {
    win?.close()
    supportError.value = apiErrorMessage(e)
  } finally {
    opening.value = false
  }
}

onMounted(async () => {
  await load()
  plans.value = (await http.get('/console/plans')).data.data
})
</script>
