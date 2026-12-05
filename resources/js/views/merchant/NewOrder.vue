<template>
  <!-- Course enregistrée -->
  <div v-if="created" class="text-center space-y-5 pt-6">
    <div class="flex justify-center"><ColorIcon name="livre" :size="88" /></div>
    <div>
      <p class="text-2xl font-bold">Course enregistrée</p>
      <p class="text-slate-600">{{ created.from_warehouse ? 'L\'agence prépare votre commande à l\'entrepôt.' : 'Nous allons envoyer un livreur récupérer le colis.' }}</p>
      <p v-if="created.delivery?.scheduled_date" class="mt-1 font-semibold text-slate-700">Livraison prévue le {{ longDay(created.delivery.scheduled_date) }}</p>
    </div>
    <div class="m-card p-4 space-y-1">
      <p class="text-sm text-slate-600">Code de suivi</p>
      <p class="font-mono text-xl font-bold tracking-wider">{{ created.tracking_code }}</p>
      <p class="text-sm text-slate-600 pt-2">Code de livraison à donner au client</p>
      <p class="font-mono text-2xl font-bold tracking-[0.3em]">{{ created.delivery_code }}</p>
    </div>
    <a :href="shareLink" target="_blank" class="m-btn-success"><AppIcon name="chat" class="h-5 w-5" />Envoyer le suivi au client sur WhatsApp</a>
    <!-- Enchaîner : même client avec un autre colis, ou un autre client (réglages gardés) -->
    <div class="grid grid-cols-2 gap-2">
      <button class="m-btn-secondary" @click="reset(true)">Même client, autre colis</button>
      <button class="m-btn-primary" @click="reset(false)">Autre client</button>
    </div>
    <RouterLink :to="`/etiquette/${created.id}`" class="m-btn-secondary !justify-start !ring-0 shadow-soft"><ColorIcon name="etiquette" :size="32" :tile="false" />Imprimer l'étiquette du colis</RouterLink>
    <RouterLink :to="`/marchand/courses/${created.id}`" class="block text-sm font-bold text-[var(--app-color)]">Voir la course</RouterLink>
  </div>

  <!-- Toute la course sur une page : le client, où livrer, l'argent, le jour ; le prix suit en bas -->
  <form v-else class="space-y-4 pb-44" :style="lifted ? { paddingBottom: '100vh' } : {}" novalidate autocomplete="off" @submit.prevent="submit" @focusin="liftField" @focusout="lifted = false">
    <div v-if="error" class="rounded-xl bg-red-50 text-red-700 px-4 py-3 text-sm" role="alert">{{ error }}</div>
    <p v-if="fromMessage" class="rounded-xl bg-amber-50 text-amber-900 px-4 py-3 text-sm">Course remplie d'après le message : vérifiez avant d'envoyer.</p>

    <!-- Message copié avec un numéro : la course peut se remplir toute seule -->
    <div v-if="clipText && !fromMessage" class="rounded-2xl bg-emerald-50 p-4 ring-1 ring-emerald-200 text-sm">
      <p class="font-bold">Un message copié contient un numéro</p>
      <p class="mt-0.5 line-clamp-2 text-slate-600">« {{ clipText }} »</p>
      <div class="mt-3 flex gap-2">
        <button type="button" class="rounded-lg bg-[var(--app-color)] px-3 py-2 text-[13px] font-bold text-white" :disabled="parsing" @click="parseText(clipText)">{{ parsing ? 'Analyse…' : 'Remplir la course avec' }}</button>
        <button type="button" class="rounded-lg px-3 py-2 text-[13px] font-bold ring-1 ring-slate-300" @click="clipText = ''">Non merci</button>
      </div>
    </div>

    <!-- Message collé : remplit toute la course -->
    <PasteMessage v-if="pasteOpen" mobile start-open @parsed="applyParsed" />
    <button v-else-if="!clipText" type="button" class="tap w-full flex items-center gap-3 rounded-[22px] border-2 border-dashed border-[#A8E6C9] bg-[#F1FBF6] p-3.5 text-left active:scale-[.99] transition" :disabled="parsing" @click="pasteFromClipboard">
      <ColorIcon name="coller" :size="46" />
      <span class="min-w-0"><span class="block text-[15px] font-bold text-slate-900">{{ parsing ? 'Analyse du message…' : 'Coller le message du client' }}</span><span class="text-[12.5px] text-slate-600">Jibiat remplit tout seul : numéro, commune, montant.</span></span>
    </button>

    <!-- 0. Point de départ : le prix en part. Lieu habituel proposé ; à choisir s'il manque (gardé ensuite) -->
    <section v-if="!reuse" id="pickup-field" :class="['rounded-[22px] p-4 shadow-soft space-y-3', needsPickup ? 'bg-red-50 ring-2 ring-red-500' : 'bg-white']" aria-labelledby="step-pickup">
      <h2 id="step-pickup" class="m-step"><ColorIcon name="lieu" :size="34" />{{ needsPickup ? 'D\'où part le colis ?' : 'Point de départ' }} <span v-if="needsPickup" class="text-red-600">*</span></h2>
      <!-- Pas de lieu reconnu : choix obligatoire, il devient le lieu habituel -->
      <div v-if="needsPickup" class="space-y-2">
        <p class="text-sm text-slate-700">Choisissez votre point de départ. Nous le garderons pour vos prochaines courses.</p>
        <label class="m-label" for="pickup-zone">Commune ou quartier <span class="text-red-600">*</span></label>
        <PlacePicker id="pickup-zone" v-model="oneOff.zone_id" :zones="pickupZones" :invalid="!!missing.pickup" />
        <input id="pickup-address" v-model.trim="oneOff.address" class="m-input" maxlength="255" placeholder="Adresse et repère du ramassage" aria-label="Adresse et repère du ramassage">
        <p v-if="missing.pickup" class="text-sm font-medium text-red-600" role="alert">Choisissez votre point de départ pour envoyer la course.</p>
      </div>
      <template v-else>
        <div class="flex items-start gap-2 text-sm">
          <span aria-hidden="true">{{ source ? '🏬' : '📍' }}</span>
          <p class="min-w-0 flex-1">
            <b>{{ pickupLabel || '…' }}</b>
            <span v-if="pickupAddress" class="block text-slate-600">{{ pickupAddress }}</span>
            <span v-if="source" class="block text-xs text-slate-600">Préparé à l'entrepôt, sans ramassage</span>
            <span v-else-if="oneOff.on" class="block text-xs text-amber-800">Pour cette course seulement</span>
            <span v-else class="block text-xs text-slate-600">Votre lieu habituel. Le prix part d'ici.</span>
          </p>
          <button v-if="!source" type="button" class="shrink-0 font-bold text-[var(--app-color)]" :aria-expanded="pickupOpen" @click="pickupOpen = !pickupOpen">{{ pickupOpen ? 'Fermer' : 'Changer' }}</button>
        </div>
        <div v-if="pickupOpen && !source" class="space-y-2">
          <button type="button" :class="['tap w-full rounded-xl px-3 py-2.5 text-left ring-1', oneOffChoice ? 'bg-white ring-[var(--app-color)]' : 'bg-white ring-slate-200']" @click="oneOffChoice = true">
            <b class="block">Pour cette course seulement</b>
            <span class="text-xs text-slate-600">Le colis part d'un autre endroit cette fois-ci</span>
          </button>
          <div v-if="oneOffChoice" class="space-y-2 rounded-xl bg-white p-3 ring-1 ring-slate-200">
            <PlacePicker id="pickup-zone" v-model="oneOff.zone_id" :zones="pickupZones" />
            <input id="pickup-address" v-model.trim="oneOff.address" class="m-input" maxlength="255" placeholder="Adresse et repère du ramassage" aria-label="Adresse et repère du ramassage">
            <div class="flex gap-2">
              <button type="button" class="m-btn-primary !py-2.5" :disabled="!oneOff.zone_id" @click="useOneOff">Utiliser ce lieu</button>
              <button v-if="oneOff.on" type="button" class="m-btn-secondary !py-2.5" @click="resetOneOff">Revenir à mon lieu habituel</button>
            </div>
          </div>
          <RouterLink to="/marchand/lieu-de-ramassage" class="tap block rounded-xl bg-white px-3 py-2.5 ring-1 ring-slate-200">
            <b class="block">Changer mon lieu de ramassage habituel</b>
            <span class="text-xs text-slate-600">Depuis votre boutique, validez votre position : toutes vos courses partiront de là</span>
          </RouterLink>
        </div>
      </template>
    </section>

    <!-- 1. Le client -->
    <section class="rounded-[22px] bg-white p-4 shadow-soft space-y-3" aria-labelledby="step-client" @pointerdown="enter(1)">
      <h2 id="step-client" class="m-step"><ColorIcon name="profil" :size="34" />Le client</h2>
      <!-- Partie remplie : une ligne, rouverte d'un toucher -->
      <button v-if="folded.client" type="button" class="tap w-full flex items-center justify-between gap-3 text-left text-sm" @click="folded.client = false">
        <span class="min-w-0 truncate font-semibold">{{ [form.recipient_name, form.recipient_phone].filter(Boolean).join(' · ') }}</span>
        <span class="shrink-0 font-bold text-[var(--app-color)]">Modifier</span>
      </button>
      <template v-else>
      <div>
        <label class="m-label" for="phone">Téléphone <span class="text-red-600">*</span></label>
        <input id="phone" ref="phoneInput" :value="form.recipient_phone" :class="['m-input !text-xl !font-bold', missing.phone ? 'ring-2 ring-red-500' : '']" inputmode="tel" autocomplete="jibiat-off" placeholder="07 00 00 00 00" @input="onPhone" @blur="checkDuplicates">
      </div>
      <!-- Clients déjà livrés : un toucher remplit le nom et l'adresse -->
      <button v-for="r in suggestions" :key="r.id" type="button" class="tap w-full flex items-center gap-3 rounded-xl bg-emerald-50 px-3 py-2.5 text-left ring-1 ring-emerald-200" @click="pickRecipient(r)">
        <span class="min-w-0 flex-1 text-sm">
          <strong class="block truncate">{{ r.name || localPhone(r.phone) }}</strong>
          <span class="block truncate text-slate-600">{{ [zoneOf(r), r.deliveries_count ? `livré ${r.deliveries_count} fois` : 'déjà enregistré'].filter(Boolean).join(' · ') }}</span>
          <span v-if="r.failed_count" class="block text-xs text-red-600">{{ r.failed_count }} livraison(s) échouée(s)</span>
        </span>
        <span class="shrink-0 rounded-lg px-3 py-2 text-xs font-bold text-white bg-[var(--app-color)]">Utiliser</span>
      </button>
      <div>
        <label class="m-label" for="name">Nom <span class="font-normal text-slate-600">(facultatif)</span></label>
        <input id="name" v-model="form.recipient_name" class="m-input" autocomplete="jibiat-off" placeholder="Ex. : Jean Kouadio">
      </div>
      </template>
      <div v-if="duplicates.length" class="rounded-xl bg-amber-50 text-amber-900 px-4 py-3 text-sm">
        Déjà {{ duplicates.length > 1 ? `${duplicates.length} courses` : 'une course' }} pour ce client ces dernières 24 h :
        <RouterLink v-for="d in duplicates" :key="d.id" :to="`/marchand/courses/${d.id}`" class="underline ml-1">{{ d.tracking_code }} ({{ d.status_label }})</RouterLink>
      </div>
    </section>

    <!-- 2. Où livrer -->
    <section class="rounded-[22px] bg-white p-4 shadow-soft space-y-3" aria-labelledby="step-where" @pointerdown="enter(2)">
      <h2 id="step-where" class="m-step"><ColorIcon name="lieu" :size="34" />Où livrer <span class="text-red-600">*</span></h2>
      <button v-if="folded.where" type="button" class="tap w-full flex items-center justify-between gap-3 text-left text-sm" @click="folded.where = false">
        <span class="min-w-0 truncate font-semibold">{{ [zoneName, form.delivery_address].filter((v) => v && v !== '—').join(' · ') }}<span v-if="quote" class="font-normal text-slate-600"> · livraison {{ money(quote.total) }}</span></span>
        <span class="shrink-0 font-bold text-[var(--app-color)]">Modifier</span>
      </button>
      <template v-else>
      <div id="zone-field">
        <label class="sr-only" for="zone">Commune ou quartier (obligatoire)</label>
        <!-- Comme dans Jibiat Marchand : un seul champ, les lieux du message ou les plus livrés proposés avec leur prix -->
        <PlacePicker id="zone" v-model="form.delivery_zone_id" :zones="zones" :suggested="quickZones" :fees="zoneFees" :invalid="!!missing.zone" />
        <!-- Le tarif dès que la commune est choisie -->
        <p v-if="quote" class="mt-2 inline-flex rounded-full bg-emerald-50 px-3 py-1 text-sm font-bold text-emerald-800">Livraison : {{ money(quote.total) }}{{ quote.is_shipping ? ` + expédition ≈ ${money(shippingEstimate)}` : '' }}</p>
        <p v-else-if="form.delivery_zone_id && !quoteError" class="mt-2 text-sm text-slate-600">Calcul du prix…</p>
        <!-- Colis du même article déjà en retour : il peut partir avec cette course, sans ramassage -->
        <div v-if="returningMatch && !reuse" class="mt-3 rounded-xl bg-emerald-50 p-3 ring-1 ring-emerald-200 space-y-2 text-sm">
          <p class="font-bold text-emerald-900">⟳ Vous avez déjà ce colis en retour</p>
          <p class="text-emerald-900/90">{{ returningMatch.content }} · {{ returningMatch.status_label.toLowerCase() }} chez {{ returningMatch.recipient_name || 'un client' }} (<span class="font-mono">{{ returningMatch.tracking_code }}</span>). Avec ce colis : pas de ramassage, pas de retour.</p>
          <div class="flex gap-2">
            <button type="button" class="m-btn-primary !py-2.5" @click="reuse = returningMatch">Utiliser ce colis</button>
            <button type="button" class="m-btn-secondary !py-2.5" @click="dismissedMatch = returningMatch.id">Non, ramasser</button>
          </div>
        </div>
        <div v-if="reuse" class="mt-3 flex items-start gap-2 rounded-xl bg-emerald-50 px-3 py-2.5 text-sm ring-1 ring-emerald-200">
          <span aria-hidden="true">⟳</span>
          <p class="min-w-0 flex-1"><b>Colis repris de <span class="font-mono">{{ reuse.tracking_code }}</span></b><span class="block text-xs text-emerald-900">Déjà chez le livreur : pas de ramassage. Il changera l'étiquette.</span></p>
          <button type="button" class="shrink-0 font-bold text-[var(--app-color)]" @click="reuse = null">Annuler</button>
        </div>
        <p v-if="selectedZone?.is_shipping" class="mt-2 rounded-xl bg-indigo-50 text-indigo-900 text-sm p-3">
          <strong>Expédition</strong> : notre livreur dépose le colis à la gare et paie l'envoi
          <template v-if="selectedZone.shipping_fee_estimate">(environ {{ money(selectedZone.shipping_fee_estimate) }})</template>.
          Ces frais vous sont facturés au réel et déduits de votre point.
        </p>
        <ShippingCityField v-if="selectedZone?.is_shipping" id="m-shipping-city" v-model="form.shipping_city" mobile class="mt-3" :required="!!selectedZone.default_shipping" />
      </div>
      <div>
        <label class="m-label" for="address">Adresse et repère</label>
        <input id="address" v-model="form.delivery_address" autocomplete="jibiat-off" class="m-input" placeholder="Ex. : résidence Les Palmiers, face pharmacie">
      </div>
      </template>
    </section>

    <!-- 3. L'argent -->
    <section class="rounded-[22px] bg-white p-4 shadow-soft space-y-3" aria-labelledby="step-money" @pointerdown="enter(3)">
      <h2 id="step-money" class="m-step"><ColorIcon name="billets" :size="34" />L'argent</h2>
      <button v-if="folded.money" type="button" class="tap w-full flex items-center justify-between gap-3 text-left text-sm" @click="folded.money = false">
        <span class="min-w-0 truncate font-semibold">{{ money(form.items_amount || 0) }} · livraison payée par {{ form.fee_payer === 'merchant' ? 'vous' : 'le client' }}</span>
        <span class="shrink-0 font-bold text-[var(--app-color)]">Modifier</span>
      </button>
      <template v-else>

      <button v-if="products.length && !showStock" type="button" class="tap w-full rounded-xl ring-1 ring-slate-200 px-4 py-3 flex items-center justify-between text-sm font-semibold active:bg-slate-50" @click="showStock = true">
        <span class="flex items-center gap-2"><AppIcon name="store" class="h-5 w-5" />Prendre des articles de mon catalogue</span><AppIcon name="right" class="h-4 w-4 text-slate-600" />
      </button>
      <div v-if="products.length && showStock" class="space-y-3">
        <div v-if="stockHubs.length">
          <p class="m-label">D'où part le colis ?</p>
          <ChoiceChips v-model="source" :options="sourceOptions" :columns="1" label="Provenance du colis" />
        </div>
        <div class="rounded-xl ring-1 ring-slate-200 divide-y">
          <div v-for="p in sourceProducts" :key="p.id" class="p-3 flex items-center gap-3">
            <div class="min-w-0 flex-1">
              <p class="font-medium truncate">{{ p.name }}</p>
              <p class="text-xs text-slate-600">{{ money(p.price) }}<template v-if="isTracked(p)"> · {{ availableAt(p) }} dispo</template></p>
            </div>
            <div class="flex items-center gap-2">
              <button type="button" class="tap h-9 w-9 rounded-full bg-slate-100 text-lg font-bold disabled:opacity-40" :disabled="!picked[p.id]" :aria-label="`Retirer un ${p.name}`" @click="pick(p, -1)">−</button>
              <span class="w-6 text-center font-semibold">{{ picked[p.id] || 0 }}</span>
              <button type="button" class="tap h-9 w-9 rounded-full text-white text-lg font-bold disabled:opacity-40 bg-[var(--app-color)]" :disabled="(picked[p.id] || 0) >= availableAt(p)" :aria-label="`Ajouter un ${p.name}`" @click="pick(p, 1)">+</button>
            </div>
          </div>
          <p v-if="!sourceProducts.length" class="p-3 text-sm text-slate-600">Aucun produit disponible {{ source ? 'à cet entrepôt' : 'chez vous' }}.</p>
        </div>
      </div>

      <div id="amount">
        <label class="m-label" for="amount-input">Montant à encaisser chez le client</label>
        <div class="relative">
          <input id="amount-input" v-model.number="form.items_amount" type="number" min="0" step="50" inputmode="numeric" autocomplete="jibiat-off" class="m-input !text-2xl !font-bold pr-12" placeholder="0">
          <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-600 font-bold">F</span>
        </div>
        <p class="text-xs text-slate-600 mt-1">Prix des articles, sans la livraison. Laissez vide si le client a déjà payé.</p>
      </div>

      <div id="fee-payer" :class="['rounded-2xl', missing.feePayer ? 'ring-2 ring-red-500 p-2 -mx-2' : '']">
        <p class="m-label">Qui paie la livraison ? <span class="text-red-600">*</span></p>
        <ChoiceChips
          v-model="form.fee_payer"
          :columns="2"
          label="Payeur des frais"
          :options="[
            { value: 'recipient', label: 'Le client', description: 'ajoutée au montant' },
            { value: 'merchant', label: 'Moi', description: 'déduite de mon paiement' },
          ]"
        />
        <p v-if="habitsUsed.feePayer && !missing.feePayer" class="mt-1.5 text-xs text-slate-600">Comme la dernière fois.</p>
        <p v-if="missing.feePayer" class="mt-2 text-sm font-medium text-red-600" role="alert">Choisissez qui paie la livraison.</p>
      </div>
      </template>
    </section>

    <!-- 4. Quand livrer -->
    <section class="rounded-[22px] bg-white p-4 shadow-soft space-y-3" aria-labelledby="step-when" @pointerdown="enter(4)">
      <h2 id="step-when" class="m-step"><ColorIcon name="calendrier" :size="34" /><span>Quand livrer <span class="text-red-600">*</span></span></h2>
      <div id="when-field" :class="['rounded-2xl', missing.date ? 'ring-2 ring-red-500 p-2 -mx-2' : '']">
        <ChoiceChips v-model="when" :options="deliveryOptions" :columns="3" label="Jour de livraison" />
        <p v-if="closed" class="mt-2 text-xs text-slate-600">{{ closedReason }} : le ramassage peut quand même se faire aujourd'hui.</p>
        <input v-if="when === 'other'" id="date" v-model="form.delivery_scheduled_date" type="date" :min="minDate" class="m-input mt-2" aria-label="Jour de livraison">
        <p v-if="habitsUsed.when && !missing.date" class="mt-1.5 text-xs text-slate-600">Comme la dernière fois.</p>
        <p v-if="missing.date" class="mt-2 text-sm font-medium text-red-600" role="alert">Choisissez quand livrer la course.</p>
      </div>
    </section>

    <!-- Le reste, seulement si besoin -->
    <section class="rounded-[22px] bg-white px-4 py-1 shadow-soft" @pointerdown="enter(5)">
      <button type="button" class="tap w-full flex items-center justify-between py-3 text-[15px] font-semibold" :aria-expanded="showMore" @click="showMore = !showMore">
        <span>{{ showMore ? '−' : '+' }} Contenu du colis, express, message au livreur</span>
        <span v-if="!showMore && extrasSummary" class="truncate pl-2 text-xs font-normal text-slate-600">{{ extrasSummary }}</span>
      </button>
      <div v-show="showMore" class="space-y-4 pt-1 pb-4">
        <div>
          <label class="m-label" for="desc">Que contient le colis ?</label>
          <input id="desc" v-model="form.description" autocomplete="jibiat-off" class="m-input" placeholder="Ex. : 2 robes, 1 sac">
        </div>
        <div class="grid grid-cols-2 gap-2">
          <label :class="['tap flex items-center gap-2 rounded-xl px-4 py-3 ring-1', form.is_express ? 'ring-2 ring-[var(--app-color)]' : 'ring-slate-200 bg-white']">
            <input v-model="form.is_express" type="checkbox" class="h-5 w-5 accent-[var(--app-color)]"> Express
          </label>
          <label :class="['tap flex items-center gap-2 rounded-xl px-4 py-3 ring-1', form.is_fragile ? 'ring-2 ring-[var(--app-color)]' : 'ring-slate-200 bg-white']">
            <input v-model="form.is_fragile" type="checkbox" class="h-5 w-5 accent-[var(--app-color)]"> Fragile
          </label>
        </div>
        <div>
          <label class="m-label" for="note">Message pour le livreur</label>
          <textarea id="note" v-model="form.merchant_note" autocomplete="jibiat-off" rows="2" class="m-input" placeholder="Ex. : appeler avant d'arriver" />
        </div>
        <div>
          <label class="m-label" for="phone2">Autre numéro du client</label>
          <input id="phone2" v-model="form.recipient_phone2" autocomplete="jibiat-off" class="m-input" inputmode="tel" placeholder="Si le premier ne répond pas">
        </div>
      </div>
    </section>

    <!-- Prix en direct et envoi, toujours en bas (caché pendant la saisie au clavier) -->
    <div v-show="!keyboardOpen" class="fixed bottom-0 inset-x-0 z-20 bg-white/95 backdrop-blur border-t border-slate-200 pb-safe shadow-[0_-6px_18px_rgba(15,23,42,0.06)]">
      <div class="mx-auto max-w-lg px-4 py-3 space-y-2">
        <div v-if="quote" class="flex items-end justify-between gap-3 text-sm">
          <div class="min-w-0">
            <p class="text-slate-600">Livraison {{ money(quote.total) }}{{ quote.is_shipping ? ` + expédition ≈ ${money(shippingEstimate)}` : '' }}</p>
            <p class="text-slate-600">Le livreur encaisse <b class="text-slate-800">{{ money(codAmount) }}</b></p>
          </div>
          <p :class="['shrink-0 text-right font-bold', merchantNet < 0 ? 'text-slate-700' : 'text-emerald-700']">
            <span class="block text-xs font-medium text-slate-600">{{ merchantNet < 0 ? 'À votre charge' : 'Pour vous' }}</span>
            <span class="text-lg">{{ quote.is_shipping ? '≈ ' : '' }}{{ money(Math.abs(merchantNet)) }}</span>
          </p>
        </div>
        <p v-else-if="quoteError" class="text-sm text-red-600">{{ quoteError }}</p>
        <p v-else class="text-sm text-slate-600">{{ form.delivery_zone_id ? 'Calcul du prix…' : 'Choisissez la commune pour voir le prix.' }}</p>
        <!-- Ce qui manque : seulement après un premier essai d'envoi -->
        <p v-if="tried && stillMissing.length" class="text-sm font-semibold text-amber-700">Il manque : {{ stillMissing.join(', ') }}</p>
        <button type="submit" :class="['m-btn-primary', tried && stillMissing.length ? 'opacity-60' : '']" :disabled="saving">{{ saving ? 'Envoi…' : 'Envoyer la course' }}</button>
      </div>
    </div>
  </form>
