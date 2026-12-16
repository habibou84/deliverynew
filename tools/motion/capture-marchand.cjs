/**
 * Écrans actuels de Jibiat Marchand sur téléphone pour les vidéos de la campagne : l'accueil par glissement
 * (une page par domaine, l'aide « Glissez pour passer d'une page à l'autre »), la saisie d'une commande et la
 * boutique en ligne. Base locale : php artisan migrate:fresh --seed, php artisan demo:fill demo, puis les photos
 * des produits (boutique-demo/attach.php).
 *   MARCHAND=http://demo.localhost:8000 node tools/motion/capture-marchand.cjs [identifiants…]
 * Captures : assets/m-<page>.png (390 × 844, échelle 3), datées dans assets/captures.json.
 */
const path = require('path')
const { stamp } = require('./captures.cjs')
const { chromium } = require(process.env.PLAYWRIGHT_MODULES ? path.join(process.env.PLAYWRIGHT_MODULES, 'playwright') : 'playwright')

const MARCHAND = process.env.MARCHAND || 'http://demo.localhost:8000'
const OUT = path.join(__dirname, 'assets')
// Pages de l'accueil par glissement : identifiant → nom du point de navigation
const PAGES = { commandes: 'Commandes', whatsapp: 'WhatsApp', live: 'Live', livraisons: 'Livraisons', caisse: 'Caisse', boutique: 'Boutique', clients: 'Clients', articles: 'Articles', plus: 'Plus' }

;(async () => {
  const only = process.argv.slice(2)
  const want = (id) => !only.length || only.includes(id)
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/opt/pw-browsers/chromium_headless_shell-1194/chrome-linux/headless_shell' })
  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 3, locale: 'fr-FR', isMobile: true, hasTouch: true, reducedMotion: 'reduce' })
  const page = await context.newPage()
  const shot = async (id) => {
    await page.addStyleTag({ content: '[class*="install" i], .toast, [role="status"]{display:none!important}' }).catch(() => {})
    await page.screenshot({ path: path.join(OUT, `m-${id}.png`) })
    stamp(`m-${id}`, 'marchand')
    console.log('✓', `m-${id}`)
  }

  await page.goto(`${MARCHAND}/gestion/connexion`)
  await page.fill('input[type="tel"]', '0700000001')
  await page.fill('input[type="password"]', 'password')
  await page.getByRole('button', { name: 'Se connecter', exact: true }).click()
  await page.waitForTimeout(3000)

  // L'aide du premier passage : « Glissez pour passer d'une page à l'autre »
  await page.evaluate(() => Object.keys(localStorage).filter((k) => /swipe|glisse/i.test(k)).forEach((k) => localStorage.removeItem(k)))
  await page.goto(`${MARCHAND}/gestion`)
  await page.waitForTimeout(3500)
  if (want('glisser')) await shot('glisser')
  await page.getByText('Touchez pour fermer').click({ timeout: 3000 }).catch(() => {})
  await page.waitForTimeout(800)

  for (const [id, name] of Object.entries(PAGES)) {
    if (!want(id)) continue
    await page.evaluate((n) => document.querySelector(`button[role=tab][aria-label="${n}"]`)?.click(), name)
    await page.waitForTimeout(2200)
    await shot(id)
  }

  if (want('nouvelle-commande')) {
    await page.goto(`${MARCHAND}/gestion/commandes/nouvelle`)
    await page.waitForTimeout(2500)
    await shot('nouvelle-commande')
  }
  // Annuaire des entreprises de livraison (Livraisons › Entreprises) : fiches, prix depuis le point de départ, réussite
  if (want('annuaire')) {
    await page.goto(`${MARCHAND}/gestion/livraisons/entreprises`)
    await page.waitForTimeout(3500)
    await shot('annuaire')
  }
  // Autres écrans, ouverts par leur adresse : statistiques, argent chez les livreurs, argent à recevoir
  const URLS = { statistiques: '/gestion/statistiques', 'caisse-livreurs': '/gestion/caisse/livreurs', 'a-recevoir': '/gestion/caisse/a-recevoir', 'entrees-sorties': '/gestion/caisse/entrees-sorties' }
  for (const [id, url] of Object.entries(URLS)) {
    if (!only.includes(id)) continue
    await page.goto(`${MARCHAND}${url}`)
    await page.waitForTimeout(3500)
    await shot(id)
  }
  if (want('boutique-en-ligne')) {
    await page.goto(`${MARCHAND}/`)
    await page.waitForTimeout(2500)
    await shot('boutique-en-ligne')
  }
  // Conversation WhatsApp du client pendant le live (maquette dessinée dans props/live/whatsapp.html, au nom de la boutique)
  const props = await browser.newPage({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 3 })
  for (const n of [1, 2, 4]) {
    if (!want(`live-whatsapp-${n}`)) continue
    await props.goto(`file://${path.join(__dirname, 'props/live/whatsapp.html')}?n=${n}&boutique=${encodeURIComponent('Awa Mode')}`)
    await props.waitForTimeout(300)
    await props.screenshot({ path: path.join(OUT, `m-live-whatsapp-${n}.png`) })
    stamp(`m-live-whatsapp-${n}`, 'maquette')
    console.log('✓', `m-live-whatsapp-${n}`)
  }
  await browser.close()
})()
