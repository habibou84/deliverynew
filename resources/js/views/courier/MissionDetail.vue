<template>
  <div v-if="mission" class="space-y-4 pb-36">
    <DispatchMessages :order-id="order.id" />

    <!-- Colis encore chez un autre livreur : relais avant de partir livrer -->
    <section v-if="mission.relay_from" class="rounded-2xl border border-violet-300 bg-violet-50 p-4 space-y-3 text-violet-900">
      <p class="flex items-center gap-2 font-bold"><Icone nom="relais" />Colis encore chez {{ mission.relay_from.name }}</p>
      <p class="text-sm">Récupérez-le en scannant son QR code (menu Relais) avant de {{ mission.type === 'return' ? 'le rapporter au marchand' : 'partir livrer' }}.</p>
      <ContactActions :phone="mission.relay_from.phone" :maps-href="mission.relay_from.lat ? mapsLink(mission.relay_from.lat, mission.relay_from.lng, '') : null" maps-label="Le rejoindre" light />
    </section>

    <!-- Course modifiée depuis la mission : changements surlignés, « J'ai vu » -->
    <section v-if="mission.last_edit && !mission.last_edit.seen" class="rounded-2xl border border-amber-300 bg-amber-50 p-4 space-y-2 text-amber-900">
      <p class="flex items-center gap-2 font-bold"><Icone nom="modifier" />Course modifiée {{ sinceText(mission.last_edit.at) }} par {{ mission.last_edit.by }}</p>
      <ul class="space-y-1 text-sm">
        <li v-for="c in mission.last_edit.changes" :key="c.field">
          <b>{{ c.label }}</b> : <span class="rounded bg-amber-200/70 px-1">{{ c.to || '—' }}</span>
          <span v-if="c.from" class="text-xs text-amber-700/70 line-through ml-1">{{ c.from }}</span>
        </li>
      </ul>
      <button class="m-btn-primary !bg-amber-600" @click="editSeen">J'ai vu</button>
    </section>

    <!-- Où aller -->
    <section class="m-card p-4 space-y-2">
      <div class="flex items-center justify-between">
        <span class="text-xs font-semibold uppercase tracking-wide text-[var(--app-color)]">{{ mission.type_label }}</span>
        <StatusBadge :status="order.status" :label="order.status_label" />
      </div>
      <p v-if="mission.offline" class="flex items-start gap-2 rounded-xl bg-sky-50 text-sky-900 p-3 text-sm">
        <Icone nom="hors-ligne" taille="petite" />Enregistré sur votre téléphone : envoi automatique au retour du réseau.
      </p>
      <p v-if="shipping" class="flex items-start gap-2 rounded-xl bg-indigo-50 text-indigo-900 p-3 font-medium">
        <Icone nom="expedition" /><span>Expédition<template v-if="order.shipping?.city"> vers <strong>{{ order.shipping.city }}</strong></template> : déposez le colis à la gare ou chez le transporteur, payez l'envoi et gardez le ticket.</span>
      </p>
      <p v-if="mission.gain" class="flex items-center gap-1.5 text-sm font-semibold text-emerald-700"><Icone nom="gain" taille="petite" />Votre gain prévu : + {{ money(mission.gain) }}</p>
      <p class="text-xl font-bold">{{ target.name }}</p>
      <p class="flex items-start gap-1.5 text-slate-700"><Icone nom="adresse" class="mt-0.5" />{{ target.zone }}<span v-if="target.address"> · {{ target.address }}</span></p>
      <p v-if="target.landmark" class="text-slate-600">Repère : {{ target.landmark }}</p>
      <p v-if="mission.type === 'delivery' && order.delivery.scheduled_date" class="text-sm text-slate-600">Prévue le {{ date(order.delivery.scheduled_date) }} {{ order.delivery.time_slot ? `(${order.delivery.time_slot}h)` : '' }}</p>

      <ContactActions class="pt-2" :phone="target.phone" @call="noteCall" :maps-href="mapsLink(target.lat, target.lng, `${target.address || ''} ${target.zone}`)" />
      <a v-if="target.phone2" :href="telLink(target.phone2)" @click="noteCall(target.phone2)" class="flex items-center justify-center gap-1.5 text-sm text-[var(--app-color)] font-medium pt-1"><Icone nom="appeler" taille="petite" />Autre numéro : {{ target.phone2 }}</a>
      <!-- Preuve d'appel : appels notés pour cette course, et autorisation du journal d'appels (Android) -->
      <template v-if="callProof">
        <p v-if="order.calls?.length" class="text-center text-sm text-slate-600">
          {{ order.calls.length }} appel{{ order.calls.length > 1 ? 's' : '' }} noté{{ order.calls.length > 1 ? 's' : '' }} · dernier à {{ time(order.calls[0].started_at) }}<template v-if="order.calls[0].verified"> ({{ order.calls[0].answered ? `décroché, ${duration(order.calls[0].duration_seconds)}` : 'sans réponse' }})</template>
        </p>
        <button v-if="callLog && !callLog.granted" type="button" class="w-full rounded-xl bg-amber-50 p-3 text-left text-sm text-amber-900" @click="allowCallLog">
          <strong>Prouvez vos appels.</strong> Autorisez le journal d'appels : l'agence verra que vous avez bien appelé le client. Seuls les appels vers les numéros de vos courses sont lus.
        </button>
      </template>
    </section>

    <!-- Argent et colis -->
    <section class="m-card p-4 space-y-2">
      <!-- Retour : on rapporte le colis, aucun encaissement -->
      <p v-if="mission.type === 'return'" class="flex items-center gap-2 font-semibold text-slate-700"><Icone nom="retourner" />Colis à rendre · rien à encaisser</p>
      <div v-else-if="mission.type !== 'pickup' && !(shipping && !order.amounts.cod_amount)" class="flex items-center justify-between">
        <span class="text-slate-600">À encaisser</span>
        <span class="text-3xl font-bold">{{ money(order.amounts.cod_amount) }}</span>
      </div>
      <!-- Réponse du client au message du matin : comment il compte payer -->
      <p v-if="mission.type === 'delivery' && order.amounts.cod_amount > 0 && order.payment_choice?.choice" :class="['flex items-start gap-2 rounded-xl p-3 font-semibold', order.payment_choice.choice === 'cash' ? 'bg-amber-50 text-amber-900' : 'bg-emerald-50 text-emerald-900']">
        <span>{{ order.payment_choice.choice === 'cash' ? '💵' : '📱' }}</span>
        <span>Le client a prévu de payer {{ order.payment_choice.choice === 'cash' ? 'en espèces : prévoyez la monnaie' : 'par mobile money' }}</span>
      </p>
      <p v-else-if="mission.type === 'delivery' && order.amounts.cod_amount > 0 && order.payment_choice?.usual" class="rounded-xl bg-slate-50 p-3 text-sm text-slate-700">
        Pas de réponse du client aujourd'hui. D'habitude, il paie {{ order.payment_choice.usual === 'cash' ? 'en espèces' : 'par mobile money' }}.
      </p>
      <p v-if="order.from_warehouse && mission.type === 'delivery' && ['delivery_assigned', 'at_hub'].includes(order.status)" class="flex items-start gap-2 rounded-xl bg-sky-50 p-3 text-sky-900">
        <Icone nom="depot" /><span>À récupérer à l'entrepôt <strong>{{ order.pickup.hub_name }}</strong><span v-if="order.pickup.address"> · {{ order.pickup.address }}</span></span>
      </p>
      <ul v-if="order.items?.length" class="text-slate-700 space-y-0.5">
        <li v-for="item in order.items" :key="item.id" class="flex items-center gap-1.5"><Icone nom="course" taille="petite" /><strong>{{ item.quantity }} ×</strong> {{ item.label }}</li>
      </ul>
      <p v-else class="flex items-center gap-1.5 text-slate-700"><Icone nom="course" taille="petite" />{{ order.package.description || 'Colis' }}</p>
      <div class="flex flex-wrap gap-2">
        <span v-if="order.package.is_fragile" class="inline-flex items-center gap-1 rounded-full bg-red-100 text-red-700 text-sm font-semibold px-3 py-1"><Icone nom="fragile" taille="petite" />Fragile</span>
        <span v-if="order.package.is_express" class="inline-flex items-center gap-1 rounded-full bg-amber-100 text-amber-800 text-sm font-semibold px-3 py-1"><Icone nom="rapide" taille="petite" />Express</span>
        <span v-if="order.attempts_count" class="rounded-full bg-slate-100 text-slate-700 text-sm px-3 py-1">Tentative {{ order.attempts_count + 1 }} / {{ order.max_attempts }}</span>
      </div>
      <p v-if="order.package.merchant_note" class="flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-amber-900"><Icone nom="note" class="mt-0.5" />{{ order.package.merchant_note }}</p>
      <p class="font-mono text-xs text-slate-600">{{ order.tracking_code }}<span v-if="mission.type === 'pickup'"> · {{ order.merchant?.business_name }}</span></p>
    </section>

    <!-- Colis repris d'une course en retour : nouvelle étiquette à coller, puis à confirmer -->
    <ReassignBanner v-if="order.reassigned_from" :order="order" :links="false" class="mx-0" @updated="(o) => (mission = { ...mission, order: o })" />

    <!-- Frais déclarés -->
    <section v-if="order.expenses?.length" class="m-card p-4 space-y-2">
      <h2 class="font-semibold">Mes frais sur cette course</h2>
      <div v-for="e in order.expenses" :key="e.id" class="flex justify-between gap-3 text-sm">
        <span class="text-slate-600">{{ e.description }}</span>
        <span class="font-semibold whitespace-nowrap">{{ money(e.amount) }}</span>
      </div>
      <p class="text-xs text-slate-600">Remboursés sur votre prochain versement à la caisse.</p>
    </section>

    <!-- Actions -->
    <div class="fixed bottom-16 inset-x-0 z-20 bg-white border-t pb-safe">
      <div class="mx-auto max-w-lg p-3 space-y-2">
        <template v-if="mission.status === 'assigned'">
          <div class="grid grid-cols-3 gap-2">
            <button class="m-btn-secondary" @click="sheet = 'refuse'">Refuser</button>
            <button class="m-btn-success col-span-2" :disabled="busy" @click="accept"><span class="inline-flex items-center justify-center gap-2"><Icone nom="valider" />Accepter</span></button>
          </div>
        </template>
        <template v-else-if="active">
          <button v-if="primary" :class="[primary.class, 'text-lg py-5']" :disabled="busy" @click="primary.action()"><span class="inline-flex items-center justify-center gap-2"><Icone v-if="primary.icon" :nom="primary.icon" taille="grande" />{{ primary.label }}</span></button>
          <div class="grid grid-cols-4 gap-2">
            <button v-if="canReportIncident" class="m-btn-secondary py-3 px-1 text-sm text-red-600" @click="openIncident"><span class="flex flex-col items-center gap-0.5"><Icone nom="urgent" />Problème</span></button>
            <button class="m-btn-secondary py-3 px-1 text-sm" @click="sheet = 'note'"><span class="flex flex-col items-center gap-0.5"><Icone nom="note" />Note</span></button>
            <button class="m-btn-secondary py-3 px-1 text-sm" @click="openExpense"><span class="flex flex-col items-center gap-0.5"><Icone nom="frais" />Frais</span></button>
            <label class="m-btn-secondary py-3 px-1 text-sm cursor-pointer">
              <span class="flex flex-col items-center gap-0.5"><Icone nom="photo" />Photo</span>
              <input type="file" accept="image/*" capture="environment" class="hidden" @change="uploadPhoto">
            </label>
          </div>
          <!-- Mission confiée d'office, pas encore commencée : le livreur peut la rendre -->
          <button v-if="mission.can_report_impediment" class="w-full text-center text-sm text-slate-600 underline py-1" @click="sheet = 'refuse'">
            Je ne peux pas faire cette mission
          </button>
        </template>
      </div>
    </div>

    <!-- Livraison réussie (ou dépôt à la gare pour une expédition) -->
    <BottomSheet :open="sheet === 'delivered'" :title="shipping ? 'Colis expédié' : 'Colis livré'" @close="sheet = null">
      <div class="space-y-4">
        <template v-if="shipping">
          <div>
            <label class="m-label" for="carrier">Compagnie ou gare</label>
            <input id="carrier" v-model="delivery.shipping_carrier" class="m-input" list="carriers" placeholder="Ex. : UTB Adjamé" autocomplete="off">
            <datalist id="carriers"><option v-for="c in recentCarriers" :key="c" :value="c" /></datalist>
          </div>
          <div>
            <label class="m-label" for="shipfee">Frais d'expédition payés</label>
            <div class="relative">
              <input id="shipfee" v-model.number="delivery.shipping_fee" type="number" min="0" inputmode="numeric" class="m-input text-2xl font-bold pr-12">
              <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-600 font-semibold">F</span>
            </div>
            <p class="text-sm text-slate-600 mt-1">Facturés au marchand et déduits de ce que vous versez à la caisse.</p>
          </div>
          <div>
            <label class="m-label" for="ticket">Numéro du ticket</label>
            <input id="ticket" v-model="delivery.shipping_reference" class="m-input" placeholder="Facultatif">
          </div>
          <label class="m-btn-secondary cursor-pointer">
            <span class="inline-flex items-center justify-center gap-2"><Icone nom="photo" />Photographier le ticket</span>
            <input type="file" accept="image/*" capture="environment" class="hidden" @change="uploadPhoto">
          </label>
        </template>
        <div v-if="!shipping || order.amounts.cod_amount > 0">
          <label class="m-label" for="collected">Montant encaissé</label>
          <div class="relative">
            <input id="collected" v-model.number="delivery.collected_amount" type="number" min="0" inputmode="numeric" class="m-input text-2xl font-bold pr-12">
            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-600 font-semibold">F</span>
          </div>
          <p v-if="delivery.collected_amount !== order.amounts.cod_amount" class="text-sm text-amber-700 mt-1">Attendu : {{ money(order.amounts.cod_amount) }}</p>
          <!-- Moins que prévu : l'agence est prévenue, une explication est obligatoire -->
          <textarea v-if="delivery.collected_amount < order.amounts.cod_amount" v-model="delivery.note" rows="2" class="m-input mt-2" placeholder="Pourquoi le client a payé moins ? (obligatoire)" />
        </div>
        <!-- Paiement Wave à la porte : QR code du compte de l'agence, confirmé tout seul -->
        <p v-if="wavePaid" class="flex items-start gap-2 rounded-xl bg-emerald-50 p-3 font-semibold text-emerald-900">
          <span>✅</span><span>Paiement {{ wavePaid.method === 'orange_money' ? 'Orange Money' : 'Wave' }} reçu : {{ money(wavePaid.amount_to_send ?? wavePaid.amount) }}<template v-if="wavePaid.payer_name"> de {{ wavePaid.payer_name }}</template>. Rien à verser à la caisse pour cette course.</span>
        </p>
        <template v-else-if="doorPayment && !shipping && order.amounts.cod_amount > 0">
          <button v-if="doorMethods.includes('wave')" type="button" class="m-btn-secondary" @click="openWave('wave')">
            <span class="inline-flex items-center justify-center gap-2">📱 Faire payer par Wave (QR code)</span>
          </button>
          <button v-if="doorMethods.includes('orange_money')" type="button" class="m-btn-secondary" @click="openWave('orange_money')">
            <span class="inline-flex items-center justify-center gap-2">🟠 Faire payer par Orange Money</span>
          </button>
        </template>
        <div v-if="delivery.collected_amount > 0 && !wavePaid">
          <p class="m-label">Le client a payé en</p>
          <ChoiceChips v-model="delivery.payment_method" :options="paymentOptions" :columns="2" label="Mode de paiement" />
        </div>
        <template v-if="delivery.collected_amount > 0 && delivery.payment_method !== 'cash' && !wavePaid">
          <ChoiceChips
            v-model="delivery.received_by_company"
            :options="[
              { value: false, label: 'Sur mon téléphone', description: 'je le verserai à la caisse' },
              { value: true, label: 'Sur le compte de l\'agence', description: 'la caisse le vérifiera' },
            ]"
            label="Paiement reçu"
          />
          <input v-model="delivery.transaction_ref" class="m-input" :placeholder="delivery.received_by_company ? 'Référence de la transaction (obligatoire)' : 'Référence de la transaction (facultatif)'">
          <p v-if="delivery.received_by_company" class="text-xs text-slate-600">Tant que la caisse ne l'a pas retrouvé sur le relevé, ce montant reste à votre charge.</p>
        </template>
        <div v-if="auth.user?.company?.require_delivery_code && !shipping">
          <label class="m-label" for="code">Code donné par le client</label>
          <input id="code" v-model="delivery.delivery_code" class="m-input text-center text-3xl font-bold tracking-[0.5em]" inputmode="numeric" maxlength="4" autocomplete="one-time-code" placeholder="••••">
          <p v-if="offlineEnabled && !pwa.online" class="text-xs text-slate-600 mt-1">Hors connexion : le code sera vérifié au retour du réseau. S'il est faux, l'agence vérifiera la livraison auprès du client.</p>
        </div>
        <p v-if="sheetError" class="text-red-600 text-sm">{{ sheetError }}</p>
        <button class="m-btn-success text-lg py-5" :disabled="busy" @click="confirmDelivered"><span class="inline-flex items-center justify-center gap-2"><Icone nom="valider" taille="grande" />{{ shipping ? 'Confirmer l\'expédition' : 'Confirmer la livraison' }}</span></button>
      </div>
    </BottomSheet>

    <!-- Problème -->
    <BottomSheet :open="sheet === 'incident'" title="Que se passe-t-il ?" @close="sheet = null">
      <div class="space-y-4">
        <ChoiceChips v-model="incident.reason" :options="reasonOptions" label="Motif" />
        <div v-if="selectedReason?.requires_date">
          <p class="m-label">Nouvelle date demandée par le client</p>
          <ChoiceChips v-model="incident.when" :options="dateOptions" :columns="3" label="Date" />
          <input v-if="incident.when === 'other'" v-model="incident.date" type="date" :min="today()" class="m-input mt-2" aria-label="Date">
        </div>
        <textarea v-model="incident.note" rows="2" class="m-input" placeholder="Précisez (facultatif) : ex. téléphone éteint, 3 appels" />
        <p v-if="noCallWarning" class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
          <strong>Aucun appel au client noté pour cette course.</strong> Appelez-le d'abord avec le bouton « Appeler » : l'agence voit vos appels.
        </p>
        <p class="text-xs text-slate-600">L'agence et le marchand sont prévenus immédiatement.</p>
        <p v-if="sheetError" class="text-red-600 text-sm">{{ sheetError }}</p>
        <button class="m-btn-danger" :disabled="busy || !incident.reason" @click="confirmIncident">{{ noCallWarning ? 'Envoyer quand même' : 'Envoyer' }}</button>
      </div>
    </BottomSheet>

    <!-- Paiement Wave à la porte -->
    <BottomSheet :open="sheet === 'wave'" :title="doorMethod === 'orange_money' ? 'Paiement par Orange Money' : 'Paiement par Wave'" @close="closeWave(false)">
      <div class="space-y-3 text-center">
        <p v-if="sheetError" class="text-red-600 text-sm">{{ sheetError }}</p>
        <!-- Orange Money : le client envoie le montant au numéro de l'agence -->
        <template v-else-if="wave && wave.method === 'orange_money'">
          <p class="text-slate-700">Le client envoie par Orange Money (transfert d'argent)</p>
          <p class="text-4xl font-bold">{{ money(wave.amount_to_send) }}</p>
          <p v-if="wave.fee" class="text-sm text-slate-600">{{ money(wave.amount) }} pour la course + {{ money(wave.fee) }} de frais</p>
          <p class="text-slate-700">au numéro de l'agence</p>
          <p class="select-all text-3xl font-bold tracking-wide text-orange-600">{{ wave.number }}</p>
          <p class="rounded-xl bg-slate-50 p-3 text-sm text-slate-700">Le montant doit être exact, envoyé de préférence depuis le numéro du client.</p>
          <!-- L'agence a vérifié : rien reçu -->
          <template v-if="wave.status === 'missing'">
            <p class="rounded-xl bg-red-50 p-3 text-sm font-medium text-red-800">L'agence a vérifié : elle n'a pas reçu ce transfert. Voyez avec le client.</p>
            <button type="button" class="m-btn-secondary" @click="openWave(wave.method)">Redemander le paiement</button>
          </template>
          <!-- Déclaré payé : l'agence est alertée et répond -->
          <template v-else-if="wave.claimed_at">
            <p class="flex items-center justify-center gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
              <span class="inline-block h-2 w-2 animate-pulse rounded-full bg-amber-600" />L'agence est prévenue et vérifie. L'écran passe au vert dès sa réponse.
            </p>
            <button type="button" class="m-btn-secondary" @click="closeWave(true)">Ne pas attendre : saisir la référence du transfert</button>
          </template>
          <template v-else>
            <p v-if="wave.automatic" class="flex items-center justify-center gap-2 rounded-xl bg-sky-50 p-3 text-sm text-sky-900">
              <span class="inline-block h-2 w-2 animate-pulse rounded-full bg-sky-600" />En attente du paiement… L'écran passe au vert tout seul.
            </p>
            <p v-else class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">Le téléphone de l'agence n'est pas relié : prévenez l'agence, ou demandez au client la référence du transfert et saisissez-la.</p>
            <button type="button" class="m-btn-secondary" :disabled="claiming" @click="claimWave">{{ wave.automatic ? 'Le client a payé mais rien ne s\'affiche' : 'Le client a payé : prévenir l\'agence' }}</button>
            <button v-if="!wave.automatic" type="button" class="text-sm font-medium text-slate-600" @click="closeWave(true)">Saisir la référence du transfert</button>
          </template>
          <button type="button" class="text-sm font-medium text-slate-600" @click="closeWave(false)">Il paie autrement (espèces…)</button>
        </template>
        <template v-else-if="wave">
          <p class="text-slate-700">Le client scanne ce code avec Wave et paie</p>
          <p class="text-4xl font-bold">{{ money(wave.amount) }}</p>
          <img v-if="waveQr" :src="waveQr" alt="QR code de paiement Wave" class="mx-auto w-64 max-w-full rounded-xl border border-slate-200">
          <!-- L'agence a vérifié : rien reçu -->
          <template v-if="wave.status === 'missing'">
            <p class="rounded-xl bg-red-50 p-3 text-sm font-medium text-red-800">L'agence a vérifié : elle n'a pas reçu ce paiement. Voyez avec le client.</p>
            <button type="button" class="m-btn-secondary" @click="openWave(wave.method)">Redemander le paiement</button>
          </template>
          <!-- Déclaré payé : l'agence est alertée et répond -->
          <template v-else-if="wave.claimed_at">
            <p class="flex items-center justify-center gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900">
              <span class="inline-block h-2 w-2 animate-pulse rounded-full bg-amber-600" />L'agence est prévenue et vérifie. L'écran passe au vert dès sa réponse.
            </p>
            <button type="button" class="m-btn-secondary" @click="closeWave(true)">Ne pas attendre : saisir la référence du paiement</button>
          </template>
          <template v-else>
            <p v-if="wave.automatic" class="flex items-center justify-center gap-2 rounded-xl bg-sky-50 p-3 text-sm text-sky-900">
              <span class="inline-block h-2 w-2 animate-pulse rounded-full bg-sky-600" />En attente du paiement… L'écran passe au vert tout seul.
            </p>
            <p v-else class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900">Le téléphone de l'agence n'est pas relié : prévenez l'agence, ou demandez au client la référence du paiement et saisissez-la.</p>
            <button type="button" class="m-btn-secondary" :disabled="claiming" @click="claimWave">{{ wave.automatic ? 'Le client a payé mais rien ne s\'affiche' : 'Le client a payé : prévenir l\'agence' }}</button>
            <button v-if="!wave.automatic" type="button" class="text-sm font-medium text-slate-600" @click="closeWave(true)">Saisir la référence du paiement</button>
          </template>
          <button type="button" class="text-sm font-medium text-slate-600" @click="closeWave(false)">Il paie autrement (espèces…)</button>
        </template>
        <p v-else class="text-slate-600">Préparation du paiement…</p>
      </div>
    </BottomSheet>

    <!-- Frais payés pour la course -->
    <BottomSheet :open="sheet === 'expense'" title="J'ai payé des frais" @close="sheet = null">
      <div class="space-y-4">
        <ChoiceChips v-model="expense.type" :options="expenseOptions" :columns="2" label="Type de frais" />
        <input v-model="expense.label" class="m-input" :placeholder="expense.type === 'other' ? 'Précisez (obligatoire)' : 'Précision (facultatif) : ex. taxi Adjamé → Cocody'">
        <div>
          <label class="m-label" for="expense-amount">Montant payé</label>
          <div class="relative">
            <input id="expense-amount" v-model.number="expense.amount" type="number" min="1" inputmode="numeric" class="m-input text-2xl font-bold pr-12">
            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-600 font-semibold">F</span>
          </div>
        </div>
        <p class="text-sm text-slate-600">Payé de votre poche ou avec une avance de la caisse : le montant est déduit de votre prochain versement et facturé au marchand.</p>
        <label class="m-btn-secondary cursor-pointer">
          <span class="inline-flex items-center justify-center gap-2"><Icone nom="photo" />Photographier le reçu</span>
          <input type="file" accept="image/*" capture="environment" class="hidden" @change="uploadPhoto">
        </label>
        <p v-if="sheetError" class="text-red-600 text-sm">{{ sheetError }}</p>
        <button class="m-btn-primary" :disabled="busy || !expense.type || !(expense.amount > 0)" @click="saveExpense">Enregistrer les frais</button>
      </div>
    </BottomSheet>

    <!-- Refus de mission -->
    <BottomSheet :open="sheet === 'refuse'" :title="impediment ? 'Que se passe-t-il ?' : 'Pourquoi refusez-vous ?'" @close="sheet = null">
      <div class="space-y-4">
        <p v-if="impediment" class="text-sm text-slate-600">La mission passe à votre remplaçant ou revient à l'agence, qui est prévenue.</p>
        <ChoiceChips v-model="refusal" :options="refusalOptions" label="Raison" />
        <button class="m-btn-danger" :disabled="busy || !refusal" @click="refuse">{{ impediment ? 'Rendre la mission' : 'Refuser la mission' }}</button>
      </div>
    </BottomSheet>

    <!-- Note -->
    <BottomSheet :open="sheet === 'note'" title="Note pour l'agence et le marchand" @close="sheet = null">
      <div class="space-y-3">
        <textarea v-model="noteText" rows="3" class="m-input" placeholder="Ex. : le client demande de rappeler après 17h" />
        <button class="m-btn-primary" :disabled="busy || !noteText.trim()" @click="sendNote">Envoyer</button>
      </div>
    </BottomSheet>
  </div>
  <p v-else class="text-center text-slate-600 py-10">Chargement…</p>
</template>

<script setup>
import ReassignBanner from '../../components/orders/ReassignBanner.vue'
import { refusalOptions } from '../../utils/refusals'
import { computed, onBeforeUnmount, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import StatusBadge from '../../components/StatusBadge.vue'
import DispatchMessages from '../../components/mobile/DispatchMessages.vue'
import BottomSheet from '../../components/mobile/BottomSheet.vue'
import ChoiceChips from '../../components/mobile/ChoiceChips.vue'
import ContactActions from '../../components/courier/ContactActions.vue'
import Icone from '../../components/ui/Icone.vue'
import { useAuthStore } from '../../stores/auth'
import { cachedGet } from '../../composables/useCachedApi'
import { useToastStore } from '../../stores/toasts'
import { currentPosition } from '../../composables/useGeolocation'
import { enqueue, isNetworkError, sendStatus, withPending } from '../../composables/useOfflineQueue'
import { pwa } from '../../composables/usePwa'
import QRCode from 'qrcode'
import { callsStatus, noteCallTap, requestCallLog, syncCalls } from '../../native/calls'
import { dateTime, date, DELIVERY_PAYMENT_METHODS, mapsLink, money, PAYMENT_METHODS, telLink, today } from '../../utils/format'

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const toasts = useToastStore()

const mission = ref(null)

// « Modifiée il y a 5 min »
function sinceText(iso) {
  const minutes = Math.round((Date.now() - new Date(iso).getTime()) / 60000)
  if (minutes < 1) return 'à l\'instant'
  if (minutes < 60) return `il y a ${minutes} min`
  return `le ${dateTime(iso)}`
}

async function editSeen() {
  try {
    await http.post(`/courier/assignments/${mission.value.id}/edit-seen`)
    mission.value = { ...mission.value, last_edit: { ...mission.value.last_edit, seen: true } }
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}
const order = computed(() => mission.value?.order)
const impediment = computed(() => mission.value?.status === 'accepted')
const reasons = ref([])
const busy = ref(false)
const sheet = ref(null)
const sheetError = ref('')
const noteText = ref('')
const refusal = ref(null)
const delivery = reactive({
  collected_amount: 0, payment_method: 'cash', received_by_company: false, transaction_ref: '', note: '', delivery_code: '',
  shipping_carrier: '', shipping_fee: 0, shipping_reference: '',
})
const shipping = computed(() => order.value?.is_shipping && mission.value?.type === 'delivery')
const CARRIERS_KEY = 'recent_carriers'
const recentCarriers = ref(readCarriers())

function readCarriers() {
  try {
    return JSON.parse(localStorage.getItem(CARRIERS_KEY)) || []
  } catch {
    return []
  }
}
const incident = reactive({ reason: null, when: 'tomorrow', date: null, note: '' })
const expense = reactive({ type: 'transport', label: '', amount: null })
const expenseOptions = [
  { value: 'transport', label: 'Transport', iconName: 'taxi' },
  { value: 'packaging', label: 'Emballage', iconName: 'course' },
  { value: 'parking', label: 'Parking, péage', iconName: 'parking' },
  { value: 'shipping', label: 'Gare', iconName: 'expedition' },
  { value: 'other', label: 'Autre', iconName: 'ajouter' },
]

const active = computed(() => ['accepted', 'in_progress'].includes(mission.value?.status))
// Mode hors connexion de l'entreprise : actions gardées sur le téléphone sans réseau
const offlineEnabled = computed(() => !!auth.user?.company?.offline_courier_actions)
const canReportIncident = computed(() => ['pickup_assigned', 'pickup_in_progress', 'out_for_delivery'].includes(order.value?.status))

// Coordonnées utiles selon le type de mission : marchand (ramassage) ou client (livraison, retour au marchand)
const target = computed(() => {
  const o = order.value
  const toMerchant = mission.value.type !== 'delivery'
  return toMerchant
    ? { name: o.merchant?.business_name || o.pickup.contact_name, phone: o.pickup.phone, phone2: null, zone: o.pickup.zone_name, address: o.pickup.address, landmark: o.pickup.landmark, lat: o.pickup.lat, lng: o.pickup.lng }
    : { name: o.recipient.name || 'Client', phone: o.recipient.phone, phone2: o.recipient.phone2, zone: o.delivery.zone_name, address: o.delivery.address, landmark: o.delivery.landmark, lat: o.delivery.lat, lng: o.delivery.lng }
})

// Prochaine étape selon le type de mission et l'avancement
const primary = computed(() => {
  const s = order.value.status
  const t = mission.value.type
  if (t === 'pickup' && s === 'pickup_assigned') return { icon: 'livrer', label: 'Je pars chercher le colis', class: 'm-btn-primary', action: () => move('pickup_in_progress') }
  if (t === 'pickup' && ['pickup_assigned', 'pickup_in_progress'].includes(s)) return { icon: 'valider', label: 'J\'ai récupéré le colis', class: 'm-btn-success', action: () => move('picked_up') }
  // Relais à faire : le départ (livraison ou retour au marchand) attend la réception du colis
  if (['delivery', 'return'].includes(t) && mission.value.relay_from) return { icon: 'relais', label: 'Recevoir le colis (relais)', class: 'm-btn-primary !bg-violet-600', action: () => router.push('/livreur/relais') }
  if (t === 'delivery' && ['delivery_assigned', 'picked_up', 'at_hub', 'delivery_failed', 'rescheduled'].includes(s)) return { icon: shipping.value ? 'expedition' : 'livrer', label: shipping.value ? 'Je pars à la gare' : 'Je pars livrer', class: 'm-btn-primary', action: () => move('out_for_delivery') }
  if (t === 'delivery' && s === 'out_for_delivery') return { icon: 'valider', label: shipping.value ? 'Colis expédié' : 'Colis livré', class: 'm-btn-success', action: openDelivered }
  if (t === 'return' && s === 'return_assigned') return { icon: 'retourner', label: 'Je rapporte le colis', class: 'm-btn-primary', action: () => move('returning') }
  // Remise confirmée par le marchand (réglage de l'entreprise) : QR code à lui faire scanner
  if (t === 'return' && ['return_assigned', 'returning'].includes(s) && auth.user?.company?.return_confirmation && order.value.merchant?.id) {
    return { icon: 'valider', label: 'Remettre au marchand', class: 'm-btn-success', action: () => router.push(`/livreur/remise/${order.value.merchant.id}`) }
  }
  if (t === 'return' && ['return_assigned', 'returning'].includes(s)) return { icon: 'valider', label: 'Colis rendu au marchand', class: 'm-btn-success', action: () => move('returned') }
  return null
})

// Paiement Wave à la porte : QR code du lien marchand de l'agence, confirmation par le téléphone de l'agence
const doorPayment = computed(() => !!auth.user?.company?.door_payment)
// Moyens proposés à la porte : Wave (QR code), Orange Money (numéro de l'agence)
const doorMethods = computed(() => auth.user?.company?.door_payment_methods ?? (doorPayment.value ? ['wave'] : []))
const doorMethod = ref('wave')
const wave = ref(null)
const waveQr = ref('')
const wavePaid = ref(null)
let waveTimer = null
function stopWaveTimer() {
  clearInterval(waveTimer)
  waveTimer = null
}
function waveReceived(payment) {
  stopWaveTimer()
  wavePaid.value = payment
  Object.assign(delivery, { collected_amount: payment.amount, payment_method: payment.method === 'orange_money' ? 'orange_money' : 'wave', received_by_company: true, transaction_ref: payment.reference, note: '' })
  sheet.value = 'delivered'
}
async function openWave(method = 'wave') {
  doorMethod.value = method
  sheetError.value = ''
  wave.value = null
  waveQr.value = ''
  sheet.value = 'wave'
  try {
    const payment = (await http.post(`/orders/${order.value.id}/door-payment`, { method })).data.data
    if (payment.status === 'received') return waveReceived(payment)
    wave.value = payment
    if (payment.link) waveQr.value = await QRCode.toDataURL(payment.link, { width: 480, margin: 1, errorCorrectionLevel: 'M' })
    stopWaveTimer()
    waveTimer = setInterval(async () => {
      const latest = (await http.get(`/orders/${order.value.id}/door-payment`).catch(() => null))?.data?.data
      if (sheet.value !== 'wave' || !latest || latest.id !== wave.value?.id) return
      if (latest.status === 'received') return waveReceived(latest)
      // Réponse de l'agence (non reçu), ou alerte partie depuis un autre écran
      Object.assign(wave.value, { status: latest.status, claimed_at: latest.claimed_at })
      if (latest.status === 'missing') stopWaveTimer()
    }, 4000)
  } catch (e) {
    sheetError.value = apiErrorMessage(e)
  }
}
// « Le client a payé mais rien ne s'affiche » : l'agence est alertée, vérifie et répond (reçu ou non reçu)
const claiming = ref(false)
async function claimWave() {
  claiming.value = true
  try {
    const payment = (await http.post(`/orders/${order.value.id}/door-payment/claim`)).data.data
    if (payment.status === 'received') return waveReceived(payment)
    Object.assign(wave.value, { status: payment.status, claimed_at: payment.claimed_at })
  } catch (e) {
    sheetError.value = apiErrorMessage(e)
  } finally {
    claiming.value = false
  }
}
// Retour à « Colis livré » : payé sans confirmation (référence à saisir, la caisse vérifiera) ou autre moyen
function closeWave(paid) {
  stopWaveTimer()
  if (paid) Object.assign(delivery, { payment_method: doorMethod.value === 'orange_money' ? 'orange_money' : 'wave', received_by_company: true })
  sheet.value = 'delivered'
}

// Preuve d'appel (module de l'entreprise) : appui sur « Appeler » noté, journal du téléphone relu au retour
const callProof = computed(() => auth.hasFeature('call_proof') && Array.isArray(order.value?.calls))
const callLog = ref(null)
const time = (v) => new Date(v).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' })
const duration = (s) => (s >= 60 ? `${Math.floor(s / 60)} min ${s % 60} s` : `${s} s`)
const orderNumbers = () => [order.value.recipient?.phone, order.value.recipient?.phone2, order.value.pickup?.phone, order.value.merchant?.phone].filter(Boolean)
async function noteCall(phone) {
  if (!callProof.value || !phone) return
  const calls = await noteCallTap(order.value.id, phone)
  if (calls) order.value.calls = calls
}
async function refreshCalls() {
  if (!callProof.value || document.visibilityState !== 'visible') return
  const calls = await syncCalls(order.value.id, orderNumbers())
  if (calls) order.value.calls = calls
}
async function allowCallLog() {
  callLog.value = await requestCallLog()
  refreshCalls()
}
// Aucun appel noté alors que le livreur dit le client injoignable ou absent : on le lui signale avant d'envoyer
const noCallWarning = computed(() => callProof.value && stage.value === 'delivery' && ['unreachable', 'absent'].includes(selectedReason.value?.code)
  && !order.value.calls.some((c) => c.party === 'recipient'))

const stage = computed(() => (mission.value?.type === 'pickup' ? 'pickup' : 'delivery'))
const reasonOptions = computed(() => reasons.value
  .filter((r) => r.applies_to === 'both' || r.applies_to === stage.value)
  .map((r) => ({ value: r.id, label: r.label })))
const selectedReason = computed(() => reasons.value.find((r) => r.id === incident.reason))

const paymentOptions = DELIVERY_PAYMENT_METHODS.map((m) => ({
  value: m,
  label: PAYMENT_METHODS[m],
  // Pastille de la couleur du moyen de paiement
  dot: { cash: '#16a34a', wave: '#1dc4ff', orange_money: '#ff7900', mtn_momo: '#ffcc00', moov_money: '#0057a8' }[m],
}))
const dayOffset = (n) => {
  const d = new Date(Date.now() + n * 86400000)
  d.setMinutes(d.getMinutes() - d.getTimezoneOffset())
  return d.toISOString().slice(0, 10)
}
const dateOptions = [
  { value: 'tomorrow', label: 'Demain' },
  { value: 'after', label: 'Après-demain' },
  { value: 'other', label: 'Autre' },
]

async function load() {
  let data
  try {
    ;({ data } = await cachedGet('/courier/missions'))
  } catch (e) {
    toasts.error(apiErrorMessage(e))
    return
  }
  mission.value = withPending(data.data).find((m) => m.id === Number(route.params.id)) ?? null
  // Mission terminée ou retirée : retour à la liste
  if (!mission.value) router.replace('/livreur')
}

async function post(status, extra = {}) {
  const position = await currentPosition()
  const result = await sendStatus(order.value, { status, ...extra, ...(position || {}) }, offlineEnabled.value)
  if (result.offline) mission.value = withPending([mission.value])[0]
  return result
}

function keep(kind, payload) {
  enqueue({ kind, order_id: order.value.id, tracking_code: order.value.tracking_code, payload })
  return { offline: true }
}

const OFFLINE_SAVED = 'Enregistré sur le téléphone : envoi automatique au retour du réseau.'

async function move(status) {
  busy.value = true
  try {
    const result = await post(status)
    toasts.success(result.offline ? OFFLINE_SAVED : result.data.data.status_label)
    if (!result.offline) await load()
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

function openDelivered() {
  Object.assign(delivery, {
    collected_amount: order.value.amounts.cod_amount, payment_method: order.value.payment_choice?.choice === 'mobile_money' ? 'wave' : 'cash', received_by_company: false, transaction_ref: '', note: '', delivery_code: '',
    shipping_carrier: recentCarriers.value[0] || '', shipping_fee: order.value.shipping?.fee_estimate ?? 0, shipping_reference: '',
  })
  wavePaid.value = null
  sheetError.value = ''
  sheet.value = 'delivered'
}

async function confirmDelivered() {
  busy.value = true
  sheetError.value = ''
  try {
    const extra = { collected_amount: delivery.collected_amount }
    if (delivery.note?.trim()) extra.note = delivery.note.trim()
    if (delivery.collected_amount > 0) {
      extra.payment_method = delivery.payment_method
      if (delivery.payment_method !== 'cash') {
        extra.received_by_company = delivery.received_by_company
        if (delivery.transaction_ref) extra.transaction_ref = delivery.transaction_ref
      }
    }
    if (delivery.delivery_code) extra.delivery_code = delivery.delivery_code
    if (shipping.value) {
      Object.assign(extra, {
        shipping_carrier: delivery.shipping_carrier.trim(),
        shipping_fee: delivery.shipping_fee ?? 0,
        shipping_reference: delivery.shipping_reference || undefined,
      })
    }
    const result = await post('delivered', extra)
    if (shipping.value) rememberCarrier(delivery.shipping_carrier.trim())
    sheet.value = null
    toasts.success(result.offline ? OFFLINE_SAVED : (shipping.value ? 'Expédition enregistrée. Bravo !' : 'Livraison enregistrée. Bravo !'))
    if (!result.offline) await load()
  } catch (e) {
    sheetError.value = apiErrorMessage(e)
  } finally {
    busy.value = false
  }
}

// Les compagnies déjà utilisées sont proposées en premier
function rememberCarrier(name) {
  recentCarriers.value = [name, ...recentCarriers.value.filter((c) => c !== name)].slice(0, 5)
  try {
    localStorage.setItem(CARRIERS_KEY, JSON.stringify(recentCarriers.value))
  } catch {
    // Stockage indisponible : pas de suggestions
  }
}

function openExpense() {
  Object.assign(expense, { type: 'transport', label: '', amount: null })
  sheetError.value = ''
  sheet.value = 'expense'
}

async function saveExpense() {
  busy.value = true
  sheetError.value = ''
  try {
    await http.post(`/orders/${order.value.id}/expenses`, { type: expense.type, label: expense.label || undefined, amount: expense.amount })
    sheet.value = null
    toasts.success('Frais enregistrés : ils seront déduits de votre versement.')
    await load()
  } catch (e) {
    sheetError.value = apiErrorMessage(e)
  } finally {
    busy.value = false
  }
}

function openIncident() {
  Object.assign(incident, { reason: null, when: 'tomorrow', date: null, note: '' })
  sheetError.value = ''
  sheet.value = 'incident'
}

async function confirmIncident() {
  busy.value = true
  sheetError.value = ''
  try {
    // Ramassage : retour à « Validée » ; livraison : échec (ou report daté selon le motif)
    const status = stage.value === 'pickup' ? 'confirmed' : 'delivery_failed'
    const extra = { incident_reason_id: incident.reason, note: incident.note || undefined }
    if (selectedReason.value?.requires_date) {
      extra.rescheduled_to = { tomorrow: dayOffset(1), after: dayOffset(2), other: incident.date }[incident.when]
    }
    const result = await post(status, extra)
    sheet.value = null
    toasts.success(result.offline ? OFFLINE_SAVED : 'Problème signalé à l\'agence et au marchand.')
    if (!result.offline) await load()
  } catch (e) {
    sheetError.value = apiErrorMessage(e)
  } finally {
    busy.value = false
  }
}

async function accept() {
  busy.value = true
  try {
    await http.post(`/courier/assignments/${mission.value.id}/accept`)
    await load()
  } finally {
    busy.value = false
  }
}

async function refuse() {
  busy.value = true
  try {
    await http.post(`/courier/assignments/${mission.value.id}/refuse`, { reason: refusal.value })
    toasts.push(impediment.value ? 'Mission rendue : l\'agence est prévenue.' : 'Mission refusée.')
    router.replace('/livreur')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

async function sendNote() {
  busy.value = true
  try {
    const position = await currentPosition()
    const payload = { note: noteText.value, ...(position || {}) }
    let offline = offlineEnabled.value && !navigator.onLine
    if (!offline) {
      try {
        await http.post(`/orders/${order.value.id}/notes`, payload)
      } catch (e) {
        if (!offlineEnabled.value || !isNetworkError(e)) throw e
        offline = true
      }
    }
    if (offline) keep('note', payload)
    noteText.value = ''
    sheet.value = null
    toasts.success(offline ? OFFLINE_SAVED : 'Note envoyée.')
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    busy.value = false
  }
}

async function uploadPhoto(e) {
  const file = e.target.files[0]
  if (!file) return
  const form = new FormData()
  form.append('file', file)
  form.append('type', mission.value.type === 'pickup' ? 'photo_pickup' : 'photo_delivery')
  try {
    await http.post(`/orders/${order.value.id}/attachments`, form)
    toasts.success('Photo envoyée.')
  } catch (err) {
    toasts.error(apiErrorMessage(err))
  }
  e.target.value = ''
}

// Actions hors connexion envoyées : état du serveur rechargé
const reloadAfterSync = () => load()
window.addEventListener('offline-synced', reloadAfterSync)
document.addEventListener('visibilitychange', refreshCalls)
onBeforeUnmount(() => {
  window.removeEventListener('offline-synced', reloadAfterSync)
  document.removeEventListener('visibilitychange', refreshCalls)
  stopWaveTimer()
})

onMounted(async () => {
  await load()
  if (callProof.value) {
    callLog.value = await callsStatus()
    refreshCalls()
  }
  reasons.value = (await cachedGet('/incident-reasons').catch(() => ({ data: { data: [] } }))).data.data
})
</script>