</template>

<script setup>
import ShippingCityField from '../../components/ShippingCityField.vue'
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import ChoiceChips from '../../components/mobile/ChoiceChips.vue'
import PasteMessage from '../../components/PasteMessage.vue'
import PlacePicker from '../../components/mobile/PlacePicker.vue'
import { isoDay, longDay, useDeliveryDate } from '../../composables/useDeliveryDate'
import { useAuthStore } from '../../stores/auth'
import { localPhone, money } from '../../utils/format'
import { keyboardOpen } from '../../composables/useKeyboard'
import AppIcon from '../../components/mobile/AppIcon.vue'
import ColorIcon from '../../components/mobile/ColorIcon.vue'
import { siteOrigin } from '../../native'
import { describeLines, isTracked, limitAt, orderLine } from '../../utils/catalog'

const route = useRoute()

const auth = useAuthStore()

const blank = () => ({
  recipient_phone: '',
  recipient_name: '',
  recipient_phone2: '',
  delivery_zone_id: null,
  shipping_city: '',
  delivery_address: '',
  delivery_scheduled_date: null,
  items_amount: null,
  // Aucun choix par défaut : le marchand doit indiquer qui paie la livraison
  fee_payer: null,
  description: '',
  is_express: false,
  is_fragile: false,
  merchant_note: '',
})

