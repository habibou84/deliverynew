<template>
  <div class="space-y-4">
    <!-- Jour suivi, direct, export, écran mural : une ligne -->
    <div class="flex flex-wrap items-center gap-2">
      <span v-if="isToday" class="flex items-center gap-1.5 text-sm font-semibold text-succes"><span class="h-2 w-2 animate-pulse rounded-full bg-succes" aria-hidden="true" /> En direct</span>
      <span v-else class="text-sm font-semibold text-neutre">{{ isFuture ? 'Prévu le' : 'Journée du' }} {{ dayLabel }}</span>
      <span class="flex-1" />
      <input v-model="day" type="date" class="input w-auto" :max="maxIso" aria-label="Jour suivi" title="Jour suivi : colis dont la livraison est prévue ce jour-là" @change="changeDay">
      <button v-if="!isToday" type="button" class="btn-secondary" @click="day = todayIso; changeDay()">Aujourd'hui</button>
      <button type="button" class="btn-secondary" :disabled="!couriers.length" @click="exportCsv"><Icone nom="exporter" /> Exporter</button>
      <RouterLink to="/admin/activite/mural" class="btn-secondary"><Icone nom="ecran" /> Écran mural</RouterLink>
    </div>

    <!-- Chiffres de l'équipe, dans une seule carte : en mission et libres, livrées et échecs, fin estimée, argent en main -->
    <div class="card overflow-hidden">
      <div :class="['-ml-px -mt-px grid grid-cols-2', isToday ? 'lg:grid-cols-4' : '']">
        <div v-if="isToday" :class="['border-l border-t border-bordure px-4 py-3 sm:px-5 sm:py-4', f.state === 'mission' || f.state === 'available' ? 'bg-fond-discret shadow-[inset_0_-3px_0_var(--admin-color,#0f172a)]' : '']">
          <button type="button" class="block w-full text-left" :aria-pressed="f.state === 'mission'" title="Voir les livreurs en mission" @click="toggleState('mission')">
            <span class="block text-sm text-texte-secondaire">En mission</span>
            <span class="block text-2xl font-bold tabular-nums">{{ byState.mission }} <span class="text-sm font-normal text-texte-secondaire">sur {{ totals.couriers ?? '—' }}</span></span>
          </button>
          <button type="button" class="text-left text-sm font-medium text-lien hover:underline" :aria-pressed="f.state === 'available'" @click="toggleState('available')">{{ byState.available }} libre{{ byState.available > 1 ? 's' : '' }} maintenant</button>
        </div>
        <div v-else class="border-l border-t border-bordure px-4 py-3 sm:px-5 sm:py-4">
          <p class="text-sm text-texte-secondaire">{{ isFuture ? 'Livreurs prévus' : 'Livreurs au travail' }}</p>
          <p class="text-2xl font-bold tabular-nums">{{ totals.active ?? '—' }} <span class="text-sm font-normal text-texte-secondaire">sur {{ totals.couriers ?? '—' }}</span></p>
        </div>
        <div class="border-l border-t border-bordure px-4 py-3 sm:px-5 sm:py-4">
          <p class="text-sm text-texte-secondaire">{{ isFuture ? 'Livraisons prévues' : 'Livrées' }}</p>
          <p v-if="isFuture" class="text-2xl font-bold tabular-nums">{{ totals.deliveries ?? '—' }}</p>
          <template v-else>
            <p class="text-2xl font-bold tabular-nums">{{ totals.delivered ?? '—' }} <span class="text-sm font-normal text-texte-secondaire">/ {{ totals.deliveries ?? '—' }}</span></p>
            <div class="mt-1 h-1.5 rounded-full bg-slate-200" role="progressbar" :aria-valuenow="totals.progress || 0" aria-valuemin="0" aria-valuemax="100" aria-label="Avancement de la journée">
              <div class="h-1.5 rounded-full bg-succes" :style="{ width: `${totals.progress || 0}%` }" />
            </div>
            <p class="mt-1 text-sm text-texte-secondaire">
              <span :class="totals.failed ? 'font-semibold text-critique' : ''">{{ totals.failed ?? 0 }} échec{{ totals.failed > 1 ? 's' : '' }}</span><template v-if="totals.success_rate !== null && totals.success_rate !== undefined"> · réussite {{ pct(totals.success_rate) }}<template v-if="totals.habit_success_rate !== null && totals.habit_success_rate !== undefined"> (habituel {{ totals.habit_success_rate }} %)</template></template>
            </p>
          </template>
        </div>
        <div v-if="isToday" class="border-l border-t border-bordure px-4 py-3 sm:px-5 sm:py-4">
          <p class="text-sm text-texte-secondaire">Fin estimée</p>
          <p class="text-2xl font-bold tabular-nums">{{ totals.estimated_end ? time(totals.estimated_end) : '—' }}</p>
          <p v-if="totals.late_end && closesAt" class="text-sm font-semibold text-attention">{{ totals.late_end }} après {{ closesAt }}</p>
        </div>
        <div v-if="isToday" class="border-l border-t border-bordure px-4 py-3 sm:px-5 sm:py-4">
          <p class="text-sm text-texte-secondaire">Argent chez les livreurs</p>
          <p class="text-2xl font-bold tabular-nums">{{ money(cashInHand) }}</p>
          <p class="text-sm text-texte-secondaire">{{ totals.in_hand ?? 0 }} colis en main</p>
        </div>
      </div>
    </div>
    <!-- Colis des jours précédents encore à faire : à part, hors avancement du jour -->
    <div v-if="isToday && totals.late_before" class="flex flex-wrap items-center gap-3 rounded-xl border border-attention-bordure bg-attention-fond px-4 py-2.5 text-sm text-attention" role="status">
      <span class="flex-1"><b>{{ totals.late_before }} colis en retard d'avant</b>, encore chez les livreurs : hors avancement du jour.</span>
      <button type="button" class="btn-secondary" @click="f.state = f.state === 'late' ? '' : 'late'">{{ f.state === 'late' ? 'Voir tous les livreurs' : 'Voir les livreurs concernés' }}</button>
    </div>

    <!-- Recherche, état, zone, tri : une ligne, sans intitulés au-dessus -->
    <div class="flex flex-wrap items-center gap-2">
      <label class="flex min-h-10 min-w-[12rem] flex-1 items-center gap-2 rounded-lg border border-bordure-champ bg-white px-3 text-texte-secondaire focus-within:border-focus focus-within:ring-2 focus-within:ring-focus/30">
        <Icone nom="chercher" />
        <span class="sr-only">Chercher un livreur</span>
        <input id="act-search" v-model="f.search" type="search" class="min-w-0 flex-1 bg-transparent text-sm text-texte placeholder:text-texte-indice focus:outline-none" placeholder="Chercher un livreur">
      </label>
      <SearchSelect
        v-if="zones.length" id="act-zone" v-model="f.zone" input-class="input w-auto min-w-[10rem]" placeholder="Toutes les zones" search-placeholder="Commune, quartier…" aria-label="Zone"
        :options="zones.map((z) => ({ value: z, label: z }))"
      />
      <select id="act-sort" v-model="f.sort" class="input w-auto" aria-label="Trier">
        <option value="watch">À surveiller d'abord</option>
        <option value="end">Fin la plus tardive</option>
        <option value="remaining">Le plus à faire</option>
        <option value="progress">Les moins avancés</option>
        <option value="name">Nom</option>
      </select>
    </div>
    <div class="flex flex-wrap items-center gap-2" role="group" aria-label="État des livreurs">
      <button
        v-for="o in stateChips" :key="o.value" type="button"
        :class="['min-h-9 rounded-full px-3 text-sm ring-1', f.state === o.value ? 'bg-[var(--admin-color,#0f172a)] font-semibold text-white ring-transparent' : (o.value === 'watch' && o.count ? 'bg-attention-fond font-semibold text-attention ring-attention-bordure' : 'bg-white text-texte ring-bordure-champ')]"
        :aria-pressed="f.state === o.value" @click="f.state = o.value"
      >
        {{ o.label }}<template v-if="o.count !== undefined"> · {{ o.count }}</template>
      </button>
    </div>

    <div :class="['grid gap-4', selected && !stacked ? 'xl:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)]' : '']">
      <!-- Vue d'ensemble : un livreur par ligne (la carte est dans l'onglet « Carte ») -->
      <div class="card overflow-x-auto self-start">
        <p v-if="!loaded" class="p-4 text-slate-600">Chargement…</p>
        <p v-else-if="!visible.length" class="p-4 text-center text-slate-600">Aucun livreur.</p>
        <table v-else class="w-full text-sm stack-table">
          <thead class="bg-fond-discret text-left text-xs text-texte-secondaire">
            <tr>
              <th class="min-w-[11rem] py-2.5 pl-5 pr-3 font-medium">Livreur</th>
              <th class="min-w-[9rem] px-3 py-2.5 font-medium">Livraisons</th>
              <th class="px-3 py-2.5 font-medium">Ramassages</th>
              <th v-if="isToday" class="px-3 py-2.5 text-right font-medium">En main</th>
              <th v-if="!isFuture" class="px-3 py-2.5 font-medium">Fin</th>
              <th class="py-2.5 pl-3 pr-5"><span class="sr-only">Actions</span></th>
            </tr>
          </thead>
          <tbody class="divide-y">
            <tr
              v-for="c in visible" :key="c.id"
              :class="['cursor-pointer hover:bg-fond-discret', selected?.id === c.id ? '!bg-succes-fond shadow-[inset_4px_0_0_#047857]' : '']"
              :aria-selected="selected?.id === c.id" @click="select(c)"
            >
              <td data-label="Livreur" class="py-3 pl-5 pr-3">
                <div class="flex items-center gap-2">
                  <span :class="['h-2.5 w-2.5 shrink-0 rounded-full', STATE[c.state].dot]" aria-hidden="true" />
                  <span class="font-semibold">{{ c.name }}</span>
                </div>
                <div class="mt-0.5 text-xs text-texte-secondaire">
                  {{ STATE[c.state].label }}<template v-if="c.last_location_at"> · vu {{ ago(c.last_location_at) }}</template><template v-if="c.zones.length"> · {{ c.zones.slice(0, 2).join(', ') }}</template>
                </div>
                <p v-if="c.flags.length" class="mt-0.5 text-xs font-semibold text-amber-800"><Icone nom="urgent" taille="petite" class="inline align-[-3px]" /> {{ c.flags.join(' · ') }}</p>
              </td>
              <td data-label="Livraisons" class="px-3 py-3">
                <template v-if="c.deliveries.total">
                  <div class="flex items-baseline justify-between gap-2 text-xs"><b class="text-sm">{{ c.deliveries.done }} / {{ c.deliveries.total }}</b><span v-if="c.late_before" class="text-amber-700">+{{ c.late_before }} d'avant</span></div>
                  <div class="mt-1 h-1.5 rounded-full bg-slate-200"><div :class="['h-1.5 rounded-full', barColor(c)]" :style="{ width: `${share(c.deliveries)}%` }" /></div>
                  <p v-if="!isFuture && c.failed" class="mt-1 text-xs font-semibold text-critique">{{ c.failed }} échec{{ c.failed > 1 ? 's' : '' }}</p>
                </template>
                <span v-else class="text-xs text-slate-600">—</span>
              </td>
              <td data-label="Ramassages" class="whitespace-nowrap px-3 py-3">{{ c.pickups.total ? `${c.pickups.done} / ${c.pickups.total}` : '—' }}</td>
              <td v-if="isToday" data-label="En main" class="whitespace-nowrap px-3 py-3 text-right">
                <span v-if="c.parcels_in_hand || c.cash_in_hand">{{ c.parcels_in_hand }} colis<span class="block text-xs text-slate-600">{{ money(c.cash_in_hand) }}</span></span>
                <span v-else class="text-slate-600">—</span>
              </td>
              <td v-if="!isFuture" data-label="Fin" class="whitespace-nowrap px-3 py-3 text-xs">
                <template v-if="c.remaining && c.estimated_end"><b :class="c.late_end ? 'text-amber-800' : ''">{{ time(c.estimated_end) }}</b><span v-if="c.late_end" class="block text-amber-800">après {{ closesAt }}</span></template>
                <template v-else-if="!c.remaining && c.estimated_end"><span class="inline-flex items-center gap-1 text-emerald-700"><Icone nom="livre" taille="petite" /> {{ time(c.estimated_end) }}</span></template>
                <template v-else>—</template>
              </td>
              <td class="whitespace-nowrap py-3 pl-3 pr-5 text-right" @click.stop>
                <a v-if="c.phone" :href="telLink(c.phone)" class="inline-grid h-8 w-8 place-items-center rounded-lg border border-slate-300 hover:bg-slate-100" :title="`Appeler ${c.name}`" :aria-label="`Appeler ${c.name}`"><Icone nom="appeler" taille="petite" /></a>
                <RouterLink :to="{ path: '/admin/activite/carte', query: { livreur: c.id, date: day } }" class="ml-1 inline-grid h-8 w-8 place-items-center rounded-lg border border-slate-300 hover:bg-slate-100" :title="`${c.name} sur la carte`" :aria-label="`${c.name} sur la carte`"><Icone nom="carte" taille="petite" /></RouterLink>
                <RouterLink v-if="isToday && !c.remaining && (c.cash_in_hand > 0 || c.parcels_in_hand > 0) && auth.can('finance.manage')" :to="{ path: '/admin/caisse', query: { verser: c.id } }" class="mt-1 block text-xs font-semibold text-succes hover:underline">Faire le point</RouterLink>
              </td>
            </tr>
          </tbody>
        </table>
        <p v-if="loaded && visible.length && !selected" class="border-t border-bordure px-5 py-2.5 text-sm text-texte-secondaire">Un clic sur un livreur ouvre ses missions, la consigne et la réassignation.</p>
      </div>

      <!-- Détail du livreur choisi -->
      <div v-if="selected" class="space-y-3 xl:sticky xl:top-4 self-start">
        <div v-if="selected" ref="detailEl" class="card p-4 space-y-3">
          <div class="flex items-start gap-2">
            <div class="flex-1">
              <h2 class="text-lg font-bold">{{ selected.name }}</h2>
              <p class="text-sm text-slate-600">{{ STATE[selected.state].label }}<template v-if="selected.zones.length"> · {{ selected.zones.join(', ') }}</template><template v-if="selected.vehicle_type"> · {{ selected.vehicle_type }}</template></p>
            </div>
            <button type="button" class="btn-secondary" aria-label="Fermer le détail" @click="unselect"><Icone nom="fermer" /></button>
          </div>
          <div class="flex flex-wrap gap-2">
            <a v-if="selected.phone" :href="telLink(selected.phone)" class="btn-primary">Appeler</a>
            <a v-if="selected.phone" :href="whatsappLink(selected.phone)" target="_blank" rel="noopener" class="btn-secondary">WhatsApp</a>
            <RouterLink :to="{ path: '/admin/activite/carte', query: { livreur: selected.id, date: day } }" class="btn-secondary"><Icone nom="carte" /> Voir sur la carte</RouterLink>
            <button v-if="isToday && activeMissions.length" type="button" class="btn-secondary" @click="openConsigne">Envoyer une consigne</button>
            <RouterLink v-if="isToday && (selected.cash_in_hand > 0 || selected.parcels_in_hand > 0) && auth.can('finance.manage')" :to="{ path: '/admin/caisse', query: { verser: selected.id } }" class="btn-secondary">Faire le point</RouterLink>
          </div>
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-sm">
            <div class="rounded-lg bg-slate-50 p-2"><p class="text-slate-600">Livrées</p><p class="text-lg font-bold text-emerald-700">{{ selected.deliveries.done }} / {{ selected.deliveries.total }}</p></div>
            <div class="rounded-lg bg-slate-50 p-2"><p class="text-slate-600">Ramassées</p><p class="text-lg font-bold">{{ selected.pickups.done }} / {{ selected.pickups.total }}</p></div>
            <div class="rounded-lg bg-slate-50 p-2"><p class="text-slate-600">{{ isToday ? 'Colis en main' : 'Échecs' }}</p><p class="text-lg font-bold">{{ isToday ? selected.parcels_in_hand : selected.failed }}</p></div>
            <div class="rounded-lg bg-slate-50 p-2"><p class="text-slate-600">{{ isToday ? 'Argent en main' : 'Réussite' }}</p><p class="text-lg font-bold">{{ isToday ? money(selected.cash_in_hand) : pct(selected.success_rate) }}</p></div>
          </div>
          <p v-if="selected.flags.length" class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ selected.flags.join(' · ') }}</p>

          <!-- Consigne au livreur, rattachée à une de ses missions en cours -->
          <form v-if="consigne.open" class="rounded-lg bg-slate-50 p-3 space-y-2" @submit.prevent="sendConsigne">
            <label class="label" for="consigne-body">Consigne à {{ selected.name }}</label>
            <textarea id="consigne-body" v-model="consigne.body" class="input min-h-[4.5rem]" maxlength="500" placeholder="Ex. : passe d'abord par Riviera, le client attend avant 17 h." />
            <div class="flex flex-wrap items-end gap-2">
              <div>
                <label class="label" for="consigne-order">À propos de la course</label>
                <select id="consigne-order" v-model="consigne.order_id" class="input w-auto">
                  <option v-for="m in activeMissions" :key="m.id" :value="m.order_id">{{ m.tracking_code }} · {{ m.type_label }}</option>
                </select>
              </div>
              <button type="submit" class="btn-primary" :disabled="consigne.busy || !consigne.body.trim()">Envoyer</button>
              <button type="button" class="btn-secondary" @click="consigne.open = false">Annuler</button>
            </div>
            <p class="text-xs text-slate-600">Il la reçoit dans son application et peut répondre « lu » ou « compris ».</p>
            <p v-if="consigne.error" class="text-sm text-red-700" role="alert">{{ consigne.error }}</p>
          </form>

          <h3 class="font-semibold">{{ isToday ? 'Missions du jour' : 'Missions de la journée' }}</h3>
          <p v-if="missionsLoading" class="text-sm text-slate-600">Chargement…</p>
          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm stack-table">
              <thead class="bg-slate-50 text-left text-slate-600">
                <tr><th class="p-2">Heure</th><th class="p-2">Course</th><th class="p-2">État</th><th class="p-2 text-right">Montant</th><th v-if="canAct" /></tr>
              </thead>
              <tbody class="divide-y">
                <tr v-for="m in missions" :key="m.id" :class="m.status === 'in_progress' ? 'bg-blue-50' : ''">
                  <td class="p-2 whitespace-nowrap">
                    <template v-if="m.completed_at">{{ time(m.completed_at) }}</template>
                    <template v-else>{{ m.status === 'in_progress' ? 'en cours' : 'à faire' }}<span v-if="stopNumber(m)" class="ml-1 rounded-full bg-blue-100 px-1.5 text-xs font-bold text-blue-900">{{ stopNumber(m) }}</span></template>
                  </td>
                  <td data-label="Course" class="p-2">
                    <RouterLink :to="`/admin/courses/${m.order_id}`" class="font-mono text-xs text-blue-700 hover:underline">{{ m.tracking_code }}</RouterLink>
                    <span v-if="m.from_before" class="mr-1 rounded-full bg-amber-100 px-1.5 text-xs font-semibold text-amber-900">prévu le {{ shortDay(m.delivery_day) }}</span>
                    {{ m.type_label }} · {{ m.merchant }}<template v-if="m.zone"> · {{ m.zone }}</template><template v-if="m.recipient"> · {{ m.recipient }}</template>
                  </td>
                  <td data-label="État" :class="['p-2 font-medium', MISSION[m.status]?.cls]">{{ MISSION[m.status]?.label || m.status }}</td>
                  <td data-label="Montant" class="p-2 text-right">{{ m.cod_amount ? money(m.cod_amount) : '—' }}</td>
                  <td v-if="canAct" class="p-2 text-right">
                    <button v-if="!m.completed_at" type="button" class="text-blue-700 hover:underline whitespace-nowrap" :title="`Donner ${m.tracking_code} à un autre livreur`" @click="openReassign(m)">Réassigner</button>
                  </td>
                </tr>
                <tr v-if="!missions.length"><td :colspan="canAct ? 5 : 4" class="p-3 text-center text-slate-600">Aucune mission.</td></tr>
              </tbody>
            </table>
          </div>
          <p class="text-sm">
            <RouterLink to="/admin/livreurs" class="text-blue-700 hover:underline">Fiches des livreurs</RouterLink> ·
            <RouterLink to="/admin/activite/colis" class="text-blue-700 hover:underline">Colis en main</RouterLink> ·
            <RouterLink to="/admin/activite/remontees" class="text-blue-700 hover:underline">Remontées terrain</RouterLink>
          </p>
        </div>
      </div>
    </div>

    <!-- Donner une course à un autre livreur -->
    <Modal :open="reassign.open" :title="`Donner ${reassign.mission?.tracking_code || ''} à un autre livreur`" @close="reassign.open = false">
      <p class="text-sm text-slate-600 mb-3">Les plus proches et les moins chargés d'abord. Les deux livreurs sont prévenus.</p>
      <div class="space-y-2 max-h-[50vh] overflow-y-auto">
        <label v-for="o in reassignOptions" :key="o.id" :class="['flex items-start gap-3 rounded-lg border p-3 cursor-pointer', reassign.courier_id === o.id ? 'border-emerald-700 ring-1 ring-emerald-700' : '']">
          <input v-model="reassign.courier_id" type="radio" :value="o.id" class="mt-1 h-4 w-4">
          <span class="flex-1 text-sm">
            <b>{{ o.name }}</b> · {{ STATE[o.state].label.toLowerCase() }}<template v-if="o.km !== null"> · {{ o.km.toFixed(1).replace('.', ',') }} km</template>
            <span class="block text-slate-600">{{ o.remaining }} mission{{ o.remaining > 1 ? 's' : '' }} en cours<template v-if="o.estimated_end && o.remaining"> · fin estimée {{ time(o.estimated_end) }}</template></span>
          </span>
        </label>
        <p v-if="!reassignOptions.length" class="text-sm text-slate-600">Aucun autre livreur en service.</p>
      </div>
      <p v-if="reassign.mission?.status === 'in_progress'" class="mt-2 text-xs text-slate-600">Si {{ selected?.name }} a déjà le colis, il passera par un relais vers le nouveau livreur.</p>
      <p v-if="reassign.error" class="mt-2 text-sm text-red-700" role="alert">{{ reassign.error }}</p>
      <div class="flex justify-end gap-2 mt-4">
        <button type="button" class="btn-secondary" @click="reassign.open = false">Annuler</button>
        <button type="button" class="btn-primary" :disabled="!reassign.courier_id || reassign.busy" @click="saveReassign">Donner la course</button>
      </div>
    </Modal>
  </div>
