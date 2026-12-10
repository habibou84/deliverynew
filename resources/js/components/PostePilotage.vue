<template>
  <!-- Poste de pilotage (équipe du dispatch) : la journée, ce qui attend une décision (4 familles), où sont les colis -->
  <div class="mx-auto max-w-6xl space-y-8">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="text-2xl font-bold">Poste de pilotage <span class="font-medium text-slate-600">· {{ todayLong }}</span></h1>
      <span
        v-if="deliveryDay?.rules"
        :class="['inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-sm font-semibold', deliveryDay.closed ? 'border-attention-bordure bg-attention-fond text-attention' : 'border-succes-bordure bg-succes-fond text-succes']"
      >
        <Icone :nom="deliveryDay.closed ? 'jour-ferme' : 'jour-ouvert'" taille="petite" />
        {{ deliveryDay.closed ? 'Journée fermée' : 'Journée ouverte' }}
        <span class="font-medium">
          <template v-if="deliveryDay.closed">· nouvelles courses pour demain</template>
          <template v-else-if="deliveryDay.cutoff_time">· jusqu'à {{ deliveryDay.cutoff_time }}</template>
        </span>
      </span>
    </div>

    <!-- Conseil : rouvrir ou fermer la journée, en une ligne tant qu'on ne l'ouvre pas -->
    <DayAdvice :advice="advice" compact @changed="refresh" />

    <!-- 1. La journée : un grand chiffre et trois repères -->
    <section aria-labelledby="la-journee">
      <h2 id="la-journee" class="mb-3 text-xs font-bold uppercase tracking-wider text-slate-600">La journée</h2>
      <div class="card flex flex-wrap items-center gap-x-12 gap-y-6 px-6 py-6 sm:px-8 sm:py-7">
        <div class="min-w-[16rem] flex-1">
          <p class="text-4xl font-extrabold tabular-nums tracking-tight sm:text-5xl">
            {{ report?.counts.delivered ?? '—' }}
            <span class="text-lg font-medium tracking-normal text-slate-600">
              livrée{{ (report?.counts.delivered || 0) > 1 ? 's' : '' }}<template v-if="report?.counts.planned"> sur {{ report.counts.planned }} · {{ rate }} %</template>
            </span>
          </p>
          <div v-if="report?.counts.planned" class="mt-4 h-2.5 rounded-full bg-slate-200" role="progressbar" :aria-valuenow="rate" aria-valuemin="0" aria-valuemax="100" aria-label="Courses livrées">
            <div class="h-2.5 rounded-full bg-emerald-700" :style="{ width: `${Math.min(rate, 100)}%` }" />
          </div>
        </div>
        <div class="flex flex-wrap gap-x-10 gap-y-4">
          <div>
            <p class="text-sm text-slate-600">En cours</p>
            <p class="text-2xl font-bold tabular-nums">{{ inProgress }}</p>
          </div>
          <div>
            <p class="text-sm text-slate-600">Échecs</p>
            <p class="text-2xl font-bold tabular-nums">{{ day.failed || 0 }}</p>
          </div>
          <div v-if="activity?.totals.estimated_end">
            <p class="text-sm text-slate-600">Fin estimée</p>
            <p class="text-2xl font-bold tabular-nums">{{ hour(activity.totals.estimated_end) }}</p>
            <p v-if="activity.totals.late_end && activity.depot_closes_at" class="text-sm font-medium text-amber-800">
              {{ activity.totals.late_end }} livreur{{ activity.totals.late_end > 1 ? 's' : '' }} après {{ activity.depot_closes_at }}
            </p>
          </div>
        </div>
      </div>
    </section>

    <!-- 2. À traiter : quatre familles ; une famille à plusieurs sujets s'ouvre dessous, sinon elle mène droit à sa file -->
    <section aria-labelledby="a-traiter">
      <h2 id="a-traiter" class="mb-3 text-xs font-bold uppercase tracking-wider text-slate-600">À traiter</h2>
      <div class="grid gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-4">
        <component
          :is="f.single ? RouterLink : 'button'"
          v-for="f in families" :key="f.key"
          v-bind="f.single ? { to: f.single.to } : { type: 'button', 'aria-expanded': f.count ? opened === f.key : undefined, disabled: !f.count }"
          :class="[
            'card relative flex items-center gap-4 px-5 py-4 text-left transition sm:flex-col sm:items-start sm:gap-1.5 sm:px-6 sm:py-5',
            f.urgent ? 'border-critique-bordure shadow-[inset_4px_0_0_var(--color-critique-plein)]' : '',
            f.count ? 'hover:border-slate-400' : '',
            opened === f.key ? 'ring-2 ring-[var(--admin-color,#0f172a)]' : '',
          ]"
          @click="!f.single && f.count && (opened = opened === f.key ? null : f.key)"
        >
          <span class="order-2 min-w-0 flex-1 sm:order-none sm:flex-none">
            <span class="block text-base font-semibold">{{ f.title }}</span>
            <span class="block text-sm text-slate-600 sm:hidden">{{ f.count ? f.detail : f.calm }}</span>
          </span>
          <span v-if="f.count" :class="['order-1 w-12 shrink-0 text-center text-3xl font-extrabold tabular-nums sm:order-none sm:w-auto sm:text-4xl', f.urgent ? 'text-critique' : '']">{{ f.count }}</span>
          <span v-else class="order-1 flex w-12 shrink-0 items-center justify-center gap-1.5 text-succes sm:order-none sm:w-auto sm:py-1.5 sm:text-lg sm:font-bold">
            <Icone nom="livre" /> <span class="hidden sm:inline">Rien à signaler</span>
          </span>
          <span class="hidden min-h-11 text-sm text-slate-600 sm:block">{{ f.count ? f.detail : f.calm }}</span>
          <span v-if="f.urgent" class="order-3 inline-flex shrink-0 items-center gap-1 rounded-full border border-critique-bordure bg-critique-fond px-2 py-0.5 text-xs font-bold text-critique sm:absolute sm:right-4 sm:top-4">
            <Icone nom="urgent" taille="petite" /> Urgent
          </span>
          <span v-if="f.count" :class="['hidden sm:mt-2 sm:inline-flex', f.urgent ? 'btn-primary' : 'btn-secondary']">{{ f.single ? f.single.action : (opened === f.key ? 'Fermer' : 'Voir le détail') }}</span>
        </component>
      </div>

      <!-- Détail de la famille ouverte -->
      <div v-if="openFamily" class="card mt-4 overflow-hidden">
        <p class="border-b border-slate-200 px-5 py-3 font-semibold">{{ openFamily.title }}</p>
        <ul class="divide-y divide-slate-100">
          <li v-for="t in openFamily.items" :key="t.key" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3">
            <span :class="['w-9 text-right text-xl font-bold tabular-nums', t.urgent ? 'text-critique' : '']">{{ t.count }}</span>
            <div class="min-w-[12rem] flex-1">
              <p class="font-semibold">{{ t.title }}</p>
              <p v-if="t.sub" class="text-sm text-slate-600">{{ t.sub }}</p>
            </div>
            <RouterLink :to="t.to" class="btn-secondary">{{ t.action }}</RouterLink>
          </li>
        </ul>
      </div>

      <!-- Date dépassée depuis plus de 2 jours : hors des familles, une mention discrète -->
      <RouterLink v-if="overdueOld" to="/admin/courses/en-retard?age=old" class="mt-3 block px-1 text-sm text-slate-600 hover:text-slate-900">
        {{ overdueOld }} course{{ overdueOld > 1 ? 's' : '' }} non traitée{{ overdueOld > 1 ? 's' : '' }} depuis plus de 2 jours
        <span class="font-medium text-blue-700">· Voir</span>
      </RouterLink>
    </section>

    <!-- 3. Où sont les colis : le flux du jour en quatre étapes -->
    <section aria-labelledby="flux">
      <h2 id="flux" class="mb-3 text-xs font-bold uppercase tracking-wider text-slate-600">
        Où sont les colis <span class="ml-1 hidden text-sm font-medium normal-case tracking-normal text-slate-500 sm:inline">un clic ouvre les courses de l'étape</span>
      </h2>
      <div class="card px-4 py-4 sm:px-7 sm:py-6">
        <div class="grid grid-cols-2 gap-2.5 lg:grid-cols-[1fr_auto_1fr_auto_1fr_auto_1fr] lg:items-stretch">
          <template v-for="(s, i) in stages" :key="s.label">
            <Icone v-if="i" nom="ouvrir" class="hidden self-center text-slate-400 lg:block" aria-hidden="true" />
            <div :class="['rounded-xl px-4 py-3.5', s.done ? 'bg-succes-fond' : 'bg-fond-discret']">
              <p class="text-sm font-semibold text-slate-600">{{ s.label }}</p>
              <component :is="s.to ? RouterLink : 'p'" v-bind="s.to ? { to: s.to } : {}" :class="['block text-3xl font-extrabold tabular-nums', s.done ? 'text-succes' : '', s.to ? 'hover:underline' : '']">{{ s.count }}</component>
              <p class="text-sm text-slate-600">
                <template v-for="(p, j) in s.parts" :key="p.label">
                  <template v-if="j"> · </template>
                  <RouterLink :to="p.to" :class="['hover:underline', p.alert ? 'font-semibold text-critique' : '']">{{ p.text }}</RouterLink>
                </template>
              </p>
            </div>
          </template>
        </div>
        <p v-if="day.to_return" class="mt-4 border-t border-slate-200 pt-3.5 text-sm text-slate-600">
          {{ day.to_return }} colis à retourner aux e-commerçants ·
          <RouterLink to="/admin/retours" class="font-semibold text-blue-700 hover:underline">Voir les retours</RouterLink>
        </p>
      </div>
    </section>

    <!-- Le reste, en une ligne : argent, point à partager, autre période -->
    <div class="space-y-3 px-1 text-sm text-slate-600">
      <div class="flex flex-wrap items-baseline gap-x-8 gap-y-2">
        <RouterLink v-if="report?.money" to="/admin/caisse?tab=cash" class="hover:text-slate-900">
          Encaissé chez les clients : <b class="tabular-nums text-slate-900">{{ money(report.money.collected) }}</b>
          <template v-if="report.money.with_couriers"> · dont {{ money(report.money.with_couriers) }} chez {{ report.money.couriers_holding }} livreur{{ report.money.couriers_holding > 1 ? 's' : '' }}</template>
        </RouterLink>
        <span class="sm:ml-auto">
          <button v-if="report" type="button" class="font-semibold text-blue-700 hover:underline" @click="share">Envoyer le point sur WhatsApp</button>
          · mis à jour à {{ updatedAt }}
        </span>
      </div>
      <details :open="choice !== 'today'">
        <summary class="cursor-pointer font-medium hover:text-slate-900">Point d'une autre période</summary>
        <div class="mt-3 space-y-3">
          <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Période du point">
            <button
              v-for="p in PERIODS" :key="p.value" type="button"
              :class="['min-h-9 rounded-full px-3 ring-1', choice === p.value ? 'bg-[var(--admin-color,#0f172a)] font-semibold text-white ring-transparent' : 'bg-white text-slate-900 ring-slate-400 hover:bg-slate-50']"
              :aria-pressed="choice === p.value" @click="choice = p.value"
            >{{ p.label }}</button>
            <template v-if="choice === 'other'">
              <input v-model="custom.from" type="date" class="input w-auto" aria-label="Du">
              <input v-model="custom.to" type="date" class="input w-auto" aria-label="Au">
            </template>
          </div>
          <DayPoint v-if="choice !== 'today'" :from="range.from" :to="range.to" detailed />
        </div>
      </details>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import http from '../bootstrap/axios'