// Un seul écran : l'essentiel visible, le reste derrière « Date, contenu du colis… »
const form = reactive(blank())
const showMore = ref(false)
const showStock = ref(false)
// Champs obligatoires oubliés, encadrés en rouge jusqu'à leur saisie
const missing = reactive({ pickup: false, phone: false, zone: false, feePayer: false, date: false })
const zones = ref([])
const suggestions = ref([])
const quote = ref(null)
const quoteError = ref('')
const error = ref('')
const saving = ref(false)
const created = ref(null)
const products = ref([])
const hubs = ref([])
const source = ref(null) // null = chez moi, sinon identifiant de l'entrepôt
const picked = reactive({})

// Jour de livraison : choix obligatoire, « Aujourd'hui » impossible quand l'agence a fermé la journée
const { day, when, options: deliveryOptions, closed, closedReason, minDate, isChosen: dateChosen, load: loadDeliveryDay, reset: resetDate } = useDeliveryDate(form)

// Entrepôts où le marchand a du stock disponible
const stockHubs = computed(() => hubs.value.filter((h) => products.value.some((p) => p.levels.some((l) => l.hub_id === h.id && l.available > 0))))
const sourceOptions = computed(() => [
  { value: null, label: 'De chez moi', icon: '🏠', description: 'un livreur passe le récupérer' },
  ...stockHubs.value.map((h) => ({ value: h.id, label: h.name, icon: '🏬', description: 'préparé à l\'entrepôt, sans ramassage' })),
])
const sourceName = computed(() => hubs.value.find((h) => h.id === source.value)?.name)
const sourceZoneId = computed(() => hubs.value.find((h) => h.id === source.value)?.zone_id)