</template>

<script setup>
import Icone from '../../../components/ui/Icone.vue'
import { refreshWhenVisible, visible as screenVisible } from '../../../composables/useVisibleRefresh'
import SearchSelect from '../../../components/SearchSelect.vue'
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import http, { apiErrorMessage } from '../../../bootstrap/axios'
import { loadEcho } from '../../../bootstrap/echo'
import { orderListChanges } from '../../../composables/useRealtime'
import Modal from '../../../components/Modal.vue'
import { downloadCsv } from '../../../components/stats/chart'
import { useAuthStore } from '../../../stores/auth'
import { useToastStore } from '../../../stores/toasts'
import { money, telLink, whatsappLink } from '../../../utils/format'

// stacked : écran partagé (Activité des livreurs) : le détail d'un livreur s'ouvre sous la liste
defineProps({ embedded: { type: Boolean, default: false }, stacked: { type: Boolean, default: false } })

const auth = useAuthStore()
const toasts = useToastStore()
const route = useRoute()
const router = useRouter()
// Direct (positions des livreurs) : branché dès que ses bibliothèques sont chargées
let echo = null
const STATE = {
  mission: { label: 'En mission', dot: 'bg-blue-600', chip: 'bg-blue-100 text-blue-900', color: '#2563eb' },
  available: { label: 'Disponible', dot: 'bg-emerald-700', chip: 'bg-emerald-100 text-emerald-900', color: '#059669' },
  offline: { label: 'Hors service', dot: 'bg-slate-400', chip: 'bg-slate-200 text-slate-700', color: '#94a3b8' },
  done: { label: 'A travaillé', dot: 'bg-emerald-700', chip: 'bg-emerald-100 text-emerald-900', color: '#047857' },
  idle: { label: 'Rien de prévu', dot: 'bg-slate-400', chip: 'bg-slate-200 text-slate-700', color: '#94a3b8' },
  planned: { label: 'Missions prévues', dot: 'bg-blue-600', chip: 'bg-blue-100 text-blue-900', color: '#4f46e5' },
}
const MISSION = {
  completed: { label: 'Faite', cls: 'text-emerald-700' },
  failed: { label: 'Échec', cls: 'text-red-700' },
  in_progress: { label: 'En cours', cls: 'text-blue-700' },
  accepted: { label: 'À faire', cls: 'text-slate-700' },
  assigned: { label: 'À faire', cls: 'text-slate-700' },
}

