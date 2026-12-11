<template>
  <div class="space-y-4">
    <div>
      <RouterLink to="/console/reglages" class="text-sm text-blue-600">‹ Réglages</RouterLink>
      <h1 class="text-xl font-bold">Liaison avec Jibiat Marchand</h1>
      <p class="text-sm text-slate-600">Les deux secrets que Jibiat et Jibiat Marchand partagent, et les adresses de Jibiat Marchand. Chaque secret doit être le même dans les deux consoles.</p>
    </div>
    <p v-if="error" class="field-error">{{ error }}</p>

    <template v-if="link">
      <!-- Un secret : gardé chiffré, jamais réaffiché ; l'empreinte sert à comparer avec Jibiat Marchand -->
      <div v-for="s in SECRETS" :key="s.key" class="card space-y-3 p-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h2 class="font-semibold">{{ s.title }}</h2>
          <span :class="['rounded-full px-2 py-0.5 text-xs font-semibold', link[s.key].ready ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800']">
            {{ !link[s.key].ready ? 'Non réglé' : link[s.key].source === 'console' ? 'Réglé dans la console' : 'Réglé dans le fichier .env' }}
          </span>
        </div>
        <p class="text-sm text-slate-600">{{ s.text }}</p>
        <p v-if="link[s.key].unreadable" class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">Le secret enregistré ne se lit plus (la clé du serveur a changé) : saisissez-le de nouveau.</p>
        <p v-else-if="!link[s.key].ready" class="text-sm text-amber-800">{{ s.missing }}</p>
        <p v-else class="text-sm">Empreinte : <code class="font-semibold">{{ link[s.key].fingerprint }}</code> <span class="text-slate-600">(la console de Jibiat Marchand doit afficher la même)</span></p>

        <form class="space-y-2" @submit.prevent="saveSecret(s.key)">
          <label class="sr-only" :for="`secret-${s.key}`">{{ s.title }}</label>
          <input :id="`secret-${s.key}`" v-model="inputs[s.key]" class="input w-full font-mono" :type="shown[s.key] ? 'text' : 'password'" autocomplete="off" spellcheck="false"
            minlength="32" maxlength="200" :placeholder="link[s.key].ready ? 'Nouveau secret (remplace l\'actuel)' : 'Collez le secret, ou créez-en un'">
          <div class="flex flex-wrap gap-2">
            <button class="btn-primary" :disabled="busy || inputs[s.key].length < 32">Enregistrer</button>
            <button type="button" class="btn-secondary" :disabled="busy" @click="generate(s.key)">Créer un secret</button>
          </div>
          <p v-if="shown[s.key]" class="rounded-lg bg-blue-50 px-3 py-2 text-sm text-blue-900">
            Copiez ce secret maintenant, il ne sera plus affiché après l'enregistrement. Collez le même dans la console de Jibiat Marchand.
            <button type="button" class="font-semibold underline" @click="copy(s.key)">Copier</button>
          </p>
        </form>
        <button v-if="link[s.key].source === 'console' || link[s.key].unreadable" type="button" class="text-sm text-red-700 underline" :disabled="busy" @click="reset(s.key, s.title)">Retirer le secret de la console</button>
      </div>

      <form class="card space-y-3 p-4" @submit.prevent="saveAddresses">
        <h2 class="font-semibold">Adresses de Jibiat Marchand</h2>
        <p class="text-sm text-slate-600">À changer seulement si Jibiat Marchand est ailleurs (préproduction). Une adresse fausse coupe la liaison.</p>
        <div v-for="a in ADDRESSES" :key="a.key">
          <label class="text-sm font-medium" :for="`address-${a.key}`">{{ a.title }}</label>
          <input :id="`address-${a.key}`" v-model="addresses[a.key]" class="input mt-1 w-full" type="text" autocomplete="off" spellcheck="false" maxlength="500">
          <p class="mt-1 text-xs text-slate-600">
            {{ a.text }}
            <template v-if="link[a.key].source === 'console'">
              Valeur du serveur : {{ link[a.key].server }}.
              <button type="button" class="text-red-700 underline" :disabled="busy" @click="reset(a.key, a.title)">Y revenir</button>
            </template>
          </p>
        </div>
        <button class="btn-primary" :disabled="busy || !changed">Enregistrer les adresses</button>
      </form>
    </template>
  </div>
