// Preuve d'appel : chaque appui sur « Appeler » d'une course est noté ; dans l'application Android du livreur
// (module natif « Calls »), le journal d'appels du téléphone est relu pour les numéros de la course : heure et durée
// réelles. Rien d'autre que les appels vers ces numéros n'est lu.
import { Capacitor, registerPlugin } from '@capacitor/core'
import http from '../bootstrap/axios'
import { nativeApp } from './index'

const Calls = registerPlugin('Calls')

export const callsAvailable = () => nativeApp === 'livreur' && Capacitor.isNativePlatform() && Capacitor.getPlatform() === 'android' && Capacitor.isPluginAvailable('Calls')

/** { granted } dans l'application Android, null ailleurs (navigateur, iPhone : pas de journal d'appels) */
export async function callsStatus() {
  if (!callsAvailable()) return null
  try {
    return await Calls.status()
  } catch {
    return null
  }
}

export async function requestCallLog() {
  await Calls.requestPermissions().catch(() => {})
  return callsStatus()
}

const send = async (orderId, calls) => {
  try {
    return (await http.post(`/orders/${orderId}/calls`, { calls })).data.data
  } catch {
    // Hors connexion ou refus : la preuve d'appel ne bloque jamais le livreur
    return null
  }
}

/** Appui sur « Appeler » : noté tout de suite (sans durée : le journal du téléphone la donnera) */
export const noteCallTap = (orderId, phone) => send(orderId, [{ phone, started_at: new Date().toISOString(), verified: false }])

/** Retour dans l'application : appels des 12 dernières heures vers les numéros de la course, lus dans le journal */
export async function syncCalls(orderId, numbers) {
  if (!numbers.length || !(await callsStatus())?.granted) return null
  try {
    const { calls } = await Calls.recent({ numbers, since: Date.now() - 12 * 3600 * 1000 })
    const outgoing = (calls || []).filter((c) => c.direction === 'outgoing')
    if (!outgoing.length) return null
    return await send(orderId, outgoing.map((c) => ({ phone: c.number, started_at: new Date(c.date).toISOString(), duration: c.duration, verified: true })))
  } catch {
    return null
  }
}