// Lieu de ramassage : celui de la fiche (zone choisie à l'inscription, mise à jour avec la position validée sur
// place), l'entrepôt d'où part la commande, ou un autre lieu pour cette course seulement
const home = ref(null)
const pickupOpen = ref(false)
const oneOffChoice = ref(false)
const oneOff = reactive({ on: false, zone_id: null, address: '' })
const pickupZones = computed(() => zones.value.filter((z) => !z.is_shipping && z.is_pickup !== false))
// Lieu habituel reconnu : une zone où l'agence ramasse encore (hors expédition). Sinon, choix obligatoire.
const homeUsable = computed(() => !!home.value?.pickup_zone_id && pickupZones.value.some((z) => z.id === home.value.pickup_zone_id))
const needsPickup = computed(() => home.value !== null && zones.value.length > 0 && !homeUsable.value && !source.value && !reuse.value)
const pickupZoneId = computed(() => sourceZoneId.value || (oneOff.on || needsPickup.value ? oneOff.zone_id : null) || undefined)
const pickupLabel = computed(() => {
  if (source.value) return sourceName.value
  const zone = oneOff.on ? zones.value.find((z) => z.id === oneOff.zone_id)?.full_name : home.value?.pickup_zone_full_name
  return (zone || '').split(' › ').reverse().join(', ')
})
const pickupAddress = computed(() => {
  if (source.value) return ''
  if (oneOff.on) return oneOff.address
  return [home.value?.pickup_address, home.value?.pickup_landmark].filter(Boolean).join(', ')
})
function useOneOff() {
  oneOff.on = true
  pickupOpen.value = false
}
function resetOneOff() {
  Object.assign(oneOff, { on: false, zone_id: null, address: '' })
  oneOffChoice.value = false
  pickupOpen.value = false
}

