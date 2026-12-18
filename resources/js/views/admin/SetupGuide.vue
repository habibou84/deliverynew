<template>
  <div class="mx-auto max-w-6xl space-y-4">
    <section class="card p-4 sm:p-5">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 class="text-2xl font-bold">Mise en route</h1>
          <p class="text-[15px] text-slate-600">On règle {{ auth.user?.company?.name || 'votre entreprise' }} ensemble, une étape à la fois. « Montre-moi » vous emmène au bon endroit ; chaque étape se coche toute seule quand le réglage est fait.</p>
        </div>
        <p v-if="guide" class="text-[15px] font-semibold tabular-nums text-emerald-800">
          {{ guide.ready ? 'L\'essentiel est en place' : `${guide.essentials.done} sur ${guide.essentials.total} étapes essentielles faites` }}
        </p>
      </div>
      <div v-if="guide" class="mt-3 h-2 overflow-hidden rounded-full bg-slate-100" role="progressbar" :aria-valuenow="guide.essentials.done" :aria-valuemax="guide.essentials.total" aria-label="Étapes essentielles faites">
        <div class="h-full rounded-full bg-emerald-700 transition-all duration-700" :style="{ width: `${percent(guide.essentials)}%` }" />
      </div>
    </section>

    <p v-if="error" class="field-error">{{ error }}</p>

    <!-- Bilan de santé : ce qui se dérègle après la mise en route -->
    <section v-if="guide?.health.length" class="card space-y-2 p-4">
      <h2 class="font-semibold">Bilan de santé</h2>
      <ul class="space-y-1">
        <li v-for="h in guide.health" :key="h.text" class="flex flex-wrap items-start justify-between gap-2 text-sm">
          <span :class="h.level === 'alert' ? 'text-red-700' : 'text-amber-800'">{{ h.text }}</span>
          <RouterLink :to="{ path: h.to, query: { depuis: 'mise-en-route' } }" class="whitespace-nowrap text-blue-700 underline">Corriger</RouterLink>
        </li>
      </ul>
    </section>

    <div v-if="guide" class="grid gap-4 lg:grid-cols-[20rem_1fr]">
      <!-- Étape en cours -->
      <section v-if="step" :key="step.key" class="guide-card card order-1 p-5 sm:p-6 lg:order-2">
        <p class="text-[13px] font-medium text-slate-600">Étape {{ number(step) }} · {{ chapterOf(step).label }}</p>
        <div class="mt-1 flex flex-wrap items-center gap-2">
          <h2 class="text-xl font-semibold">{{ step.title }}</h2>
          <span v-if="locked(step)" class="rounded-full bg-amber-400 px-2 py-0.5 text-xs font-bold text-slate-900">PRO</span>
          <span v-else :class="['rounded-full px-2 py-0.5 text-xs font-semibold', STATUS[step.status].cls]">{{ step.skipped ? 'Plus tard' : STATUS[step.status].label }}</span>
        </div>

        <div class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-4">
          <p class="text-sm font-semibold text-emerald-800">Pourquoi c'est utile</p>
          <p class="mt-1 text-[15px] text-slate-900">{{ step.why }}</p>
        </div>

        <template v-if="!locked(step)">
          <p class="mt-4 text-sm font-semibold text-slate-800">Où vous en êtes</p>
          <ul class="mt-1 space-y-1 text-[15px] text-slate-800">
            <li v-for="line in step.lines" :key="line">{{ line }}</li>
          </ul>
          <!-- Course d'essai : où elle en est -->
          <template v-if="step.test">
            <ol class="mt-2 space-y-1 text-sm">
              <li v-for="c in step.test.checkpoints" :key="c.label" :class="['flex items-center gap-2', c.done ? 'text-emerald-800' : 'text-slate-600']">
                <span :class="['grid h-5 w-5 place-items-center rounded-full text-xs', c.done ? 'bg-emerald-700 text-white' : 'border border-slate-400']" aria-hidden="true">{{ c.done ? '✓' : '' }}</span>{{ c.label }}
              </li>
            </ol>
            <p class="mt-2 rounded bg-amber-50 px-2 py-1 text-sm text-amber-900">Ne versez pas l'argent de cette course à la caisse : une fois versé, la course d'essai ne peut plus être effacée.</p>
          </template>
        </template>

        <p class="mt-4 flex items-center gap-2 text-sm text-slate-600">
          <Icone nom="menu" taille="petite" />
          <template v-if="step.menu">Dans le menu : <strong class="text-slate-900">{{ where || step.action.label }}</strong></template>
          <template v-else>Sur cette page, juste en dessous</template>
        </p>

        <!-- Module du Pro éteint : on peut voir comment il marche -->
        <template v-if="locked(step)">
          <p class="mt-4 rounded-xl border border-amber-200 bg-amber-50 p-4 text-[15px] text-amber-900">
            <strong>Module du Pro.</strong> Regardez comment il marche ; pour l'allumer, passez au Pro : vous payez seulement à la course livrée.
          </p>
          <div class="mt-4 flex flex-wrap gap-2">
            <button type="button" class="btn-primary" @click="show(step)">Voir comment il marche</button>
            <RouterLink :to="{ path: '/admin/pro', query: { module: step.feature } }" class="btn-secondary">Essayer le Pro</RouterLink>
          </div>
        </template>
        <div v-else class="mt-5 flex flex-wrap items-center gap-2">
          <button type="button" class="btn-primary" @click="show(step)"><Icone nom="ouvrir" taille="petite" /> Montre-moi</button>
          <template v-if="step.key === 'first_delivery'">
            <button v-if="!step.test" type="button" data-guide="test-order" :class="step.status === 'done' ? 'btn-secondary' : 'btn-success'" :disabled="busy" @click="startTest">
              {{ step.status === 'done' ? 'Faire une autre course d\'essai' : 'Lancer une course d\'essai' }}
            </button>
            <RouterLink v-else data-guide="test-order" :to="goTo(step)" class="btn-secondary" @click="remember(step)">{{ step.action.label }}</RouterLink>
            <button v-if="step.test" type="button" class="btn-secondary text-red-700" :disabled="busy" @click="cleanTest">Effacer la course d'essai</button>
          </template>
          <RouterLink v-else :to="goTo(step)" class="btn-secondary" @click="remember(step)">{{ step.status === 'done' ? 'Revoir' : 'J\'y vais seul' }}</RouterLink>
          <button v-if="!step.essential && step.status !== 'done'" type="button" class="min-h-10 rounded-lg px-3 text-sm text-slate-600 hover:bg-slate-100" :disabled="busy" @click="skip(step, !step.skipped)">
            {{ step.skipped ? 'Reprendre cette étape' : 'Passer pour l\'instant' }}
          </button>
        </div>

        <div class="mt-6 flex items-center justify-between border-t border-slate-100 pt-4">
          <button type="button" class="btn-secondary min-h-10" :disabled="index <= 0" @click="go(-1)">← Précédente</button>
          <button type="button" class="btn-secondary min-h-10" :disabled="index >= visibleSteps.length - 1" @click="go(1)">Suivante →</button>
        </div>
      </section>

      <!-- Les étapes, par chapitre -->
      <nav class="card order-2 p-3 lg:order-1" aria-label="Étapes de la mise en route">
        <div v-for="c in chapters" :key="c.key" class="mb-3 last:mb-0">
          <div class="flex items-center justify-between gap-2 px-2 pb-1 pt-2">
            <p class="text-[13px] font-semibold uppercase tracking-wide text-slate-600">{{ c.label }}</p>
            <span :class="['rounded-full px-2 py-0.5 text-xs font-semibold', c.tagCls]">{{ c.tag }}</span>
          </div>
          <button
            v-for="s in c.steps" :key="s.key" type="button"
            :class="['flex min-h-10 w-full items-center gap-2.5 rounded-lg px-2 py-1.5 text-left text-[15px]', s.key === current ? 'bg-emerald-50 font-semibold text-emerald-950' : 'hover:bg-slate-50']"
            :aria-current="s.key === current ? 'step' : undefined"
            @click="select(s.key)"
          >
            <span :class="['grid h-6 w-6 shrink-0 place-items-center rounded-full text-xs font-semibold', dot(s), s.key === celebrated ? 'guide-check' : '']" aria-hidden="true">{{ s.status === 'done' && !locked(s) ? '✓' : number(s) }}</span>
            <span :class="['min-w-0 flex-1', s.skipped ? 'text-slate-600 line-through' : '']">{{ s.title }}</span>
            <span class="sr-only">{{ locked(s) ? 'Module du Pro' : STATUS[s.status].label }}</span>
          </button>
        </div>
      </nav>
    </div>

    <p v-else-if="!error" class="text-sm text-slate-600">Chargement…</p>
  </div>
