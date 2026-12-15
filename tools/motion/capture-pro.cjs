/**
 * Captures des fonctions Pro de Jibiat (paiement à la porte, preuve d'appel et surveillance des livreurs,
 * confirmation du client) pour les vidéos de jibiat.com. Base locale, après php tools/motion/demo-pro.php, qui
 * affiche les numéros de courses à donner ici :
 *   JIBIAT=http://127.0.0.1:8001 ORDER_PRO=… ORDER_SANS_APPEL=… node tools/motion/capture-pro.cjs
 * Captures dans assets/pro-*.png, positions des éléments à montrer dans assets/positions-pro.json (écran 390 × 844).
 * Le paiement Wave est confirmé comme le ferait la notification du téléphone de l'agence (aucun vrai paiement).
 */
const fs = require('fs')
const path = require('path')
const { stamp } = require('./captures.cjs')
const { execFileSync } = require('child_process')
const { chromium } = require(process.env.PLAYWRIGHT_MODULES ? path.join(process.env.PLAYWRIGHT_MODULES, 'playwright') : 'playwright')

const JIBIAT = process.env.JIBIAT || 'http://127.0.0.1:8001'
const ORDER = process.env.ORDER_PRO
const SILENT = process.env.ORDER_SANS_APPEL
const OUT = path.join(__dirname, 'assets')
const ROOT = path.join(__dirname, '..', '..')
const positions = {}

const php = (code) => execFileSync('php', ['artisan', 'tinker', `--execute=${code}`], { cwd: ROOT }).toString().trim().split('\n').pop()

async function session(browser, space, login) {
  const { token } = await (await fetch(`${JIBIAT}/api/v1/auth/login`, {
    method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' }, body: JSON.stringify({ login, password: 'password' }),
  })).json()
  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 3, locale: 'fr-FR', reducedMotion: 'reduce' })
  await context.addInitScript(([s, t]) => localStorage.setItem(`token:${s}`, t), [space, token])
  return context
}

async function open(context, url) {
  const page = await context.newPage()
  await page.goto(JIBIAT + url)
  await page.waitForLoadState('networkidle').catch(() => {})
  await page.waitForTimeout(1500)
  await page.addStyleTag({ content: '[class*="install" i], .toast, [role="status"]{display:none!important}' }).catch(() => {})
  return page
}

// Capture, avec la position des textes à montrer ; « top » amène d'abord un texte en haut de l'écran
async function shot(page, name, texts = [], top = null) {
  if (top) {
    await page.evaluate((t) => {
      const el = [...document.querySelectorAll('body *')].filter((e) => e.offsetParent && e.textContent.trim().startsWith(t)).sort((a, b) => a.textContent.length - b.textContent.length)[0]
      el?.scrollIntoView({ block: 'start' })
      const box = [document.scrollingElement, ...document.querySelectorAll('main, [class*="overflow-y-auto"]')].filter(Boolean).sort((a, b) => (b.scrollHeight - b.clientHeight) - (a.scrollHeight - a.clientHeight))[0]
      box?.scrollBy(0, -110)
    }, top)
    await page.waitForTimeout(500)
  }
  await page.screenshot({ path: path.join(OUT, `${name}.png`) })
  positions[name] = await page.evaluate((list) => Object.fromEntries(list.map((t) => {
    const el = [...document.querySelectorAll('body *')].filter((e) => e.offsetParent && e.textContent.trim().includes(t)).sort((a, b) => a.textContent.length - b.textContent.length)[0]
    if (!el) return [t, null]
    const b = el.getBoundingClientRect()
    return [t, { x: Math.round(b.x), y: Math.round(b.y), w: Math.round(b.width), h: Math.round(b.height) }]
  })), texts)
  stamp(name, 'jibiat')
  console.log('✓', name)
}

