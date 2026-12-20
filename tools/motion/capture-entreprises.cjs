/**
 * Capture de la vidéo des entreprises de livraison (scenes/entreprises.js) : l'écran des colis non reçus (écart de
 * remise à trancher), téléphone 390 × 844, échelle 3. Données : `demo:stockage` de Jibiat servie en local (voir
 * README.md) ; ce script y ajoute, s'il n'existe pas, un écart contesté (Koffi Yao dit avoir remis le colis retourné
 * de Konan Paul) et un écart en attente de réponse. Les autres écrans viennent des vidéos précédentes (pro-*, j-*,
 * stockage-*).
 *   node tools/motion/capture-entreprises.cjs
 */
const path = require('path')
const { execFileSync } = require('child_process')
const { chromium } = require(process.env.PLAYWRIGHT_MODULES ? path.join(process.env.PLAYWRIGHT_MODULES, 'playwright') : 'playwright')

const J = process.env.JIBIAT || 'http://baobab-express.jibiat.test'
const OUT = path.join(__dirname, 'assets')

const php = `
$c = \\App\\Models\\Company::where('slug', 'baobab-express')->firstOrFail();
if (! \\App\\Models\\ParcelGap::withoutGlobalScopes()->where('company_id', $c->id)->exists()) {
  $agent = \\App\\Models\\User::where('phone', '+2250711000141')->firstOrFail();
  $couriers = \\App\\Models\\Courier::withoutGlobalScopes()->where('company_id', $c->id)->orderBy('id')->get();
  $returned = \\App\\Models\\Order::withoutGlobalScopes()->where('company_id', $c->id)->where('status', 'returned')->orderByDesc('id')->limit(2)->get();
  \\App\\Models\\ParcelGap::withoutGlobalScopes()->forceCreate(['company_id' => $c->id, 'courier_id' => $couriers[0]->id, 'order_id' => $returned[0]->id,
    'source' => \\App\\Models\\ParcelGap::CASH_POINT, 'reported_by' => $agent->id, 'reason' => 'not_presented', 'courier_answer' => \\App\\Models\\ParcelGap::HANDED,
    'answered_at' => now()->subMinutes(40), 'created_at' => now()->subHours(2), 'updated_at' => now()]);
  \\App\\Models\\ParcelGap::withoutGlobalScopes()->forceCreate(['company_id' => $c->id, 'courier_id' => $couriers[1]->id, 'order_id' => $returned[1]->id,
    'source' => \\App\\Models\\ParcelGap::DROP_CONTROL, 'reported_by' => $agent->id, 'reason' => 'not_found', 'created_at' => now()->subMinutes(25), 'updated_at' => now()]);
}`

;(async () => {
  execFileSync('php', ['artisan', 'tinker', `--execute=${php}`], { cwd: path.join(__dirname, '..', '..'), stdio: 'inherit' })
  const browser = await chromium.launch({
    executablePath: process.env.CHROMIUM_PATH || '/opt/pw-browsers/chromium',
    args: ['--no-proxy-server', '--host-resolver-rules=MAP *.jibiat.test 127.0.0.1, MAP jibiat.test 127.0.0.1'],
  })
  const context = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 3, locale: 'fr-FR', reducedMotion: 'reduce' })
  const page = await context.newPage()
  // Le responsable de l'entreprise : seul un administrateur tranche un écart
  await page.goto(`${J}/admin/connexion`)
  await page.fill('input[autocomplete="username"], input[type="tel"]', '0711000110')
  await page.fill('input[type="password"]', 'password')
  await page.getByRole('button', { name: 'Se connecter', exact: true }).click()
  await page.waitForTimeout(2500)
  await page.goto(`${J}/admin/activite/colis?vue=ecarts`)
  await page.waitForLoadState('networkidle').catch(() => {})
  await page.waitForTimeout(2000)
  await page.addStyleTag({ content: '[class*="install" i], .toast, [role="status"]{display:none!important}' })
  await page.getByText('À trancher').first().evaluate((el) => el.scrollIntoView({ block: 'start' }))
  await page.waitForTimeout(500)
  await page.screenshot({ path: path.join(OUT, 'entreprises-ecart.png') })
  console.log('✓ entreprises-ecart')
  await browser.close()
})()