</template>

<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import { confirmDialog } from '../../composables/useDialog'
import { useToastStore } from '../../stores/toasts'

/**
 * Console › Réglages › Liaison avec Jibiat Marchand (Propriétaire) : secrets partagés et adresses, sans toucher au
 * fichier .env du serveur. Un secret n'est jamais renvoyé par le serveur, seulement son empreinte.
 */
const SECRETS = [
  { key: 'premium_secret', title: 'Secret des cartes Membre Premium', text: 'Signe les cartes Membre Premium que les entreprises offrent à leurs e-commerçants.', missing: 'Sans ce secret, aucune carte Premium ne peut partir.' },
  { key: 'connect_secret', title: 'Secret de la connexion directe', text: 'Signe les demandes de connexion entre une boutique et une entreprise, dans les deux sens.', missing: 'Sans ce secret, les boutiques ne peuvent pas se connecter directement aux entreprises.' },
]
const ADDRESSES = [
  { key: 'url', title: 'Site de Jibiat Marchand', text: 'Sert au lien d\'invitation des e-commerçants.' },
  { key: 'api_url', title: 'API de Jibiat Marchand', text: 'Là où Jibiat envoie les cartes Premium et les décisions de connexion.' },
  { key: 'redirect_hosts', title: 'Domaines de retour de la connexion en un clic', text: 'Séparés par des virgules ; « *. » accepte tous les sous-domaines.' },
]

const toasts = useToastStore()
const link = ref(null)
const error = ref('')
const busy = ref(false)
const inputs = reactive({ premium_secret: '', connect_secret: '' })
const shown = reactive({ premium_secret: false, connect_secret: false })
const addresses = reactive({ url: '', api_url: '', redirect_hosts: '' })
const changed = computed(() => link.value && ADDRESSES.some((a) => addresses[a.key].trim() !== link.value[a.key].value))

function apply(data) {
  link.value = data
  for (const a of ADDRESSES) addresses[a.key] = data[a.key].value
}

// Secret de 64 caractères tiré par le navigateur : il ne quitte l'écran qu'à l'enregistrement
function generate(key) {
  inputs[key] = Array.from(crypto.getRandomValues(new Uint8Array(32)), (b) => b.toString(16).padStart(2, '0')).join('')
  shown[key] = true
}

async function copy(key) {
  try {
    await navigator.clipboard.writeText(inputs[key])
    toasts.success('Secret copié.')
  } catch {
    toasts.error('Copie impossible : sélectionnez le secret et copiez-le à la main.')
  }
}

async function send(call, done) {
  busy.value = true
  try {
    apply((await call()).data.data)
    toasts.success(done)
    return true
  } catch (e) {
    toasts.error(apiErrorMessage(e))
    return false
  } finally {
    busy.value = false
  }
}

async function saveSecret(key) {
  if (link.value[key].ready && !await confirmDialog('Remplacer ce secret ? La liaison est coupée tant que Jibiat Marchand n\'a pas le même.')) return
  if (await send(() => http.put('/console/marchand-link', { [key]: inputs[key] }), 'Secret enregistré. Vérifiez que l\'empreinte est la même dans Jibiat Marchand.')) {
    inputs[key] = ''
    shown[key] = false
  }
}

function saveAddresses() {
  const body = Object.fromEntries(ADDRESSES.filter((a) => addresses[a.key].trim() !== link.value[a.key].value).map((a) => [a.key, addresses[a.key].trim()]))
  return send(() => http.put('/console/marchand-link', body), 'Adresses enregistrées.')
}

async function reset(key, title) {
  if (!await confirmDialog(`${title} : revenir à la valeur du fichier .env du serveur ?`)) return
  await send(() => http.delete(`/console/marchand-link/${key}`), 'Valeur du serveur reprise.')
}

onMounted(async () => {
  try {
    apply((await http.get('/console/marchand-link')).data.data)
  } catch (e) {
    error.value = apiErrorMessage(e)
  }
})
</script>
