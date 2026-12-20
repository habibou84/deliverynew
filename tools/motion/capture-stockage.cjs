/**
 * Captures de la vidéo « Stockez chez votre entreprise de livraison » (scenes/stockage.js), téléphone 390 × 844, échelle 3.
 * Données : `php artisan demo:stockage` dans les deux applications, servies en local (voir README.md, « Vidéo du stockage »).
 *   node tools/motion/capture-stockage.cjs
 * Fait aussi, pour de vrai, la connexion de la boutique à Baobab Express et la confirmation de la commande de Prisca :
 * relancer `demo:stockage` des deux côtés avant de recommencer.
 */
const path = require('path')
const { execSync } = require('child_process')
const { chromium } = require(process.env.PLAYWRIGHT_MODULES ? path.join(process.env.PLAYWRIGHT_MODULES, 'playwright') : 'playwright')

const J = process.env.JIBIAT || 'http://baobab-express.jibiat.test'
const M = process.env.MARCHAND || 'http://aminata-mode.localhost:8000'
const JIBIAT_DIR = path.join(__dirname, '..', '..')
const OUT = path.join(__dirname, 'assets')

async function login(browser, url, phone) {
  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 3, locale: 'fr-FR', reducedMotion: 'reduce' })
  const page = await context.newPage()
  await page.goto(url)
  await page.fill('input[autocomplete="username"], input[type="tel"]', phone)
  await page.fill('input[type="password"]', 'password')
  await page.getByRole('button', { name: 'Se connecter', exact: true }).click()
  await page.waitForTimeout(2500)
  await page.close()
  return context
}

async function shot(page, name) {
  await page.addStyleTag({ content: '[class*="install" i], .toast, [role="status"]{display:none!important}' }).catch(() => {})
  await page.waitForTimeout(400)
  await page.screenshot({ path: path.join(OUT, `${name}.png`) })
  console.log('✓', name)
}

async function open(context, url) {
  const page = await context.newPage()
  await page.goto(url)
  await page.waitForLoadState('networkidle').catch(() => {})
  await page.waitForTimeout(1500)
  return page
}

;(async () => {
  const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH || '/opt/pw-browsers/chromium',
    args: ['--no-proxy-server', '--host-resolver-rules=MAP *.jibiat.test 127.0.0.1, MAP jibiat.test 127.0.0.1'],
  })

  // Jibiat, agent de dépôt de Baobab Express
  const agent = await login(browser, `${J}/admin/connexion`, '0711000141')
  let page = await open(agent, `${J}/admin/courses`)
  await shot(page, 'stockage-j-courses')
  await page.close()
  page = await open(agent, `${J}/admin/stock`)
  await page.getByRole('button', { name: /À préparer/ }).first().click()
  await page.waitForTimeout(1200)
  await shot(page, 'stockage-j-a-preparer')
  await page.close()

  // Jibiat Marchand, boutique Aminata Mode
  const shop = await login(browser, `${M}/gestion/connexion`, '0799009901')
  page = await open(shop, `${M}/gestion/messages/1`)
  await shot(page, 'stockage-m-conversation')
  await page.close()
  page = await open(shop, `${M}/gestion/stock`)
  await shot(page, 'stockage-m-stock')
  await page.close()

  page = await open(shop, `${M}/gestion/livraisons/entreprises`)
  const cancel = page.getByRole('button', { name: 'Annuler' })
  if (await cancel.count()) { await cancel.first().click(); await page.waitForTimeout(1500) }
  await shot(page, 'stockage-m-entreprises')
  await page.getByRole('button', { name: 'Connecter' }).first().click()
  await page.waitForTimeout(3000)
  await shot(page, 'stockage-m-entreprises-attente')

  // Confirmation par l'e-commerçante (lien reçu sur WhatsApp)
  // Seulement si l'e-commerçante avait déjà un compte chez l'entreprise (sinon la connexion est immédiate)
  const link = execSync(`php artisan tinker --execute='$r=App\\Models\\ConnectRequest::where("status","pending")->latest("id")->first(); if ($r) echo $r->company->url(Illuminate\\Support\\Facades\\URL::signedRoute("connect.confirm",["connectRequest"=>$r->id],now()->addDay(),false));'`,
    { cwd: JIBIAT_DIR, env: { ...process.env, APP_URL: 'http://jibiat.test', PLATFORM_DOMAIN: 'jibiat.test', PLATFORM_SCHEME: 'http' } }).toString().trim()
  if (link.startsWith('http')) {
    const confirm = await open(shop, link)
    await shot(confirm, 'stockage-j-confirmer')
    await confirm.getByRole('button', { name: /Oui/ }).click()
    await confirm.waitForTimeout(3000)
    await confirm.close()
  }

  await page.keyboard.press('Escape').catch(() => {})
  await page.reload()
  await page.waitForTimeout(2500)
  const refresh = page.getByRole('button', { name: 'Actualiser' })
  if (await refresh.count()) { await refresh.first().click(); await page.waitForTimeout(2500) }
  await shot(page, 'stockage-m-entreprises-connectee')
  await page.close()

  // La commande prise par l'assistant : confirmée, elle part de l'entrepôt de Baobab Express
  page = await open(shop, `${M}/gestion/commandes`)
  await shot(page, 'stockage-m-commandes')
  await page.getByRole('button', { name: 'Confirmer' }).first().click()
  await page.waitForTimeout(1500)
  const again = page.getByRole('button', { name: /Confirmer/ })
  if (await again.count()) { await again.last().click().catch(() => {}); await page.waitForTimeout(3000) }
  await shot(page, 'stockage-m-commandes-confirmee')
  await page.close()

  await browser.close()
})()
