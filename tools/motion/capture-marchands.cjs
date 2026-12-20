/**
 * Captures de la vidéo des e-commerçants (scenes/marchands.js) : écran Boost de Jibiat Marchand, téléphone 390 × 844,
 * échelle 3. Données : `php artisan demo:stockage` dans Jibiat Marchand (boutique Aminata Mode, boosts, pixel, commandes
 * venues des pubs), servie en local (voir README.md), avec `php artisan storage:link` pour les photos. La partie stock reprend les captures de la vidéo du stockage.
 *   node tools/motion/capture-marchands.cjs
 */
const path = require('path')
const { chromium } = require(process.env.PLAYWRIGHT_MODULES ? path.join(process.env.PLAYWRIGHT_MODULES, 'playwright') : 'playwright')

const M = process.env.MARCHAND || 'http://aminata-mode.localhost:8000'
const OUT = path.join(__dirname, 'assets')

async function shot(page, name) {
  await page.addStyleTag({ content: '[class*="install" i], .toast, [role="status"]{display:none!important}' }).catch(() => {})
  await page.waitForTimeout(500)
  await page.screenshot({ path: path.join(OUT, `${name}.png`) })
  console.log('✓', name)
}

async function scrollTo(page, text, offset = 0) {
  await page.getByText(text, { exact: false }).first().evaluate((el, off) => {
    el.scrollIntoView({ block: 'start' })
    let p = el.parentElement
    while (p) { if (p.scrollHeight > p.clientHeight + 4 && getComputedStyle(p).overflowY !== 'visible') { p.scrollTop -= off; break } p = p.parentElement }
    if (!p) window.scrollBy(0, -off)
  }, offset)
  await page.waitForTimeout(600)
}

;(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/pw-browsers/chromium', args: ['--no-proxy-server'] })
  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 3, locale: 'fr-FR', reducedMotion: 'reduce' })
  let page = await context.newPage()
  await page.goto(`${M}/gestion/connexion`)
  await page.fill('input[autocomplete="username"], input[type="tel"]', '0799009901')
  await page.fill('input[type="password"]', 'password')
  await page.getByRole('button', { name: 'Se connecter', exact: true }).click()
  await page.waitForTimeout(2500)

  await page.goto(`${M}/gestion/boost`)
  await page.waitForLoadState('networkidle').catch(() => {})
  await page.waitForTimeout(2000)
  await shot(page, 'marchands-boost-connexion')
  await scrollTo(page, 'Ce que Meta reçoit', 16)
  await shot(page, 'marchands-boost-pixel')
  await scrollTo(page, 'Nouveau boost', 16)
  await shot(page, 'marchands-boost-produit')
  await scrollTo(page, 'Mes boosts', 16)
  await shot(page, 'marchands-boost-mes-boosts')
  await scrollTo(page, 'Robe wax orange et bleu', 70).catch(() => {})
  await page.getByText('Ça rapporte').first().evaluate(el => el.scrollIntoView({ block: 'center' }))
  await page.waitForTimeout(500)
  await shot(page, 'marchands-boost-rapporte')
  await page.getByText("commandes venues d'un boost").first().evaluate(el => el.scrollIntoView({ block: 'center' }))
  await page.waitForTimeout(500)
  await shot(page, 'marchands-boost-resultats')

  // Lien suivi d'un produit
  await scrollTo(page, 'Touchez un produit', 16)
  await page.locator('button', { hasText: '9 vendus' }).first().click()
  await page.waitForTimeout(1200)
  await page.getByText('Copier').first().evaluate(el => el.scrollIntoView({ block: 'center' }))
  await page.waitForTimeout(600)
  await shot(page, 'marchands-boost-lien')
  await browser.close()
})()
