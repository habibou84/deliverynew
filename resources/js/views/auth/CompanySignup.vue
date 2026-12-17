<template>
  <div class="min-h-screen bg-slate-100 lg:flex lg:items-center lg:justify-center lg:p-8">
    <div class="w-full bg-white text-slate-900 lg:grid lg:max-w-5xl lg:grid-cols-[22rem_1fr] lg:overflow-hidden lg:rounded-3xl lg:shadow-2xl">
      <!-- Ordinateur : ce que l'on obtient, à côté du formulaire -->
      <aside class="hidden bg-gradient-to-br from-orange-950 via-slate-950 to-slate-950 p-9 text-white lg:block">
        <p class="text-xl font-bold">{{ appName }}</p>
        <p class="text-sm text-slate-300">Le logiciel des entreprises de livraison</p>
        <template v-if="options?.open">
          <h2 class="mt-8 text-2xl font-bold leading-tight">{{ pitch.title }}</h2>
          <ul class="mt-7 space-y-5">
            <li v-for="p in pitch.perks" :key="p.title" class="flex gap-3">
              <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-white/10" aria-hidden="true">{{ p.icon }}</span>
              <span><span class="block font-semibold">{{ p.title }}</span><span class="block text-sm text-slate-300">{{ p.text }}</span></span>
            </li>
          </ul>
          <p v-if="pitch.gift" class="mt-8 rounded-2xl bg-emerald-500/15 p-4 ring-1 ring-emerald-400/40">
            <span class="block font-bold text-emerald-300">🎁 {{ pitch.gift }}</span>
            <span class="block text-sm text-emerald-100">Créditées dès la création de votre espace</span>
          </p>
        </template>
      </aside>

      <div>
        <!-- Téléphone : le nom, puis une bande courte qui s'ouvre -->
        <div class="bg-slate-950 px-5 py-4 text-white lg:hidden">
          <p class="text-lg font-bold">{{ appName }}</p>
        </div>
        <details v-if="options?.open && !done" class="group border-b border-emerald-200 bg-emerald-50 px-5 py-3 text-sm text-emerald-900 lg:hidden">
          <summary class="flex cursor-pointer list-none items-center justify-between gap-3">
            <span><strong>{{ pitch.short }}</strong><template v-if="pitch.gift"> · 🎁 {{ pitch.gift }}</template></span>
            <span class="shrink-0 font-semibold underline">Détail <span class="inline-block transition group-open:rotate-180" aria-hidden="true">▾</span></span>
          </summary>
          <ul class="mt-3 space-y-2">
            <li v-for="p in pitch.perks" :key="p.title"><strong>{{ p.title }}.</strong> {{ p.text }}.</li>
          </ul>
        </details>

        <div class="px-5 py-7 sm:px-10 lg:py-9">
          <div v-if="!options" class="py-10 text-center text-slate-600">Chargement…</div>

          <div v-else-if="done" class="space-y-4 py-4 text-center">
            <p class="text-5xl">🎉</p>
            <h1 class="text-2xl font-bold">Votre espace est prêt !</h1>
            <p class="text-slate-600">
              Adresse de votre entreprise : <strong class="break-all">{{ host(done.url) }}</strong><br>
              Gardez-la : c'est aussi celle de vos marchands et de vos livreurs.
            </p>
            <p v-if="done.company.trial_ends_at" class="text-sm text-slate-600">Essai gratuit jusqu'au {{ date(done.company.trial_ends_at) }}.</p>
            <p v-else-if="done.company.billing_mode === 'delivery' && done.company.pro_credits" class="text-sm font-medium text-emerald-700">🎁 {{ done.company.pro_credits }} courses Pro offertes pour commencer.</p>
            <a :href="done.login_url" :class="buttonClass + ' inline-block'">Ouvrir mon espace →</a>
          </div>

          <div v-else-if="!options.open" class="space-y-3 text-center">
            <h1 class="text-2xl font-bold">Créer mon entreprise</h1>
            <p class="text-slate-600">Les inscriptions sont fermées pour le moment. Contactez-nous pour ouvrir votre espace.</p>
          </div>

          <form v-else class="space-y-4" novalidate @submit.prevent="submit">
            <div>
              <h1 class="text-2xl font-bold">Créer mon entreprise de livraison</h1>
              <p class="mt-1 text-sm text-slate-600">Prêt en 2 minutes.</p>
            </div>

            <p v-if="error" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700" role="alert">{{ error }}</p>

            <h2 :class="stepClass"><span :class="stepDot">1</span>Votre entreprise</h2>

            <Field id="cs-name" label="Nom de l'entreprise" :error="errors.name">
              <input id="cs-name" v-model.trim="form.name" :class="inputClass" autocomplete="organization" required maxlength="255" placeholder="Ex. : Rapide Express" @input="suggestSlug">
            </Field>

            <Field id="cs-slug" label="Adresse de votre espace" :error="errors.slug || (slugState && !slugState.available ? slugState.message : '')">
              <div class="flex items-center rounded-xl border border-slate-300 bg-white focus-within:ring-2 focus-within:ring-orange-500">
                <input id="cs-slug" v-model.trim="form.slug" class="min-w-0 flex-1 bg-transparent px-4 py-3 text-base focus:outline-none" required minlength="3" maxlength="40" autocapitalize="none" spellcheck="false" @input="slugTouched = true; checkSlug()">
                <span class="whitespace-nowrap pr-4 text-slate-600">.{{ options.domain }}</span>
              </div>
              <p v-if="slugState?.available" class="mt-1 text-sm text-emerald-700">✓ Adresse libre</p>
              <p v-else-if="!slugState" class="mt-1 text-xs text-slate-600">Minuscules, chiffres et tirets.</p>
            </Field>

            <!-- À l'abonnement seulement : la formule à choisir (à la course livrée, rien à choisir) -->
            <fieldset v-if="!options.delivery" class="space-y-2">
              <legend :class="stepClass + ' mb-3'"><span :class="stepDot">2</span>Votre formule <span class="font-normal text-slate-600">(après l'essai gratuit)</span></legend>
              <label
                v-for="p in options.plans"
                :key="p.id"
                :class="['block cursor-pointer rounded-2xl border p-4', form.plan_id === p.id ? 'border-orange-600 ring-2 ring-orange-600 bg-orange-50/40' : 'border-slate-300']"
              >
                <div class="flex items-start gap-3">
                  <input v-model="form.plan_id" type="radio" name="plan" :value="p.id" class="mt-1">
                  <div class="flex-1">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                      <span class="font-semibold">{{ p.name }}</span>
                      <span v-if="p.percent_summary" class="font-bold">À la livraison</span>
                      <span v-else-if="!p.price_monthly" class="font-bold">Gratuit</span>
                      <span v-else class="font-bold">{{ money(p.price_monthly) }} <span class="text-sm font-normal text-slate-600">/ mois</span></span>
                    </div>
                    <p v-if="p.description" class="text-sm text-slate-600">{{ p.description }}</p>
                    <p class="mt-1 text-xs text-slate-600">
                      <template v-if="p.percent_summary">{{ p.percent_summary }}</template>
                      <template v-else>{{ p.included_orders ? `${p.included_orders} courses ${p.price_monthly ? 'incluses' : 'par mois'}` : 'Courses illimitées' }}</template><template v-if="!p.percent_summary && p.included_orders && p.overage_per_order">, puis {{ money(p.overage_per_order) }} la course</template>
                      · {{ p.max_couriers ? `${p.max_couriers} livreurs` : 'livreurs illimités' }}
                      <template v-if="p.features.length"> · {{ p.features.join(', ') }}</template>
                    </p>
                  </div>
                </div>
              </label>
              <p v-if="errors.plan_id" class="text-sm text-red-600">{{ errors.plan_id }}</p>
            </fieldset>

            <h2 :class="stepClass"><span :class="stepDot">{{ options.delivery ? 2 : 3 }}</span>Votre compte administrateur</h2>

            <div class="grid gap-4 sm:grid-cols-2">
              <Field id="cs-admin" label="Votre nom" :error="errors.admin_name">
                <input id="cs-admin" v-model.trim="form.admin_name" :class="inputClass" autocomplete="name" required maxlength="255" placeholder="Prénom et nom">
              </Field>
              <Field id="cs-phone" label="Téléphone" :error="errors.phone">
                <input id="cs-phone" v-model.trim="form.phone" :class="inputClass" type="tel" inputmode="tel" autocomplete="tel" required placeholder="07 00 00 00 00">
                <p class="mt-1 text-xs text-slate-600">Ce sera votre identifiant de connexion.</p>
              </Field>
              <div class="sm:col-span-2">
                <Field id="cs-email" label="E-mail (facultatif)" :error="errors.email">
                  <input id="cs-email" v-model.trim="form.email" :class="inputClass" type="email" autocomplete="email" placeholder="vous@exemple.ci">
                </Field>
              </div>
              <Field id="cs-password" label="Mot de passe" :error="errors.password">
                <input id="cs-password" v-model="form.password" :class="inputClass" type="password" autocomplete="new-password" required minlength="8">
                <p class="mt-1 text-xs text-slate-600">8 caractères au moins.</p>
              </Field>
              <Field id="cs-password2" label="Confirmez le mot de passe">
                <input id="cs-password2" v-model="form.password_confirmation" :class="inputClass" type="password" autocomplete="new-password" required minlength="8">
              </Field>
            </div>

            <!-- Champ invisible : seuls les robots le remplissent -->
            <input v-model="form.website" type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">

            <label class="flex items-start gap-2 text-sm text-slate-600">
              <input v-model="form.accept_terms" type="checkbox" class="mt-0.5">
              <span>
                J'accepte les <a href="/conditions" target="_blank" rel="noopener" class="font-medium text-orange-700 underline">conditions générales</a><template v-if="options.delivery">.</template>
                <template v-else>et d'être facturé selon la formule choisie à la fin de l'essai gratuit (paiement mensuel), sauf si j'arrête avant.</template>
              </span>
            </label>
            <p v-if="errors.accept_terms" class="-mt-2 text-sm text-red-600">{{ errors.accept_terms }}</p>

            <button :class="buttonClass + ' w-full text-lg disabled:opacity-60'" :disabled="saving">
              {{ saving ? 'Création de votre espace…' : (options.delivery ? 'Créer mon entreprise gratuitement' : 'Créer mon entreprise') }}
            </button>
            <p class="text-center text-sm text-slate-600">Déjà inscrit ? Connectez-vous à l'adresse de votre entreprise.</p>
          </form>
        </div>
      </div>
    </div>
  </div>
</template>

<script setup>
import { computed, defineComponent, h, onMounted, reactive, ref } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { date, money } from '../../utils/format'

// Champ avec libellé et message d'erreur
const Field = defineComponent({
  props: { id: String, label: String, error: String },
  setup(props, { slots }) {
    return () => h('div', [
      h('label', { for: props.id, class: 'block text-sm font-medium text-slate-700 mb-1' }, props.label),
      slots.default?.(),
      props.error ? h('p', { class: 'mt-1 text-sm text-red-600' }, props.error) : null,
    ])
  },
})

const inputClass = 'w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-base focus:outline-none focus:ring-2 focus:ring-orange-500 focus:border-transparent'
const buttonClass = 'rounded-xl bg-gradient-to-r from-orange-600 to-orange-500 px-6 py-3.5 font-semibold text-white'
const stepClass = 'flex items-center gap-2.5 pt-3 text-sm font-bold text-slate-700'
const stepDot = 'flex size-6 items-center justify-center rounded-full bg-orange-600 text-xs font-bold text-white'

const appName = document.title.split('·')[0].trim() || 'Jibiat'
const options = ref(null)
const form = reactive({
  name: '', slug: '', plan_id: null, admin_name: '', phone: '', email: '',
  password: '', password_confirmation: '', accept_terms: false, website: '',
})
const errors = ref({})
const error = ref('')
const saving = ref(false)
const done = ref(null)
const slugTouched = ref(false)
const slugState = ref(null)
let slugTimer = null

// Ce que l'on obtient, dit en peu de mots (panneau de gauche, bande du téléphone)
const pitch = computed(() => {
  const d = options.value?.delivery
  if (d) {
    const from = d.packs.length ? Math.ceil(Math.min(...d.packs.map((p) => p.price / Math.max(1, p.deliveries)))) : null
    return {
      title: 'Votre espace est gratuit, pour toujours.',
      short: 'Gratuit pour toujours',
      gift: d.welcome ? `${d.welcome} courses Pro offertes` : '',
      perks: [
        { icon: '✓', title: 'Tout pour gérer', text: 'Courses, livreurs, caisse, reversements : sans limite' },
        { icon: '⚡', title: 'Le Pro quand vous voulez', text: from ? `Dès ${from} F la course livrée ; annulée ou échouée, elle ne coûte rien` : 'Payé seulement à la course livrée' },
        { icon: '🛡', title: 'Rien à payer aujourd\'hui', text: 'Sans carte bancaire, rien n\'est prélevé sans votre accord' },
      ],
    }
  }
  const days = options.value?.trial_days
  return {
    title: days ? `${days} jours d'essai gratuit, sans engagement.` : 'Votre espace, prêt en 2 minutes.',
    short: days ? `${days} jours d'essai gratuit` : 'Sans engagement',
    gift: '',
    perks: [
      { icon: '✓', title: 'Tout pour gérer', text: 'Courses, livreurs, caisse, reversements et paie' },
      { icon: '🛡', title: 'Rien à payer aujourd\'hui', text: 'Sans carte bancaire, vous arrêtez quand vous voulez' },
      { icon: '🤝', title: 'Nous vous aidons', text: 'Zones, tarifs et livreurs : paramétrés avec vous' },
    ],
  }
})

function host(url) {
  return url.replace(/^https?:\/\//, '')
}

// « Rapide Express » → rapide-express
function slugify(text) {
  return text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
    .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 36).replace(/-+$/, '')
}

function suggestSlug() {
  if (slugTouched.value) return
  form.slug = slugify(form.name)
  checkSlug()
}

function checkSlug() {
  clearTimeout(slugTimer)
  slugState.value = null
  if (form.slug.length < 3) return
  const wanted = form.slug
  slugTimer = setTimeout(async () => {
    try {
      const { data } = await http.get('/company-signup/slug', { params: { slug: wanted } })
      if (form.slug === wanted) slugState.value = data.data
    } catch {
      // vérification indisponible : le serveur contrôlera à l'envoi
    }
  }, 400)
}

async function submit() {
  saving.value = true
  error.value = ''
  errors.value = {}
  try {
    const { data } = await http.post('/company-signup', { ...form, email: form.email || null })
    done.value = data.data
    // Ouvre directement l'espace de l'entreprise (session déjà ouverte)
    setTimeout(() => { window.location.href = data.data.login_url }, 2500)
  } catch (e) {
    errors.value = Object.fromEntries(Object.entries(e.response?.data?.errors ?? {}).map(([k, v]) => [k, v[0]]))
    error.value = Object.keys(errors.value).length ? 'Vérifiez les informations en rouge.' : apiErrorMessage(e, 'Inscription impossible pour le moment.')
  } finally {
    saving.value = false
  }
}

onMounted(async () => {
  try {
    options.value = (await http.get('/company-signup')).data.data
  } catch {
    options.value = { open: false, plans: [] }
  }
  // Formule choisie sur la page des tarifs (?formule=…), sinon la formule par défaut, sinon la première
  const chosen = Number(new URLSearchParams(window.location.search).get('formule'))
  const plans = options.value.plans ?? []
  if (plans.length) form.plan_id = (plans.find((p) => p.id === chosen) ?? plans.find((p) => p.id === options.value.default_plan_id) ?? plans[0]).id
})
</script>
