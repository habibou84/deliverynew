/**
 * Captures de la vidéo du Boost WhatsApp (scenes/boost-whatsapp.js) : assistant Boost de Jibiat Marchand (but
 * « Recevoir des messages WhatsApp », produit, texte de l'IA, budget, aperçu) et « Mes boosts », téléphone 390 × 844,
 * échelle 3. Données : `php artisan demo:stockage` dans Jibiat Marchand (boutique Aminata Mode et sa pub WhatsApp),
 * servie en local. Rien n'est demandé à Meta : les réponses qui en viennent (comptes, page, public estimé, textes de
 * l'IA) sont jouées dans le navigateur.
 *   node tools/motion/capture-boost-whatsapp.cjs [--explore]
 */
const path = require('path')
const { chromium } = require(process.env.PLAYWRIGHT_MODULES ? path.join(process.env.PLAYWRIGHT_MODULES, 'playwright') : 'playwright')

const M = process.env.MARCHAND || 'http://aminata-mode.localhost:8000'
const EXPLORE = process.argv.includes('--explore')
const OUT = EXPLORE ? (process.env.OUT || '/tmp') : path.join(__dirname, 'assets')

const SETUP = {
  connected: true, error: null,
  ad_accounts: [{ id: 'act_demo', name: 'Aminata Mode', currency: 'XOF', usable: true, card: true }],
  pages: [{ id: '100000000000777', name: 'Aminata Mode' }],
  pixel_id: '100000000000001', catalog_id: '200000000000001',
  zones: [{ key: 'abidjan', name: 'Abidjan (toutes communes)', city: true }],
  collections: [], catalog_products: 4,
  goal: { delivered: false, sent: 12, needed: 50 },
  whatsapp: '+225 07 99 00 99 01',
  budgets: [1000, 2500, 5000], days: [3, 7, 14],
  fee: { counted: false, weight: 1, orders: 0 },
}
const TEXTS = [
  '✨ Notre ensemble pagne deux pièces est arrivé ! Toutes les tailles en stock. Écris-nous sur WhatsApp, on te répond tout de suite 👇',
  'Tu cherches une tenue pour les fêtes ? 💃 L’ensemble pagne deux pièces à 18 000 F, livré chez toi à Abidjan. Écris-nous sur WhatsApp 👇',
  'Nouveau chez Aminata Mode 🧡 Ensemble pagne deux pièces, coupe ajustée, tissu de qualité. Une question ? Écris-nous sur WhatsApp 👇',
]

async function shot(page, name) {
  await page.addStyleTag({ content: '[class*="install" i], .toast, [role="status"]{display:none!important}' }).catch(() => {})
  await page.waitForTimeout(600)
  await page.screenshot({ path: path.join(OUT, `${name}.png`) })
  console.log('✓', name)
  if (EXPLORE) console.log((await page.locator('[role=dialog]').last().innerText().catch(() => page.locator('body').innerText())).replace(/\n+/g, ' ¶ ').slice(0, 1200))
}

