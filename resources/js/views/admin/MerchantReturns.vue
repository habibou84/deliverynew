<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center gap-3">
      <h1 class="flex-1 text-xl font-bold">Courses</h1>
      <button type="button" class="text-sm font-medium text-lien hover:underline" :aria-expanded="help" @click="help = !help">Comment se passe un retour</button>
    </div>
    <!-- Courses, Activité des livreurs, Retours marchands, Courses en retard -->
    <CoursesTabs />
    <p v-if="help" class="max-w-4xl rounded-xl border border-info-bordure bg-info-fond px-4 py-3 text-sm text-info">
      Les colis à rendre aux e-commerçants : trop de tentatives, colis refusé, ou retour demandé par l'e-commerçant ou par l'agence.
      Confiez ceux d'un e-commerçant à un livreur. Chez l'e-commerçant, le livreur affiche un QR code : l'e-commerçant le scanne
      pour confirmer qu'il a bien reçu ses colis, et ils passent « Retourné ».
    </p>

    <!-- Vieux colis de la reprise : souvent plus réels, à clore en une fois ; le détail par livreur à la demande -->
    <section v-if="legacy && legacy.total" class="rounded-xl border border-attention-bordure bg-attention-fond text-attention">
      <div class="flex flex-wrap items-center gap-3 px-4 py-3">
        <Icone nom="info" />
        <p class="min-w-64 flex-1 text-sm" title="Repris de l'ancienne application, souvent notés « chez un livreur ». Clos comme retournés, ils sortent des retours et des courses en retard, sans toucher à l'argent. Annulable pendant 7 jours.">
          <b class="font-semibold">{{ legacy.total }} vieux colis de l'ancienne application</b> {{ legacy.total > 1 ? 'sont' : 'est' }} encore à rendre. S'ils n'existent plus, closez-les (annulable 7 jours).
        </p>
        <button type="button" class="btn-secondary" :aria-expanded="legacyOpen" @click="legacyOpen = !legacyOpen">{{ legacyOpen ? 'Masquer le détail' : 'Voir par livreur' }}</button>
        <button type="button" class="btn-primary" :disabled="closing" @click="closeLegacy(null, legacy.total)">Tout clore comme retournés</button>
      </div>
      <ul v-if="legacyOpen" class="divide-y divide-attention-bordure border-t border-attention-bordure bg-white text-sm text-texte">
        <li v-for="c in legacy.couriers" :key="c.courier_id ?? 0" class="flex flex-wrap items-center gap-3 px-4 py-2.5">
          <span class="min-w-40 flex-1 font-semibold">{{ c.name }}</span>
          <span class="text-texte-secondaire">{{ c.count }} colis<template v-if="c.oldest"> · prévus depuis le {{ shortDate(c.oldest) }}</template></span>
          <button type="button" class="btn-secondary" :disabled="closing" @click="closeLegacy(c.courier_id ?? 0, c.count, c.name)">{{ c.count > 1 ? `Clore ces ${c.count} colis` : 'Clore ce colis' }}</button>
        </li>
      </ul>
    </section>
    <p v-if="legacy?.last?.can_undo" class="rounded-xl bg-neutre-fond px-4 py-3 text-sm text-neutre">
      Dernière clôture : {{ legacy.last.done }} colis le {{ dateTime(legacy.last.finished_at) }}.
      <button type="button" class="font-semibold text-lien underline" :disabled="closing" @click="undoLegacy">Annuler cette clôture</button>
    </p>

    <ReturnHandoverReview />

    <!-- Colis à rendre : une seule carte, une ligne par e-commerçant, qui se déplie sur ses colis -->
    <section class="card overflow-hidden" aria-labelledby="returns-title">
      <div class="flex flex-wrap items-center gap-3 px-4 py-4 sm:px-6">
        <h2 id="returns-title" class="min-w-48 flex-1 text-lg font-semibold">{{ total }} colis à rendre <span class="font-normal text-texte-secondaire">· {{ candidates.length }} e-commerçant{{ candidates.length > 1 ? 's' : '' }}</span></h2>
        <label class="flex min-h-10 w-full items-center gap-2 rounded-lg border border-bordure-champ bg-white px-3 text-texte-secondaire focus-within:border-focus focus-within:ring-2 focus-within:ring-focus/30 sm:w-64">
          <Icone nom="chercher" />
          <span class="sr-only">Chercher un e-commerçant</span>
          <input v-model="search" type="search" class="min-w-0 flex-1 bg-transparent text-sm text-texte placeholder:text-texte-indice focus:outline-none" placeholder="Chercher un e-commerçant">
        </label>
      </div>
      <div class="flex flex-wrap gap-2 px-4 pb-4 sm:px-6" role="group" aria-label="Filtrer">
        <button
          v-for="f in FILTERS" :key="f.value" type="button" :aria-pressed="filter === f.value"
          :class="['min-h-9 rounded-full px-3.5 text-sm ring-1', filter === f.value ? 'bg-[var(--admin-color,#0f172a)] font-semibold text-white ring-transparent' : 'bg-white font-medium text-texte ring-bordure-champ']"
          @click="filter = f.value"
        >
          {{ f.label }}
        </button>
      </div>

      <p v-if="!loaded" class="border-t border-bordure p-8 text-center text-texte-secondaire">Chargement…</p>
      <p v-else-if="!visible.length" class="border-t border-bordure p-8 text-center text-texte-secondaire">{{ candidates.length ? 'Aucun e-commerçant ne correspond.' : 'Aucun colis à rendre aux e-commerçants.' }}</p>

      <div v-for="g in visible" :key="g.merchant.id" class="border-t border-bordure">
        <!-- Ligne repliée : l'essentiel de l'e-commerçant -->
        <button type="button" :class="['flex w-full flex-wrap items-center gap-x-4 gap-y-1 px-4 py-4 text-left hover:bg-fond-discret sm:px-6', opened[g.merchant.id] ? 'bg-fond-discret' : '']" :aria-expanded="!!opened[g.merchant.id]" @click="toggle(g)">
          <span class="min-w-48 flex-1">
            <span class="block text-base font-semibold">{{ g.merchant.business_name }}</span>
            <span class="block text-sm text-texte-secondaire">{{ [g.merchant.zone, g.merchant.address].filter(Boolean).join(' · ') }}</span>
          </span>
          <span class="text-sm md:w-72">
            <b class="font-semibold tabular-nums">{{ g.total }} colis</b>
            <span class="text-texte-secondaire"> · {{ g.total - g.held }} au dépôt · {{ g.held }} chez un livreur</span>
            <span v-if="g.legacy" class="ml-1 rounded-full border border-attention-bordure bg-attention-fond px-2 py-0.5 text-xs font-medium text-attention">{{ g.legacy }} de la reprise</span>
          </span>
          <span v-if="g.oldest" :class="['text-sm md:w-40', isOld(g.oldest) ? 'font-semibold text-critique' : 'text-texte-secondaire']">depuis le {{ shortDate(g.oldest) }}</span>
          <span :class="['text-texte-secondaire transition-transform', opened[g.merchant.id] ? 'rotate-90' : '']"><Icone nom="ouvrir" /><span class="sr-only">{{ opened[g.merchant.id] ? 'Masquer les colis' : 'Voir les colis' }}</span></span>
        </button>

        <!-- Dépliée : ses colis, à confier à un livreur -->
        <div v-if="opened[g.merchant.id]" class="bg-fond-discret px-4 pb-5 sm:px-6">
          <p v-if="!orders[g.merchant.id]" class="py-3 text-sm text-texte-secondaire">Chargement…</p>
          <div v-else class="overflow-hidden rounded-xl border border-bordure bg-white">
            <div class="overflow-x-auto">
              <table class="w-full text-sm">
                <thead class="bg-fond-discret text-left text-xs text-texte-secondaire">
                  <tr>
                    <th class="w-10 py-2.5 pl-4 pr-0"><input type="checkbox" class="h-[18px] w-[18px]" :checked="selectedOf(g).length === shownOrders(g).length && shownOrders(g).length > 0" aria-label="Tout cocher" @change="toggleAll(g, $event.target.checked)"></th>
                    <th class="px-3 py-2.5 font-medium">Colis</th><th class="px-3 py-2.5 font-medium">Destinataire</th><th class="px-3 py-2.5 font-medium">Motif</th><th class="px-3 py-2.5 font-medium">Où</th><th class="py-2.5 pl-3 pr-4 text-right font-medium">Montant</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-bordure">
                  <tr v-for="o in shownOrders(g)" :key="o.id">
                    <td class="w-10 py-3 pl-4 pr-0"><input v-model="selected" type="checkbox" class="h-[18px] w-[18px]" :value="o.id" :aria-label="`Colis ${o.tracking_code}`"></td>
                    <td class="px-3 py-3">
                      <RouterLink :to="`/admin/courses/${o.id}`" class="font-medium text-lien tabular-nums hover:underline">{{ o.tracking_code }}</RouterLink>
                      <span v-if="o.legacy" class="ml-1 rounded-full border border-attention-bordure bg-attention-fond px-1.5 text-xs text-attention">reprise</span>
                      <span class="block text-texte-secondaire">prévu le {{ shortDate(o.delivery_day) }}</span>
                    </td>
                    <td class="px-3 py-3">{{ o.recipient_name || o.recipient_phone }}<span class="block text-texte-secondaire">{{ o.zone }}</span></td>
                    <td class="px-3 py-3">{{ o.status_label }}<span v-if="o.incident"> · {{ o.incident }}</span><span v-if="o.return_courier" class="block text-texte-secondaire">retour confié à {{ o.return_courier.name }}</span></td>
                    <td class="px-3 py-3">
                      <span v-if="o.held_by" class="inline-flex items-center gap-1 whitespace-nowrap rounded-full border border-attention-bordure bg-attention-fond px-2.5 py-0.5 text-xs font-medium text-attention"><Icone nom="en-main" taille="petite" /> Chez {{ o.held_by.name }}</span>
                      <span v-else class="inline-flex whitespace-nowrap rounded-full border border-succes-bordure bg-succes-fond px-2.5 py-0.5 text-xs font-medium text-succes">Au dépôt</span>
                    </td>
                    <td class="whitespace-nowrap py-3 pl-3 pr-4 text-right font-semibold tabular-nums">{{ money(o.items_amount) }}</td>
                  </tr>
                </tbody>
              </table>
            </div>
            <div class="flex flex-wrap items-center justify-end gap-2 border-t border-bordure px-4 py-3">
              <span class="min-w-40 flex-1 text-sm text-texte-secondaire">{{ g.merchant.phone }}</span>
              <SearchSelect
                v-model="courierFor[g.merchant.id]" input-class="input w-auto min-w-[12rem]" placeholder="Choisir un livreur" :allow-empty="false" :empty-value="undefined"
                :aria-label="`Livreur pour ${g.merchant.business_name}`"
                :options="couriers.map((c) => ({ value: c.id, label: c.name, hint: `${holderCount(g, c.id) ? `a ${holderCount(g, c.id)} colis` : ''}${c.is_available ? '' : ' · indisponible'}`, search: c.phone }))"
              />
              <button class="btn-primary" :disabled="!selectedOf(g).length || !courierFor[g.merchant.id] || busy" @click="assign(g)"><Icone nom="retourner" /> Confier le retour ({{ selectedOf(g).length }} colis)</button>
            </div>
          </div>
        </div>
      </div>
    </section>

  </div>
