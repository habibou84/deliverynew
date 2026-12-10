<template>
  <!-- Journée de livraison (validation avec règles) : une pastille dans l'en-tête ; un clic ouvre le détail, pour fermer ou rouvrir -->
  <div v-if="day?.rules" class="relative">
    <button
      type="button" :aria-expanded="open" aria-haspopup="dialog"
      :class="['inline-flex min-h-10 items-center gap-2 rounded-full border px-3 text-sm font-semibold', day.closed ? 'border-attention-bordure bg-attention-fond text-attention' : 'border-succes-bordure bg-succes-fond text-succes']"
      @click="toggle"
    >
      <Icone :nom="day.closed ? 'jour-ferme' : 'jour-ouvert'" taille="petite" />
      <span>{{ day.closed ? 'Journée fermée' : 'Journée ouverte' }}<span v-if="!day.closed && day.cutoff_time" class="hidden sm:inline"> jusqu'à {{ day.cutoff_time }}</span></span>
      <Icone nom="deplier" taille="petite" />
    </button>

    <template v-if="open">
      <button type="button" class="fixed inset-0 z-30 cursor-default" aria-label="Fermer le détail de la journée" tabindex="-1" @click="open = false" />
      <div role="dialog" aria-label="Journée de livraison" class="fixed inset-x-4 top-28 z-40 space-y-3 rounded-xl border border-bordure bg-white p-4 text-sm shadow-flottante md:absolute md:inset-x-auto md:left-0 md:top-full md:mt-2 md:w-96" @keydown.esc="open = false">
        <template v-if="day.closed">
          <p class="font-semibold">Livraisons du jour fermées <span class="font-normal">({{ reasonLabel }})</span></p>
          <p class="text-texte-secondaire">Les nouvelles courses sont validées pour le {{ longDay(day.next_day) }} ; le ramassage reste le jour même.</p>
          <button v-if="day.reason === 'manual'" class="btn-primary" :disabled="busy" @click="reopen">Rouvrir la journée</button>
        </template>
        <template v-else>
          <p class="font-semibold">Livraisons du jour ouvertes</p>
          <p class="text-texte-secondaire">Nouvelles courses validées automatiquement<template v-if="day.cutoff_time"> ; après {{ day.cutoff_time }}, elles partent le lendemain</template>.</p>
          <div class="space-y-2 border-t border-bordure pt-3">
            <p class="font-semibold">Fermer les livraisons du jour ?</p>
            <p class="text-texte-secondaire">Jusqu'à minuit, les nouvelles courses du jour seront validées pour le {{ longDay(day.next_day) }} et leur marchand prévenu.</p>
            <label v-if="day.today_open_count" class="flex items-start gap-2">
              <input v-model="postpone" type="checkbox" class="mt-1">
              <span>
                Reporter aussi au {{ longDay(day.next_day) }} les <strong>{{ day.today_open_count }}</strong> course(s) du jour pas encore parties en livraison
                <span class="block text-xs text-texte-secondaire">Celles en attente sont validées ; chaque marchand reçoit la nouvelle date. Les ramassages prévus restent pour aujourd'hui.</span>
              </span>
            </label>
            <div class="flex gap-2">
              <button class="btn-primary" :disabled="busy" @click="close">{{ busy ? 'Fermeture…' : 'Fermer la journée' }}</button>
              <button class="btn-secondary" :disabled="busy" @click="open = false">Annuler</button>
            </div>
          </div>
        </template>
      </div>
    </template>
  </div>
</template>

<script setup>
import Icone from './ui/Icone.vue'
import { computed, onMounted, ref } from 'vue'
import http, { apiErrorMessage } from '../bootstrap/axios'
import { useToastStore } from '../stores/toasts'

const emit = defineEmits(['changed'])
const toasts = useToastStore()
const day = ref(null)
// Détail ouvert sous la pastille
const open = ref(false)
function toggle() {
  open.value = !open.value
  postpone.value = false
}
const postpone = ref(false)
const busy = ref(false)

const longDay = (iso) => new Date(`${iso}T12:00:00`).toLocaleDateString('fr-FR', { weekday: 'long', day: 'numeric', month: 'long' })
const reasonLabel = computed(() => (day.value.reason === 'cutoff'
  ? `heure limite ${day.value.cutoff_time} passée`
  : `fermée à la main${day.value.closed_at ? ` à ${new Date(day.value.closed_at).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })}` : ''}`))

async function load() {
  try {
    day.value = (await http.get('/delivery-day')).data.data
  } catch {
    day.value = null
  }
}

async function close() {
  busy.value = true
  try {
    const { data } = await http.post('/delivery-day/close', { postpone: postpone.value })
    day.value = data.data
    open.value = false
    postpone.value = false
    toasts.success(data.data.postponed ? `Journée fermée : ${data.data.postponed} course(s) reportée(s) au lendemain.` : 'Journée fermée.')
    emit('changed')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

async function reopen() {
  busy.value = true
  try {
    day.value = (await http.post('/delivery-day/reopen')).data.data
    open.value = false
    toasts.success('Journée rouverte : les nouvelles courses sont de nouveau pour aujourd\'hui.')
    emit('changed')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

onMounted(load)
defineExpose({ load })
</script>