// Tout le catalogue : un produit sans stock suivi part de chez le marchand, sans limite
const availableAt = (product) => limitAt(product, source.value)
const sourceProducts = computed(() => products.value.filter((p) => availableAt(p) > 0 || picked[p.id]))
const pickedItems = computed(() => products.value.filter((p) => picked[p.id] > 0).map((p) => ({ ...orderLine(p, picked[p.id]), name: p.name })))

// Colis du même article déjà en retour chez ce marchand : proposé pour partir avec cette course (pas de ramassage)
const returningList = ref([])
const dismissedMatch = ref(null)
const reuse = ref(null)
watch(pickupZoneId, () => fetchQuote())
const returningMatch = computed(() => returningList.value.find((o) => o.id !== dismissedMatch.value) || null)
let returningTimer
watch(() => [form.description, pickedItems.value.map((i) => i.product_id).join(',')], () => {
  clearTimeout(returningTimer)
  returningTimer = setTimeout(async () => {
    const items = pickedItems.value.map((i) => ({ product_id: i.product_id, label: i.name }))
    if (!items.length && (form.description || '').trim().length < 3) {
      returningList.value = []
      return
    }
    try {
      returningList.value = (await http.get('/returning-parcels', { params: { description: form.description || undefined, items: items.length ? JSON.stringify(items) : undefined } })).data.data
    } catch {
      returningList.value = []
    }
    if (reuse.value && !returningList.value.some((o) => o.id === reuse.value.id)) reuse.value = null
  }, 500)
})

