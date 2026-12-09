<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <h1 class="text-xl font-bold">Facturation</h1>
      <form class="flex items-center gap-2" @submit.prevent="generate">
        <label class="text-sm text-slate-600" for="g-period">Factures du mois</label>
        <input id="g-period" v-model="period" type="month" class="input w-auto" required>
        <button class="btn-secondary" :disabled="generating">{{ generating ? 'Génération…' : 'Générer' }}</button>
      </form>
      <form class="flex items-center gap-2" @submit.prevent="generateWeek">
        <label class="text-sm text-slate-600" for="g-week">Factures de la semaine</label>
        <input id="g-week" v-model="week" type="week" class="input w-auto" required>
        <button class="btn-secondary" :disabled="generating">Générer</button>
      </form>
    </div>

    <div v-if="totals" class="grid grid-cols-2 md:grid-cols-5 gap-3">
      <StatCard title="Revenu mensuel (hors essais)" :value="money(totals.mrr)" icon="📈" />
      <StatCard title="Abonnées · en essai" :value="`${totals.subscribed} · ${totals.on_trial}`" icon="🏢" />
      <StatCard title="Encaissé ce mois" :value="money(totals.collected)" icon="💰" />
      <StatCard title="Reste à encaisser" :value="money(totals.outstanding)" icon="🧾" />
      <StatCard title="Factures en retard" :value="totals.overdue_invoices" icon="⏰" />
    </div>

    <div class="flex flex-wrap gap-2">
      <select v-model="status" class="input w-auto" aria-label="Statut" @change="load">
        <option value="">Toutes les factures</option>
        <option value="open">À payer</option>
        <option value="overdue">En retard</option>
        <option value="paid">Payées</option>
        <option value="void">Annulées</option>
      </select>
    </div>

    <div class="card overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-slate-50 text-left text-slate-600">
          <tr>
            <th class="p-2">Facture</th><th class="p-2">Entreprise</th><th class="p-2">Période</th>
            <th class="p-2 text-right">Total</th><th class="p-2 text-right">Reste</th><th class="p-2">Échéance</th><th class="p-2">Statut</th><th class="p-2" />
          </tr>
        </thead>
        <tbody class="divide-y">
          <tr v-for="i in invoices" :key="i.id">
            <td class="p-2 font-mono"><RouterLink :to="`/console/factures/${i.id}`" class="text-blue-600">{{ i.number }}</RouterLink></td>
            <td class="p-2"><RouterLink :to="`/console/entreprises/${i.company?.id}`" class="hover:underline">{{ i.company?.name }}</RouterLink></td>
            <td class="p-2">{{ i.period_label || i.period }}</td>
            <td class="p-2 text-right">{{ money(i.total) }}</td>
            <td class="p-2 text-right font-semibold">{{ i.status === 'void' ? '—' : money(i.balance) }}</td>
            <td class="p-2">{{ date(i.due_at) }}</td>
            <td class="p-2"><InvoiceStatus :invoice="i" /></td>
            <td class="p-2 text-right whitespace-nowrap">
              <button v-if="i.status === 'open'" class="btn-primary !py-1" @click="openPay(i)">Encaisser</button>
              <button v-if="i.status === 'open' && !i.amount_paid" class="ml-1 text-xs text-red-600" @click="voidInvoice(i)">Annuler</button>
            </td>
          </tr>
          <tr v-if="loaded && !invoices.length"><td colspan="8" class="p-6 text-center text-slate-600">Aucune facture.</td></tr>
        </tbody>
      </table>
    </div>

    <form v-if="can('owner')" class="card p-4 space-y-3" @submit.prevent="saveSettings">
      <h2 class="font-semibold">Réglages des factures</h2>
      <div>
        <label class="label" for="s-issuer">Émetteur (première ligne : nom ; puis adresse, téléphone, RCCM…)</label>
        <textarea id="s-issuer" v-model="settings.invoice_issuer" class="input" rows="3" maxlength="1000" placeholder="Jibiat&#10;Abidjan, Cocody&#10;+225 07 00 00 00 00" />
      </div>
      <div>
        <label class="label" for="s-pay">Comment payer (affiché sur les factures et dans « Mon abonnement »)</label>
        <textarea id="s-pay" v-model="settings.payment_instructions" class="input" rows="3" maxlength="2000" placeholder="Orange Money : 07 00 00 00 00 (Jibiat)&#10;Wave : 05 00 00 00 00" />
      </div>
      <fieldset class="border rounded p-3 space-y-2">
        <legend class="text-sm font-medium px-1">💳 Tout prépayé</legend>
        <div class="grid gap-3 sm:grid-cols-3">
          <div><label class="label" for="s-grace">Délai de grâce (jours)</label><input id="s-grace" v-model.number="settings.prepaid.grace_days" type="number" min="0" max="60" class="input" required>
            <p class="text-xs text-slate-600 mt-1">Après l'échéance d'un abonnement impayé : ensuite, plus de nouvelles courses.</p></div>
          <div><label class="label" for="s-warn">Bandeau d'alerte (jours)</label><input id="s-warn" v-model.number="settings.prepaid.warning_days" type="number" min="0" max="30" class="input" required>
            <p class="text-xs text-slate-600 mt-1">Après l'échéance : bandeau rouge dans l'espace de l'entreprise.</p></div>
          <div><label class="label" for="s-pack">Pack de courses (courses)</label><input id="s-pack" v-model.number="settings.prepaid.orders_pack" type="number" min="1" class="input" required>
            <p class="text-xs text-slate-600 mt-1">Vendu au prix d'une course en plus de la formule.</p></div>
          <div><label class="label" for="s-notice">Facture avant le mois (jours)</label><input id="s-notice" v-model.number="settings.prepaid.notice_days" type="number" min="0" max="20" class="input" required></div>
          <div><label class="label" for="s-wnotice">Facture avant la semaine (jours)</label><input id="s-wnotice" v-model.number="settings.prepaid.weekly_notice_days" type="number" min="0" max="6" class="input" required></div>
        </div>
      </fieldset>
      <fieldset class="border rounded p-3 space-y-3">
        <legend class="text-sm font-medium px-1">🚀 À la course livrée</legend>
        <p class="text-sm text-slate-600">Tout le travail manuel est gratuit et sans limite ; le Pro se paie d'avance en packs de courses, une course retirée du solde à chaque livraison réussie. Le mode d'une entreprise déjà inscrite se change sur sa fiche.</p>
        <div class="grid gap-3 sm:grid-cols-3">
          <div>
            <label class="label" for="s-mode">Nouvelles entreprises</label>
            <select id="s-mode" v-model="settings.delivery.default_mode" class="input">
              <option value="subscription">Abonnement (formules)</option>
              <option value="delivery">À la course livrée</option>
            </select>
            <p class="text-xs text-slate-600 mt-1">Les entreprises déjà inscrites gardent leur mode.</p>
          </div>
          <div><label class="label" for="s-welcome">Courses Pro offertes au départ</label><input id="s-welcome" v-model.number="settings.delivery.welcome" type="number" min="0" class="input" required>
            <p class="text-xs text-slate-600 mt-1">Une seule fois par entreprise, avec autant d'actions Jibiat IA.</p></div>
          <div><label class="label" for="s-low">Alerte de solde bas (courses)</label><input id="s-low" v-model.number="settings.delivery.low" type="number" min="0" class="input" required></div>
        </div>
        <div class="space-y-2">
          <p class="label">Packs de courses Pro</p>
          <div v-for="(p, i) in settings.delivery.packs" :key="i" class="flex flex-wrap items-center gap-2 text-sm">
            <input v-model.number="p.deliveries" type="number" min="1" class="input w-28" required :aria-label="`Courses du pack ${i + 1}`">
            <span>courses pour</span>
            <input v-model.number="p.price" type="number" min="1" class="input w-32" required :aria-label="`Prix du pack ${i + 1}`">
            <span>F</span>
            <span v-if="p.deliveries > 0 && p.price > 0" class="text-slate-600">soit {{ Math.round(p.price / p.deliveries) }} F la course</span>
            <button v-if="settings.delivery.packs.length > 1" type="button" class="text-xs font-semibold text-red-700" @click="settings.delivery.packs.splice(i, 1)">Retirer</button>
          </div>
          <button v-if="settings.delivery.packs.length < 6" type="button" class="btn-secondary !py-1" @click="settings.delivery.packs.push({ deliveries: null, price: null })">Ajouter un pack</button>
        </div>
      </fieldset>
      <button class="btn-primary" :disabled="savingSettings">Enregistrer</button>
    </form>

    <Modal :open="pay.open" :title="`Encaisser ${pay.invoice?.number}`" @close="pay.open = false">
      <form class="space-y-3" @submit.prevent="savePayment">
        <p class="text-sm text-slate-600">{{ pay.invoice?.company?.name }} · reste à payer {{ money(pay.invoice?.balance) }}</p>
        <div class="grid grid-cols-2 gap-3">
          <div><label class="label" for="p-amount">Montant (F) *</label><input id="p-amount" v-model.number="pay.amount" type="number" min="1" :max="pay.invoice?.balance" class="input" required></div>
          <div><label class="label" for="p-date">Date *</label><input id="p-date" v-model="pay.paid_on" type="date" class="input" required></div>
          <div>
            <label class="label" for="p-method">Moyen *</label>
            <select id="p-method" v-model="pay.method" class="input">
              <option v-for="(label, key) in methods" :key="key" :value="key">{{ label }}</option>
            </select>
          </div>
          <div><label class="label" for="p-ref">Référence</label><input id="p-ref" v-model.trim="pay.reference" class="input" maxlength="100" placeholder="N° de transaction"></div>
        </div>
        <p v-if="pay.error" class="field-error">{{ pay.error }}</p>
        <button class="btn-primary w-full" :disabled="pay.saving">Enregistrer le paiement</button>
      </form>
    </Modal>
  </div>
