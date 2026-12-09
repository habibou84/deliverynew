<template>
  <div class="card p-4 space-y-3">
    <div class="flex flex-wrap items-baseline justify-between gap-2">
      <h2 class="font-semibold">🧩 Fonctionnalités</h2>
      <p v-if="rows" class="text-sm text-slate-600">{{ rows.filter((f) => f.on).length }} active(s) sur {{ rows.length }} · {{ rows.filter((f) => f.override).length }} exception(s)</p>
    </div>
    <p class="text-sm text-slate-600">
      Chaque ligne suit sa règle (formule, ouverte à toutes, ou sur autorisation), sauf décision de Jibiat : « Offrir » l'allume sans changer la formule, « Couper » l'éteint.
      <span v-if="!owner && canDecide">Le Support peut offrir pour {{ maxDays }} jours au plus.</span>
    </p>
    <p v-if="error" class="field-error">{{ error }}</p>
    <p v-else-if="!rows" class="text-sm text-slate-600">Chargement…</p>

    <div v-else class="overflow-x-auto">
      <table class="w-full min-w-[620px] text-sm">
        <tbody>
          <template v-for="family in families" :key="family.name">
            <tr><td colspan="3" class="bg-slate-50 px-2 py-1 text-xs font-semibold uppercase tracking-wide text-slate-600">{{ family.name }}</td></tr>
            <tr v-for="f in family.items" :key="f.key" class="border-b last:border-0 align-top">
              <td class="px-2 py-2">
                <p :class="['font-medium', f.parent ? 'pl-4' : '']"><span v-if="f.parent" class="text-slate-400">↳ </span>{{ f.label }}</p>
                <p :class="['text-xs text-slate-600', f.parent ? 'pl-4' : '']">{{ f.description }}</p>
              </td>
              <td class="px-2 py-2 whitespace-nowrap">
                <span :class="['rounded-full px-2 py-0.5 text-xs font-medium', badge(f)]">{{ status(f) }}</span>
                <p class="mt-1 max-w-56 whitespace-normal text-xs text-slate-600">{{ why(f) }}</p>
              </td>
              <td class="px-2 py-2 whitespace-nowrap text-right">
                <div v-if="canDecide" class="inline-flex overflow-hidden rounded-lg ring-1 ring-slate-300 text-xs">
                  <button v-if="owner" type="button" :aria-pressed="!f.override" :class="['px-2.5 py-1.5', !f.override ? 'bg-slate-800 text-white font-medium' : 'bg-white hover:bg-slate-50']" @click="reset(f)">Règle normale</button>
                  <button type="button" :aria-pressed="f.override?.state === 'on'" :class="['px-2.5 py-1.5', f.override?.state === 'on' ? 'bg-sky-600 text-white font-medium' : 'bg-white hover:bg-slate-50']" @click="open(f, 'on')">Offrir</button>
                  <button v-if="owner" type="button" :aria-pressed="f.override?.state === 'off'" :class="['px-2.5 py-1.5', f.override?.state === 'off' ? 'bg-red-600 text-white font-medium' : 'bg-white hover:bg-slate-50']" @click="open(f, 'off')">Couper</button>
                </div>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>

    <!-- Décision : motif obligatoire, date de fin facultative (obligatoire pour le Support) -->
    <form v-if="form" class="rounded-lg bg-slate-50 p-3 space-y-3 text-sm" @submit.prevent="submit">
      <p class="font-medium">{{ form.state === 'on' ? 'Offrir' : 'Couper' }} « {{ form.feature.label }} » pour {{ company.name }}</p>
      <div class="grid gap-3 sm:grid-cols-3">
        <div class="sm:col-span-2">
          <label class="label" for="cf-reason">Motif (obligatoire, inscrit au journal)</label>
          <input id="cf-reason" v-model.trim="form.reason" class="input" required minlength="3" maxlength="300" :placeholder="form.state === 'on' ? 'Ex. : essai de 14 jours avant de passer au Pro' : 'Ex. : abus constaté, vu avec le gérant'">
        </div>
        <div>
          <label class="label" for="cf-until">Jusqu'au (compris)</label>
          <input id="cf-until" v-model="form.until" type="date" class="input" :min="today()" :max="owner ? undefined : maxDate" :required="!owner">
          <p class="mt-1 text-xs text-slate-600">{{ owner ? 'Vide : sans date de fin.' : `Au plus tard le ${date(maxDate)}.` }} Ensuite, retour à la formule.</p>
        </div>
      </div>
      <p v-if="formError" class="field-error">{{ formError }}</p>
      <div class="flex gap-2">
        <button class="btn-primary" :disabled="saving">{{ form.state === 'on' ? 'Offrir' : 'Couper' }}</button>
        <button type="button" class="btn-secondary" @click="form = null">Annuler</button>
      </div>
    </form>
  </div>