import DayAdvice from './DayAdvice.vue'
import DayPoint from './DayPoint.vue'
import Icone from './ui/Icone.vue'
import { useDispatchCountStore } from '../stores/dispatchCounts'
import { useFieldReportStore } from '../stores/fieldReports'
import { useHeldParcelStore } from '../stores/heldParcels'
import { orderListChanges } from '../composables/useRealtime'
import { refreshWhenVisible, visible as screenVisible } from '../composables/useVisibleRefresh'
import { money, waitDuration } from '../utils/format'

/**
 * Poste de pilotage de l'équipe (charte Jibiat livraison) : trois blocs aérés, lus de haut en bas.
 * 1. La journée (livrées sur prévues et trois repères) ; 2. « À traiter » en quatre familles (demandes des clients,
 * à assigner, à décider, sur le terrain), le détail s'ouvrant au clic ; 3. le flux du jour en quatre étapes.
 * Chaque chiffre n'apparaît qu'une fois à l'action et une fois dans le flux.
 */
const dispatchCounts = useDispatchCountStore()
const fieldReports = useFieldReportStore()
const heldParcels = useHeldParcelStore()

const iso = (d) => d.toLocaleDateString('sv-SE')
const todayIso = iso(new Date())
const shift = (days) => { const d = new Date(); d.setDate(d.getDate() + days); return iso(d) }
const todayLong = new Date().toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })
const hour = (value) => new Date(value).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }).replace(':', ' h ')