</template>

<script setup>
import { onMounted, reactive, ref } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import InvoiceStatus from '../../components/InvoiceStatus.vue'
import Modal from '../../components/Modal.vue'
import StatCard from '../../components/StatCard.vue'
import { consoleCan } from '../../roles'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'
import { date, money, today } from '../../utils/format'
import { promptDialog } from '../../composables/useDialog'

const toasts = useToastStore()
const auth = useAuthStore()
const can = (group) => consoleCan(auth.role, group)
const invoices = ref([])
const totals = ref(null)
const methods = ref({})
const loaded = ref(false)
const status = ref('')
const period = ref('')
const week = ref('')
const generating = ref(false)
const settings = reactive({ invoice_issuer: '', payment_instructions: '', prepaid: {}, delivery: { default_mode: 'subscription', welcome: 0, low: 0, packs: [] } })
const applySettings = (d) => Object.assign(settings, {
  invoice_issuer: d.invoice_issuer || '', payment_instructions: d.payment_instructions || '', prepaid: { ...d.prepaid },
  delivery: { ...d.delivery, packs: d.delivery.packs.map((p) => ({ ...p })) },
})
const savingSettings = ref(false)
const pay = reactive({ open: false })

async function load() {
  const { data } = await http.get('/console/invoices', { params: { status: status.value || undefined } })
  invoices.value = data.data
  totals.value = data.meta.totals
  methods.value = data.meta.methods
  if (!period.value) period.value = data.meta.previous_period
  loaded.value = true
}