</template>

<script setup>
import CoursesTabs from '../../components/CoursesTabs.vue'
import Icone from '../../components/ui/Icone.vue'
import ReturnHandoverReview from '../../components/admin/ReturnHandoverReview.vue'
import SearchSelect from '../../components/SearchSelect.vue'
import { computed, onMounted, reactive, ref } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'
import { dateTime, money } from '../../utils/format'
import { confirmDialog, promptDialog } from '../../composables/useDialog'

/**
 * Retours marchands : une ligne repliée par e-commerçant (combien, où, depuis quand) ; ses colis se chargent quand on la
 * déplie, et le bon de retour se crée de là. Les vieux colis de la reprise se closent en une fois (annulable).
 */
const FILTERS = [
  { value: 'all', label: 'Tous' },
  { value: 'hub', label: 'Au dépôt' },
  { value: 'held', label: 'Chez un livreur' },
  { value: 'old', label: 'Depuis plus de 7 jours' },
  { value: 'legacy', label: 'De la reprise' },
]
const OLD_DAYS = 7

const auth = useAuthStore()
const toasts = useToastStore()
const candidates = ref([])
const total = ref(0)
const couriers = ref([])
const selected = ref([])
const courierFor = reactive({})
const opened = reactive({})
const orders = reactive({})
const loaded = ref(false)
const busy = ref(false)
const search = ref('')
const filter = ref('all')
const legacy = ref(null)
const closing = ref(false)
// Explication d'un retour et détail par livreur des vieux colis : à la demande
const help = ref(false)
const legacyOpen = ref(false)