const report = ref(null)
const activity = ref(null)
const deliveryDay = ref(null)
const advice = ref(null)
const updatedAt = ref('')

const counts = computed(() => dispatchCounts.counts)
const day = computed(() => (dispatchCounts.dayCounts?.date === todayIso ? dispatchCounts.dayCounts : {}))
const exc = computed(() => counts.value.exceptions || {})
const rate = computed(() => (report.value?.counts.planned ? Math.round((report.value.counts.delivered_planned / report.value.counts.planned) * 100) : 0))
// Courses non traitées depuis plus de 2 jours : hors de la file « À régler »
const overdueOld = computed(() => counts.value.overdue?.old?.untreated || 0)
const watched = computed(() => (activity.value?.data || []).filter((c) => c.flags?.length))
const queue = (q) => ({ path: '/admin/courses', query: { queue: q } })

const plural = (n, one, many) => `${n} ${n > 1 ? many : one}`

// Courses du jour encore en route : ramassage et livraison
const inProgress = computed(() => {
  const d = day.value
  return (d.pickup_unassigned || 0) + (d.to_pickup || 0) + (d.to_prepare || 0) + (d.delivery_unassigned || 0) + (d.delivery_assigned || 0) + (d.on_the_way || 0)
})

// « À traiter » : quatre familles ; dans chacune, seulement les sujets qui ont un nombre
const families = computed(() => {
  const c = counts.value
  const d = day.value
  const late = c.late || {}
  const pickupWait = c.waiting?.pickup?.oldest_minutes || 0
  const deliveryWait = c.waiting?.delivery?.oldest_minutes || 0
  const cutoff = c.cutoff?.passed && c.cutoff.count ? `toujours sans livreur après ${c.cutoff.time} : risque de ne pas être livrées aujourd'hui` : ''
  const waitSub = (n, wait, oldest) => [n ? `${plural(n, 'attend', 'attendent')} depuis trop longtemps` : '', n && wait ? `${oldest} depuis ${waitDuration(wait)}` : '', cutoff].filter(Boolean).join(' · ')
  const noPickup = Math.max(d.pickup_unassigned || 0, late.pickup || 0)
  const noDelivery = Math.max(d.delivery_unassigned || 0, late.delivery || 0)
  const held = heldParcels.counts.overdue || 0
  const reports = fieldReports.open.total || 0
  const names = watched.value.slice(0, 3).map((w) => w.name).join(', ') + (watched.value.length > 3 ? '…' : '')
  const totals = activity.value?.totals

  return [
    {
      key: 'clients', title: 'Demandes des clients', calm: 'aucune demande en attente',
      items: [
        { key: 'confirm', count: d.to_confirm || 0, short: ['nouvelle course', 'nouvelles courses'], title: 'Nouvelles courses à valider', sub: 'reçues des e-commerçants', action: 'Valider', to: queue('to_confirm') },
        { key: 'change', count: c.change_requests || 0, short: ['modification', 'modifications'], title: 'Modifications à valider', sub: 'prix ou livraison changés par l\'e-commerçant', action: 'Voir', to: queue('change_requests') },
        { key: 'cancel', count: c.cancellation_requests || 0, short: ['annulation', 'annulations'], title: 'Annulations demandées', sub: 'à accepter ou refuser', action: 'Décider', to: '/admin/courses/annulations' },
      ],
    },
    {
      key: 'assign', title: 'À assigner', calm: 'toutes les courses du jour ont un livreur',
      items: [
        { key: 'pickup', count: noPickup, short: ['sans ramasseur', 'sans ramasseur'], title: 'Courses sans ramasseur', sub: waitSub(late.pickup || 0, pickupWait, 'la plus ancienne'), urgent: !!(late.pickup || cutoff), action: 'Assigner', to: queue('pickup_unassigned') },
        { key: 'delivery', count: noDelivery, short: ['sans livreur', 'sans livreur'], title: 'Colis sans livreur', sub: waitSub(late.delivery || 0, deliveryWait, 'le plus ancien'), urgent: !!(late.delivery || cutoff), action: 'Assigner', to: queue('delivery_unassigned') },
      ],
    },
    {
      key: 'decide', title: 'À décider', calm: 'aucune décision en attente',
      items: [
        // Date dépassée (hier, avant-hier) : reporter ou annuler passe avant toute assignation
        { key: 'reschedule', count: c.overdue?.recent?.untreated || 0, short: ['course à reporter', 'courses à reporter'], title: 'Courses à reporter ou annuler', sub: 'date de livraison dépassée depuis hier ou avant-hier', urgent: true, action: 'Reporter / annuler', to: '/admin/courses/en-retard?age=recent' },
        { key: 'code', count: exc.value.code_to_verify || 0, short: ['code à vérifier', 'codes à vérifier'], title: 'Codes à vérifier', sub: 'livrées hors connexion avec un code faux', urgent: true, action: 'Vérifier', to: queue('code_to_verify') },
        { key: 'failed', count: exc.value.to_decide || 0, short: ['échec sans suite', 'échecs sans suite'], title: 'Échecs de livraison sans suite', sub: 'relivrer, retourner ou remettre en stock', action: 'Décider', to: queue('to_decide') },
      ],
    },
    {
      key: 'field', title: 'Sur le terrain', calm: totals ? `${plural(totals.active, 'livreur actif', 'livreurs actifs')} sur ${totals.couriers}` : '',
      // Le chiffre de la famille : les livreurs à surveiller (leurs remontées et colis gardés en font partie)
      count: watched.value.length || held + reports,
      items: [
        { key: 'watched', count: watched.value.length, short: ['livreur à surveiller', 'livreurs à surveiller'], title: 'Livreurs à surveiller', sub: names, action: 'Voir l\'activité', to: '/admin/activite' },
        { key: 'reports', count: reports, short: ['remontée', 'remontées'], title: 'Remontées terrain', sub: 'signalées par les livreurs, pas encore traitées', action: 'Ouvrir', to: '/admin/activite/remontees' },
        { key: 'held', count: held, short: ['colis gardé trop longtemps', 'colis gardés trop longtemps'], title: 'Colis gardés trop longtemps par un livreur', sub: 'à faire rapporter ou livrer', action: 'Voir', to: '/admin/activite/colis' },
      ],
    },
  ].map((f) => {
    const items = f.items.filter((t) => t.count > 0)
    return {
      ...f,
      items,
      count: f.count ?? items.reduce((sum, t) => sum + t.count, 0),
      urgent: items.some((t) => t.urgent),
      detail: items.map((t) => `${t.count} ${t.short[t.count > 1 ? 1 : 0]}`).join(' · '),
      // Un seul sujet : la carte mène droit à sa file
      single: items.length === 1 ? items[0] : null,
    }
  })
})