;(async () => {
  if (!ORDER) throw new Error('ORDER_PRO manquant : lancez php tools/motion/demo-pro.php')
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || undefined })
  const mission = (order) => php(`echo App\\Models\\OrderAssignment::withoutGlobalScopes()->where('order_id', ${order})->where('type', 'delivery')->latest('id')->value('id');`)

  // --- Le livreur : la réponse du client, ses appels, puis le paiement Wave à la porte ---
  const courier = await session(browser, 'livreur', '0700000004')
  let page = await open(courier, `/livreur/missions/${mission(ORDER)}`)
  await shot(page, 'pro-mission', ['appels notés', 'À encaisser', 'Le client a prévu', 'Colis livré', 'Appeler'])
  await page.getByRole('button', { name: /Colis livré/ }).click()
  await page.waitForTimeout(1200)
  await shot(page, 'pro-livre', ['Faire payer par Wave', 'Faire payer par Orange Money', 'Montant encaissé'])
  await page.getByText('Faire payer par Orange Money').click()
  await page.waitForTimeout(2000)
  await shot(page, 'pro-orange', ['au numéro de l\'agence', 'En attente du paiement'])
  await page.getByText('Il paie autrement').click()
  await page.waitForTimeout(800)
  await page.getByText('Faire payer par Wave').click()
  await page.waitForTimeout(2500)
  await shot(page, 'pro-wave', ['Le client scanne', 'En attente du paiement', 'css'])
  // La notification de Wave Business arrive sur le téléphone de l'agence : le paiement est reconnu
  php(`App\\Models\\DoorPayment::withoutGlobalScopes()->where('order_id', ${ORDER})->where('status', 'pending')->latest('id')->first()?->update(['status' => 'received', 'payer_name' => 'Mariam Touré', 'payer_phone' => '+2250758412290', 'paid_at' => now()]);`)
  await page.waitForTimeout(6500)
  await shot(page, 'pro-wave-recu', ['reçu', 'Valider', 'Confirmer'])
  await page.close()

  // Un autre client, aucun appel : le livreur veut le déclarer injoignable
  const other = php(`echo App\\Models\\OrderAssignment::withoutGlobalScopes()->where('courier_id', App\\Models\\Courier::withoutGlobalScopes()->whereHas('user', fn ($q) => $q->where('phone', '+2250700000004'))->value('id'))->where('type', 'delivery')->where('status', 'in_progress')->where('order_id', '!=', ${ORDER})->value('id');`)
  if (other) {
    page = await open(courier, `/livreur/missions/${other}`)
    await page.getByRole('button', { name: /Problème/ }).click()
    await page.waitForTimeout(1000)
    await page.getByText(/injoignable/i).first().click()
    await page.waitForTimeout(1000)
    await shot(page, 'pro-sans-appel', ['injoignable', 'appel'])
    await page.close()
  }

  // --- L'agence : la fiche de la course et la surveillance des livreurs ---
  const admin = await session(browser, 'admin', '0700000001')
  // Première ouverture : l'accueil de l'agence (mise en route), puis les pages voulues
  await (await open(admin, '/admin')).close()
  page = await open(admin, `/admin/courses/${ORDER}`)
  await shot(page, 'pro-course', ['Appels du livreur', 'Wave', 'paiera', 'mobile money'], 'Appels du livreur')
  await page.close()
  if (SILENT) {
    page = await open(admin, `/admin/courses/${SILENT}`)
    await shot(page, 'pro-course-sans-appel', ['Appels du livreur', 'aucun appel noté'], 'Appels du livreur')
    await page.close()
  }
  page = await open(admin, '/admin/statistiques')
  await page.getByRole('button', { name: /Surveillance/ }).first().click().catch(() => page.getByText('Surveillance').first().click())
  await page.waitForTimeout(2500)
  await shot(page, 'pro-surveillance', ['Livreurs à regarder', 'sans aucun appel noté', 'Clients dits'], 'Livreurs à regarder')
  await shot(page, 'pro-surveillance-2', ['Signaux à traiter', 'important', 'à surveiller'], 'Signaux à traiter')
  await page.close()

  // --- Le client : le message du matin et sa réponse (modèle fidèle au message envoyé) ---
  const plain = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 3 })
  page = await plain.newPage()
  for (const [n, name] of [[1, 'pro-whatsapp'], [3, 'pro-whatsapp-2']]) {
    await page.goto(`file://${path.join(__dirname, 'props', 'pro', 'whatsapp.html')}?n=${n}`)
    await page.waitForTimeout(300)
    await shot(page, name, ['Mobile money', 'Comment souhaitez-vous payer', 'Parfait'])
  }

  fs.writeFileSync(path.join(OUT, 'positions-pro.json'), JSON.stringify(positions, null, 1))
  await browser.close()
})()