</template>

<script setup>
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { RouterLink, useRoute, useRouter } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import Icone from '../../components/ui/Icone.vue'
import { confirmDialog } from '../../composables/useDialog'
import { guideStep, setGuideStep } from '../../composables/useGuideStep'
import { menuPath, startTour, stepUrl } from '../../composables/useGuideTour'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'

/**
 * Mise en route : trois chapitres (prêt à livrer, bien travailler, le Pro), une étape à la fois, vérifiée par le
 * serveur sur les vraies données. « Montre-moi » lance la visite animée dans le vrai menu ; un module du Pro éteint
 * se regarde sans compter.
 */
const STATUS = {
  done: { label: 'Fait', cls: 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200' },
  partial: { label: 'À compléter', cls: 'bg-amber-50 text-amber-900 ring-1 ring-amber-200' },
  todo: { label: 'À faire', cls: 'bg-slate-100 text-slate-700 ring-1 ring-slate-300' },
}

const auth = useAuthStore()
const toasts = useToastStore()
const route = useRoute()
const router = useRouter()
const guide = ref(null)
const error = ref('')
const busy = ref(false)
const current = ref(null)
const celebrated = ref(null)
const where = ref('')

const percent = (c) => (c.total ? Math.round((c.done / c.total) * 100) : 0)
const locked = (s) => !s.available
// Module du Pro : montré s'il est ouvert, ou s'il peut l'être avec le Pro
const shown = (s) => s.available || auth.isPro(s.feature)
const visibleSteps = computed(() => (guide.value?.steps ?? []).filter(shown))
const step = computed(() => visibleSteps.value.find((s) => s.key === current.value) ?? null)
const index = computed(() => visibleSteps.value.findIndex((s) => s.key === current.value))
const number = (s) => visibleSteps.value.indexOf(s) + 1

const chapters = computed(() => {
  const steps = visibleSteps.value
  const proOn = steps.some((s) => s.chapter === 'pro' && s.available)
  return [
    { key: 'ready', label: 'Prêt à livrer', tag: 'Essentiel', tagCls: 'bg-amber-50 text-amber-900 ring-1 ring-amber-200' },
    { key: 'better', label: 'Bien travailler', tag: 'Conseillé', tagCls: 'bg-blue-50 text-blue-800 ring-1 ring-blue-200' },
    { key: 'pro', label: proOn ? 'Vos modules Pro' : 'Le Pro travaille pour vous', tag: 'PRO', tagCls: 'bg-amber-400 text-slate-900' },
  ].map((c) => ({ ...c, steps: steps.filter((s) => s.chapter === c.key) })).filter((c) => c.steps.length)
})
const chapterOf = (s) => chapters.value.find((c) => c.key === s.chapter) ?? { label: '' }
const dot = (s) => (locked(s) ? 'bg-amber-50 text-amber-900 ring-1 ring-amber-300'
  : s.status === 'done' ? 'bg-emerald-700 text-white'
    : s.skipped ? 'border border-dashed border-slate-400 text-slate-600' : 'border border-slate-400 text-slate-700')

const firstToDo = () => visibleSteps.value.find((s) => s.available && s.status !== 'done' && !s.skipped) ?? visibleSteps.value[0]
const goTo = (s) => stepUrl(s)

function select(key) {
  current.value = key
  router.replace({ query: { ...route.query, etape: key } })
}
function go(offset) {
  const next = visibleSteps.value[index.value + offset]
  if (next) select(next.key)
}
function remember(s) {
  setGuideStep(s)
}
function show(s) {
  setGuideStep(s)
  startTour(s)
}

// « Dans le menu » : lu dans le vrai menu, qui suit les déplacements et les renommages
watch(step, async (s) => {
  await nextTick()
  where.value = s?.menu ? menuPath(s.menu) : ''
}, { immediate: true })

async function load() {
  try {
    guide.value = (await http.get('/setup')).data.data
  } catch (e) {
    error.value = apiErrorMessage(e)
    return
  }
  const back = guideStep.value
  const fresh = back && guide.value.steps.find((s) => s.key === back.key)
  // Retour d'un réglage : l'étape vient d'être faite, on le fête et on passe à la suivante
  if (fresh && fresh.status === 'done' && back.status !== 'done') {
    toasts.success(`Étape faite : ${fresh.title}`)
    celebrated.value = fresh.key
    setGuideStep(null)
    current.value = firstToDo()?.key
    return
  }
  const asked = route.query.etape
  current.value = (asked && visibleSteps.value.some((s) => s.key === asked) ? asked : null) ?? back?.key ?? firstToDo()?.key
}

// Course d'essai : créée puis ouverte ; effacée avec tout ce qu'elle a produit
async function startTest() {
  busy.value = true
  error.value = ''
  try {
    const { data } = await http.post('/setup/test-order')
    setGuideStep(step.value)
    router.push({ path: `/admin/courses/${data.data.order_id}`, query: { depuis: 'mise-en-route' } })
  } catch (e) {
    error.value = apiErrorMessage(e)
  } finally {
    busy.value = false
  }
}

async function cleanTest() {
  if (!await confirmDialog('Effacer la course d\'essai ? Son journal, les gains du livreur et l\'argent encaissé sont effacés aussi.')) return
  busy.value = true
  error.value = ''
  try {
    guide.value = (await http.delete('/setup/test-order')).data.data
  } catch (e) {
    error.value = apiErrorMessage(e)
  } finally {
    busy.value = false
  }
}

async function skip(s, skipped) {
  busy.value = true
  try {
    guide.value = (await http.post('/setup/skip', { step: s.key, skipped })).data.data
    if (skipped) current.value = firstToDo()?.key ?? s.key
  } catch (e) {
    error.value = apiErrorMessage(e)
  } finally {
    busy.value = false
  }
}

onMounted(async () => {
  await load()
  // Parcours ouvert : il ne s'ouvrira plus tout seul à la connexion
  if (guide.value && !guide.value.seen) http.post('/setup/seen').catch(() => {})
})
</script>

<style scoped>
.guide-card { animation: card-in 0.3s ease-out; }
.guide-check { animation: check-pop 0.6s ease-out 2; }
@keyframes card-in { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
@keyframes check-pop { 0% { transform: scale(0.4); } 60% { transform: scale(1.2); } 100% { transform: scale(1); } }
@media (prefers-reduced-motion: reduce) { .guide-card, .guide-check { animation: none; } }
</style>