const norm = (s) => (s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const isOld = (day) => day && (Date.now() - new Date(`${day}T12:00:00`).getTime()) / 86400000 > OLD_DAYS
const shortDate = (day) => (day ? new Date(`${day}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' }) : '')

const visible = computed(() => candidates.value.filter((g) => {
  if (search.value && !norm(g.merchant.business_name).includes(norm(search.value))) return false
  return {
    all: true,
    hub: g.total > g.held,
    held: g.held > 0,
    old: isOld(g.oldest),
    legacy: g.legacy > 0,
  }[filter.value]
}))
// Dans un e-commerçant déplié, le même filtre s'applique aux colis
function shownOrders(g) {
  return (orders[g.merchant.id] || []).filter((o) => ({
    all: true, hub: !o.held_by, held: !!o.held_by, old: isOld(o.delivery_day), legacy: o.legacy,
  }[filter.value]))
}
const selectedOf = (g) => shownOrders(g).filter((o) => selected.value.includes(o.id)).map((o) => o.id)
const holderCount = (g, courierId) => (orders[g.merchant.id] || []).filter((o) => o.held_by?.id === courierId).length

function toggleAll(g, on) {
  const ids = shownOrders(g).map((o) => o.id)
  selected.value = on ? [...new Set([...selected.value, ...ids])] : selected.value.filter((id) => !ids.includes(id))
}

async function toggle(g) {
  const id = g.merchant.id
  opened[id] = !opened[id]
  if (!opened[id] || orders[id]) return
  try {
    const list = (await http.get('/return-slips/candidates', { params: { merchant_id: id } })).data.data
    orders[id] = list
    // Par défaut : tous ses colis cochés, livreur qui en a déjà le plus en main
    selected.value = [...new Set([...selected.value, ...list.map((o) => o.id)])]
    const holders = list.filter((o) => o.held_by).map((o) => o.held_by.id)
    if (!courierFor[id] && holders.length) courierFor[id] = holders.sort((a, b) => holders.filter((x) => x === b).length - holders.filter((x) => x === a).length)[0]
  } catch (e) {
    opened[id] = false
    toasts.error(apiErrorMessage(e))
  }
}

async function load() {
  const { data } = await http.get('/return-slips')
  candidates.value = data.candidates
  total.value = data.candidates_total
  // Les listes dépliées sont rechargées à la demande
  for (const key of Object.keys(orders)) delete orders[key]
  for (const key of Object.keys(opened)) opened[key] = false
  loaded.value = true
  window.dispatchEvent(new Event('returns-changed'))
}

async function loadLegacy() {
  if (!auth.can('settings.manage')) return
  legacy.value = (await http.get('/company/legacy-purge/returns').catch(() => null))?.data?.data ?? null
}

async function closeLegacy(courierId, count, name = null) {
  const who = name ? ` (${name})` : ''
  const answer = await promptDialog(`Clore comme retournés ${count} vieux colis de la reprise${who} ? Ils sortent des retours et des courses en retard ; l'argent n'est pas touché. Annulable pendant 7 jours.\n\nTapez CLÔTURER pour confirmer.`)
  if (answer === null) return
  closing.value = true
  try {
    const { data } = await http.post('/company/legacy-purge/returns', { courier_id: courierId, confirm: answer.trim().toUpperCase() })
    toasts.success(`${data.data.done} colis clos comme retournés.`)
    await Promise.all([load(), loadLegacy()])
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    closing.value = false
  }
}

async function undoLegacy() {
  if (!await confirmDialog(`Annuler la clôture de ${legacy.value.last.done} colis ? Ils redeviennent « à rendre ».`)) return
  closing.value = true
  try {
    const { data } = await http.post(`/company/legacy-purge/${legacy.value.last.id}/undo`)
    toasts.success(`${data.data.restored} colis remis à rendre.`)
    await Promise.all([load(), loadLegacy()])
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    closing.value = false
  }
}

// Confier les colis cochés au livreur choisi : missions de retour ; la remise se fait par le QR code du livreur
async function assign(g) {
  busy.value = true
  try {
    const { data } = await http.post('/return-slips/assign', { merchant_id: g.merchant.id, courier_id: courierFor[g.merchant.id], order_ids: selectedOf(g) })
    const name = couriers.value.find((c) => c.id === courierFor[g.merchant.id])?.name || 'le livreur'
    toasts.success(`${data.data.assigned} colis confié(s) à ${name}. Chez ${g.merchant.business_name}, il fera scanner son QR code.`)
    await load()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

onMounted(async () => {
  load()
  loadLegacy()
  couriers.value = (await http.get('/couriers')).data.data
})
</script>
