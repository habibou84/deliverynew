/**
 * Date des captures d'écran (assets/captures.json) : chaque capture garde la date de la dernière modification
 * des écrans de son application au moment où elle a été prise. render.cjs refuse une scène dont une capture est
 * plus ancienne que les écrans actuels : on refait la capture au lieu de montrer un ancien écran.
 *   jibiat   : ce dépôt (resources/js)
 *   marchand : dépôt de Jibiat Marchand, MARCHAND_REPO (par défaut le dossier « ecommerce » voisin)
 *   maquette : image dessinée hors des applications (message WhatsApp, réseau social), jamais refusée
 */
const path = require('path')
const fs = require('fs')
const { execFileSync } = require('child_process')

const FILE = path.join(__dirname, 'assets', 'captures.json')
const ROOT = path.resolve(__dirname, '..', '..')
const REPOS = { jibiat: ROOT, marchand: process.env.MARCHAND_REPO || path.resolve(ROOT, '..', 'ecommerce') }

/** Date (ISO) de la dernière modification des écrans d'une application, ou null si son dépôt est introuvable */
function screensChangedAt(app) {
  if (!REPOS[app]) return null
  try {
    const out = execFileSync('git', ['-C', REPOS[app], 'log', '-1', '--format=%cI', '--', 'resources/js', 'resources/css'], { encoding: 'utf8' }).trim()
    return out || null
  } catch {
    return null
  }
}

function read() {
  return fs.existsSync(FILE) ? JSON.parse(fs.readFileSync(FILE, 'utf8')) : {}
}

/** À appeler après chaque capture : app = 'jibiat' ou 'marchand' */
function stamp(name, app) {
  const all = read()
  all[name] = { app, taken: new Date().toISOString(), screens: screensChangedAt(app) }
  fs.writeFileSync(FILE, JSON.stringify(all, null, 2) + '\n')
}

/** Captures d'une scène plus anciennes que les écrans actuels (ou sans date) : [{ name, why }] */
function stale(sources) {
  const all = read()
  const now = {}
  return [...new Set(sources)].flatMap((src) => {
    const name = path.basename(src).replace(/\.png$/, '')
    if (!/\.png$/.test(src) || /^logo-/.test(name)) return []
    const s = all[name]
    if (!s) return [{ name, why: 'capture sans date (prise avant ce contrôle)' }]
    if (s.app === 'maquette') return []
    if (!(s.app in now)) now[s.app] = screensChangedAt(s.app)
    const current = now[s.app]
    if (current === null) {
      const days = (Date.now() - Date.parse(s.taken)) / 864e5
      return days > 14 ? [{ name, why: `dépôt ${s.app} introuvable et capture de plus de 14 jours` }] : []
    }
    return s.screens && Date.parse(current) <= Date.parse(s.screens) ? [] : [{ name, why: `écrans de ${s.app} modifiés le ${current.slice(0, 10)}, capture du ${s.taken.slice(0, 10)}` }]
  })
}

module.exports = { stamp, stale, screensChangedAt }