function pick(product, delta) {
  picked[product.id] = Math.max(0, Math.min(availableAt(product), (picked[product.id] || 0) + delta))
  // Le montant à encaisser suit les articles choisis (modifiable ensuite)
  form.items_amount = pickedItems.value.reduce((sum, i) => sum + i.quantity * i.unit_price, 0)
  fillDescription()
}

// « Que contient le colis ? » reprend les articles choisis, sauf si le marchand y a écrit autre chose
let autoDescription = ''
function fillDescription() {
  if (form.description && form.description !== autoDescription) return
  autoDescription = describeLines(pickedItems.value)
  form.description = autoDescription
}

watch(source, () => {
  Object.keys(picked).forEach((id) => delete picked[id])
  fillDescription()
  fetchQuote()
})

const selectedZone = computed(() => zones.value.find((z) => z.id === form.delivery_zone_id))
const zoneName = computed(() => selectedZone.value?.full_name || '—')
const zoneOf = (recipient) => zones.value.find((z) => z.id === recipient.zone_id)?.full_name
// Options remplies, rappelées quand la section est repliée
const extrasSummary = computed(() => [
  form.description,
  form.is_express ? 'Express' : null,
  form.is_fragile ? 'Fragile' : null,
  form.merchant_note ? 'message au livreur' : null,
].filter(Boolean).join(' · '))
const shippingEstimate = computed(() => (quote.value?.is_shipping ? quote.value.shipping_fee_estimate || 0 : 0))
// Ce que le marchand touche (ou paie) pour cette course, frais d'expédition estimés compris
const merchantNet = computed(() => (form.items_amount || 0) - (form.fee_payer === 'merchant' ? (quote.value?.total || 0) : 0) - shippingEstimate.value)
const codAmount = computed(() => (form.items_amount || 0) + (form.fee_payer === 'recipient' && quote.value ? quote.value.total : 0))

const shareLink = computed(() => {
  if (!created.value) return '#'
  const url = `${siteOrigin()}/suivi/${created.value.tracking_code}`
  const text = `Bonjour, votre commande ${auth.user?.merchant?.business_name || ''} est en préparation pour la livraison.\nSuivi : ${url}\n📍 Ouvrez ce lien et touchez « Envoyer ma position » pour que le livreur vous trouve facilement.\nCode de livraison à donner au livreur : ${created.value.delivery_code}`
  const phone = (created.value.recipient.phone || '').replace(/\D/g, '')
  return `https://wa.me/${phone}?text=${encodeURIComponent(text)}`
})

// Tarif recalculé à chaque changement utile
watch(() => [form.delivery_zone_id, form.is_express, form.is_fragile], fetchQuote)

async function fetchQuote() {
  quote.value = null
  quoteError.value = ''
  if (!form.delivery_zone_id || (needsPickup.value && !oneOff.zone_id)) return
  try {
    const { data } = await http.post('/quotes', {
      delivery_zone_id: form.delivery_zone_id,
      pickup_zone_id: pickupZoneId.value,
      is_express: form.is_express,
      is_fragile: form.is_fragile,
    })
    quote.value = data.data
  } catch (e) {
    quoteError.value = apiErrorMessage(e)
  }
}

let searchTimer
function searchRecipients() {
  clearTimeout(searchTimer)
  const term = form.recipient_phone.replace(/\D/g, '')
  if (term.length < 4) {
    suggestions.value = []
    return
  }
  searchTimer = setTimeout(async () => {
    // Trois clients au plus : ceux dont le numéro correspond le mieux
    suggestions.value = (await http.get('/recipients', { params: { search: term.slice(-8) } })).data.data.slice(0, 3)
  }, 250)
}

function pickRecipient(r) {
  Object.assign(form, {
    // Numéros affichés comme on les tape (sans l'indicatif)
    recipient_phone: (r.phone || '').replace(/^\+225/, '').replace(/(\d{2})(?=\d)/g, '$1 '),
    recipient_name: r.name || '',
    recipient_phone2: (r.phone2 || '').replace(/^\+225/, ''),
    delivery_zone_id: r.zone_id,
    delivery_address: joinAddress(r.address, r.landmark),
  })
  if (r.phone2) showMore.value = true
  suggestions.value = []
  checkDuplicates()
  folded.client = true
}

// Adresse et repère réunis en un seul champ
const joinAddress = (...parts) => parts.map((p) => (p || '').trim()).filter(Boolean).join(', ')

// Message collé (WhatsApp, SMS) : champs remplis, à vérifier étape par étape
const fromMessage = ref(false)
const zoneChoices = ref([])
const duplicates = ref([])

