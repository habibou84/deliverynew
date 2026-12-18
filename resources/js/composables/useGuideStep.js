import { ref } from 'vue'

/**
 * Étape de la mise en route ouverte en ce moment (gardée le temps de la visite) : le mini-panneau du guide la rappelle
 * sur la page du réglage, et le guide la retrouve au retour pour fêter l'étape faite.
 */
const KEY = 'guide-step'

function read() {
  try {
    return JSON.parse(sessionStorage.getItem(KEY) || 'null')
  } catch {
    return null
  }
}

export const guideStep = ref(read())

export function setGuideStep(step) {
  guideStep.value = step ? { key: step.key, title: step.title, field: step.field, hint: step.hint, status: step.status } : null
  try {
    if (step) sessionStorage.setItem(KEY, JSON.stringify(guideStep.value))
    else sessionStorage.removeItem(KEY)
  } catch {
    // stockage indisponible : le mini-panneau ne suit que cette page
  }
}