const todayIso = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10)
// Jours à venir consultables : ce qui est déjà prévu (30 jours, comme le serveur)
const maxIso = new Date(Date.now() - new Date().getTimezoneOffset() * 60000 + 30 * 86400000).toISOString().slice(0, 10)
const day = ref(route.query.jour || todayIso)
const isToday = ref(true)
const isFuture = ref(false)
// Réassigner : aujourd'hui et les jours à venir
const canAct = computed(() => isToday.value || isFuture.value)
const closesAt = ref(null)
const couriers = ref([])
const totals = ref({})
const loaded = ref(false)
const selected = ref(null)
const missions = ref([])
const missionsLoading = ref(false)
const f = reactive({ search: '', state: '', zone: '', sort: 'watch' })
const consigne = reactive({ open: false, body: '', order_id: null, busy: false, error: '' })
const reassign = reactive({ open: false, mission: null, courier_id: null, busy: false, error: '' })
const detailEl = ref(null)
let timer = null
// Barre d'avancement des livraisons
const share = (p) => (p.total ? Math.round((100 * p.done) / p.total) : 0)
const barColor = (c) => (share(c.deliveries) === 100 ? 'bg-emerald-700' : c.flags.length ? 'bg-amber-600' : 'bg-emerald-700')

const norm = (v) => (v || '').toString().normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const pct = (v) => (v === null || v === undefined ? '—' : `${v} %`)
const time = (at) => new Date(at).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' }).replace(':', ' h ')
const dayLabel = computed(() => new Date(`${day.value}T12:00:00`).toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric' }))
const shortDay = (d) => (d ? new Date(`${d}T12:00:00`).toLocaleDateString('fr-FR', { day: '2-digit', month: '2-digit' }) : '')
const zones = computed(() => [...new Set(couriers.value.flatMap((c) => c.zones))].sort())
// Compteurs par état (aujourd'hui) et argent encore chez les livreurs
const byState = computed(() => couriers.value.reduce((n, c) => ({ ...n, [c.state]: (n[c.state] || 0) + 1 }), { mission: 0, available: 0, offline: 0 }))
const cashInHand = computed(() => couriers.value.reduce((sum, c) => sum + (c.cash_in_hand || 0), 0))
const toggleState = (state) => { f.state = f.state === state ? '' : state }
const stateChips = computed(() => {
  if (isFuture.value) return [{ value: '', label: 'Tous' }, { value: 'planned', label: 'Ont des missions prévues' }]
  if (!isToday.value) return [{ value: '', label: 'Tous' }, { value: 'done', label: 'Ont travaillé' }]
  return [
    { value: '', label: 'Tous', count: couriers.value.length, cls: 'bg-white ring-slate-300' },
    { value: 'watch', label: 'À surveiller', count: totals.value.watched || 0, cls: 'bg-amber-50 text-amber-900 ring-amber-300 font-semibold' },
    { value: 'mission', label: 'En mission', count: byState.value.mission, cls: 'bg-blue-50 text-blue-900 ring-blue-200' },
    { value: 'available', label: 'Libres', count: byState.value.available, cls: 'bg-emerald-50 text-emerald-900 ring-emerald-200' },
    { value: 'offline', label: 'Hors service', count: byState.value.offline, cls: 'bg-white text-slate-700 ring-slate-300' },
    ...(totals.value.late_before ? [{ value: 'late', label: 'Retards d\'avant', count: undefined, cls: 'bg-white text-amber-800 ring-amber-300' }] : []),
  ]
})

const visible = computed(() => {
  const list = couriers.value.filter((c) => (!f.search || norm(`${c.name} ${c.phone}`).includes(norm(f.search)))
    && (!f.state || (f.state === 'watch' ? c.flags.length > 0 : f.state === 'late' ? c.late_before > 0 : c.state === f.state))
    && (!f.zone || c.zones.includes(f.zone)))
  const by = {
    remaining: (a, b) => b.remaining - a.remaining,
    progress: (a, b) => (a.progress ?? 101) - (b.progress ?? 101),
    end: (a, b) => (b.remaining && b.estimated_end ? Date.parse(b.estimated_end) : 0) - (a.remaining && a.estimated_end ? Date.parse(a.estimated_end) : 0),
    name: (a, b) => a.name.localeCompare(b.name),
  }
  return f.sort === 'watch' ? list : [...list].sort(by[f.sort])
})
// « 1 mission toutes les 38 min, habituel 25 min · réussite 92 % (habituel 89 %) »
function paceLine(c) {
  const parts = []
  if (c.pace) parts.push(`1 mission toutes les ${c.pace} min${c.habit.pace ? `, habituel ${c.habit.pace} min` : ''}`)
  if (c.success_rate !== null) parts.push(`réussite ${c.success_rate} %${c.habit.success_rate !== null ? ` (habituel ${c.habit.success_rate} %)` : ''}`)
  return parts.join(' · ')
}
const activeMissions = computed(() => missions.value.filter((m) => !m.completed_at))
// Prochains arrêts : missions à faire avec une adresse placée, dans l'ordre
const nextStops = computed(() => activeMissions.value.filter((m) => m.lat !== null && m.lng !== null))
const stopNumber = (m) => { const i = nextStops.value.indexOf(m); return i >= 0 ? i + 1 : null }

function km(lat1, lng1, lat2, lng2) {
  const r = (d) => (d * Math.PI) / 180
  const a = Math.sin(r(lat2 - lat1) / 2) ** 2 + Math.cos(r(lat1)) * Math.cos(r(lat2)) * Math.sin(r(lng2 - lng1) / 2) ** 2
  return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a))
}
// Livreurs proposés pour reprendre une course : en service, les plus proches puis les moins chargés
const reassignOptions = computed(() => {
  const m = reassign.mission
  return couriers.value
    .filter((c) => c.id !== selected.value?.id && c.state !== 'offline')
    .map((c) => ({ ...c, km: m && m.lat !== null && c.lat !== null ? km(m.lat, m.lng, c.lat, c.lng) : null }))
    .sort((a, b) => (a.km ?? 999) - (b.km ?? 999) || a.remaining - b.remaining)
})