;(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/pw-browsers/chromium', args: ['--no-proxy-server'] })
  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: EXPLORE ? 1 : 3, locale: 'fr-FR', reducedMotion: 'reduce' })
  const page = await context.newPage()
  const json = (data) => (route) => route.fulfill({ status: 200, contentType: 'application/json', body: JSON.stringify({ data }) })
  await page.route('**/api/v1/marketing/boost/setup', json(SETUP))
  await page.route('**/api/v1/marketing/boost/texts', json(TEXTS))
  await page.route('**/api/v1/marketing/boost/audience', json({ lower: 182000, upper: 214000 }))

  await page.goto(`${M}/gestion/connexion`)
  await page.fill('input[autocomplete="username"], input[type="tel"]', '0799009901')
  await page.fill('input[type="password"]', 'password')
  await page.getByRole('button', { name: 'Se connecter', exact: true }).click()
  await page.waitForTimeout(2500)
  await page.goto(`${M}/gestion/boost`)
  await page.waitForLoadState('networkidle').catch(() => {})
  await page.waitForTimeout(2000)
  await shot(page, 'boostwa-accueil')

  await page.getByRole('button', { name: 'Créer un boost' }).click()
  await page.waitForTimeout(1500)
  await shot(page, 'boostwa-but')
  await page.getByText('Recevoir des messages WhatsApp').first().click()
  await page.waitForTimeout(800)
  await shot(page, 'boostwa-but-choisi')
  await page.getByRole('button', { name: /Continuer/ }).last().click()
  await page.waitForTimeout(1500)
  await shot(page, 'boostwa-produit')
  await page.locator('[role=dialog]').last().locator('button', { hasText: 'Ensemble pagne deux pièces' }).first().click()
  await page.waitForTimeout(800)
  await shot(page, 'boostwa-produit-choisi')
  await page.getByRole('button', { name: /Continuer/ }).last().click()
  await page.waitForTimeout(1500)
  await shot(page, 'boostwa-budget')
  await page.getByRole('button', { name: /Continuer/ }).last().click()
  await page.waitForTimeout(1500)
  await shot(page, 'boostwa-public')
  await page.getByRole('button', { name: /Continuer/ }).last().click()
  await page.waitForTimeout(2000)
  await shot(page, 'boostwa-lancer')
  await page.getByRole('button', { name: /Écrire avec l'IA/ }).click()
  await page.waitForTimeout(1500)
  await shot(page, 'boostwa-ia')
  await page.locator('[role=dialog]').last().getByRole('button', { name: 'Version 2' }).click()
  await page.waitForTimeout(600)
  await page.locator('[role=dialog]').last().evaluate((d) => { const s = [...d.querySelectorAll('*')].find((e) => e.scrollHeight > e.clientHeight + 4 && getComputedStyle(e).overflowY !== 'visible'); if (s) s.scrollTop = 0 })
  await shot(page, 'boostwa-ia-choisi')

  // Mes boosts : la pub WhatsApp de la démonstration
  await page.locator('[role=dialog]').last().getByRole('button', { name: /Fermer/ }).first().click().catch(() => page.keyboard.press('Escape'))
  await page.waitForTimeout(1000)
  await page.getByText('Mes boosts').first().evaluate((el) => el.scrollIntoView({ block: 'start' }))
  await page.waitForTimeout(800)
  await shot(page, 'boostwa-mes-boosts')
  await page.getByText('messages WhatsApp').first().evaluate((el) => {
    let card = el; for (let i = 0; i < 6 && card.parentElement && !/rounded/.test(card.className); i++) card = card.parentElement
    card.scrollIntoView({ block: 'start' })
    let p = card.parentElement
    while (p) { if (p.scrollHeight > p.clientHeight + 4 && getComputedStyle(p).overflowY !== 'visible') { p.scrollTop -= 80; break } p = p.parentElement }
  })
  await page.waitForTimeout(800)
  await shot(page, 'boostwa-mes-boosts-wa')

  // Téléphone du client (pub Facebook, discussion avec la vente automatique) et discussions neutres des conseils :
  // maquettes de props/boost-wa/, avec les textes du bot de Jibiat Marchand
  const props = await context.newPage()
  const prop = async (file, query, name) => {
    await props.goto('file://' + path.join(__dirname, 'props/boost-wa', file) + query)
    await props.waitForTimeout(300)
    await props.screenshot({ path: path.join(OUT, `${name}.png`) })
    console.log('✓', name)
  }
  await prop('pub.html', '', 'boostwa-pub')
  await prop('pub.html', '?on=1', 'boostwa-pub-tap')
  for (const n of [2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12]) await prop('whatsapp.html', `?n=${n}`, `boostwa-wa-${n}`)
  for (const v of ['flood', 'combien', 'complet', 'recap']) await prop('conseil.html', `?v=${v}`, `conseilwa-${v}`)
  await browser.close()
})()