// Famille ouverte sous les cartes (refermée d'elle-même quand elle n'a plus plusieurs sujets)
const opened = ref(null)
const openFamily = computed(() => families.value.find((f) => f.key === opened.value && f.items.length > 1) || null)

// Le flux du jour, mêmes files que les onglets de Courses : validation, ramassage, livraison, livrées
const stages = computed(() => {
  const d = day.value
  const part = (n, one, many, q, alert = false) => ({ n: n || 0, label: one, text: `${n || 0} ${(n || 0) > 1 ? many : one}`, to: queue(q), alert })
  const sum = (parts) => parts.reduce((total, p) => total + p.n, 0)
  const pickup = [
    part(d.pickup_unassigned, 'sans ramasseur', 'sans ramasseur', 'pickup_unassigned', true),
    part(d.to_pickup, 'en cours', 'en cours', 'to_pickup'),
    part(d.to_prepare, 'à préparer', 'à préparer', 'to_prepare'),
  ]
  const delivery = [
    part(d.delivery_unassigned, 'sans livreur', 'sans livreur', 'delivery_unassigned', true),
    part(d.delivery_assigned, 'assignée', 'assignées', 'delivery_assigned'),
    part(d.on_the_way, 'en chemin', 'en chemin', 'on_the_way'),
  ]
  const shown = (parts) => parts.filter((p) => p.n > 0)
  return [
    { label: 'À valider', count: d.to_confirm || 0, to: queue('to_confirm'), parts: [{ label: 'recues', text: 'reçues des clients', to: queue('to_confirm') }] },
    { label: 'Ramassage', count: sum(pickup), parts: shown(pickup) },
    { label: 'Livraison', count: sum(delivery), parts: shown(delivery) },
    { label: 'Livrées', count: d.delivered || 0, done: true, to: queue('delivered'), parts: shown([part(d.failed, 'échec', 'échecs', 'failed')]) },
  ]
})

