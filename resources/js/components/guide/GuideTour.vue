<template>
  <!-- Visite animée de la mise en route : voile, projecteur sur l'élément, curseur, bulle -->
  <Teleport to="body">
    <div v-if="tour.active" class="guide-tour fixed inset-0 z-[60] print:hidden" aria-live="polite">
      <div v-if="rect" class="guide-spot guide-move" :style="spotStyle" aria-hidden="true" />
      <div v-else class="absolute inset-0 bg-slate-900/40" aria-hidden="true" />
      <div v-if="tour.phase === 'click' && rect" class="guide-ripple" :style="pointStyle(-16)" aria-hidden="true" />
      <svg v-if="rect && tour.phase !== 'field'" class="guide-move guide-pointer" :style="pointStyle(0)" width="30" height="30" viewBox="0 0 24 24" aria-hidden="true">
        <path d="M4 2l15 9-6.5 1.6L9 19z" fill="#fff" stroke="#0f172a" stroke-width="1.6" stroke-linejoin="round" />
      </svg>
      <div
        v-if="tour.text"
        :key="tour.phase"
        class="guide-bubble guide-move pointer-events-auto absolute w-[min(22rem,calc(100vw-2rem))] rounded-xl border-2 border-amber-400 bg-white p-4 shadow-2xl"
        :style="bubbleStyle"
        role="dialog"
        aria-label="Visite de l'étape"
      >
        <p v-if="tour.count" class="text-[13px] font-medium text-amber-800">{{ tour.count }}</p>
        <p class="mt-1 text-[15px] leading-snug text-slate-900">{{ tour.text }}</p>
        <div class="mt-3 flex justify-end gap-2">
          <button v-if="!tour.done" type="button" class="min-h-10 rounded-lg px-3 text-sm text-slate-600 hover:bg-slate-100" @click="stopTour">Arrêter</button>
          <button v-else ref="okButton" type="button" class="btn-primary min-h-10" @click="stopTour">Compris</button>
        </div>
      </div>
    </div>
  </Teleport>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { stopTour, tour } from '../../composables/useGuideTour'

// Position suivie à chaque image : l'élément peut bouger (défilement, ouverture d'une rubrique, tiroir)
const rect = ref(null)
const okButton = ref(null)
let frame = 0
function follow() {
  const r = tour.el?.getBoundingClientRect?.()
  rect.value = r && r.width ? { x: r.left, y: r.top, w: r.width, h: r.height } : null
  frame = requestAnimationFrame(follow)
}
watch(() => tour.active, (on) => {
  cancelAnimationFrame(frame)
  if (on) follow()
  else rect.value = null
}, { immediate: true })
watch(() => tour.done, async (done) => {
  if (done) {
    await nextTick()
    okButton.value?.focus()
  }
})

function onKey(e) {
  if (e.key === 'Escape' && tour.active) stopTour()
}
window.addEventListener('keydown', onKey)
onBeforeUnmount(() => {
  cancelAnimationFrame(frame)
  window.removeEventListener('keydown', onKey)
  stopTour()
})

const PAD = 6
const spotStyle = computed(() => rect.value && {
  left: `${rect.value.x - PAD}px`, top: `${rect.value.y - PAD}px`,
  width: `${rect.value.w + PAD * 2}px`, height: `${rect.value.h + PAD * 2}px`,
})
const pointStyle = (shift) => rect.value && {
  left: `${rect.value.x + Math.min(rect.value.w * 0.6, 160) + shift}px`,
  top: `${rect.value.y + rect.value.h * 0.55 + shift}px`,
}
// Bulle à droite d'une entrée du menu, sous un élément de la page, en haut sans élément ; jamais hors de l'écran
const bubbleStyle = computed(() => {
  const vw = window.innerWidth
  const vh = window.innerHeight
  const width = Math.min(352, vw - 32)
  const r = rect.value
  if (!r) return { left: `${(vw - width) / 2}px`, top: '96px' }
  const beside = tour.phase !== 'field' && r.x + r.w + 24 + width < vw
  let left = beside ? r.x + r.w + 24 : r.x
  let top = beside ? r.y - 8 : r.y + r.h + 16
  if (!beside && top + 180 > vh) top = Math.max(16, r.y - 196)
  left = Math.max(16, Math.min(left, vw - width - 16))
  return { left: `${left}px`, top: `${Math.max(16, top)}px` }
})
</script>

<style scoped>
.guide-tour { pointer-events: none; }
.guide-spot {
  position: absolute;
  border-radius: 10px;
  box-shadow: 0 0 0 9999px rgba(15, 23, 42, 0.55);
  outline: 3px solid rgba(251, 191, 36, 0.9);
  animation: guide-pulse 1.2s ease-out infinite;
}
.guide-pointer { position: absolute; z-index: 1; animation: guide-bob 1.4s ease-in-out infinite; }
.guide-ripple {
  position: absolute; width: 32px; height: 32px; border-radius: 9999px;
  background: rgba(251, 191, 36, 0.7); animation: guide-ripple 0.6s ease-out;
}
.guide-bubble { animation: guide-pop 0.3s ease-out; }
.guide-move {
  transition: left 0.7s cubic-bezier(0.65, 0, 0.35, 1), top 0.7s cubic-bezier(0.65, 0, 0.35, 1),
    width 0.7s cubic-bezier(0.65, 0, 0.35, 1), height 0.7s cubic-bezier(0.65, 0, 0.35, 1);
}
@keyframes guide-pulse { from { outline-offset: 0; outline-color: rgba(251, 191, 36, 0.9); } to { outline-offset: 12px; outline-color: rgba(251, 191, 36, 0); } }
@keyframes guide-bob { 0%, 100% { transform: translate(0, 0); } 50% { transform: translate(3px, 4px); } }
@keyframes guide-ripple { from { transform: scale(0.3); opacity: 0.9; } to { transform: scale(2.4); opacity: 0; } }
@keyframes guide-pop { from { opacity: 0; transform: translateY(8px) scale(0.96); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) {
  .guide-move { transition: none; }
  .guide-spot, .guide-pointer, .guide-ripple, .guide-bubble { animation: none; }
}
</style>