function applyParsed(data) {
  const set = (key, value) => { if (value !== undefined && value !== null && value !== '') form[key] = value }
  set('recipient_name', data.recipient_name)
  set('recipient_phone', (data.recipient_phone || '').replace(/^\+225/, '').replace(/\D/g, '').replace(/(\d{2})(?=\d)/g, '$1 '))
  set('recipient_phone2', (data.recipient_phone2 || '').replace(/^\+225/, ''))
  set('delivery_address', joinAddress(data.delivery_address, data.delivery_landmark))
  set('items_amount', data.items_amount)
  set('fee_payer', data.fee_payer)
  set('description', data.description)
  set('merchant_note', data.merchant_note)
  zoneChoices.value = data.zones || []
  // Commune la plus probable choisie, les autres proposées au-dessus du champ
  if (zoneChoices.value.length) form.delivery_zone_id = zoneChoices.value[0].id
  if (data.description || data.merchant_note || data.recipient_phone2) showMore.value = true
  fromMessage.value = true
  pasteOpen.value = false
  checkDuplicates()
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

// Même client ces dernières 24 h : risque de doublon
async function checkDuplicates() {
  duplicates.value = []
  if (form.recipient_phone.replace(/\D/g, '').length < 8) return
  try {
    duplicates.value = (await http.get('/orders/duplicates', { params: { recipient_phone: form.recipient_phone } })).data.data
  } catch {
    // Simple alerte : sans réponse, on n'affiche rien
  }
}

// Ce qui manque encore, rappelé en bas de la page
const SHORT = { pickup: 'le point de départ', phone: 'le numéro du client', zone: 'la commune', feePayer: 'qui paie la livraison', date: 'le jour de livraison' }
const stillMissing = computed(() => [0, 1, 2, 3]
  .flatMap((n) => problemsOf(n))
  .filter(([bad]) => bad)
  .map(([, key]) => SHORT[key] || 'les articles de l\'entrepôt'))

// Parties remplies repliées en une ligne quand on passe à la suite
const folded = reactive({ client: false, where: false, money: false })
const PARTS = [['client', 1], ['where', 2], ['money', 3]]
function enter(n) {
  PARTS.forEach(([key, i]) => {
    if (i < n && !problemsOf(i).some(([bad]) => bad)) folded[key] = true
  })
}

// Habitudes : qui paie et quand livrer, repris de la dernière course (modifiables)
const HABITS = 'jibiat.marchand.habitudes'
const habitsUsed = reactive({ feePayer: false, when: false })
function readHabits() {
  try {
    return JSON.parse(localStorage.getItem(HABITS) || '{}')
  } catch {
    return {}
  }
}
function saveHabits() {
  try {
    localStorage.setItem(HABITS, JSON.stringify({ fee_payer: form.fee_payer, when: ['today', 'tomorrow'].includes(when.value) ? when.value : null }))
  } catch {
    // Navigation privée : rien n'est gardé
  }
}
function applyHabits() {
  const h = readHabits()
  if (!form.fee_payer && ['recipient', 'merchant'].includes(h.fee_payer)) {
    form.fee_payer = h.fee_payer
    habitsUsed.feePayer = true
  }
  const option = deliveryOptions.value.find((o) => o.value === h.when)
  if (!when.value && option && !option.disabled) {
    when.value = h.when
    // Date posée tout de suite (le choix peut revenir à la même valeur juste après une remise à zéro)
    const today = day.value?.today || isoDay(0)
    form.delivery_scheduled_date = h.when === 'today' ? today : isoDay(1, today)
    habitsUsed.when = true
  }
}
watch(() => form.fee_payer, (v, old) => { if (old) habitsUsed.feePayer = false })
watch(when, (v, old) => { if (old) habitsUsed.when = false })

// Message copié : lu dans le presse-papiers puis analysé, sinon zone de collage
const clipText = ref('')
const parsing = ref(false)
const PHONE_RE = /(\+?\d[\d\s.-]{7,}\d)/

async function parseText(text) {
  parsing.value = true
  error.value = ''
  try {
    const { data } = await http.post('/orders/parse-message', { text })
    const found = Object.keys(data.data).filter((k) => k !== 'zones' || data.data.zones.length)
    if (!found.length) {
      error.value = 'Rien de reconnu dans ce message : remplissez la course à la main.'
      return
    }
    applyParsed(data.data)
    clipText.value = ''
  } catch (e) {
    error.value = apiErrorMessage(e)
  } finally {
    parsing.value = false
  }
}

async function readClipboard() {
  try {
    return ((await navigator.clipboard.readText()) || '').trim()
  } catch {
    return ''
  }
}

// Bouton « Coller » : le message copié est analysé directement, sinon la zone de collage s'ouvre
async function pasteFromClipboard() {
  const text = await readClipboard()
  if (text) await parseText(text)
  else pasteOpen.value = true
}

// À l'ouverture : message copié avec un numéro proposé, seulement si le téléphone l'autorise déjà sans demander
async function offerClipboard() {
  try {
    const status = await navigator.permissions?.query({ name: 'clipboard-read' })
    if (status?.state !== 'granted') return
    const text = await readClipboard()
    if (PHONE_RE.test(text)) clipText.value = text.slice(0, 500)
  } catch {
    // Navigateur sans cette autorisation : le bouton « Coller » reste disponible
  }
}

// Champs obligatoires de chaque étape
function problemsOf(n) {
  if (n === 0) return [[needsPickup.value && !oneOff.zone_id, 'pickup', 'Choisissez votre point de départ.']]
  if (n === 1) return [[form.recipient_phone.replace(/\D/g, '').length < 8, 'phone', 'Indiquez le numéro de téléphone du client.']]
  if (n === 2) return [[!form.delivery_zone_id, 'zone', 'Choisissez la commune ou le quartier de livraison.']]
  if (n === 3) {
    return [
      [source.value && !pickedItems.value.length, null, 'Choisissez les articles à prendre à l\'entrepôt.'],
      [!form.fee_payer, 'feePayer', 'Choisissez qui paie la livraison : le client ou vous.'],
      [!dateChosen.value, 'date', 'Choisissez quand livrer la course.'],
    ]
  }
  return []
}

function validate(n) {
  const problems = problemsOf(n)
  problems.forEach(([bad, key]) => { if (key) missing[key] = !!bad })
  const first = problems.find(([bad]) => bad)
  error.value = first ? first[2] : ''
  return !first
}

const pasteOpen = ref(route.query.coller === '1')
const phoneInput = ref(null)

// Champ touché remonté sous l'en-tête : le clavier et la liste des communes ont la place en dessous.
// La marge du bas s'agrandit le temps de la saisie pour que même les derniers champs puissent remonter.
const lifted = ref(false)
// Curseur placé tout seul à l'ouverture : la page reste en haut (bouton « Coller », message copié)
let quietFocus = false
function liftField(event) {
  const field = event.target
  if (quietFocus) {
    quietFocus = false
    return
  }
  if (!field.matches('input:not([type=checkbox]):not([type=radio]), textarea, select')) return
  lifted.value = true
  setTimeout(() => {
    const header = document.querySelector('header')?.offsetHeight || 56
    const label = field.id && document.querySelector(`label[for="${field.id}"]`)
    const top = (label || field).getBoundingClientRect().top
    window.scrollTo({ top: window.scrollY + top - header - 12, behavior: 'smooth' })
  }, 250)
}

// Numéro affiché par paires pendant la frappe : « 07 00 00 00 01 »
function onPhone(event) {
  const raw = event.target.value
  const digits = raw.replace(/\D/g, '')
  const formatted = raw.trim().startsWith('+') ? raw : digits.replace(/(\d{2})(?=\d)/g, '$1 ')
  form.recipient_phone = formatted
  event.target.value = formatted
  searchRecipients()
}

// Communes proposées en un toucher : celles du message, sinon celles des dernières courses
const recentZones = ref([])
const quickZones = computed(() => {
  const ids = zoneChoices.value.length ? zoneChoices.value.map((z) => z.id) : recentZones.value
  return ids.map((id) => zones.value.find((z) => z.id === id)).filter(Boolean).slice(0, 6)
})

// Prix de la livraison des lieux proposés, affichés à côté de chacun (même calcul que le tarif de la course)
const zoneFees = reactive({})
watch([quickZones, pickupZoneId], () => {
  if (needsPickup.value && !oneOff.zone_id) return
  quickZones.value.forEach(async (z) => {
    const key = `${z.id}-${pickupZoneId.value || ''}`
    if (zoneFees[`_${key}`]) return
    zoneFees[`_${key}`] = true
    try {
      const { data } = await http.post('/quotes', { delivery_zone_id: z.id, pickup_zone_id: pickupZoneId.value })
      zoneFees[z.id] = data.data.total
    } catch {
      // Sans prix : le lieu reste proposé
    }
  })
}, { immediate: true })

async function loadRecentZones() {
  try {
    const { data } = await http.get('/orders', { params: { per_page: 40 } })
    const counts = {}
    data.data.forEach((o) => { counts[o.delivery.zone_id] = (counts[o.delivery.zone_id] || 0) + 1 })
    recentZones.value = Object.keys(counts).sort((a, b) => counts[b] - counts[a]).map(Number)
  } catch {
    // Facultatif : la recherche de commune reste disponible
  }
}

// Premier essai d'envoi fait : ce qui manque peut s'afficher
const tried = ref(false)

async function submit() {
  tried.value = true
  error.value = ''
  suggestions.value = []
  // Champs obligatoires : le premier oublié est montré à l'écran
  const bad = [0, 1, 2, 3].find((n) => !validate(n))
  if (bad !== undefined) {
    const part = PARTS.find(([, i]) => i === bad)?.[0]
    if (part) folded[part] = false
    const target = { 0: 'pickup-field', 1: 'phone', 2: 'zone-field', 3: missing.feePayer ? 'fee-payer' : missing.date ? 'when-field' : 'amount' }[bad]
    setTimeout(() => document.getElementById(target)?.scrollIntoView({ behavior: 'smooth', block: 'center' }))
    return
  }
  saving.value = true
  try {
    const payload = Object.fromEntries(Object.entries(form).filter(([, v]) => v !== '' && v !== null))
    if (!selectedZone.value?.is_shipping) delete payload.shipping_city
    payload.recipient_phone = form.recipient_phone.replace(/[^\d+]/g, '')
    if (payload.recipient_phone2) payload.recipient_phone2 = payload.recipient_phone2.replace(/[^\d+]/g, '')
    payload.items_amount = form.items_amount || 0
    if (pickedItems.value.length) payload.items = pickedItems.value.map(({ name, ...line }) => line)
    if (reuse.value) payload.reuse_order_id = reuse.value.id
    else if (source.value) payload.pickup_hub_id = source.value
    // Autre lieu de ramassage pour cette course seulement
    // Premier point de départ : il devient le lieu habituel (enregistré avec la course)
    else if ((oneOff.on || needsPickup.value) && oneOff.zone_id) Object.assign(payload, { pickup_zone_id: oneOff.zone_id, pickup_address: oneOff.address || undefined })
    const firstPickup = needsPickup.value
    created.value = (await http.post('/orders', payload)).data.data
    if (firstPickup) loadHome()
    saveHabits()
    loadStock()
  } catch (e) {
    error.value = apiErrorMessage(e)
    const field = Object.keys(e.response?.data?.errors || {})[0] || ''
    if (field === 'fee_payer') missing.feePayer = true
    if (field === 'recipient_phone') missing.phone = true
    if (field === 'delivery_zone_id') missing.zone = true
    if (field === 'pickup_zone_id') missing.pickup = true
    window.scrollTo({ top: 0, behavior: 'smooth' })
  } finally {
    saving.value = false
  }
}

// Après l'envoi : même client avec un autre colis, ou un autre client ; les habitudes reviennent
function reset(sameClient = false) {
  const keep = sameClient
    ? { recipient_phone: form.recipient_phone, recipient_name: form.recipient_name, recipient_phone2: form.recipient_phone2, delivery_zone_id: form.delivery_zone_id, delivery_address: form.delivery_address }
    : {}
  Object.assign(form, blank(), keep)
  Object.keys(missing).forEach((key) => { missing[key] = false })
  tried.value = false
  showMore.value = false
  showStock.value = false
  created.value = null
  quote.value = null
  source.value = null
  // La course suivante repart du lieu de ramassage habituel
  resetOneOff()
  reuse.value = null
  dismissedMatch.value = null
  returningList.value = []
  Object.keys(picked).forEach((id) => delete picked[id])
  resetDate()
  fromMessage.value = false
  zoneChoices.value = []
  duplicates.value = []
  pasteOpen.value = false
  clipText.value = ''
  Object.assign(folded, { client: sameClient, where: sameClient, money: false })
  Object.assign(habitsUsed, { feePayer: false, when: false })
  applyHabits()
  if (sameClient) fetchQuote()
  window.scrollTo({ top: 0 })
}

// Champ oublié corrigé : plus de cadre rouge, et le message disparaît quand tout est rempli
watch(() => oneOff.zone_id, (value) => { if (value) missing.pickup = false })
watch(() => form.fee_payer, (value) => { if (value) missing.feePayer = false })
watch(() => form.delivery_zone_id, (value) => { if (value) missing.zone = false })
watch(() => form.recipient_phone, (value) => { if (value.replace(/\D/g, '').length >= 8) missing.phone = false })
watch(() => form.delivery_scheduled_date, (value) => { if (value) missing.date = false })
watch(missing, (value) => { if (!Object.values(value).some(Boolean)) error.value = '' })

async function loadStock() {
  const [p, h] = await Promise.all([
    http.get('/products', { params: { per_page: 200 } }).catch(() => null),
    http.get('/hubs').catch(() => null),
  ])
  products.value = p?.data.data || []
  hubs.value = h?.data.data || []
}

function loadHome() {
  return http.get('/merchant/pickup-location').then(({ data }) => { home.value = data.data }).catch(() => {})
}

onMounted(async () => {
  loadHome()
  loadDeliveryDay().then(applyHabits)
  loadRecentZones()
  // « Coller un message » du menu : le message copié est analysé tout de suite s'il y en a un
  if (pasteOpen.value) {
    const text = await readClipboard()
    if (text) {
      pasteOpen.value = false
      parseText(text)
    }
  } else {
    quietFocus = true
    phoneInput.value?.focus()
    offerClipboard()
  }
  zones.value = (await http.get('/zones')).data.data
  loadStock()
})
</script>