</template>

<script setup>
import { computed, onMounted, ref } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { confirmDialog } from '../../composables/useDialog'
import { consoleCan } from '../../roles'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'
import { date, money, today } from '../../utils/format'

/** Fiche entreprise de la console : état de chaque fonctionnalité, sa raison, et la décision de Jibiat (offrir, couper) */
const props = defineProps({ company: { type: Object, required: true } })

const auth = useAuthStore()
const toasts = useToastStore()
const owner = computed(() => consoleCan(auth.role, 'owner'))
const canDecide = computed(() => consoleCan(auth.role, 'support'))
const rows = ref(null)
const maxDays = ref(14)
const error = ref('')
const form = ref(null)
const formError = ref('')
const saving = ref(false)

const url = computed(() => `/console/companies/${props.company.id}/features`)
const maxDate = computed(() => new Date(Date.now() + maxDays.value * 86400000).toISOString().slice(0, 10))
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

const status = (f) => ({ switch: 'Éteinte', offered: 'Offerte', cut: 'Coupée', grant: 'Non accordée' }[f.source] || (f.on ? 'Active' : 'Non incluse'))
const badge = (f) => ({ switch: 'bg-red-100 text-red-700', cut: 'bg-red-100 text-red-700', offered: 'bg-sky-100 text-sky-800' }[f.source] || (f.on ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'))
function why(f) {
  const plan = props.company.plan?.name
  // Détail d'un module qui n'a pas de réglage propre : il suit son module
  if (f.via) return `Suit « ${rows.value.find((r) => r.key === f.via)?.label || f.via} » : ${f.on ? 'active' : 'inactive'} comme lui.`
  if (f.source === 'switch') return 'Éteinte pour toute la plateforme (Fonctionnalités).'
  if (f.source === 'offered' || f.source === 'cut') {
    return `${f.source === 'offered' ? 'Offerte' : 'Coupée'} par ${f.override?.by || 'Jibiat'}${f.until ? ` jusqu'au ${date(f.until)}` : ''} · ${f.reason}`
  }
  if (f.source === 'beta') return 'En bêta : « Offrir » pour inviter cette entreprise.'
  if (f.source === 'option') {
    return f.on ? `Option payante active (${money(f.option_price)} / mois).` : `En option dans la formule ${plan || ''} (${money(f.option_price)} / mois) : pas demandée ou pas encore acceptée.`
  }
  if (f.source === 'pro') return f.on ? 'Comprise dans le Pro, en service.' : 'Fait partie du Pro, à l\'arrêt.'
  if (f.source === 'unlimited') return 'Sans formule : tout est compris.'
  if (f.source === 'base') return 'Ouverte à toutes les entreprises.'
  if (f.source === 'grant') return 'Sur autorisation : « Offrir » pour l\'accorder à cette entreprise.'
  if (f.tier !== 'module' || f.parent) return f.on ? `Ajoutée par la formule ${plan || ''}.` : `Retirée par la formule ${plan || ''}.`
  return f.on ? `Incluse dans la formule ${plan || ''}.` : `Pas dans la formule ${plan || ''}.`
}

function apply(response) {
  rows.value = response.data.data
  maxDays.value = response.data.meta.support_max_days
}

function open(feature, state) {
  formError.value = ''
  form.value = { feature, state, reason: '', until: owner.value ? '' : maxDate.value }
}

async function submit() {
  saving.value = true
  formError.value = ''
  try {
    apply(await http.put(`${url.value}/${form.value.feature.key}`, { state: form.value.state, reason: form.value.reason, until: form.value.until || null }))
    toasts.success(form.value.state === 'on' ? 'Fonctionnalité offerte.' : 'Fonctionnalité coupée.')
    form.value = null
  } catch (e) {
    formError.value = apiErrorMessage(e)
  } finally {
    saving.value = false
  }
}

async function reset(feature) {
  if (!feature.override) return
  if (!await confirmDialog(`Revenir à la règle normale pour « ${feature.label} » ? L'exception en cours s'arrête tout de suite.`)) return
  try {
    apply(await http.put(`${url.value}/${feature.key}`, { state: null }))
    toasts.success('Retour à la règle normale.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

onMounted(async () => {
  try {
    apply(await http.get(url.value))
  } catch (e) {
    error.value = apiErrorMessage(e)
  }
})
</script>