function ago(at) {
  const minutes = Math.round((Date.now() - new Date(at).getTime()) / 60000)
  if (minutes < 2) return 'à l\'instant'
  if (minutes < 60) return `il y a ${minutes} min`
  if (minutes < 48 * 60) return `il y a ${Math.round(minutes / 60)} h`
  return `il y a ${Math.round(minutes / 1440)} jours`
}

async function load() {
  const { data } = await http.get('/couriers/activity', { params: day.value !== todayIso ? { date: day.value } : {} })
  couriers.value = data.data
  totals.value = data.totals
  isToday.value = data.is_today
  isFuture.value = !!data.is_future
  closesAt.value = data.depot_closes_at
  loaded.value = true
  if (selected.value) selected.value = couriers.value.find((c) => c.id === selected.value.id) || null
  // Livreur demandé par le poste de pilotage (?livreur=) : son détail s'ouvre directement
  else if (route.query.livreur) {
    const wanted = couriers.value.find((c) => String(c.id) === String(route.query.livreur))
    if (wanted) select(wanted)
  }
}

function changeDay() {
  f.state = ''
  unselect()
  router.replace({ query: day.value !== todayIso ? { jour: day.value } : {} })
  load()
}

async function loadMissions(c) {
  missionsLoading.value = true
  try {
    missions.value = (await http.get(`/couriers/${c.id}/activity`, { params: { date: day.value } })).data.data
  } finally {
    missionsLoading.value = false
  }
}