// Point d'une autre période
const PERIODS = [
  { value: 'today', label: 'Aujourd\'hui' },
  { value: 'yesterday', label: 'Hier' },
  { value: 'week', label: '7 jours' },
  { value: 'month', label: 'Ce mois' },
  { value: 'other', label: 'Autre…' },
]
const choice = ref('today')
const custom = reactive({ from: todayIso, to: todayIso })
const range = computed(() => ({
  today: { from: todayIso, to: todayIso },
  yesterday: { from: shift(-1), to: shift(-1) },
  week: { from: shift(-6), to: todayIso },
  month: { from: `${todayIso.slice(0, 8)}01`, to: todayIso },
  other: { from: custom.from, to: custom.to < custom.from ? custom.from : custom.to },
}[choice.value]))

function share() {
  const c = report.value.counts
  const m = report.value.money
  const lines = [`Point du ${new Date().toLocaleDateString('fr-FR')}`, `Livrées : ${c.delivered}${c.planned ? ` / ${c.planned} courses` : ''}`]
  if (m) lines.push(`Recette livraison : ${money(m.fees)}`, `Encaissé chez les clients : ${money(m.collected)} (caisse ${money(m.at_desk)}, livreurs ${money(m.with_couriers)})`, `À reverser : ${money(m.net_to_merchants)}`)
  window.open(`https://wa.me/?text=${encodeURIComponent(lines.join('\n'))}`, '_blank', 'noopener')
}

async function refresh() {
  dispatchCounts.day = todayIso
  dispatchCounts.fetchCounts().catch(() => {})
  // Colis gardés et remontées terrain : déjà chargés par le menu (AdminLayout), chaque minute
  const [r, a, d, adv] = await Promise.allSettled([
    http.get('/reports/day', { params: { day: todayIso } }),
    http.get('/couriers/activity'),
    http.get('/delivery-day'),
    http.get('/delivery-day/advice'),
  ])
  if (r.status === 'fulfilled') report.value = r.value.data.data
  if (a.status === 'fulfilled') activity.value = a.value.data
  if (d.status === 'fulfilled') deliveryDay.value = d.value.data.data
  advice.value = adv.status === 'fulfilled' ? adv.value.data.data : null
  updatedAt.value = new Date().toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
}

let timer
watch(orderListChanges, refresh)
onMounted(() => {
  refresh()
  timer = setInterval(() => screenVisible() && refresh(), 60000)
})
onUnmounted(() => {
  clearInterval(timer)
  dispatchCounts.day = null
})
refreshWhenVisible(refresh)
</script>
