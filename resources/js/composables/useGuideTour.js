import { reactive } from 'vue'

/**
 * Visite animée d'une étape de la mise en route (« Montre-moi ») : un projecteur et un curseur vont chercher l'entrée
 * du menu (ouvrent le menu sur téléphone, puis la rubrique), cliquent, et éclairent sur la page ouverte l'élément à
 * régler avec une bulle d'explication. Les éléments sont trouvés par leurs repères data-guide, jamais par leur
 * position : une entrée déplacée ou renommée dans le menu est retrouvée. Mouvement réduit demandé : pas d'attente.
 */
export const tour = reactive({
  active: false,
  phase: '', // menu, group, item, click, field, note
  el: null,
  text: '',
  count: '',
  done: false,
})

let run = 0
let hooks = {}

/** Le menu (AdminLayout) donne de quoi ouvrir le tiroir du téléphone et naviguer */
export function registerTourHooks(value) {
  hooks = value
}

const reduced = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches
const phone = () => window.matchMedia?.('(max-width: 767px)').matches
const wait = (ms) => new Promise((resolve) => setTimeout(resolve, reduced() ? Math.min(ms, 60) : ms))
const find = (selector) => (selector ? document.querySelector(selector) : null)
const visible = (el) => !!el && el.offsetParent !== null

async function waitFor(selector, ms = 4000) {
  const end = Date.now() + ms
  while (Date.now() < end) {
    const el = find(selector)
    if (visible(el)) return el
    await new Promise((resolve) => setTimeout(resolve, 150))
  }
  return null
}

function show(phase, el, text, count = '') {
  el?.scrollIntoView?.({ block: 'nearest', behavior: reduced() ? 'auto' : 'smooth' })
  Object.assign(tour, { active: true, phase, el, text, count, done: false })
}

/** Où est l'entrée du menu d'une étape : « Rubrique › Entrée », ou le nom du bouton */
export function menuPath(menu) {
  const el = menu ? find(`[data-guide="menu:${menu}"]`) : null
  if (!el) return ''
  const label = el.dataset.guideLabel || el.textContent.trim()
  const group = el.closest('[data-guide-group]')?.dataset.guideGroup
  if (group) return `${group} › ${label}`
  return el.hasAttribute('data-guide-button') ? `bouton « ${label} »` : label
}

/** Adresse de l'étape, marquée « depuis la mise en route » (le mini-panneau du guide suit) */
export function stepUrl(step) {
  const to = step.action.to
  return `${to}${to.includes('?') ? '&' : '?'}depuis=mise-en-route`
}

export async function startTour(step) {
  const id = ++run
  const alive = () => id === run
  const total = step.menu ? (phone() ? 4 : 3) : 1
  let n = 0
  const count = () => `Étape ${++n} sur ${total}`

  if (step.menu) {
    let item = find(`[data-guide="menu:${step.menu}"]`)
    // Téléphone : le menu est dans un tiroir
    if (phone()) {
      show('menu', find('[data-guide="menu-toggle"]'), 'Ouvrez le menu.', count())
      await wait(1300)
      if (!alive()) return
      hooks.openMenu?.(true)
      await wait(400)
    }
    // Rubrique fermée : on l'ouvre d'abord
    const groupEl = item?.closest('[data-guide-group]')
    if (item && groupEl && !visible(item)) {
      show('group', groupEl.querySelector('[data-guide-group-toggle]'), `Ouvrez la rubrique « ${groupEl.dataset.guideGroup} ».`, count())
      await wait(1300)
      if (!alive()) return
      window.dispatchEvent(new CustomEvent('guide:open-group', { detail: groupEl.dataset.guideGroupId }))
      await wait(350)
    } else if (groupEl) {
      n++
    }
    item = find(`[data-guide="menu:${step.menu}"]`)
    if (visible(item)) {
      show('item', item, `Cliquez sur « ${item.dataset.guideLabel || item.textContent.trim()} ».`, count())
      await wait(1600)
      if (!alive()) return
      tour.phase = 'click'
      await wait(500)
      if (!alive()) return
    }
    hooks.openMenu?.(false)
    await hooks.navigate?.(stepUrl(step))
  }

  // Sur la page : l'élément à régler
  const field = await waitFor(step.field)
  if (!alive()) return
  show(field ? 'field' : 'note', field, step.hint, step.menu ? `Étape ${total} sur ${total}` : '')
  tour.done = true
}

export function stopTour() {
  run++
  Object.assign(tour, { active: false, phase: '', el: null, text: '', count: '', done: false })
}
