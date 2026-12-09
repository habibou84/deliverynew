<template>
  <div class="max-w-3xl space-y-4">
    <h1 class="text-xl font-bold">Mon abonnement</h1>

    <template v-if="summary">
      <!-- Formule à choisir par l'entreprise -->
      <div v-if="summary.plan_offers" class="card space-y-3 p-4 text-sm ring-2 ring-red-300">
        <div>
          <h2 class="font-semibold">Choisissez votre formule</h2>
          <p class="text-slate-600">La création de courses est suspendue tant qu'aucune formule n'est choisie. La formule commence aujourd'hui : le reste de la période en cours est à payer tout de suite.</p>
        </div>
        <p v-if="!summary.plan_offers.length" class="text-slate-600">Aucune formule n'est proposée pour le moment : contactez-nous.</p>
        <div class="grid gap-3 sm:grid-cols-2">
          <div v-for="o in summary.plan_offers" :key="o.id" class="flex flex-col gap-1 rounded-lg border p-3">
            <p class="font-semibold">{{ o.name }}</p>
            <p class="text-base font-bold">{{ o.pricing === 'percent' ? `${Number(o.percent_rate)} % des frais de livraison` : `${money(o.price_monthly)} / mois` }}</p>
            <p v-if="o.description" class="text-slate-600">{{ o.description }}</p>
            <p class="flex-1 text-xs text-slate-600">
              <template v-if="o.pricing !== 'percent'">{{ o.included_orders !== null ? `${o.included_orders} courses incluses par mois` : 'Courses illimitées' }}</template>
              <template v-if="o.max_couriers"> · {{ o.max_couriers }} livreur{{ o.max_couriers > 1 ? 's' : '' }}</template>
            </p>
            <button class="btn-primary !py-1" :disabled="choosing" @click="choosePlan(o)">Choisir cette formule</button>
          </div>
        </div>
      </div>

      <!-- À payer -->
      <div v-if="summary.billing.amount_due" :class="['card p-4 space-y-2', summary.billing.state === 'ok' ? '' : 'ring-2', ringClass]">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <p class="font-semibold">Reste à payer : {{ money(summary.billing.amount_due) }}</p>
          <p v-if="summary.billing.state === 'restricted'" class="text-sm font-medium text-red-700">Création de courses suspendue jusqu'au paiement</p>
          <p v-else-if="summary.billing.days_late" class="text-sm font-medium text-amber-700">En retard de {{ summary.billing.days_late }} jour{{ summary.billing.days_late > 1 ? 's' : '' }}</p>
        </div>
        <div v-if="summary.payment_instructions" class="rounded bg-slate-50 p-3 text-sm">
          <p class="font-medium mb-1">Comment payer</p>
          <p class="whitespace-pre-line text-slate-700">{{ summary.payment_instructions }}</p>
          <p class="mt-1 text-slate-600">Indiquez le numéro de la facture avec votre paiement.</p>
        </div>
      </div>

      <!-- À la course livrée : gratuit sans limite, Pro payé d'avance en packs de courses -->
      <template v-if="perDelivery">
        <div class="card space-y-3 p-4 text-sm">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <h2 class="text-base font-semibold">Gratuit, sans limite</h2>
              <p class="text-slate-600">Courses, livreurs, caisse, reversements, étiquettes et suivi : rien à payer, jamais de blocage.</p>
            </div>
            <span class="flex-none whitespace-nowrap rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800">Toujours actif</span>
          </div>
        </div>

        <div :class="['card space-y-4 p-4 text-sm', pro.active ? '' : 'ring-2 ring-amber-300']">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <h2 class="text-base font-semibold">Pro</h2>
              <p class="text-slate-600">Automatisation, modules avancés et Jibiat IA. Une course est retirée de votre solde seulement quand elle est livrée : annulée, échouée ou retournée, elle ne coûte rien.</p>
            </div>
            <label class="flex flex-none cursor-pointer items-center gap-2 whitespace-nowrap font-medium">
              <input type="checkbox" class="h-5 w-5 accent-emerald-700" :checked="pro.enabled" :disabled="savingPro" @change="togglePro($event.target.checked)">
              {{ pro.enabled ? 'Pro allumé' : 'Pro éteint' }}
            </label>
          </div>

          <div class="grid gap-3 sm:grid-cols-3">
            <div class="rounded-lg bg-slate-50 p-3">
              <p class="text-slate-600">Solde</p>
              <p :class="['text-2xl font-bold', pro.credits <= 0 ? 'text-red-700' : pro.low ? 'text-amber-700' : '']">{{ pro.credits.toLocaleString('fr-FR') }}</p>
              <p class="text-xs text-slate-600">course{{ Math.abs(pro.credits) > 1 ? 's' : '' }} Pro{{ pro.days_left !== null ? ` · environ ${pro.days_left} jour${pro.days_left > 1 ? 's' : ''}` : '' }}</p>
            </div>
            <div class="rounded-lg bg-slate-50 p-3">
              <p class="text-slate-600">Livrées ce mois-ci</p>
              <p class="text-2xl font-bold">{{ pro.billed_this_month.toLocaleString('fr-FR') }}</p>
              <p class="text-xs text-slate-600">comptées dans le solde</p>
            </div>
            <div class="rounded-lg bg-slate-50 p-3">
              <p class="text-slate-600">Actions Jibiat IA</p>
              <p class="text-2xl font-bold">{{ pro.ai_credits.toLocaleString('fr-FR') }}</p>
              <p class="text-xs text-slate-600">comprises dans vos packs</p>
            </div>
          </div>

          <p v-if="!pro.enabled" class="rounded-lg bg-slate-100 p-3">Le Pro est éteint : rien n'est compté et ses modules sont à l'arrêt. Votre solde est gardé.</p>
          <p v-else-if="pro.active && pro.credits <= 0" class="rounded-lg bg-amber-50 p-3 text-amber-900">Solde épuisé : le Pro reste en service jusqu'à ce soir. Rechargez pour le garder demain ; les courses comptées d'ici là seront reprises sur votre recharge.</p>
          <p v-else-if="!pro.active" class="rounded-lg bg-amber-50 p-3 text-amber-900">Solde épuisé : le Pro est à l'arrêt. Vos courses continuent normalement. Rechargez pour le remettre en service.</p>
          <p v-else-if="pro.low" class="rounded-lg bg-amber-50 p-3 text-amber-900">Solde bas : pensez à recharger.</p>

          <div>
            <h3 class="mb-2 font-semibold">Recharger</h3>
            <div class="grid gap-2 sm:grid-cols-3">
              <div v-for="p in summary.prepaid.purchases" :key="p.quantity" class="flex flex-col gap-1 rounded-lg border p-3">
                <p class="font-medium">{{ p.quantity.toLocaleString('fr-FR') }} courses</p>
                <p class="text-lg font-bold">{{ money(p.total) }}</p>
                <p class="flex-1 text-xs text-slate-600">{{ money(p.unit_price) }} par course livrée · {{ p.quantity.toLocaleString('fr-FR') }} actions Jibiat IA comprises</p>
                <button class="btn-primary !py-1" :disabled="buying" @click="buy(p)">Acheter et payer</button>
              </div>
            </div>
            <p class="mt-2 text-xs text-slate-600">Sans date limite. Le pack est ajouté à votre solde dès que le paiement est confirmé.</p>
          </div>

          <div>
            <h3 class="mb-1 font-semibold">Compris dans le Pro</h3>
            <ul class="grid gap-x-4 gap-y-1 sm:grid-cols-2">
              <li v-for="f in summary.features" :key="f.key" :class="f.included ? '' : 'text-slate-600'">{{ f.included ? '✓' : '○' }} {{ f.label }}</li>
            </ul>
          </div>
        </div>
      </template>

      <div v-else class="card p-4">
        <SubscriptionSummary :summary="summary" />
      </div>

      <!-- Tout prépayé : courses de la période, achats payés tout de suite -->
      <div v-if="!perDelivery && summary.plan && summary.prepaid" class="card p-4 space-y-3 text-sm">
        <div>
          <h2 class="font-semibold">💳 Tout est payé d'avance</h2>
          <p class="text-slate-600">
            Votre abonnement se paie avant chaque {{ summary.billing_period.cycle === 'weekly' ? 'semaine' : 'mois' }} : la facture arrive quelques jours avant, à payer le premier jour
            ({{ summary.prepaid.grace_days }} jours de délai, ensuite plus de nouvelles courses jusqu'au paiement). Un achat en plus se paie tout de suite et compte dès que le paiement est confirmé.
          </p>
        </div>
        <div v-if="summary.prepaid.quota">
          <div class="mb-1 flex justify-between"><span>Courses de la période</span><b>{{ summary.prepaid.quota.left }} restantes sur {{ summary.prepaid.quota.included + summary.prepaid.quota.packs }}</b></div>
          <div class="h-2.5 overflow-hidden rounded-full bg-slate-100"><div :class="['h-full rounded-full', quotaPercent >= 80 ? 'bg-amber-500' : 'bg-emerald-600']" :style="{ width: `${quotaPercent}%` }" /></div>
          <p v-if="!summary.prepaid.quota.left" class="mt-2 rounded bg-red-50 p-2 text-red-800">Plus de nouvelles courses pour cette période : achetez un pack de courses.</p>
        </div>
        <p v-if="summary.prepaid.extra_couriers" class="text-slate-600">Livreurs en plus achetés : <b>{{ summary.prepaid.extra_couriers }}</b> (repris à chaque renouvellement).</p>
        <div v-if="summary.prepaid.purchases.length" class="grid gap-2 sm:grid-cols-3">
          <div v-for="p in summary.prepaid.purchases" :key="p.kind" class="flex flex-col gap-1 rounded-lg border p-3">
            <p class="font-medium">{{ PURCHASE_ICONS[p.kind] }} {{ p.label }}</p>
            <p class="text-lg font-bold">{{ p.total ? money(p.total) : 'Compté en fin de période' }}</p>
            <p class="flex-1 text-xs text-slate-600">{{ p.detail }}</p>
            <button class="btn-primary !py-1" :disabled="buying" @click="buy(p)">{{ p.total ? 'Acheter et payer' : 'Ajouter' }}</button>
          </div>
        </div>
      </div>

      <!-- Jibiat IA : comprise dans la formule -->
      <AiInPlan v-if="!perDelivery" id="jibiat-ia" />

      <!-- Applications à votre nom : incluses, en option ou non disponibles -->
      <div v-if="!perDelivery && summary.plan && summary.apps?.length" class="card p-4 space-y-3 text-sm">
        <div>
          <h2 class="font-semibold">📱 Application livreur à votre nom</h2>
          <p class="text-slate-600">Vos livreurs installent une application à votre nom, avec votre logo et vos couleurs. Vos e-commerçants, eux, utilisent Jibiat Marchand.</p>
        </div>
        <div class="grid gap-3 sm:grid-cols-2">
          <div v-for="a in summary.apps" :key="a.platform" class="flex gap-3 rounded-lg border p-3">
            <span :class="['grid h-11 w-11 flex-none place-items-center rounded-xl text-xl', a.status === 'unavailable' ? 'bg-slate-100' : 'bg-emerald-50']">{{ a.platform === 'ios' ? '🍎' : '🤖' }}</span>
            <div class="min-w-0 flex-1 space-y-1">
              <p class="flex flex-wrap items-center gap-2 font-medium">
                {{ a.label }}
                <span :class="['rounded-full px-2 py-0.5 text-xs font-semibold', APP_STATUS[a.status].cls]">{{ APP_STATUS[a.status].label }}</span>
                <span v-if="a.soon" class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold text-slate-600">Bientôt</span>
              </p>
              <p class="text-slate-600">{{ appHelp(a) }}</p>
              <div class="flex flex-wrap gap-2 pt-1">
                <button v-if="a.status === 'available' && !a.soon" class="btn-primary !py-1" :disabled="appBusy" @click="requestApps(a)">Demander l'option</button>
                <button v-if="a.status === 'pending'" class="btn-secondary !py-1" :disabled="appBusy" @click="stopApps(a, 'Retirer votre demande ?')">Retirer la demande</button>
                <button v-if="a.status === 'active'" class="btn-secondary !py-1 text-red-700" :disabled="appBusy" @click="stopApps(a, 'Arrêter l\'option ? Vos applications déjà installées continueront de marcher, mais ne seront plus mises à jour.')">Arrêter l'option</button>
              </div>
            </div>
          </div>
        </div>
        <p class="text-xs text-slate-600">L'option est facturée au prorata des jours, à partir de son acceptation par Jibiat. Si vous l'arrêtez, vos applications installées continuent de marcher, sans nouvelle version.</p>
      </div>

      <!-- Fonctionnalités que la formule propose en option payante -->
      <div v-if="!perDelivery && summary.plan && summary.options?.length" id="options" class="card p-4 space-y-3 text-sm">
        <div>
          <h2 class="font-semibold">🧩 Options de votre formule</h2>
          <p class="text-slate-600">Des fonctionnalités que votre formule ne comprend pas, à ajouter une par une sans changer de formule.</p>
        </div>
        <ul class="divide-y">
          <li v-for="o in summary.options" :key="o.key" class="flex flex-wrap items-start justify-between gap-3 py-3">
            <div class="min-w-0 flex-1">
              <p class="flex flex-wrap items-center gap-2 font-medium">
                {{ o.label }}
                <span :class="['rounded-full px-2 py-0.5 text-xs font-semibold', OPTION_STATUS[o.status].cls]">{{ OPTION_STATUS[o.status].label }}</span>
              </p>
              <p class="text-slate-600">{{ o.description }}</p>
              <p class="text-xs text-slate-600">{{ money(o.price) }} par mois{{ o.status === 'active' && o.since ? ` · depuis le ${date(o.since)}` : '' }}{{ o.status !== 'active' && o.on ? ' · déjà ouverte pour vous par Jibiat en ce moment' : '' }}</p>
            </div>
            <div class="flex flex-none gap-2">
              <button v-if="o.status === 'available'" class="btn-primary !py-1" :disabled="appBusy" @click="requestOption(o)">Demander l'option</button>
              <button v-if="o.status === 'pending'" class="btn-secondary !py-1" :disabled="appBusy" @click="stopOption(o, 'Retirer votre demande ?')">Retirer la demande</button>
              <button v-if="o.status === 'active'" class="btn-secondary !py-1 text-red-700" :disabled="appBusy" @click="stopOption(o, `Arrêter l'option « ${o.label} » ? Elle ne sera plus facturée à partir de demain et la fonctionnalité s'arrête tout de suite.`)">Arrêter l'option</button>
            </div>
          </li>
        </ul>
        <p class="text-xs text-slate-600">Une option est facturée au prorata des jours, à partir de son acceptation par Jibiat.</p>
      </div>

      <!-- Crédit chez Jibiat : part des lives payés en ligne par les e-commerçants -->
      <div v-if="summary.live_credit && (summary.live_credit.balance || summary.live_credit.lines.length)" class="card p-4 space-y-2 text-sm">
        <h2 class="font-semibold">Votre crédit chez Jibiat : {{ money(summary.live_credit.balance) }}</h2>
        <p class="text-slate-600">Vos e-commerçants paient leurs lives en ligne à Jibiat ; votre part est déduite de vos prochaines factures. Le reste est reporté d'un mois sur l'autre. Pour recevoir un versement, contactez Jibiat.</p>
        <ul class="divide-y">
          <li v-for="(c, i) in summary.live_credit.lines" :key="i" class="flex justify-between gap-2 py-1.5">
            <span>{{ c.label }} <span class="text-xs text-slate-600">· {{ c.date }}</span></span>
            <span :class="c.amount > 0 ? 'text-emerald-700' : 'text-slate-600'">{{ c.amount > 0 ? '+' : '−' }}{{ money(Math.abs(c.amount)) }}</span>
          </li>
        </ul>
      </div>

      <!-- Comparaison des formules sur les 30 derniers jours -->
      <div v-if="!perDelivery && summary.comparison?.length > 1" class="card p-4 space-y-2 text-sm">
        <h2 class="font-semibold">Combien vous auriez payé avec chaque formule</h2>
        <p class="text-slate-600">Calcul sur vos courses prises en charge des 30 derniers jours.</p>
        <ul class="divide-y">
          <li v-for="c in summary.comparison" :key="c.plan_id" class="flex items-center justify-between gap-2 py-2">
            <span>
              {{ c.name }}
              <span v-if="c.current" class="ml-1 rounded-full bg-emerald-100 px-2 py-0.5 text-xs text-emerald-800">Votre formule</span>
              <span v-else-if="c.plan_id === cheapest" class="ml-1 rounded-full bg-sky-100 px-2 py-0.5 text-xs text-sky-800">La moins chère pour vous</span>
            </span>
            <span class="font-medium">{{ money(c.amount) }}</span>
          </li>
        </ul>
      </div>

      <!-- Rythme de facturation : au mois ou à la semaine -->
      <div v-if="!perDelivery && summary.plan" class="card p-4 space-y-3 text-sm">
        <h2 class="font-semibold">Rythme de facturation</h2>
        <div class="grid gap-2 sm:grid-cols-2">
          <label v-for="c in CYCLES" :key="c.value" :class="['flex cursor-pointer gap-2 rounded-lg border p-3', chosenCycle === c.value ? 'border-emerald-600 bg-emerald-50' : 'border-slate-200']">
            <input type="radio" :value="c.value" :checked="chosenCycle === c.value" :disabled="savingCycle" class="mt-1 accent-emerald-700" @change="changeCycle(c.value)">
            <span>
              <span class="block font-medium">{{ c.label }}</span>
              <span v-if="summary.plan.pricing === 'percent'" class="block text-slate-600">Facture des courses {{ c.value === 'weekly' ? 'de la semaine' : 'du mois' }}</span>
              <span v-else class="block text-slate-600">{{ c.value === 'weekly' ? `${money(summary.plan.price_weekly)} par semaine` : `${money(summary.plan.price_monthly)} par mois` }}{{ (c.value === 'weekly' ? summary.plan.included_orders_weekly : summary.plan.included_orders) !== null ? `, ${c.value === 'weekly' ? summary.plan.included_orders_weekly : summary.plan.included_orders} courses incluses` : '' }}</span>
              <span class="block text-xs text-slate-600">{{ c.help }}</span>
            </span>
          </label>
        </div>
        <p v-if="summary.billing_period.next_cycle" class="rounded bg-amber-50 p-2 text-amber-900">
          Passage {{ summary.billing_period.next_cycle === 'weekly' ? 'à la semaine' : 'au mois' }} le lundi {{ date(summary.billing_period.next_cycle_from) }}. D'ici là, la facturation continue {{ summary.billing_period.cycle === 'weekly' ? 'à la semaine' : 'au mois' }}.
        </p>
        <p class="text-xs text-slate-600">Seules les courses prises en charge sont facturées : ramassées par un livreur ou préparées à l'entrepôt. Une course annulée, refusée ou jamais traitée n'est pas comptée.</p>
      </div>

      <div class="card overflow-x-auto">
        <h2 class="font-semibold p-4 pb-2">Factures</h2>
        <table class="w-full text-sm">
          <thead class="bg-slate-50 text-left text-slate-600">
            <tr><th class="p-2">Facture</th><th class="p-2">Période</th><th class="p-2 text-right">Total</th><th class="p-2 text-right">Reste</th><th class="p-2">Échéance</th><th class="p-2">Statut</th><th class="p-2" /></tr>
          </thead>
          <tbody class="divide-y">
            <tr v-for="i in summary.invoices" :key="i.id">
              <td class="p-2 font-mono"><RouterLink :to="`/admin/abonnement/factures/${i.id}`" class="text-blue-600">{{ i.number }}</RouterLink></td>
              <td class="p-2">{{ i.period_label || i.period }}</td>
              <td class="p-2 text-right">{{ money(i.total) }}</td>
              <td class="p-2 text-right">{{ money(i.balance) }}</td>
              <td class="p-2">{{ date(i.due_at) }}</td>
              <td class="p-2"><InvoiceStatus :invoice="i" /></td>
              <td class="p-2 text-right whitespace-nowrap">
                <template v-if="summary.wave && i.status === 'open' && i.balance > 0">
                  <span v-if="pendingFor(i)?.claimed_at" class="text-xs text-slate-600">Paiement Wave en vérification</span>
                  <button v-else class="btn-primary !py-1" @click="openWave(i)">Payer avec Wave</button>
                </template>
                <button v-if="i.kind !== 'subscription' && i.status === 'open' && !i.amount_paid && !pendingFor(i)?.claimed_at" class="ml-1 text-xs font-semibold text-red-700" @click="cancelPurchase(i)">Annuler</button>
              </td>
            </tr>
            <tr v-if="!summary.invoices.length"><td colspan="7" class="p-4 text-center text-slate-600">Aucune facture pour l'instant.</td></tr>
          </tbody>
        </table>
      </div>
    </template>
    <p v-else class="text-slate-600">Chargement…</p>

    <Modal :open="wave.open" title="Payer avec Wave" @close="wave.open = false">
      <form v-if="!wave.payment" class="space-y-3" @submit.prevent="startWave">
        <p class="text-sm text-slate-600">Facture {{ wave.invoice?.number }} · {{ wave.invoice?.period_label }}</p>
        <div>
          <label class="label" for="w-phone">Numéro Wave qui va payer *</label>
          <input id="w-phone" v-model.trim="wave.phone" type="tel" class="input" placeholder="07 00 00 00 00" required>
        </div>
        <p v-if="wave.error" class="field-error">{{ wave.error }}</p>
        <button class="btn-primary w-full" :disabled="wave.busy">{{ wave.busy ? 'Un instant…' : 'Continuer' }}</button>
      </form>
      <div v-else class="space-y-5 text-sm">
        <div class="rounded-lg bg-slate-50 p-4 text-center">
          <p class="text-2xl font-bold">{{ money(wave.payment.amount) }} à payer</p>
          <p class="mt-1 text-slate-600">Depuis le numéro Wave {{ wave.payment.payer_phone }}</p>
          <p class="mt-1 text-xs text-slate-600">Facture {{ wave.invoice?.number }} · {{ wave.invoice?.period_label }}</p>
        </div>

        <section class="space-y-3">
          <h3 class="flex items-center gap-2 font-semibold"><span class="flex h-6 w-6 items-center justify-center rounded-full bg-sky-600 text-xs text-white">1</span>Payez avec Wave</h3>
          <!-- Téléphone : le bouton d'abord ; ordinateur : le code QR d'abord (on paie avec son téléphone) -->
          <div class="flex flex-col gap-3">
            <a v-if="wave.payment.link" :href="wave.payment.link" target="_blank" rel="noopener" class="order-1 flex w-full justify-center rounded-lg bg-sky-600 px-4 py-3 font-semibold text-white hover:bg-sky-700 md:order-2">Cliquez ici pour payer avec Wave</a>
            <div v-if="summary?.wave?.qr_url" class="order-2 flex flex-col items-center gap-2 md:order-1">
              <p class="text-slate-600">{{ wave.payment.link ? 'ou scannez ce code QR avec l\'application Wave' : 'Scannez ce code QR avec l\'application Wave' }}</p>
              <img :src="summary.wave.qr_url" alt="Code QR Wave de Jibiat" class="h-52 w-52 rounded bg-white object-contain ring-1 ring-slate-200">
            </div>
          </div>
        </section>

        <section class="space-y-2 border-t pt-4">
          <h3 class="flex items-center gap-2 font-semibold"><span class="flex h-6 w-6 items-center justify-center rounded-full bg-emerald-700 text-xs text-white">2</span>Confirmez votre paiement</h3>
          <p class="text-slate-600">Une fois le paiement fait dans Wave :</p>
          <p v-if="wave.error" class="field-error">{{ wave.error }}</p>
          <button class="w-full rounded-lg bg-emerald-700 px-4 py-3 font-semibold text-white hover:bg-emerald-800 disabled:opacity-60" :disabled="wave.busy" @click="claimWave">{{ wave.busy ? 'Envoi…' : 'Cliquez ici pour confirmer votre paiement' }}</button>
          <p class="text-xs text-slate-600">Nous vérifions la réception, puis le paiement est enregistré sur la facture.</p>
        </section>
      </div>
    </Modal>

    <p v-if="!perDelivery" class="text-sm text-slate-600">
      Pour changer de formule ou activer un module, contactez-nous.
    </p>
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref } from 'vue'
import { RouterLink } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import InvoiceStatus from '../../components/InvoiceStatus.vue'
import Modal from '../../components/Modal.vue'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'
import AiInPlan from '../../components/AiInPlan.vue'
import SubscriptionSummary from '../../components/SubscriptionSummary.vue'
import { date, money } from '../../utils/format'
import { confirmDialog } from '../../composables/useDialog'

