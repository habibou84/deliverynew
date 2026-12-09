<template>
  <div class="space-y-4">
    <div>
      <h1 class="text-xl font-bold">Fonctionnalités</h1>
      <p class="text-sm text-slate-600">
        Le catalogue de ce que les entreprises peuvent utiliser. L'interrupteur général passe avant tout : une fonctionnalité éteinte ici
        l'est pour toutes les entreprises, quelle que soit leur formule. « Bêta » la réserve aux entreprises à qui vous l'offrez.
        Pour une seule entreprise, ouvrez sa fiche ; pour plusieurs, cochez-les dans la liste des entreprises.
      </p>
    </div>
    <p v-if="error" class="field-error">{{ error }}</p>
    <p v-else-if="!rows" class="text-slate-600">Chargement…</p>

    <div v-for="family in families" :key="family.name" class="card overflow-x-auto">
      <table class="w-full min-w-[640px] text-sm">
        <thead class="text-left text-xs uppercase tracking-wide text-slate-600">
          <tr>
            <th class="px-4 py-2">{{ family.name }}</th>
            <th class="px-4 py-2 whitespace-nowrap">Entreprises</th>
            <th class="px-4 py-2 whitespace-nowrap">Formules</th>
            <th class="px-4 py-2 whitespace-nowrap">Exceptions</th>
            <th class="px-4 py-2 whitespace-nowrap">Interrupteur général</th>
          </tr>
        </thead>
        <tbody class="divide-y">
          <tr v-for="f in family.items" :key="f.key" :class="!f.enabled ? 'bg-red-50' : (f.beta ? 'bg-amber-50' : '')">
            <td class="px-4 py-3">
              <p :class="['font-medium', f.parent ? 'pl-4' : '']"><span v-if="f.parent" class="text-slate-400">↳ </span>{{ f.label }}</p>
              <p :class="['text-xs text-slate-600', f.parent ? 'pl-4' : '']">{{ f.description }}</p>
            </td>
            <td class="px-4 py-3 whitespace-nowrap tabular-nums">
              <RouterLink :to="`/console/entreprises?fonctionnalite=${f.key}`" class="text-blue-600" :title="`Voir les entreprises qui ont « ${f.label} »`">{{ f.companies }} sur {{ total }}</RouterLink>
              <div class="mt-1 h-1.5 w-24 overflow-hidden rounded-full bg-slate-200" aria-hidden="true"><div class="h-full rounded-full bg-emerald-500" :style="{ width: `${total ? Math.round(f.companies * 100 / total) : 0}%` }" /></div>
            </td>
            <td class="px-4 py-3 whitespace-nowrap text-xs text-slate-600">
              <template v-if="f.tier === 'base' && !f.plans_option">Toutes</template>
              <template v-else>{{ f.plans_included }} incluse(s)</template>
              <span v-if="f.plans_option" class="block text-violet-800">{{ f.plans_option }} en option<template v-if="f.paid"> · {{ f.paid }} active(s), {{ money(f.paid_revenue) }} / mois</template></span>
            </td>
            <td class="px-4 py-3 whitespace-nowrap text-xs">
              <span v-if="f.offered" class="mr-1 rounded-full bg-sky-100 px-2 py-0.5 text-sky-800">{{ f.offered }} offerte(s)</span>
              <span v-if="f.cut" class="rounded-full bg-red-100 px-2 py-0.5 text-red-700">{{ f.cut }} coupée(s)</span>
              <span v-if="!f.offered && !f.cut" class="text-slate-600">—</span>
            </td>
            <td class="px-4 py-3 whitespace-nowrap">
              <span v-if="!owner" :class="['rounded-full px-2 py-0.5 text-xs font-medium', !f.enabled ? 'bg-red-100 text-red-700' : (f.beta ? 'bg-amber-100 text-amber-900' : 'bg-emerald-100 text-emerald-800')]">{{ !f.enabled ? 'Éteinte pour tous' : (f.beta ? 'Bêta' : 'Allumée') }}</span>
              <div v-else class="inline-flex overflow-hidden rounded-lg ring-1 ring-slate-300 text-xs">
                <button type="button" :disabled="busy === f.key" :aria-pressed="modeOf(f) === 'on'" :class="['px-3 py-1.5', modeOf(f) === 'on' ? 'bg-emerald-600 text-white font-medium' : 'bg-white hover:bg-slate-50']" @click="set(f, 'on')">Allumée</button>
                <button type="button" :disabled="busy === f.key" :aria-pressed="modeOf(f) === 'beta'" :class="['px-3 py-1.5', modeOf(f) === 'beta' ? 'bg-amber-500 text-white font-medium' : 'bg-white hover:bg-slate-50']" title="Réservée aux entreprises à qui vous l'offrez" @click="set(f, 'beta')">Bêta</button>
                <button type="button" :disabled="busy === f.key" :aria-pressed="modeOf(f) === 'off'" :class="['px-3 py-1.5', modeOf(f) === 'off' ? 'bg-red-600 text-white font-medium' : 'bg-white hover:bg-slate-50']" @click="set(f, 'off')">Éteinte pour tous</button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { confirmDialog } from '../../composables/useDialog'
import { consoleCan } from '../../roles'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'
import { money } from '../../utils/format'

/** Console › Fonctionnalités : catalogue par famille, entreprises qui y ont droit, interrupteur général (Propriétaire) */
const auth = useAuthStore()
const toasts = useToastStore()
const owner = computed(() => consoleCan(auth.role, 'owner'))
const rows = ref(null)
const total = ref(0)
const error = ref('')
const busy = ref('')

const families = computed(() => {
  const groups = []
  for (const f of rows.value || []) {
    let group = groups.find((g) => g.name === f.family)
    if (!group) groups.push(group = { name: f.family, items: [] })
    group.items.push(f)
  }
  // Le détail d'un module se range juste sous lui
  for (const group of groups) {
    const keys = group.items.map((f) => f.key)
    const tops = group.items.filter((f) => !f.parent || !keys.includes(f.parent))
    group.items = tops.flatMap((top) => [top, ...group.items.filter((f) => f.parent === top.key)])
  }
  return groups
})

function apply(response) {
  rows.value = response.data.data
  total.value = response.data.meta.companies
}

const modeOf = (f) => (!f.enabled ? 'off' : (f.beta ? 'beta' : 'on'))

async function set(feature, mode) {
  if (modeOf(feature) === mode) return
  const kept = feature.offered
  const questions = {
    off: `Éteindre « ${feature.label} » pour toutes les entreprises ? ${feature.companies} entreprise(s) y ont droit aujourd'hui. Vous pourrez la rallumer ici.`,
    beta: `Passer « ${feature.label} » en bêta ? Seules les entreprises à qui vous l'offrez la garderont (${kept} aujourd'hui) ; les autres la perdent, quelle que soit leur formule.`,
  }
  if (questions[mode] && !await confirmDialog(questions[mode])) return
  busy.value = feature.key
  try {
    apply(await http.put(`/console/features/${feature.key}`, { mode }))
    toasts.success({ on: `« ${feature.label} » allumée.`, beta: `« ${feature.label} » en bêta : offrez-la aux entreprises choisies.`, off: `« ${feature.label} » éteinte pour toutes les entreprises.` }[mode])
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = ''
  }
}

onMounted(async () => {
  try {
    apply(await http.get('/console/features'))
  } catch (e) {
    error.value = apiErrorMessage(e)
  }
})
</script>
