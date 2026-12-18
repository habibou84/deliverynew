<template>
  <div class="max-w-3xl space-y-4">
    <h1 class="text-xl font-bold">Mon abonnement</h1>

    <template v-if="summary">
      <!-- Paiement Wave qui vient d'être confirmé -->
      <div v-if="confirmed" class="card space-y-2 p-5 text-center ring-2 ring-emerald-300" role="status">
        <p class="mx-auto grid h-14 w-14 place-items-center rounded-full bg-emerald-600 text-3xl text-white" aria-hidden="true">✓</p>
        <p class="text-lg font-bold">Paiement confirmé</p>
        <p class="text-sm text-slate-600">{{ confirmed.text }}</p>
        <button class="btn-primary mx-auto" @click="confirmed = null">Parfait</button>
      </div>

      <!-- Formule à choisir par l'entreprise -->
      <div v-if="summary.plan_offers" class="card space-y-3 p-4 text-sm ring-2 ring-red-300">
        <div>
          <h2 class="font-semibold">Choisissez votre formule</h2>
          <p class="text-slate-600">La création de courses est suspendue tant qu'aucune formule n'est choisie. La formule commence aujourd'hui pour 30 jours, à payer tout de suite.</p>
        </div>
        <p v-if="!summary.plan_offers.length" class="text-slate-600">Aucune formule n'est proposée pour le moment : contactez-nous.</p>
        <div class="grid gap-3 sm:grid-cols-2">
          <div v-for="o in summary.plan_offers" :key="o.id" class="flex flex-col gap-1 rounded-lg border p-3">
            <p class="font-semibold">{{ o.name }}</p>
            <p class="text-base font-bold">{{ o.pricing === 'percent' ? `${Number(o.percent_rate)} % des frais de livraison` : `${money(o.price_monthly)} / mois` }}</p>
            <p v-if="o.description" class="text-slate-600">{{ o.description }}</p>
            <p class="text-xs text-slate-600">
              <template v-if="o.pricing !== 'percent'">{{ o.included_orders !== null ? `${o.included_orders} courses incluses par mois` : 'Courses illimitées' }}</template>
              <template v-if="o.max_couriers"> · {{ o.max_couriers }} livreur{{ o.max_couriers > 1 ? 's' : '' }}</template>
            </p>
            <OfferBenefits :offer="o" class="flex-1" />
            <button class="btn-primary !py-1" :disabled="choosing" @click="choosePlan(o)">Choisir cette formule</button>
          </div>
        </div>
      </div>

      <!-- Formule gratuite : passer à une formule payante, active dès le paiement validé -->
      <div v-if="summary.upgrade_offers?.length" class="card space-y-3 p-4 text-sm">
        <div>
          <h2 class="font-semibold">🚀 Passer à une formule payante</h2>
          <p class="text-slate-600">
            Vous êtes sur la formule {{ summary.plan.name }}. La nouvelle formule se paie pour 30 jours entiers (pas de prorata) : elle
            s'applique dès que le paiement est confirmé et ses 30 jours commencent ce jour-là, puis elle se renouvelle.
          </p>
        </div>
        <p v-if="summary.pending_plan" class="rounded bg-amber-50 p-2 text-amber-900">
          Formule {{ summary.pending_plan.plan_name }} demandée : facture {{ summary.pending_plan.number }} de {{ money(summary.pending_plan.total - (summary.pending_plan.amount_paid ?? 0)) }} à payer
          (voir « Factures » ci-dessous). Elle s'applique dès le paiement confirmé.
        </p>
        <div class="grid gap-3 sm:grid-cols-2">
          <div v-for="o in summary.upgrade_offers" :key="o.id" class="flex flex-col gap-1 rounded-lg border p-3">
            <p class="font-semibold">{{ o.name }}</p>
            <p class="text-base font-bold">{{ money(o.price_monthly) }} / mois</p>
            <p v-if="o.description" class="text-slate-600">{{ o.description }}</p>
            <p class="text-xs text-slate-600">
              {{ o.included_orders !== null ? `${o.included_orders} courses incluses par mois` : 'Courses illimitées' }}
              <template v-if="o.max_couriers"> · {{ o.max_couriers }} livreur{{ o.max_couriers > 1 ? 's' : '' }}</template>
              <template v-else> · livreurs illimités</template>
            </p>
            <OfferBenefits :offer="o" :current="currentKeys" class="flex-1" />
            <p class="text-xs">Aujourd'hui : <b>{{ money(o.amount) }}</b> jusqu'au {{ day(o.to) }}</p>
            <button class="btn-primary !py-1" :disabled="choosing" @click="upgrade(o)">Prendre cette formule</button>
          </div>
        </div>
      </div>

      <!-- Livreurs gardés si la formule payante n'est pas payée (retour à la formule par défaut) -->
      <div v-if="summary.fallback?.couriers && !summary.fallback.current" :class="['card space-y-3 p-4 text-sm', summary.billing.amount_due ? 'ring-2 ring-amber-300' : '']">
        <div>
          <h2 class="font-semibold">🛵 Vos livreurs avec la formule {{ summary.fallback.name }}</h2>
          <p class="text-slate-600">
            Une facture impayée {{ summary.prepaid?.grace_days ?? 3 }} jours après son échéance ramène votre entreprise à la formule {{ summary.fallback.name }},
            qui permet {{ summary.fallback.couriers.limit }} livreur{{ summary.fallback.couriers.limit > 1 ? 's' : '' }} actif{{ summary.fallback.couriers.limit > 1 ? 's' : '' }}
            (vous en avez {{ summary.fallback.couriers.active }}). Choisissez ceux que vous gardez : les autres seront suspendus à minuit, sans rien perdre,
            et réactivés dès que vous reprenez une formule payante. Un livreur qui a encore des colis ou de l'argent à remettre termine d'abord.
          </p>
        </div>
        <ul class="divide-y rounded-lg border">
          <li v-for="c in summary.fallback.couriers.list" :key="c.id" class="flex items-center justify-between gap-2 p-2">
            <label class="flex items-center gap-2">
              <input type="checkbox" :checked="keptIds.includes(c.id)" :disabled="!keptIds.includes(c.id) && keptIds.length >= summary.fallback.couriers.limit" @change="toggleKept(c.id)">
              <span>{{ c.name }}</span>
            </label>
            <span :class="['text-xs', c.kept ? 'text-emerald-700' : 'text-slate-500']">{{ c.kept ? 'Gardé' : 'Suspendu' }}</span>
          </li>
        </ul>
        <div class="flex items-center justify-between gap-2">
          <p class="text-xs text-slate-600">Sans choix de votre part : ceux qui ont des colis ou de l'argent, puis ceux qui ont le plus livré ces 30 derniers jours.</p>
          <button class="btn-secondary !py-1" :disabled="savingKept" @click="saveKept">Enregistrer mon choix</button>
        </div>
      </div>
      <p v-if="summary.fallback?.leaving?.length" class="card p-3 text-sm text-amber-900 ring-2 ring-amber-200">
        Au-delà des livreurs de votre formule : {{ summary.fallback.leaving.map((c) => c.name).join(', ') }} termine{{ summary.fallback.leaving.length > 1 ? 'nt' : '' }}
        les courses en cours, puis {{ summary.fallback.leaving.length > 1 ? 'leurs comptes seront suspendus' : 'son compte sera suspendu' }}. Aucune nouvelle course ne leur est confiée.
      </p>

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

      <!-- À la course livrée : un cadre par sujet (solde du Pro, recharge, contenu du Pro, gratuit) -->
      <template v-if="perDelivery">
        <section class="space-y-1.5">
          <h2 class="section-label">Mon solde Pro</h2>
          <div :class="['card space-y-3 p-4 text-sm', pro.active ? '' : 'ring-2 ring-amber-300']">
            <div class="flex items-start justify-between gap-3">
              <div>
                <p :class="['text-4xl font-extrabold leading-none', pro.credits <= 0 ? 'text-red-700' : pro.low ? 'text-amber-700' : '']">{{ pro.credits.toLocaleString('fr-FR') }}</p>
                <p class="mt-1 text-slate-600">course{{ Math.abs(pro.credits) > 1 ? 's' : '' }} Pro{{ pro.days_left !== null ? ` · environ ${pro.days_left} jour${pro.days_left > 1 ? 's' : ''}` : '' }}</p>
              </div>
              <label class="flex flex-none cursor-pointer items-center gap-2 whitespace-nowrap font-medium">
                <input type="checkbox" class="h-5 w-5 accent-emerald-700" :checked="pro.enabled" :disabled="savingPro" @change="togglePro($event.target.checked)">
                {{ pro.enabled ? 'Pro allumé' : 'Pro éteint' }}
              </label>
            </div>
            <div class="grid grid-cols-2 gap-2">
              <div class="rounded-lg bg-slate-50 p-2.5">
                <p class="text-lg font-bold">{{ pro.billed_this_month.toLocaleString('fr-FR') }}</p>
                <p class="text-xs text-slate-600">livrées ce mois-ci, comptées dans le solde</p>
              </div>
              <div class="rounded-lg bg-slate-50 p-2.5">
                <p class="text-lg font-bold">{{ pro.ai_credits.toLocaleString('fr-FR') }}</p>
                <p class="text-xs text-slate-600">actions Jibiat IA, comprises dans vos packs</p>
              </div>
            </div>
            <p v-if="!pro.enabled" class="rounded-lg bg-slate-100 p-3">Le Pro est éteint : rien n'est compté et ses modules sont à l'arrêt. Votre solde est gardé.</p>
            <p v-else-if="pro.active && pro.credits <= 0" class="rounded-lg bg-amber-50 p-3 text-amber-900">Solde épuisé : le Pro reste en service jusqu'à ce soir. Rechargez pour le garder demain ; les courses comptées d'ici là seront reprises sur votre recharge.</p>
            <p v-else-if="!pro.active" class="rounded-lg bg-amber-50 p-3 text-amber-900">Solde épuisé : le Pro est à l'arrêt. Vos courses continuent normalement. Rechargez pour le remettre en service.</p>
            <p v-else-if="pro.low" class="rounded-lg bg-amber-50 p-3 text-amber-900">Solde bas : pensez à recharger.</p>
            <p class="text-xs text-slate-600">Une course est retirée du solde seulement quand elle est livrée : annulée, échouée ou retournée, elle ne coûte rien.</p>
          </div>
        </section>

        <section class="space-y-1.5">
          <h2 class="section-label">Recharger mon solde</h2>
          <div class="card space-y-2 p-4 text-sm">
            <p class="text-slate-600">Paiement en une fois, sans date limite. Ce n'est pas un abonnement : vous rechargez quand vous voulez.</p>
            <div v-for="p in summary.prepaid.purchases" :key="p.quantity" class="flex items-center justify-between gap-3 rounded-lg border p-3">
              <div class="min-w-0">
                <p class="font-semibold">+ {{ p.quantity.toLocaleString('fr-FR') }} courses</p>
                <p class="text-xs text-slate-600">{{ money(p.unit_price) }} par course livrée · {{ p.quantity.toLocaleString('fr-FR') }} actions Jibiat IA</p>
              </div>
              <div class="flex flex-none items-center gap-3">
                <p class="text-base font-bold">{{ money(p.total) }}</p>
                <button class="btn-primary !py-1" :disabled="buying" @click="buy(p)">Acheter</button>
              </div>
            </div>
            <p class="text-xs text-slate-600">Les courses sont ajoutées à votre solde dès que le paiement est confirmé.</p>
          </div>
        </section>

        <section class="space-y-1.5">
          <h2 class="section-label">Ce que le Pro comprend</h2>
          <div class="card p-4 text-sm">
            <ul class="grid gap-x-4 gap-y-1 sm:grid-cols-2">
              <li v-for="f in summary.features" :key="f.key" :class="f.included ? '' : 'text-slate-600'">{{ f.included ? '✓' : '○' }} {{ f.label }}</li>
            </ul>
          </div>
        </section>

        <section class="space-y-1.5">
          <h2 class="section-label">Gratuit, sans limite</h2>
          <div class="card flex items-start justify-between gap-3 p-4 text-sm">
            <p class="text-slate-600">Courses, livreurs, caisse, reversements, étiquettes et suivi : rien à payer, jamais de blocage.</p>
            <span class="flex-none whitespace-nowrap rounded-full bg-emerald-100 px-3 py-1 text-xs font-semibold text-emerald-800">Toujours actif</span>
          </div>
        </section>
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
            ({{ summary.prepaid.grace_days }} jours de délai, ensuite
            {{ summary.fallback ? `retour à la formule ${summary.fallback.name}` : 'plus de nouvelles courses jusqu\'au paiement' }}).
            Un achat en plus se paie tout de suite et compte dès que le paiement est confirmé.
          </p>
        </div>
        <div v-if="summary.prepaid.quota">
          <div class="mb-1 flex justify-between"><span>Courses de la période</span><b>{{ summary.prepaid.quota.left }} restantes sur {{ summary.prepaid.quota.included + summary.prepaid.quota.packs }}</b></div>
          <div class="h-2.5 overflow-hidden rounded-full bg-slate-100"><div :class="['h-full rounded-full', quotaPercent >= 80 ? 'bg-amber-500' : 'bg-emerald-600']" :style="{ width: `${quotaPercent}%` }" /></div>
          <p v-if="!summary.prepaid.quota.left" class="mt-2 rounded bg-red-50 p-2 text-red-800">
            Plus de nouvelles courses pour cette période : {{ summary.plan.is_free ? 'passez à une formule payante.' : 'achetez un pack de courses.' }}
          </p>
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
          Passage {{ summary.billing_period.next_cycle === 'weekly' ? 'à la semaine' : 'au mois' }} au renouvellement du {{ date(summary.billing_period.next_cycle_from) }}. D'ici là, la facturation continue {{ summary.billing_period.cycle === 'weekly' ? 'à la semaine' : 'au mois' }}.
        </p>
        <p class="text-xs text-slate-600">Seules les courses prises en charge sont facturées : ramassées par un livreur ou préparées à l'entrepôt. Une course annulée, refusée ou jamais traitée n'est pas comptée.</p>
      </div>

      <section class="space-y-1.5">
        <h2 class="section-label">Factures</h2>
        <div class="card divide-y text-sm">
          <div v-for="i in summary.invoices" :key="i.id" class="space-y-2 p-3">
            <div class="flex items-start justify-between gap-3">
              <div class="min-w-0">
                <p class="font-semibold">{{ i.period_label || i.period }}</p>
                <p class="text-xs text-slate-600">
                  <RouterLink :to="`/admin/abonnement/factures/${i.id}`" class="font-mono text-blue-600">{{ i.number }}</RouterLink>
                  · {{ money(i.total) }}<template v-if="i.balance && i.balance !== i.total"> · reste {{ money(i.balance) }}</template>
                  <template v-if="i.status === 'open'"> · échéance {{ date(i.due_at) }}</template>
                </p>
              </div>
              <!-- Déclaré payé : en vérification, plus rien à faire ni à annuler -->
              <span v-if="i.status === 'open' && pendingFor(i)?.claimed_at" class="flex-none whitespace-nowrap rounded-full bg-sky-100 px-2 py-0.5 text-xs font-medium text-sky-800">En vérification</span>
              <InvoiceStatus v-else :invoice="i" class="flex-none" />
            </div>
            <template v-if="i.status === 'open' && i.balance > 0">
              <p v-if="pendingFor(i)?.claimed_at" class="text-xs text-slate-600">
                Payé depuis le {{ pendingFor(i).payer_phone }} à {{ time(pendingFor(i).claimed_at) }}. Nous vérifions la réception : vous serez prévenu.
              </p>
              <div v-else class="flex flex-wrap items-center gap-3">
                <button v-if="summary.wave" class="btn-primary !py-1" @click="openWave(i)">{{ pendingFor(i) ? 'Reprendre le paiement' : 'Payer avec Wave' }}</button>
                <!-- Annulable seulement tant qu'aucun paiement n'est lancé -->
                <button v-if="cancellable(i) && !pendingFor(i)" class="text-xs font-semibold text-slate-600 underline" @click="cancelPurchase(i)">Annuler cet achat</button>
              </div>
            </template>
          </div>
          <p v-if="!summary.invoices.length" class="p-4 text-center text-slate-600">Aucune facture pour l'instant.</p>
        </div>
      </section>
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
      <!-- Déclaré payé : vérification en cours, la fenêtre se ferme seule à la confirmation -->
      <div v-else-if="wave.payment.claimed_at" class="space-y-4 text-sm">
        <div class="rounded-lg bg-slate-50 p-4 text-center" role="status">
          <span class="mx-auto mb-2 block h-10 w-10 animate-spin rounded-full border-4 border-sky-200 border-t-sky-600" aria-hidden="true" />
          <p class="text-lg font-bold">Nous vérifions votre paiement…</p>
          <p class="mt-1 text-slate-600">{{ money(wave.payment.amount) }} · en général moins d'une minute</p>
        </div>
        <ol class="space-y-2">
          <li class="flex items-center gap-2"><span class="step-done">✓</span>Paiement annoncé</li>
          <li class="flex items-center gap-2"><span class="step-done">✓</span>Paiement fait dans Wave</li>
          <li class="flex items-start gap-2"><span class="step-now">3</span><span><b>Vérification en cours</b><span class="block text-xs text-slate-600">Rien à faire : cette page se met à jour toute seule.</span></span></li>
        </ol>
        <p v-if="waveSlow" class="rounded-lg bg-amber-50 p-3 text-amber-900">
          La vérification prend plus de temps que d'habitude. Notre équipe s'en occupe : vous recevrez une notification dès que c'est confirmé. Vous pouvez fermer cette fenêtre.
        </p>
        <button class="btn-secondary w-full" @click="wave.open = false">Fermer, je serai prévenu</button>
      </div>
      <div v-else class="space-y-4 text-sm">
        <div class="rounded-lg bg-slate-50 p-4 text-center">
          <p class="text-2xl font-bold">{{ money(wave.payment.amount) }}</p>
          <p class="mt-1 text-slate-600">{{ wave.invoice?.period_label }} · depuis le {{ wave.payment.payer_phone }}</p>
        </div>

        <!-- Téléphone : le bouton d'abord ; ordinateur : le code QR d'abord (on paie avec son téléphone) -->
        <div class="flex flex-col gap-3">
          <a v-if="wave.payment.link" :href="wave.payment.link" target="_blank" rel="noopener" class="order-1 flex w-full justify-center rounded-lg bg-sky-600 px-4 py-3 font-semibold text-white hover:bg-sky-700 md:order-2">Payer {{ money(wave.payment.amount) }} avec Wave</a>
          <div v-if="summary?.wave?.qr_url" class="order-2 flex flex-col items-center gap-2 md:order-1">
            <p class="text-slate-600">{{ wave.payment.link ? 'ou scannez ce code QR avec l\'application Wave' : 'Scannez ce code QR avec l\'application Wave' }}</p>
            <img :src="summary.wave.qr_url" alt="Code QR Wave de Jibiat" class="h-44 w-44 rounded bg-white object-contain ring-1 ring-slate-200">
          </div>
        </div>

        <ol class="space-y-2 border-t pt-3">
          <li class="flex items-center gap-2"><span class="step-done">✓</span>Paiement annoncé</li>
          <li class="flex items-start gap-2"><span class="step-now">2</span><span><b>En attente de votre paiement</b><span class="block text-xs text-slate-600">Payez dans Wave, puis revenez ici et appuyez sur « J'ai payé ».</span></span></li>
          <li class="flex items-center gap-2 text-slate-500"><span class="step-todo">3</span>Vérification, en général moins d'une minute</li>
        </ol>

        <p v-if="wave.error" class="field-error">{{ wave.error }}</p>
        <button class="w-full rounded-lg bg-emerald-700 px-4 py-3 font-semibold text-white hover:bg-emerald-800 disabled:opacity-60" :disabled="wave.busy" @click="claimWave">{{ wave.busy ? 'Envoi…' : 'J\'ai payé' }}</button>
        <button v-if="wave.invoice && cancellable(wave.invoice)" type="button" class="block w-full text-center text-xs text-slate-600 underline" :disabled="wave.busy" @click="cancelPurchase(wave.invoice)">Je ne veux plus payer : annuler cet achat</button>
      </div>
    </Modal>

    <p v-if="!perDelivery" class="text-sm text-slate-600">
      Pour changer de formule ou activer un module, contactez-nous.
    </p>
  </div>