const summary = ref(null)
// Facturation à la course livrée : solde de courses Pro, interrupteur, packs
const perDelivery = computed(() => summary.value?.billing_mode === 'delivery')
const pro = computed(() => summary.value?.pro ?? {})
const savingPro = ref(false)

async function togglePro(enabled) {
  if (!enabled && !await confirmDialog('Éteindre le Pro ? Plus aucune course ne sera comptée, et l\'automatisation, les modules avancés et Jibiat IA s\'arrêtent. Votre solde est gardé.')) {
    return load()
  }
  savingPro.value = true
  try {
    const { data } = await http.put('/subscription/pro', { enabled })
    summary.value = { ...summary.value, ...data.data }
    await useAuthStore().fetchUser().catch(() => {})
    toasts.success(enabled ? 'Pro allumé.' : 'Pro éteint.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
    await load()
  } finally {
    savingPro.value = false
  }
}

const ringClass = computed(() => ({
  due: 'ring-amber-300', warning: 'ring-amber-500', restricted: 'ring-red-500',
})[summary.value?.billing.state] ?? '')

const toasts = useToastStore()
// Formule la moins chère sur les 30 derniers jours
const cheapest = computed(() => {
  const list = summary.value?.comparison ?? []
  return list.length ? list.reduce((a, b) => (b.amount < a.amount ? b : a)).plan_id : null
})

const CYCLES = [
  { value: 'monthly', label: 'Au mois', help: 'Payé d\'avance : la facture arrive 5 jours avant le mois, à payer le 1er.' },
  { value: 'weekly', label: 'À la semaine', help: 'Payé d\'avance : la facture arrive 2 jours avant la semaine, à payer le lundi.' },
]
// Rythme choisi : le prochain s'il change, sinon celui en cours
const chosenCycle = computed(() => summary.value?.billing_period.next_cycle ?? summary.value?.billing_period.cycle)
const savingCycle = ref(false)

async function changeCycle(cycle) {
  savingCycle.value = true
  try {
    const { data } = await http.put('/subscription/billing-cycle', { billing_cycle: cycle })
    summary.value = { ...summary.value, ...data.data }
    toasts.success(data.data.billing_period.next_cycle ? `Facturation ${cycle === 'weekly' ? 'à la semaine' : 'au mois'} à partir du lundi ${date(data.data.billing_period.next_cycle_from)}.` : 'Rythme de facturation inchangé.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
    await load()
  } finally {
    savingCycle.value = false
  }
}

async function load() {
  summary.value = (await http.get('/subscription')).data.data
}

const APP_STATUS = {
  included: { label: 'Incluse', cls: 'bg-emerald-100 text-emerald-800' },
  active: { label: 'Option active', cls: 'bg-emerald-100 text-emerald-800' },
  pending: { label: 'Demande envoyée', cls: 'bg-sky-100 text-sky-800' },
  available: { label: 'En option', cls: 'bg-amber-100 text-amber-800' },
  unavailable: { label: 'Non disponible', cls: 'bg-slate-100 text-slate-600' },
}

const names = (list) => list.map((p) => p.name).join(', ')

function appHelp(a) {
  const upgrade = a.included_in.length ? ` Incluse dans la formule ${names(a.included_in)}.` : ''
  switch (a.status) {
    case 'included': return 'Comprise dans votre formule, sans frais en plus.'
    case 'active': return `${money(a.price)} par mois, ajouté à votre facture${a.since ? ` depuis le ${date(a.since)}` : ''}.`
    case 'pending': return 'Jibiat valide votre demande, en général sous 48 h. Vous serez facturé à partir de l\'acceptation.'
    case 'available': return `Application e-commerçant et application livreur : ${money(a.price)} par mois, ajouté à votre facture.${upgrade}`
    default: {
      const option = a.option_in.length ? ` En option avec la formule ${a.option_in.map((p) => `${p.name} (${money(p.price)} / mois)`).join(', ')}.` : ''
      return `Pas dans votre formule.${option}${upgrade}`
    }
  }
}

const appBusy = ref(false)

const OPTION_STATUS = {
  active: { label: 'Active', cls: 'bg-emerald-100 text-emerald-800' },
  pending: { label: 'En attente de Jibiat', cls: 'bg-amber-100 text-amber-900' },
  available: { label: 'En option', cls: 'bg-violet-100 text-violet-800' },
}

async function requestOption(o) {
  if (!await confirmDialog(`Demander l'option « ${o.label} » à ${money(o.price)} par mois ?`)) return
  appBusy.value = true
  try {
    const { data } = await http.post(`/subscription/apps/${o.key}`)
    summary.value = { ...summary.value, options: data.options }
    toasts.success(data.message)
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    appBusy.value = false
  }
}

async function stopOption(o, question) {
  if (!await confirmDialog(question)) return
  appBusy.value = true
  try {
    await http.delete(`/subscription/apps/${o.key}`)
    await load()
    toasts.success('C\'est fait.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    appBusy.value = false
  }
}

async function requestApps(a) {
  if (!await confirmDialog(`Demander l'option ${a.label} à ${money(a.price)} par mois ?`)) return
  appBusy.value = true
  try {
    const { data } = await http.post(`/subscription/apps/${a.platform}`)
    summary.value = { ...summary.value, apps: data.data }
    toasts.success(data.message)
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    appBusy.value = false
  }
}

async function stopApps(a, question) {
  if (!await confirmDialog(question)) return
  appBusy.value = true
  try {
    await http.delete(`/subscription/apps/${a.platform}`)
    await load()
    toasts.success('C\'est fait.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    appBusy.value = false
  }
}

onMounted(load)

// Achats payés tout de suite : la facture est créée, puis le paiement Wave s'ouvre
const PURCHASE_ICONS = { courier: '🛵', orders: '📦', ai_points: '✨', pro_pack: '🚀' }
const buying = ref(false)
const quotaPercent = computed(() => {
  const q = summary.value?.prepaid?.quota
  const total = q ? q.included + q.packs : 0
  return total ? Math.min(100, Math.round((total - q.left) * 100 / total)) : 0
})

async function buy(p) {
  if (!await confirmDialog(p.total ? `${p.label} : ${money(p.total)}, à payer maintenant. Continuer ?` : `${p.label} ? ${p.detail}.`)) return
  buying.value = true
  try {
    const invoice = (await http.post('/subscription/purchases', { kind: p.kind, quantity: p.quantity })).data.data
    await load()
    if (invoice.status === 'open' && summary.value.wave) {
      openWave(invoice)
    } else {
      toasts.success(invoice.status === 'paid' ? 'C\'est fait.' : `Achat enregistré : facture ${invoice.number} à payer.`)
    }
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    buying.value = false
  }
}

// Entreprise sans formule : elle choisit la sienne, puis paie le reste de la période en cours
const choosing = ref(false)
async function choosePlan(offer) {
  if (!await confirmDialog(`Choisir la formule ${offer.name} ? Elle commence aujourd'hui. Pour en changer ensuite, il faudra nous contacter.`)) return
  choosing.value = true
  try {
    const invoice = (await http.post('/subscription/plan', { plan_id: offer.id })).data.data.invoice
    // Le bandeau « choisissez votre formule » disparaît
    await Promise.all([load(), useAuthStore().fetchUser().catch(() => {})])
    if (invoice?.status === 'open' && summary.value.wave) {
      openWave(invoice)
    } else {
      toasts.success(invoice ? `Formule ${offer.name} choisie : facture ${invoice.number} à payer.` : `Formule ${offer.name} choisie.`)
    }
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    choosing.value = false
  }
}

async function cancelPurchase(invoice) {
  if (!await confirmDialog(`Annuler l'achat ${invoice.number} ?`)) return
  try {
    await http.delete(`/subscription/purchases/${invoice.id}`)
    await load()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

// Paiement par le lien marchand Wave : numéro qui paie, puis lien ou QR code, puis « J'ai payé »
const wave = reactive({ open: false })
const pendingFor = (invoice) => summary.value?.wave_pending?.find((p) => p.invoice_id === invoice.id)

function openWave(invoice) {
  const pending = pendingFor(invoice)
  Object.assign(wave, { open: true, invoice, phone: pending?.payer_phone ?? '', payment: pending ?? null, error: '', busy: false })
}

async function startWave() {
  wave.busy = true
  wave.error = ''
  try {
    wave.payment = (await http.post(`/subscription/invoices/${wave.invoice.id}/wave`, { payer_phone: wave.phone })).data.data
  } catch (e) {
    wave.error = apiErrorMessage(e)
  } finally {
    wave.busy = false
  }
}

// Paiement validé (seul, par la notification de Wave Business, ou par le validateur) : l'écran se met à jour sans
// rechargement. Tant qu'un paiement est annoncé, son état est relu toutes les 4 secondes, et tout de suite au
// retour de l'application Wave.
let waveTimer = null
let waveChecking = false
const waveWatched = () => [...(summary.value?.wave_pending ?? []).map((p) => p.id), ...(wave.open && wave.payment ? [wave.payment.id] : [])]

async function checkWave() {
  const watched = waveWatched()
  if (!watched.length || waveChecking || document.hidden) return
  waveChecking = true
  try {
    const states = (await http.get('/subscription/wave-payments')).data.data
    const decided = states.filter((s) => watched.includes(s.id) && s.status !== 'pending')
    if (!decided.length) return
    const received = decided.find((s) => s.status === 'received')
    if (wave.open && decided.some((s) => s.id === wave.payment?.id)) wave.open = false
    await Promise.all([load(), useAuthStore().fetchUser().catch(() => {})])
    if (received) toasts.success('Paiement reçu : votre facture est payée. Merci !')
    else toasts.error('Votre paiement Wave n\'a pas été retrouvé. Vérifiez dans Wave, puis réessayez ou contactez-nous.')
  } catch {
    // Réseau coupé un instant : nouvel essai au prochain tour
  } finally {
    waveChecking = false
  }
}

onMounted(() => {
  waveTimer = setInterval(checkWave, 4000)
  document.addEventListener('visibilitychange', checkWave)
})
onUnmounted(() => {
  clearInterval(waveTimer)
  document.removeEventListener('visibilitychange', checkWave)
})

async function claimWave() {
  wave.busy = true
  wave.error = ''
  try {
    await http.post(`/subscription/wave-payments/${wave.payment.id}/paid`)
    wave.open = false
    toasts.success(`Merci ! Nous vérifions votre paiement de ${money(wave.payment.amount)}. Cette page se met à jour dès qu'il est confirmé.`)
    await load()
  } catch (e) {
    wave.error = apiErrorMessage(e)
  } finally {
    wave.busy = false
  }
}
</script>