async function select(c) {
  selected.value = c
  consigne.open = false
  await loadMissions(c)
  // Téléphone et écran moyen : le détail est sous la liste
  await nextTick()
  if (window.innerWidth < 1280) detailEl.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

function unselect() {
  selected.value = null
  missions.value = []
}

function openConsigne() {
  Object.assign(consigne, { open: true, body: '', order_id: activeMissions.value[0]?.order_id ?? null, error: '' })
}

async function sendConsigne() {
  consigne.busy = true
  consigne.error = ''
  try {
    await http.post(`/orders/${consigne.order_id}/courier-messages`, { body: consigne.body, courier_id: selected.value.id })
    toasts.success(`Consigne envoyée à ${selected.value.name}.`)
    consigne.open = false
  } catch (e) {
    consigne.error = apiErrorMessage(e)
  } finally {
    consigne.busy = false
  }
}

function openReassign(m) {
  Object.assign(reassign, { open: true, mission: m, courier_id: reassignOptions.value[0]?.id ?? null, error: '' })
  // La liste dépend de la mission : on prend le premier proposé une fois calculée
  nextTick(() => { reassign.courier_id = reassignOptions.value[0]?.id ?? null })
}

async function saveReassign() {
  reassign.busy = true
  reassign.error = ''
  try {
    const target = couriers.value.find((c) => c.id === reassign.courier_id)
    await http.post(`/orders/${reassign.mission.order_id}/assign`, { type: reassign.mission.type, courier_id: reassign.courier_id })
    toasts.success(`${reassign.mission.tracking_code} donnée à ${target?.name}.`)
    reassign.open = false
    await load()
    if (selected.value) await loadMissions(selected.value)
  } catch (e) {
    reassign.error = apiErrorMessage(e)
  } finally {
    reassign.busy = false
  }
}

function exportCsv() {
  downloadCsv(`activite-livreurs-${day.value}.csv`, [
    ['Livreur', 'État', 'Livraisons faites', 'Livraisons prévues', 'Ramassages faits', 'Ramassages prévus', 'Retards d\'avant', 'Échecs', 'Réussite (%)', 'Réussite habituelle (%)', 'Minutes par mission', 'Habituel (min)', 'Fin estimée', 'Colis en main', 'Argent en main', 'À surveiller'],
    ...couriers.value.map((c) => [c.name, STATE[c.state].label, c.deliveries.done, c.deliveries.total, c.pickups.done, c.pickups.total, c.late_before, c.failed,
      c.success_rate ?? '', c.habit.success_rate ?? '', c.pace ?? '', c.habit.pace ?? '', c.estimated_end ? time(c.estimated_end) : '',
      c.parcels_in_hand, c.cash_in_hand, c.flags.join(' ; ')]),
  ])
}

// Direct : une course change ou un livreur bouge → mise à jour (au plus toutes les 5 secondes)
let pending = null
function refreshSoon() {
  if (!isToday.value || pending) return
  pending = setTimeout(async () => {
    pending = null
    await load().catch(() => {})
    if (selected.value) await loadMissions(selected.value).catch(() => {})
  }, 5000)
}
function onLocation(payload) {
  const c = couriers.value.find((x) => x.id === payload.id)
  if (!c || !isToday.value) return
  Object.assign(c, { lat: payload.lat, lng: payload.lng, last_location_at: payload.last_location_at, is_available: payload.is_available })
}
watch(orderListChanges, refreshSoon)
const channel = auth.user?.company_id ? `company.${auth.user.company_id}` : null

onMounted(async () => {
  await load()
  echo = await loadEcho()
  if (echo && channel) echo.private(channel).listen('.courier.location', onLocation)
  // Filet de sécurité si le direct est coupé
  timer = setInterval(() => { if (isToday.value && screenVisible()) load().catch(() => {}) }, 120000)
})
onBeforeUnmount(() => {
  clearInterval(timer)
  clearTimeout(pending)
  if (echo && channel) echo.private(channel).stopListening('.courier.location', onLocation)
})
refreshWhenVisible(() => { if (isToday.value) load().catch(() => {}) })
</script>