</template>

<script setup>
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import { RouterLink } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import InvoiceStatus from '../../components/InvoiceStatus.vue'
import OfferBenefits from '../../components/OfferBenefits.vue'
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

// Modules compris dans la formule actuelle (pour marquer ce qu'une autre formule apporte en plus)
const currentKeys = computed(() => (summary.value?.features ?? []).filter((f) => f.included).map((f) => f.key))

const CYCLES = [
  { value: 'monthly', label: 'Au mois', help: 'Payé d\'avance pour 30 jours : la facture arrive 5 jours avant, à payer le premier jour.' },
  { value: 'weekly', label: 'À la semaine', help: 'Payé d\'avance pour 7 jours : la facture arrive 2 jours avant, à payer le premier jour.' },
]
// Rythme choisi : le prochain s'il change, sinon celui en cours
const chosenCycle = computed(() => summary.value?.billing_period.next_cycle ?? summary.value?.billing_period.cycle)
const savingCycle = ref(false)

async function changeCycle(cycle) {
  savingCycle.value = true
  try {
    const { data } = await http.put('/subscription/billing-cycle', { billing_cycle: cycle })
    summary.value = { ...summary.value, ...data.data }
    toasts.success(data.data.billing_period.next_cycle ? `Facturation ${cycle === 'weekly' ? 'à la semaine' : 'au mois'} à partir du ${date(data.data.billing_period.next_cycle_from)}.` : 'Rythme de facturation inchangé.')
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
const PURCHASE_ICONS = { courier: '🛵', orders: '📦', ai_points: '✨', pro_pack: '🚀', plan: '🚀' }
const day = (iso) => new Date(`${iso}T12:00:00`).toLocaleDateString('fr-FR', { day: 'numeric', month: 'long' })

// Formule gratuite : formule payante demandée, appliquée dès le paiement confirmé
async function upgrade(offer) {
  if (!await confirmDialog(`Prendre la formule ${offer.name} ? ${money(offer.amount)} à payer maintenant jusqu'au ${day(offer.to)}, puis ${money(offer.price_monthly)} par mois. Elle s'applique dès le paiement confirmé.`)) return
  choosing.value = true
  try {
    const invoice = (await http.post('/subscription/upgrade', { plan_id: offer.id })).data.data.invoice
    await Promise.all([load(), useAuthStore().fetchUser().catch(() => {})])
    if (invoice.status === 'open' && summary.value.wave) {
      openWave(invoice)
    } else {
      toasts.success(invoice.status === 'paid' ? `Formule ${offer.name} en place.` : `Facture ${invoice.number} à payer : la formule ${offer.name} s'applique dès le paiement.`)
    }
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    choosing.value = false
  }
}

// Livreurs gardés en cas de retour à la formule par défaut : choix de l'entreprise (au plus sa limite)
const keptIds = ref([])
const savingKept = ref(false)
watch(() => summary.value?.fallback?.couriers, (c) => { keptIds.value = c ? c.list.filter((x) => x.chosen).map((x) => x.id) : [] }, { immediate: true })
function toggleKept(id) {
  keptIds.value = keptIds.value.includes(id) ? keptIds.value.filter((x) => x !== id) : [...keptIds.value, id]
}
async function saveKept() {
  savingKept.value = true
  try {
    summary.value.fallback = (await http.put('/subscription/kept-couriers', { courier_ids: keptIds.value })).data.data
    toasts.success('Choix enregistré.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    savingKept.value = false
  }
}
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

// Entreprise sans formule : elle choisit la sienne, puis paie ses 30 premiers jours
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

// Un achat (pack, livreur en plus…) s'annule tant qu'il n'est pas payé, même en partie ; une facture d'abonnement, jamais
const cancellable = (invoice) => invoice.kind !== 'subscription' && invoice.status === 'open' && !invoice.amount_paid
const time = (iso) => new Date(iso).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })

async function cancelPurchase(invoice) {
  if (!await confirmDialog(`Annuler l'achat ${invoice.number} ? Si vous avez déjà payé dans Wave, n'annulez pas : appuyez sur « J'ai payé ».`)) return
  try {
    await http.delete(`/subscription/purchases/${invoice.id}`)
    if (wave.invoice?.id === invoice.id) wave.open = false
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
// Paiement qui vient d'être confirmé (carte en tête de page) ; heure courante, pour dire quand la vérification tarde
const confirmed = ref(null)
const clock = ref(Date.now())
const waveSlow = computed(() => !!wave.payment?.claimed_at && clock.value - new Date(wave.payment.claimed_at).getTime() > 60000)
const waveWatched = () => [...(summary.value?.wave_pending ?? []).map((p) => p.id), ...(wave.open && wave.payment ? [wave.payment.id] : [])]

async function checkWave() {
  clock.value = Date.now()
  const watched = waveWatched()
  if (!watched.length || waveChecking || document.hidden) return
  waveChecking = true
  try {
    const states = (await http.get('/subscription/wave-payments')).data.data
    const decided = states.filter((s) => watched.includes(s.id) && s.status !== 'pending')
    if (!decided.length) return
    const received = decided.find((s) => s.status === 'received')
    if (wave.open && decided.some((s) => s.id === wave.payment?.id)) wave.open = false
    const before = summary.value?.pro?.credits
    const invoice = received && summary.value?.invoices?.find((i) => i.id === received.invoice_id)
    await Promise.all([load(), useAuthStore().fetchUser().catch(() => {})])
    if (received) {
      // Pack de courses : ce qui a été ajouté et le nouveau solde
      const after = summary.value?.pro?.credits
      const added = before !== undefined && after !== undefined ? after - before : 0
      confirmed.value = {
        text: added > 0
          ? `${added.toLocaleString('fr-FR')} courses ajoutées · nouveau solde : ${after.toLocaleString('fr-FR')} courses`
          : `Votre facture ${invoice?.number ?? ''} est payée. Merci !`,
      }
      window.scrollTo?.({ top: 0, behavior: 'smooth' })
    } else toasts.error('Votre paiement Wave n\'a pas été retrouvé. Vérifiez dans Wave, puis réessayez ou contactez-nous.')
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
    // La fenêtre reste ouverte sur « vérification en cours » et se ferme seule à la confirmation
    wave.payment = (await http.post(`/subscription/wave-payments/${wave.payment.id}/paid`)).data.data
    clock.value = Date.now()
    await load()
  } catch (e) {
    wave.error = apiErrorMessage(e)
  } finally {
    wave.busy = false
  }
}
</script>