// Entreprises facturées à la semaine (faites aussi automatiquement chaque lundi)
async function generateWeek() {
  generating.value = true
  try {
    const { data } = await http.post('/console/invoices/generate', { period: week.value })
    toasts.success(`${data.data.created} facture(s) créée(s) pour la semaine ${week.value}.`)
    await load()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    generating.value = false
  }
}

async function generate() {
  generating.value = true
  try {
    const { data } = await http.post('/console/invoices/generate', { period: period.value })
    toasts.success(`${data.data.created} facture(s) créée(s) pour ${period.value}.`)
    await load()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    generating.value = false
  }
}

function openPay(invoice) {
  Object.assign(pay, { open: true, invoice, amount: invoice.balance, paid_on: today(), method: 'mobile_money', reference: '', error: '', saving: false })
}

async function savePayment() {
  pay.saving = true
  pay.error = ''
  try {
    await http.post(`/console/invoices/${pay.invoice.id}/payments`, {
      amount: pay.amount, paid_on: pay.paid_on, method: pay.method, reference: pay.reference || null,
    })
    pay.open = false
    toasts.success('Paiement enregistré.')
    await load()
  } catch (e) {
    pay.error = apiErrorMessage(e)
  } finally {
    pay.saving = false
  }
}

async function voidInvoice(invoice) {
  const reason = await promptDialog(`Annuler la facture ${invoice.number} ? Motif (facultatif) :`)
  if (reason === null) return
  try {
    await http.post(`/console/invoices/${invoice.id}/void`, { reason: reason || null })
    toasts.success('Facture annulée.')
    await load()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

async function saveSettings() {
  savingSettings.value = true
  try {
    const { data } = await http.put('/console/settings', { invoice_issuer: settings.invoice_issuer || null, payment_instructions: settings.payment_instructions || null, prepaid: settings.prepaid, delivery: settings.delivery })
    applySettings(data.data)
    toasts.success('Réglages enregistrés.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    savingSettings.value = false
  }
}

onMounted(async () => {
  await load()
  const { data } = await http.get('/console/settings')
  applySettings(data.data)
})
</script>
