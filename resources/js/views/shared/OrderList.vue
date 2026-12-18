<template>
  <div class="space-y-5">
    <!-- En-tête : titre, jour affiché, état de la journée, actions -->
    <div class="flex flex-wrap items-center gap-x-4 gap-y-3">
      <h1 class="text-xl font-bold">Courses</h1>

      <!-- Jour affiché : aujourd'hui par défaut (retards à part), gardé d'un onglet à l'autre -->
      <div v-if="isStaff" class="flex w-full flex-wrap items-center gap-2 md:w-auto" role="group" aria-label="Jour affiché">
        <div class="flex w-full max-w-full gap-0.5 overflow-x-auto rounded-[10px] bg-slate-200 p-[3px] no-scrollbar md:inline-flex md:w-auto">
          <button
            v-for="d in DAY_CHOICES" :key="d.label" type="button"
            :class="['min-h-11 flex-1 whitespace-nowrap rounded-lg px-2 text-sm md:min-h-9 md:flex-none md:px-3', filters.day === d.value ? 'bg-white font-semibold text-texte shadow-sm' : 'font-medium text-neutre hover:text-texte']"
            :aria-pressed="filters.day === d.value" :title="d.value ? 'Courses prévues ce jour' : null"
            @click="setDay(d.value)"
          >
            {{ d.label }}<span v-if="d.count" class="tabular-nums"> · {{ d.count }}</span>
          </button>
        </div>
        <input
          type="date" :class="['input w-auto md:min-h-9 md:py-1', otherDay ? 'font-semibold' : '']"
          :value="otherDay" aria-label="Autre jour" title="Autre jour"
          @change="$event.target.value && setDay($event.target.value)"
        >
      </div>

      <DeliveryDayBar v-if="isStaff && auth.can('orders.dispatch')" @changed="load(1); dispatchCounts.fetchCounts().catch(() => {})" />

      <div class="ml-auto flex items-center gap-2">
        <SettingsShortcut v-if="isStaff" compact :blocks="courseBlocks" title="Courses" intro="S'applique à toutes les nouvelles courses de l'entreprise." more="/admin/automatisation" />
        <RouterLink v-if="auth.can('orders.create')" :to="`${auth.homeRoute}/courses/import`" class="btn-secondary"><Icone nom="importer" /> Importer</RouterLink>
        <RouterLink v-if="auth.can('orders.create')" :to="`${auth.homeRoute}/courses/nouvelle`" :class="['btn-primary', isStaff ? 'hidden 2xl:inline-flex' : '']"><Icone nom="ajouter" /> Nouvelle course</RouterLink>
      </div>
    </div>

    <!-- Courses, Activité des livreurs, Retours marchands, Courses en retard -->
    <CoursesTabs v-if="isStaff && isDispatch" />

    <!-- Réglages manquants pour l'assignation automatique : bandeau d'action -->
    <AutoAssignBanner v-if="isStaff" />

    <!-- Point du jour : livrées, recette, encaissé, à reverser, dans une seule carte -->
    <DayPoint v-if="isStaff && isDispatch" compact :day="filters.day" @delivered="showDelivered" />

    <!-- Liste : étapes du colis, recherche, courses ; une seule carte sur ordinateur -->
    <section class="space-y-3 md:card md:space-y-0 md:overflow-hidden" aria-label="Liste des courses">
      <template v-if="isStaff">
        <!-- Ordinateur : une rangée d'étapes ; chacune donne son total et ce qui demande une action -->
        <div class="hidden border-b border-bordure md:flex" role="group" aria-label="Étapes des courses">
          <button
            v-for="st in stageTabs" :key="st.key" type="button"
            :class="['min-w-0 flex-1 border-r border-bordure px-6 py-3.5 text-left last:border-r-0', st.active ? 'bg-fond-discret shadow-[inset_0_-3px_0_var(--admin-color,#0f172a)]' : 'hover:bg-fond-discret']"
            :aria-pressed="st.active" @click="selectStage(st)"
          >
            <span class="block truncate text-sm font-semibold text-texte-secondaire">{{ st.label }}</span>
            <span class="flex flex-wrap items-baseline gap-x-2.5">
              <span v-if="isDispatch" class="text-2xl font-bold tabular-nums">{{ st.count ?? '—' }}</span>
              <span v-if="st.action" class="inline-flex items-center gap-1.5 text-xs font-semibold text-critique"><span class="h-2 w-2 rounded-full bg-critique-plein" aria-hidden="true" />{{ st.action }}</span>
            </span>
          </button>
        </div>
        <!-- Téléphone : les mêmes étapes en pastilles qui défilent -->
        <div class="relative -mx-4 flex gap-2 overflow-x-auto px-4 no-scrollbar md:hidden" role="group" aria-label="Étapes des courses">
          <button
            v-for="st in stageTabs" :key="st.key" type="button"
            :class="['inline-flex min-h-11 shrink-0 items-center gap-2 whitespace-nowrap rounded-full px-4 text-base font-semibold', st.active ? 'bg-[var(--admin-color,#0f172a)] text-white' : 'border border-bordure-champ bg-white text-texte']"
            :aria-pressed="st.active" @click="selectStage(st)"
          >
            <span v-if="st.action && !st.active" class="h-2 w-2 rounded-full bg-critique-plein" aria-hidden="true" /><span v-if="st.action" class="sr-only">{{ st.action }} : </span>
            {{ st.shortLabel }}<span v-if="isDispatch && st.count !== null" class="tabular-nums">{{ st.count }}</span>
          </button>
        </div>

        <!-- Détail de l'étape choisie : ses états, en pastilles -->
        <div v-if="subQueues.length || offTabQueue" class="flex flex-wrap items-center gap-2 border-bordure md:border-b md:bg-fond-discret md:px-6 md:py-3" role="group" aria-label="Détail de l'étape">
          <button
            v-for="q in subQueues" :key="q.value" type="button"
            :class="['inline-flex min-h-11 items-center gap-2 rounded-full border px-3.5 text-sm font-medium md:min-h-9', subClass(q), filters.queue === q.value ? 'ring-2 ring-[var(--admin-color,#0f172a)] ring-offset-1' : '']"
            :aria-pressed="filters.queue === q.value" :title="q.hint" @click="setQueue(q.value)"
          >
            {{ q.label }}<b v-if="isDispatch" class="font-bold tabular-nums">{{ q.count }}</b>
            <span v-if="q.late" class="font-semibold text-critique">· {{ q.late }} {{ q.late > 1 ? 'attendent' : 'attend' }} trop</span>
          </button>
          <!-- File ouverte par un lien (poste de pilotage, alerte) : on la nomme, un clic la quitte -->
          <button v-if="offTabQueue" type="button" class="inline-flex min-h-11 items-center gap-2 rounded-full border border-info-bordure bg-info-fond px-3.5 text-sm font-medium text-info md:min-h-9" :title="`Quitter la file « ${offTabQueue.label} »`" @click="setQueue('')">
            {{ offTabQueue.label }} <Icone nom="fermer" taille="petite" /><span class="sr-only">Quitter cette file</span>
          </button>
        </div>
      </template>

      <!-- Sans ramasseur : en liste ou regroupés par client et adresse -->
      <div v-if="filters.queue === 'pickup_unassigned' && isDispatch" class="flex flex-wrap items-center gap-3 text-sm md:px-6 md:pt-4">
        <div role="group" aria-label="Affichage" class="inline-flex gap-0.5 rounded-[10px] bg-slate-200 p-[3px]">
          <button
            v-for="v in [{ value: 'liste', label: 'Liste' }, { value: 'client', label: 'Par client' }]" :key="v.value" type="button"
            :class="['min-h-11 rounded-lg px-4 md:min-h-9', view === v.value ? 'bg-white font-semibold text-texte shadow-sm' : 'font-medium text-neutre hover:text-texte']"
            :aria-pressed="view === v.value" @click="setView(v.value)"
          >{{ v.label }}</button>
        </div>
        <span class="text-texte-secondaire">{{ view === 'client' ? 'un lot par client et adresse, à assigner d\'un coup' : 'de la plus ancienne attente à la plus récente' }}</span>
      </div>

      <!-- Sans livreur : ramassage, livraison ou les deux ; de la plus ancienne attente à la plus récente -->
      <div v-if="filters.queue === 'unassigned'" class="flex flex-wrap items-center gap-2 text-sm md:px-6 md:pt-4">
        <span class="text-texte-secondaire">Afficher :</span>
        <button
          v-for="a in AWAITING" :key="a.value" type="button"
          :class="['min-h-9 rounded-full px-3 ring-1', filters.awaiting === a.value ? 'bg-slate-900 text-white ring-slate-900' : 'bg-white ring-bordure-champ']"
          :aria-pressed="filters.awaiting === a.value" @click="setAwaiting(a.value)"
        >
          {{ a.label }}
        </button>
        <span class="text-texte-secondaire">· de la plus ancienne attente à la plus récente</span>
      </div>

      <!-- Ramassages regroupés par client -->
      <div v-if="byClient" class="space-y-3 md:p-6">
        <p v-if="laterCount || filters.include_later" class="rounded-lg border border-attention-bordure bg-attention-fond px-3 py-2 text-sm text-attention">
          <template v-if="!filters.include_later">+ {{ laterCount }} {{ LATER_QUEUES[filters.queue] }} pour une livraison après le {{ date(filters.day) }} · <button type="button" class="font-semibold underline" @click="toggleLater">Afficher</button></template>
          <template v-else>Courses prévues plus tard affichées (étiquette « plus tard ») · <button type="button" class="font-semibold underline" @click="toggleLater">Masquer</button></template>
        </p>
        <PickupGroupsPanel :couriers="couriers" :day="filters.day" :include-later="filters.include_later" @assigned="dispatchCounts.fetchCounts().catch(() => {})" />
      </div>

      <template v-else>
        <!-- Recherche ; les filtres (statut, marchand, période) s'ouvrent à la demande -->
        <div class="flex flex-wrap items-center gap-2 md:gap-3 md:px-6 md:py-4">
          <label class="flex min-h-11 min-w-0 flex-1 items-center gap-2 rounded-lg border border-bordure-champ bg-white px-3 text-texte-secondaire focus-within:border-focus focus-within:ring-2 focus-within:ring-focus/30 md:min-h-10 md:max-w-md">
            <Icone nom="chercher" />
            <span class="sr-only">Rechercher une course</span>
            <input v-model="filters.search" type="search" class="min-w-0 flex-1 bg-transparent text-sm text-texte placeholder:text-texte-indice focus:outline-none" :placeholder="isStaff ? 'Code, téléphone, nom, référence' : 'Code, téléphone, nom'" @input="debouncedLoad">
          </label>
          <button type="button" :class="['btn-secondary min-h-11 shrink-0 md:min-h-10', activeFilters ? 'ring-2 ring-slate-900' : '']" :aria-expanded="filtersShown" @click="toggleFilters">
            <Icone nom="filtres" /> Filtres<span v-if="activeFilters" class="tabular-nums">({{ activeFilters }})</span>
          </button>
          <!-- Cas à régler, toutes dates : une pastille seulement quand il y en a -->
          <div v-if="isStaff && exceptionCards.length" class="flex flex-wrap items-center gap-2 md:ml-auto">
            <button
              v-for="e in exceptionCards" :key="e.value" type="button"
              :class="['inline-flex min-h-11 items-center gap-2 rounded-full border px-3 text-sm font-medium md:min-h-9', e.class, filters.queue === e.value ? 'ring-2 ring-slate-900 ring-offset-1' : '']"
              :aria-pressed="filters.queue === e.value" :title="e.hint"
              @click="setQueue(filters.queue === e.value ? '' : e.value)"
            >
              <Icone :nom="e.icon" taille="petite" /> {{ e.count }} {{ e.count > 1 ? e.plural : e.label }}
            </button>
          </div>
        </div>

        <!-- Ordinateur : filtres dépliés sous la recherche -->
        <div v-if="filtersShown" :class="['hidden gap-2 border-t border-bordure bg-fond-discret px-6 py-3 md:grid', isStaff ? 'md:grid-cols-[1.2fr_1.2fr_1fr_1fr_1fr_auto]' : 'md:grid-cols-[1.2fr_1fr_1fr_auto]']">
          <select v-model="filters.status" class="input" aria-label="Statut" @change="load(1)">
            <option value="">Tous les statuts</option>
            <option v-for="(label, value) in STATUS_LABELS" :key="value" :value="value">{{ label }}</option>
            <option value="delivered_late">Livrées en retard (après la 1re date prévue)</option>
          </select>
          <SearchSelect
            v-if="isStaff" v-model="filters.merchant_id" placeholder="Tous les marchands" aria-label="E-commerçant" @change="load(1)"
            :options="merchants.map((m) => ({ value: String(m.id), label: m.business_name, search: m.phone }))"
          />
          <!-- Dates : jour de livraison prévu (par défaut) ou jour de création ; l'e-commerçant voit toujours le jour de livraison -->
          <select v-if="isStaff" v-model="filters.date_basis" class="input" aria-label="Dates selon" title="Dates : jour de livraison prévu ou jour de création" @change="filters.from || filters.to ? onPeriod() : null">
            <option value="delivery">Période selon la livraison</option>
            <option value="created">Période selon la création</option>
          </select>
          <input v-model="filters.from" type="date" class="input" :aria-label="filters.date_basis === 'created' ? 'Créées à partir du' : 'À livrer à partir du'" :title="filters.date_basis === 'created' ? 'Créées à partir du' : 'À livrer à partir du'" @change="onPeriod">
          <input v-model="filters.to" type="date" class="input" :aria-label="filters.date_basis === 'created' ? 'Créées jusqu\'au' : 'À livrer jusqu\'au'" :title="filters.date_basis === 'created' ? 'Créées jusqu\'au' : 'À livrer jusqu\'au'" @change="onPeriod">
          <button type="button" class="btn-secondary" :disabled="!activeFilters" @click="clearFilters">Effacer</button>
        </div>

        <!-- Téléphone : les mêmes filtres dans un panneau -->
        <BottomSheet :open="filtersOpen" title="Filtres" @close="filtersOpen = false">
          <div class="space-y-3">
            <div>
              <label class="label" for="f-status">Statut</label>
              <select id="f-status" v-model="filters.status" class="input" @change="load(1)">
                <option value="">Tous les statuts</option>
                <option v-for="(label, value) in STATUS_LABELS" :key="value" :value="value">{{ label }}</option>
                <option value="delivered_late">Livrées en retard (après la 1re date prévue)</option>
              </select>
            </div>
            <div v-if="isStaff">
              <label class="label" for="f-merchant">Marchand</label>
              <SearchSelect
                id="f-merchant" v-model="filters.merchant_id" placeholder="Tous les marchands" @change="load(1)"
                :options="merchants.map((m) => ({ value: String(m.id), label: m.business_name, search: m.phone }))"
              />
            </div>
            <div>
              <p class="label">Période <span class="font-normal text-slate-600">(remplace le jour)</span></p>
              <select v-if="isStaff" v-model="filters.date_basis" class="input mb-2" aria-label="Dates selon" @change="filters.from || filters.to ? onPeriod() : null">
                <option value="delivery">Selon la livraison</option>
                <option value="created">Selon la création</option>
              </select>
              <div class="grid grid-cols-2 gap-2">
                <input v-model="filters.from" type="date" class="input" aria-label="Du" @change="onPeriod">
                <input v-model="filters.to" type="date" class="input" aria-label="Au" @change="onPeriod">
              </div>
            </div>
            <div class="flex gap-2 pt-2">
              <button type="button" class="btn-secondary flex-1" @click="clearFilters">Effacer</button>
              <button type="button" class="btn-primary flex-1" @click="filtersOpen = false">Voir les courses</button>
            </div>
          </div>
        </BottomSheet>

        <!-- Jour choisi : courses prévues plus tard hors de la file, à ajouter pour un ramassage en avance -->
        <p v-if="laterCount || (filters.include_later && LATER_QUEUES[filters.queue])" class="rounded-lg border border-attention-bordure bg-attention-fond px-3 py-2 text-sm text-attention md:mx-6 md:mb-4">
          <template v-if="!filters.include_later">
            + {{ laterCount }} {{ LATER_QUEUES[filters.queue] }} pour une livraison après le {{ date(filters.day) }}
            · <button type="button" class="font-semibold underline" @click="toggleLater">Afficher</button>
          </template>
          <template v-else>
            Courses prévues plus tard affichées (étiquette « plus tard »)
            · <button type="button" class="font-semibold underline" @click="toggleLater">Masquer</button>
          </template>
        </p>
        <p v-else-if="filters.day && ['change_requests', 'code_to_verify'].includes(filters.queue)" class="text-sm text-texte-secondaire md:px-6 md:pb-4">
          Cette file montre toutes les dates : chaque cas reste visible jusqu'à ce qu'il soit réglé.
        </p>

        <p v-if="filters.courier_id" class="text-sm md:px-6 md:pb-4">
          Filtré sur un livreur · <button class="font-medium text-lien hover:underline" @click="filters.courier_id = ''; load(1)">retirer le filtre</button>
        </p>

        <!-- Actions groupées : validation, assignation -->
        <!-- Téléphone : barre fixée au-dessus des onglets, toujours à portée de pouce -->
        <div v-if="isStaff && selected.length" class="card fixed inset-x-2 bottom-16 z-30 flex flex-wrap items-center gap-2 border-info-bordure bg-info-fond p-3 shadow-lg md:static md:rounded-none md:border-x-0 md:border-b-0 md:px-6 md:shadow-none">
          <span class="text-sm font-semibold">{{ selected.length }} sélectionnée{{ selected.length > 1 ? 's' : '' }}</span>
          <template v-if="auth.can('orders.dispatch') && pendingSelected.length">
            <button class="btn-success" :disabled="confirming" @click="bulkConfirm">
              {{ confirming ? 'Validation…' : `Valider (${pendingSelected.length})` }}
            </button>
            <span class="mx-1 h-6 w-px bg-info-bordure" aria-hidden="true" />
          </template>
          <select v-model="bulk.type" class="input w-auto" aria-label="Mission à assigner">
            <option v-if="filters.queue === 'unassigned'" value="auto">Selon la course (ramassage ou livraison)</option>
            <option value="pickup">Ramassage</option>
            <option value="delivery">Livraison</option>
            <option value="return">Retour</option>
          </select>
          <SearchSelect
            v-model="bulk.courier_id" input-class="input w-auto min-w-[14rem]" placeholder="Livreur…" :allow-empty="false" :empty-value="null" aria-label="Livreur"
            :options="couriers.map((c) => ({ value: c.id, label: c.name, hint: `${c.active_assignments_count} en cours${c.is_available ? '' : ' · indisponible'}${(c.vehicle_warnings || []).some((w) => w.level === 'alert') ? ' · alerte : ' + c.vehicle_warnings.filter((w) => w.level === 'alert').map((w) => w.text).join(', ') : ''}`, search: c.phone }))"
          />
          <button class="btn-primary" :disabled="!bulk.courier_id || assigning" @click="bulkAssign">Assigner</button>
          <button v-if="auth.can('orders.dispatch') && withCourierSelected.length" class="btn-secondary text-critique" :disabled="assigning" @click="bulkUnassign">
            Retirer le livreur ({{ withCourierSelected.length }})
          </button>
          <button class="btn-secondary" title="Imprimer les étiquettes des courses sélectionnées" @click="printLabels(selected)"><Icone nom="imprimer" /> Étiquettes</button>
          <button class="btn-secondary" @click="selected = []">Annuler</button>
        </div>

        <!-- Téléphone : une carte par course, l'essentiel en trois lignes -->
        <div class="space-y-2.5 md:hidden">
          <p v-if="loading" class="card p-6 text-center text-texte-secondaire">Chargement…</p>
          <p v-else-if="!orders.length" class="card p-6 text-center text-texte-secondaire">Aucune course.</p>
          <article
            v-for="o in orders"
            v-else
            :key="o.id"
            :class="['card cursor-pointer space-y-2 px-4 py-3.5', highlighted === o.id ? 'bg-yellow-50' : o.awaiting_courier?.late || returnPending(o) ? 'border-critique-bordure' : '']"
            @click="open(o)"
          >
            <div class="flex items-start gap-3">
              <label v-if="isStaff" class="tap -m-2 grid h-10 w-10 shrink-0 place-items-center" @click.stop>
                <input v-model="selected" type="checkbox" class="h-[18px] w-[18px]" :value="o.id" :aria-label="`Sélectionner ${o.tracking_code}`">
              </label>
              <div class="min-w-0 flex-1">
                <div class="flex items-baseline justify-between gap-2 text-base font-semibold">
                  <span class="truncate">{{ o.recipient.name || o.recipient.phone || '—' }}</span>
                  <span class="whitespace-nowrap tabular-nums">{{ money(o.amounts.cod_amount) }}</span>
                </div>
                <p class="text-sm text-texte-secondaire">
                  <template v-if="!isStaff">{{ o.tracking_code }} · </template>{{ o.pickup.zone_name }} → {{ o.delivery.zone_name }}<template v-if="isStaff && o.merchant"> · {{ o.merchant.business_name }}</template>
                </p>
              </div>
            </div>
            <div class="flex items-end justify-between gap-2">
              <OrderStatusCell :order="o" :late="isLate(o)" :late-day="deliveryDay(o)" @decide="deciding = $event" />
              <button
                v-if="canEdit(o) && !(o.pending_change && isDispatch)" type="button"
                class="tap grid h-10 w-10 shrink-0 place-items-center rounded-lg border border-bordure-champ bg-white"
                :title="o.edit_scope === 'all' ? 'Modifier la course' : 'Modifier la livraison (colis déjà récupéré)'" :aria-label="`Modifier ${o.tracking_code}`"
                @click.stop="editing = o"
              ><Icone nom="modifier" taille="petite" /></button>
            </div>
            <CourierCell v-if="o.pickup_courier || o.delivery_courier || o.held_by || (isDispatch && o.awaiting_courier)" :order="o" :couriers="couriers" :can-dispatch="isDispatch" class="text-slate-700" @updated="replaceOrder" />
            <p v-if="showDate" class="text-sm text-texte-secondaire">Livraison {{ date(o.delivery.scheduled_date || o.created_at) }} · créée {{ dateTime(o.created_at) }}</p>
            <div v-if="o.pending_change && isDispatch" class="flex flex-wrap items-center gap-2" @click.stop>
              <span class="min-w-0 flex-1 text-sm text-attention">Modification demandée : {{ changeSummary(o) }}</span>
              <button class="btn-primary" @click="decideChange(o, 'approve')">Valider</button>
              <button class="btn-secondary" @click="decideChange(o, 'refuse')">Refuser</button>
            </div>
          </article>
        </div>

        <!-- Ordinateur : le tableau, l'e-commerçant sous le code, la date seulement hors d'un jour choisi -->
        <div class="relative hidden overflow-x-auto border-t border-bordure md:block">
          <table class="w-full text-sm">
            <thead class="bg-fond-discret text-left text-xs font-medium text-texte-secondaire">
              <tr>
                <th v-if="isStaff" class="w-10 py-2.5 pl-6 pr-0"><input type="checkbox" class="h-[18px] w-[18px]" :checked="allSelected" aria-label="Tout sélectionner" @change="toggleAll"></th>
                <th :class="['px-3 py-2.5 font-medium', isStaff ? '' : 'pl-6']">Course</th>
                <th class="px-3 py-2.5 font-medium">Destinataire</th>
                <th class="px-3 py-2.5 font-medium">Trajet</th>
                <th class="px-3 py-2.5 font-medium">État</th>
                <th class="px-3 py-2.5 font-medium">Livreur</th>
                <th class="px-3 py-2.5 text-right font-medium">À encaisser</th>
                <th v-if="showDate && !isStaff" class="px-3 py-2.5 font-medium">Livraison · création</th>
                <th class="w-12 py-2.5 pl-0 pr-6"><span class="sr-only">Modifier</span></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-bordure">
              <tr v-if="loading"><td colspan="9" class="p-8 text-center text-texte-secondaire">Chargement…</td></tr>
              <tr v-else-if="!orders.length"><td colspan="9" class="p-8 text-center text-texte-secondaire">Aucune course.</td></tr>
              <tr
                v-for="o in orders"
                v-else
                :key="o.id"
                :class="['group cursor-pointer hover:bg-fond-discret', highlighted === o.id ? 'bg-yellow-50' : o.awaiting_courier?.late ? 'bg-critique-fond/60' : returnPending(o) ? 'bg-critique-fond/60 shadow-[inset_4px_0_0_#dc2626]' : '']"
                @click="open(o)"
              >
                <td v-if="isStaff" class="py-3 pl-6 pr-0" @click.stop><input v-model="selected" type="checkbox" class="h-[18px] w-[18px]" :value="o.id" :aria-label="`Sélectionner ${o.tracking_code}`"></td>
                <td :class="['px-3 py-3', isStaff ? '' : 'pl-6']" :title="`Créée le ${dateTime(o.created_at)}`">
                  <div class="whitespace-nowrap font-medium tabular-nums">{{ o.tracking_code }}<span v-if="o.legacy_id" class="ml-1 rounded-full bg-info-fond px-1.5 py-0.5 text-xs font-semibold text-info" :title="`Reprise de l'ancienne application, n° ${o.legacy_id}`">anc. {{ o.legacy_id }}</span></div>
                  <div v-if="isStaff" class="text-texte-secondaire">{{ o.merchant?.business_name }}</div>
                  <div v-if="isStaff && showDate" :class="['whitespace-nowrap text-texte-secondaire', canEdit(o) && 'editable-cell']" :title="canEdit(o) ? 'Modifier le jour de livraison' : `Créée le ${dateTime(o.created_at)}`" @click="canEdit(o) && editField(o, 'date', $event)">Livraison {{ date(o.delivery.scheduled_date || o.created_at) }}</div>
                </td>
                <td :class="['px-3 py-3', canEdit(o) && 'editable-cell']" :title="canEdit(o) ? 'Modifier le client' : null" @click="editField(o, 'recipient', $event)">
                  <div>{{ o.recipient.name || '—' }}</div>
                  <div class="whitespace-nowrap text-texte-secondaire">{{ o.recipient.phone }}</div>
                </td>
                <td :class="['px-3 py-3', canEdit(o) && 'editable-cell']" :title="canEdit(o) ? 'Modifier la commune de livraison' : null" @click="editField(o, 'zone', $event)">{{ o.pickup.zone_name }} → {{ o.delivery.zone_name }}</td>
                <td class="px-3 py-3">
                  <OrderStatusCell :order="o" :late="isLate(o)" :late-day="deliveryDay(o)" @decide="deciding = $event" />
                </td>
                <td class="px-3 py-3" @click.stop>
                  <CourierCell :order="o" :couriers="couriers" :can-dispatch="isDispatch" @updated="replaceOrder" />
                </td>
                <td :class="['whitespace-nowrap px-3 py-3 text-right font-semibold tabular-nums', canEdit(o) && o.edit_scope === 'all' && 'editable-cell']" :title="canEdit(o) && o.edit_scope === 'all' ? 'Modifier le montant' : null" @click="o.edit_scope === 'all' ? editField(o, 'amount', $event) : null">{{ money(o.amounts.cod_amount) }}</td>
                <td v-if="showDate && !isStaff" :class="['whitespace-nowrap px-3 py-3', canEdit(o) && 'editable-cell']" :title="canEdit(o) ? 'Modifier le jour de livraison' : null" @click="editField(o, 'date', $event)">
                  <!-- Jour de livraison : la date prévue, sinon le jour de création -->
                  <div class="font-medium">{{ date(o.delivery.scheduled_date || o.created_at) }}</div>
                  <div class="text-xs text-texte-secondaire">créée {{ dateTime(o.created_at) }}</div>
                </td>
                <td class="whitespace-nowrap py-3 pl-0 pr-6 text-right" @click.stop>
                  <!-- Modification de l'e-commerçant à valider -->
                  <template v-if="o.pending_change && isDispatch">
                    <button class="btn-primary !min-h-8 !px-2 !py-1 text-xs" :title="changeSummary(o)" @click="decideChange(o, 'approve')">Valider</button>
                    <button class="btn-secondary ml-1 !min-h-8 !px-2 !py-1 text-xs" @click="decideChange(o, 'refuse')">Refuser</button>
                  </template>
                  <!-- Crayon : discret, visible au survol de la ligne, au clavier et sur écran tactile -->
                  <button
                    v-else-if="canEdit(o)" type="button"
                    class="inline-grid h-8 w-8 place-items-center rounded-lg border border-bordure-champ bg-white opacity-0 hover:bg-slate-900 hover:text-white focus-visible:opacity-100 group-hover:opacity-100 [@media(hover:none)]:opacity-100"
                    :title="o.edit_scope === 'all' ? 'Modifier la course' : 'Modifier la livraison (colis déjà récupéré)'" :aria-label="`Modifier ${o.tracking_code}`"
                    @click="editing = o"
                  ><Icone nom="modifier" taille="petite" /></button>
                  <span v-else-if="o.status === 'out_for_delivery'" class="text-texte-secondaire" title="Le livreur est en route vers le client : plus modifiable"><Icone nom="verrou" taille="petite" class="inline" /><span class="sr-only">En route vers le client, plus modifiable</span></span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="md:border-t md:border-bordure md:px-6 md:py-3">
          <Pagination :meta="meta" @change="load" />
        </div>
      </template>
    </section>

    <OrderEditModal :open="!!editing" :order="editing" :focus="editFocus" @close="editing = null; editFocus = null" @saved="replaceOrder" />
    <OrderDecision :open="!!deciding" :order="deciding" :couriers="couriers" @close="deciding = null" @decided="decided" />
  </div>
</template>

<script setup>
import SearchSelect from '../../components/SearchSelect.vue'
import SettingsShortcut from '../../components/settings/SettingsShortcut.vue'
import { computed, onMounted, onUnmounted, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http, { apiErrorMessage } from '../../bootstrap/axios'
import OrderStatusCell from '../../components/OrderStatusCell.vue'
import BottomSheet from '../../components/mobile/BottomSheet.vue'
import Pagination from '../../components/Pagination.vue'
import OrderDecision from '../../components/OrderDecision.vue'
import OrderEditModal from '../../components/OrderEditModal.vue'
import CourierCell from '../../components/CourierCell.vue'
import PickupGroupsPanel from '../../components/PickupGroupsPanel.vue'
import DeliveryDayBar from '../../components/DeliveryDayBar.vue'
import DayPoint from '../../components/DayPoint.vue'
import AutoAssignBanner from '../../components/AutoAssignBanner.vue'
import { useAuthStore } from '../../stores/auth'
import { useToastStore } from '../../stores/toasts'
import { useDispatchCountStore } from '../../stores/dispatchCounts'
import { orderListChanges, lastOrderChange } from '../../composables/useRealtime'
import { date, dateTime, money, STATUS_LABELS } from '../../utils/format'
import { confirmDialog, promptDialog } from '../../composables/useDialog'
import Icone from '../../components/ui/Icone.vue'
import CoursesTabs from '../../components/CoursesTabs.vue'

const auth = useAuthStore()
const toasts = useToastStore()
const router = useRouter()
const route = useRoute()

const isStaff = computed(() => !auth.user?.merchant_id)
// Modifications des e-commerçants : sans espace e-commerçant, Jibiat Marchand n'y passe pas, le réglage est caché
const courseBlocks = computed(() => ['validation', ...(auth.merchantSpace ? ['editApproval'] : []), 'day', 'autoPickup', 'autoDelivery'])

const isoDay = (d) => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10)
const todayIso = isoDay(new Date())
const tomorrowIso = isoDay(new Date(Date.now() + 86400000))
// Jour de livraison : la date prévue, sinon le jour de création
const deliveryDay = (o) => (o.delivery.scheduled_date || o.created_at || '').slice(0, 10)
const FINAL = ['delivered', 'cancelled', 'rejected', 'returned', 'lost', 'reassigned']
// Jour affiché par l'agence : aujourd'hui par défaut, « all » dans l'adresse pour toutes les dates
const initialDay = () => {
  if (!auth.user || auth.user.merchant_id) return ''
  const q = route.query.day
  if (q === 'all') return ''
  return /^\d{4}-\d{2}-\d{2}$/.test(q || '') ? q : todayIso
}
// Files de travail (limitées au jour) ; on peut y ajouter les courses prévues plus tard
const WORK_QUEUES = ['to_pickup', 'to_prepare', 'to_deliver', 'unassigned', 'pickup_unassigned', 'delivery_unassigned', 'delivery_assigned', 'on_the_way', 'delivered']
const LATER_QUEUES = { to_pickup: 'à ramasser', to_prepare: 'à préparer', unassigned: 'à ramasser', pickup_unassigned: 'à ramasser' }

// Onglets par étape, dans l'ordre du parcours du colis : validation, ramassage, livraison, retours ; « Toutes » en dernier
const queues = [
  { value: 'to_confirm', label: 'À valider', group: 'Validation' },
  { value: 'pickup_unassigned', label: 'Sans ramasseur', group: 'Ramassage' },
  { value: 'to_pickup', label: 'Ramassage en cours', group: 'Ramassage' },
  // Commandes stockées à l'entrepôt de l'entreprise : préparées au lieu d'être ramassées
  { value: 'to_prepare', label: 'À préparer', group: 'Ramassage' },
  { value: 'delivery_unassigned', label: 'Sans livreur', group: 'Livraison' },
  { value: 'delivery_assigned', label: 'Livraison assignée', group: 'Livraison' },
  { value: 'on_the_way', label: 'En chemin', group: 'Livraison' },
  { value: 'delivered', label: 'Livrées', group: 'Livraison' },
  { value: 'failed', label: 'Échecs', group: 'Livraison' },
  // Retours demandés par les e-commerçants
  { value: 'to_return', label: 'À retourner', group: 'Retours' },
  { value: '', label: 'Toutes', group: 'Retours' },
  // Files hors onglets : cartes « à régler » et liens directs ; « late » = attente de livreur trop longue
  { value: 'unassigned', label: 'Sans ramasseur ni livreur' },
  { value: 'late', label: 'Attente trop longue' },
  { value: 'to_deliver', label: 'À livrer' },
  { value: 'to_decide', label: 'À décider' },
  { value: 'scheduled', label: 'Prévues plus tard' },
  { value: 'incidents', label: 'Incidents' },
  { value: 'code_to_verify', label: 'Codes à vérifier' },
  { value: 'change_requests', label: 'Modifications à valider' },
]

// Étapes du colis (cases au-dessus de la liste) : dans l'ordre du parcours, chacune avec ses états ; « action » : rouge quand il y en a
const STAGES = [
  { key: 'validation', label: 'Validation', items: [{ value: 'to_confirm', label: 'À valider', action: true }] },
  { key: 'pickup', label: 'Ramassage', items: [
    { value: 'pickup_unassigned', label: 'À assigner', hint: 'sans ramasseur', action: true },
    { value: 'to_pickup', label: 'En cours', hint: 'ramasseur en route' },
    { value: 'to_prepare', label: 'À préparer', hint: 'au stock' },
  ] },
  { key: 'delivery', label: 'Livraison', items: [
    { value: 'delivery_unassigned', label: 'À assigner', hint: 'sans livreur', action: true },
    { value: 'delivery_assigned', label: 'Assignées', hint: 'pas encore parties' },
    { value: 'on_the_way', label: 'En chemin', hint: 'chez le livreur' },
    { value: 'delivered', label: 'Livrées', done: true },
    { value: 'failed', label: 'Échecs', hint: 'à relivrer', action: true },
  ] },
]
// Mots de ce qui demande une action dans une étape (texte rouge à côté du total)
const ACTION_WORDS = {
  to_confirm: () => 'à valider',
  pickup_unassigned: () => 'à assigner',
  delivery_unassigned: () => 'à assigner',
  failed: (n) => (n > 1 ? 'échecs' : 'échec'),
}
const stages = computed(() => STAGES.map((st) => ({ ...st, items: st.items.filter((q) => mainQueues.value.some((m) => m.value === q.value)) })))
// Rangée d'étapes : « Toutes », puis chaque étape avec son total et ce qui demande une action
const stageTabs = computed(() => [
  { key: '', label: 'Toutes les courses', shortLabel: 'Toutes', items: [], count: filters.day ? tabCount('') : (filters.queue === '' ? meta.value?.total ?? null : null), action: '', active: filters.queue === '' },
  ...stages.value.filter((st) => st.items.length).map((st, i) => {
    const items = st.items.map((q) => ({ ...q, count: tabCount(q.value), late: tabLate(q.value) }))
    return {
      key: st.key,
      label: `${i + 1}. ${st.label}`,
      shortLabel: st.label,
      items,
      count: items.reduce((sum, q) => sum + q.count, 0),
      action: items.filter((q) => q.action && q.count > 0).map((q) => `${q.count} ${ACTION_WORDS[q.value](q.count)}`).join(' · '),
      active: items.some((q) => q.value === filters.queue),
    }
  }),
])
// Étape choisie : on ouvre d'abord ce qui demande une action, sinon son premier état non vide ; un second clic revient à « Toutes »
function selectStage(st) {
  if (!st.key || st.active) return setQueue('')
  setQueue((st.items.find((q) => q.action && q.count > 0) || st.items.find((q) => q.count > 0) || st.items[0]).value)
}
// États de l'étape choisie (pastilles sous la rangée) ; une étape à un seul état n'en a pas besoin
const subQueues = computed(() => {
  const st = stageTabs.value.find((s) => s.key && s.active)
  return st && st.items.length > 1 ? st.items : []
})
function subClass(q) {
  if (q.action && isDispatch.value && q.count > 0) return 'border-critique-bordure bg-critique-fond text-critique'
  if (q.done) return 'border-succes-bordure bg-succes-fond text-succes'
  return 'border-bordure-champ bg-white text-texte'
}
// File hors des étapes (lien du poste de pilotage, alerte « sans livreur »…) : nommée sous la rangée
const offTabQueue = computed(() => {
  if (!filters.queue || MAIN_QUEUES.includes(filters.queue) || EXCEPTIONS.some((e) => e.value === filters.queue)) return null
  return queues.find((q) => q.value === filters.queue) || { label: 'File choisie' }
})

// Onglets : les courses du jour choisi ; les jours passés sont dans « Courses en retard » (page à part)
const MAIN_QUEUES = ['to_confirm', 'pickup_unassigned', 'to_pickup', 'to_prepare', 'delivery_unassigned', 'delivery_assigned', 'on_the_way', 'delivered', 'failed', '']
// « À préparer » : seulement pour une entreprise qui a un stock (ou s'il reste des commandes à préparer)
const mainQueues = computed(() => queues.filter((q) => MAIN_QUEUES.includes(q.value) && (q.value !== 'to_prepare' || auth.hasFeature('stock') || tabCount('to_prepare') > 0)))
// Sans ramasseur : en liste ou regroupés par client et adresse (lot à assigner d'un coup)
const view = ref(route.query.vue === 'client' || route.query.queue === 'by_client' ? 'client' : 'liste')
// Cas à régler, toutes dates : en cartes de couleur au-dessus des onglets, seulement quand il y en a
const EXCEPTIONS = [
  { value: 'change_requests', icon: 'modifier', label: 'modification à valider', plural: 'modifications à valider', hint: 'Prix changé par l\'e-commerçant', class: 'border-attention-bordure bg-attention-fond text-attention' },
  { value: 'code_to_verify', icon: 'code-a-verifier', label: 'code à vérifier', plural: 'codes à vérifier', hint: 'Livrées hors connexion avec un code faux', class: 'border-critique-bordure bg-critique-fond text-critique' },
]
const exceptionCount = (queue) => {
  if (!isDispatch.value) return 0
  if (queue === 'change_requests') return dispatchCounts.counts.change_requests || 0
  return dispatchCounts.counts.exceptions?.[queue] || 0
}
const exceptionCards = computed(() => EXCEPTIONS.map((e) => ({ ...e, count: exceptionCount(e.value) })).filter((e) => e.count > 0 || filters.queue === e.value))
// Courses non traitées (jour de livraison dépassé), toutes dates : page à part

const filters = reactive({
  // Ancienne adresse « Ramassages par client » : onglet Sans ramasseur, vue par client
  queue: route.query.queue === 'by_client' ? 'pickup_unassigned' : (route.query.queue || ''),
  search: route.query.search || '',
  // Statut demandé par un lien (poste de pilotage : en livraison, livrées)
  status: route.query.status || '',
  merchant_id: route.query.merchant_id || '',
  courier_id: route.query.courier_id || '',
  // File « Sans livreur » : pickup, delivery ou les deux
  awaiting: route.query.awaiting || '',
  from: '',
  to: '',
  // Jour de travail (AAAA-MM-JJ) ; vide : toutes les dates
  day: initialDay(),
  // Files de travail : ajouter les courses à livrer après ce jour
  include_later: false,
  // Période selon le jour de livraison prévu (sinon le jour de création) ou selon le jour de création
  date_basis: route.query.date_basis === 'created' ? 'created' : 'delivery',
})

const orders = ref([])
const meta = ref(null)
const loading = ref(false)
const merchants = ref([])
const couriers = ref([])
const selected = ref([])
// Étiquettes des courses choisies, dans un nouvel onglet (100 au plus d'un coup)
function printLabels(ids) {
  window.open(router.resolve({ path: '/etiquettes', query: { ids: ids.slice(0, 100).join(',') } }).href, '_blank')
}
const bulk = reactive({ type: route.query.queue === 'unassigned' ? 'auto' : 'pickup', courier_id: null })
const AWAITING = [
  { value: '', label: 'Les deux' },
  { value: 'pickup', label: 'Ramassage' },
  { value: 'delivery', label: 'Livraison' },
]
const assigning = ref(false)
// Téléphone : panneau des filtres et nombre de filtres actifs
const filtersOpen = ref(false)
// Ordinateur : filtres dépliés sous la recherche (ouverts d'emblée si un lien en a posé un)
const filtersShown = ref(!!(route.query.status || route.query.merchant_id))
function toggleFilters() {
  if (window.matchMedia('(min-width: 768px)').matches) filtersShown.value = !filtersShown.value
  else filtersOpen.value = true
}
const activeFilters = computed(() => [filters.status, filters.merchant_id, filters.from || filters.to].filter(Boolean).length)
function clearFilters() {
  filters.status = ''
  filters.merchant_id = ''
  filters.from = ''
  filters.to = ''
  load(1)
}
const confirming = ref(false)
// Courses sélectionnées encore en attente de validation
const pendingSelected = computed(() => selected.value.filter((id) => orders.value.find((o) => o.id === id)?.status === 'pending'))
const highlighted = ref(null)
// Courses sélectionnées qui ont un livreur (ramassage, livraison ou retour)
const withCourierSelected = computed(() => selected.value.filter((id) => {
  const o = orders.value.find((x) => x.id === id)
  return o && (o.pickup_courier || o.delivery_courier || o.return_courier)
}))

const allSelected = computed(() => orders.value.length > 0 && selected.value.length === orders.value.length)

// Compteurs des files et courses en attente d'un livreur depuis trop longtemps
const dispatchCounts = useDispatchCountStore()
const isDispatch = computed(() => auth.can('orders.dispatch'))
const COUNTED = { to_confirm: 'to_confirm', to_pickup: 'to_pickup', to_deliver: 'to_deliver', unassigned: 'unassigned' }
const STEP_QUEUES = ['pickup_unassigned', 'delivery_unassigned', 'delivery_assigned', 'on_the_way', 'delivered']
// Jour choisi : compteurs de ce jour ; sinon compteurs généraux
const DAY_COUNTED = { '': 'all', late: 'late', to_return: 'to_return', failed: 'failed', to_confirm: 'to_confirm', to_pickup: 'to_pickup', to_prepare: 'to_prepare', to_deliver: 'to_deliver', unassigned: 'unassigned', ...Object.fromEntries(STEP_QUEUES.map((q) => [q, q])) }
const dayCounts = computed(() => (filters.day && dispatchCounts.dayCounts?.date === filters.day ? dispatchCounts.dayCounts : null))
const tabCount = (queue) => {
  if (!isDispatch.value) return 0
  if (queue === 'change_requests') return dispatchCounts.counts.change_requests || 0
  if (dayCounts.value) return dayCounts.value[DAY_COUNTED[queue]] || 0
  // Jour choisi, compteurs du jour pas encore arrivés : rien plutôt que le total de toutes les dates
  if (filters.day) return 0
  if (COUNTED[queue]) return dispatchCounts.counts[COUNTED[queue]]
  return dispatchCounts.counts.exceptions?.[queue] || 0
}
// Courses prévues après le jour choisi, hors de la file tant qu'on ne les demande pas
const laterCount = computed(() => {
  if (!filters.day || !LATER_QUEUES[filters.queue]) return 0
  return dayCounts.value?.later?.[filters.queue] || 0
})
// Retour demandé par l'e-commerçant, pas encore parti
const returnPending = (o) => o.return_requested && !['returned', 'return_assigned', 'returning'].includes(o.status)
const isWorkQueue = computed(() => WORK_QUEUES.includes(filters.queue))
// En retard : le jour de livraison est passé et la course est toujours en cours
const isLate = (o) => !!filters.day && !FINAL.includes(o.status) && deliveryDay(o) < (filters.day < todayIso ? filters.day : todayIso)
// Autre jour que aujourd'hui ou demain : affiché dans le champ de date
const otherDay = computed(() => (filters.day && filters.day !== todayIso && filters.day !== tomorrowIso ? filters.day : ''))
// Colonne de date : inutile quand un seul jour est affiché (retard et report restent signalés dans l'état)
const showDate = computed(() => !isStaff.value || !filters.day)
const DAY_CHOICES = computed(() => [
  { value: todayIso, label: 'Aujourd\'hui', count: dispatchCounts.dayCounts?.days?.today },
  { value: tomorrowIso, label: 'Demain', count: dispatchCounts.dayCounts?.days?.tomorrow },
  { value: '', label: 'Toutes les dates' },
])
const tabLate = (queue) => {
  if (!isDispatch.value) return 0
  const late = { unassigned: dispatchCounts.counts.late.total, pickup_unassigned: dispatchCounts.counts.late.pickup, delivery_unassigned: dispatchCounts.counts.late.delivery }[queue] || 0
  // Jour choisi : pas plus que la file n'en montre (les autres sont dans « prévues plus tard »)
  if (filters.day && !dayCounts.value) return 0
  return dayCounts.value ? Math.min(late, tabCount(queue)) : late
}


// Alerte « sans livreur » reçue : la liste se met à jour
watch(() => dispatchCounts.version, () => load(meta.value?.current_page || 1))

const byClient = computed(() => filters.queue === 'pickup_unassigned' && view.value === 'client')

async function load(page = 1) {
  if (byClient.value) {
    if (isDispatch.value) dispatchCounts.fetchCounts().catch(() => {})
    return
  }
  loading.value = orders.value.length === 0
  const params = { page }
  for (const [k, v] of Object.entries(filters)) {
    if (v) params[k] = k === 'status' ? [v] : (k === 'include_later' ? 1 : v)
  }
  // Livrées en retard : livrées après leur première date prévue
  if (filters.status === 'delivered_late') {
    delete params.status
    params.delivered_late = 1
  }
  const { data } = await http.get('/orders', { params })
  orders.value = data.data
  meta.value = data.meta
  loading.value = false
  if (isDispatch.value) dispatchCounts.fetchCounts().catch(() => {})
  selected.value = selected.value.filter((id) => orders.value.some((o) => o.id === id))
}

let timer
function debouncedLoad() {
  clearTimeout(timer)
  timer = setTimeout(() => load(1), 300)
}

// Adresse de la page : file, étape attendue et jour (gardé d'un onglet à l'autre)
function syncQuery() {
  const query = {}
  if (filters.queue) query.queue = filters.queue
  if (filters.queue === 'unassigned' && filters.awaiting) query.awaiting = filters.awaiting
  if (filters.queue === 'pickup_unassigned' && view.value === 'client') query.vue = 'client'
  if (isStaff.value && filters.day !== todayIso) query.day = filters.day || 'all'
  router.replace({ query })
}

function setQueue(value) {
  filters.queue = value
  filters.awaiting = ''
  filters.include_later = false
  bulk.type = { to_deliver: 'delivery', delivery_unassigned: 'delivery', delivery_assigned: 'delivery', on_the_way: 'delivery', incidents: 'delivery', failed: 'delivery', to_return: 'return', unassigned: 'auto' }[value] || 'pickup'
  syncQuery()
  load(1)
}

// Point du jour → les courses livrées du jour choisi
function showDelivered() {
  filters.status = 'delivered'
  filtersShown.value = true
  setQueue('')
}

function setView(value) {
  view.value = value
  syncQuery()
  load(1)
}

function setAwaiting(value) {
  filters.awaiting = value
  bulk.type = value || 'auto'
  syncQuery()
  load(1)
}

// Jour choisi : remplace la période ; les courses prévues plus tard redeviennent masquées
function setDay(value) {
  filters.day = value
  filters.from = ''
  filters.to = ''
  filters.include_later = false
  dispatchCounts.day = value || null
  syncQuery()
  load(1)
}

// Période choisie : elle remplace le jour
function onPeriod() {
  if (filters.day) {
    filters.day = ''
    dispatchCounts.day = null
    syncQuery()
  }
  load(1)
}

function toggleLater() {
  filters.include_later = !filters.include_later
  load(1)
}

function toggleAll(e) {
  selected.value = e.target.checked ? orders.value.map((o) => o.id) : []
}

// Suite à donner à un colis non livré
const deciding = ref(null)
function decided(order) {
  deciding.value = null
  toasts.success(order.status === 'rescheduled' ? `Relivraison prévue le ${date(order.delivery.scheduled_date)}.` : (order.return_requested ? 'Retour au marchand décidé.' : 'Décision enregistrée.'))
  load(meta.value?.current_page || 1)
}

function open(order) {
  router.push(`${auth.homeRoute}/courses/${order.id}`)
}

// Modifier depuis la liste : tant que la course se modifie (pas en route vers le client, pas terminée)
const editing = ref(null)
const canEdit = (o) => !!o.edit_scope && (isStaff.value ? auth.can('orders.dispatch') : auth.can('orders.create'))
// Clic sur une cellule modifiable (client, commune, montant, jour) : fenêtre de modification sur ce champ, sans ouvrir la fiche
const editFocus = ref(null)
function editField(o, field, event) {
  if (!canEdit(o)) return
  event.stopPropagation()
  editFocus.value = field
  editing.value = o
}

function replaceOrder(updated) {
  const i = orders.value.findIndex((o) => o.id === updated.id)
  if (i !== -1) orders.value[i] = updated
}
const changeSummary = (o) => (o.pending_change?.changes ?? []).map((c) => `${c.label} : ${c.from || '—'} → ${c.to || '—'}`).join(' · ')
  + (o.pending_change && o.pending_change.fees.from !== o.pending_change.fees.to ? ` · livraison ${money(o.pending_change.fees.from)} → ${money(o.pending_change.fees.to)}` : '')

async function decideChange(o, decision) {
  const reason = decision === 'refuse' ? await promptDialog('Motif du refus (envoyé à l\'e-commerçant) :') : ''
  if (reason === null) return
  try {
    const { data } = await http.post(`/orders/${o.id}/change-request`, { decision, reason: reason || undefined })
    replaceOrder(data.data)
    toasts.success(decision === 'approve' ? 'Modification appliquée.' : 'Modification refusée : l\'e-commerçant est prévenu.')
    dispatchCounts.fetchCounts().catch(() => {})
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  }
}

async function bulkConfirm() {
  const count = pendingSelected.value.length
  if (!await confirmDialog(`Valider ${count} course(s) en attente ?`)) return
  confirming.value = true
  try {
    const { data } = await http.post('/orders/bulk-confirm', { order_ids: pendingSelected.value })
    if (data.data.confirmed.length) toasts.success(`${data.data.confirmed.length} course(s) validée(s).`)
    Object.entries(data.data.errors).forEach(([id, message]) => {
      const code = orders.value.find((o) => o.id === Number(id))?.tracking_code || id
      toasts.error(`${code} : ${message}`)
    })
    // Encore affichées (file « Toutes ») : elles restent sélectionnées, prêtes à être assignées
    await load(meta.value?.current_page || 1)
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    confirming.value = false
  }
}

async function bulkAssign() {
  assigning.value = true
  try {
    // « Selon la course » : ramassage pour les courses à ramasser, livraison pour les colis à livrer
    const groups = bulk.type === 'auto'
      ? Object.entries(selected.value.reduce((acc, id) => {
        const stage = orders.value.find((o) => o.id === id)?.awaiting_courier?.stage || 'pickup'
        ;(acc[stage] ||= []).push(id)
        return acc
      }, {}))
      : [[bulk.type, selected.value]]
    const result = { assigned: [], errors: {}, warnings: {} }
    for (const [type, ids] of groups) {
      const { data } = await http.post('/orders/bulk-assign', { order_ids: ids, type, courier_id: bulk.courier_id })
      result.assigned.push(...data.data.assigned)
      Object.assign(result.errors, data.data.errors)
      Object.assign(result.warnings, data.data.warnings || {})
    }
    // Livreur absent ou hors service, colis chez un autre livreur : une fois chaque message
    ;[...new Set(Object.values(result.warnings).flatMap((w) => w.split(/(?<=\.) /)))].forEach((w) => toasts.push(w, 'info', { timeout: 9000 }))
    const data = { data: result }
    const errors = Object.entries(data.data.errors)
    if (data.data.assigned.length) toasts.success(`${data.data.assigned.length} course(s) assignée(s).`)
    errors.forEach(([id, message]) => {
      const code = orders.value.find((o) => o.id === Number(id))?.tracking_code || id
      toasts.error(`${code} : ${message}`)
    })
    selected.value = []
    await load(meta.value?.current_page || 1)
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    assigning.value = false
  }
}

async function bulkUnassign() {
  const ids = withCourierSelected.value
  // « Selon la course » : la mission de l'étape en cours de chaque course
  const type = bulk.type === 'auto' ? undefined : bulk.type
  const what = type ? `du ${{ pickup: 'ramassage', delivery: 'livraison', return: 'retour' }[type]}` : 'de l\'étape en cours'
  const reason = await promptDialog(`Retirer le livreur ${what} sur ${ids.length} course(s) ? Les livreurs seront prévenus.\nMotif (facultatif) :`, '')
  if (reason === null) return
  assigning.value = true
  try {
    const { data } = await http.post('/orders/bulk-unassign', { order_ids: ids, type, reason: reason.trim() || undefined })
    if (data.data.unassigned.length) toasts.success(`Livreur retiré sur ${data.data.unassigned.length} course(s).`)
    Object.entries(data.data.errors).forEach(([id, message]) => {
      const code = orders.value.find((o) => o.id === Number(id))?.tracking_code || id
      toasts.error(`${code} : ${message}`)
    })
    selected.value = []
    await load(meta.value?.current_page || 1)
  } catch (e) {
    toasts.error(apiErrorMessage(e))
  } finally {
    assigning.value = false
  }
}

watch(() => route.query.search, (value) => {
  if (value === undefined) return
  filters.search = value
  load(1)
})

// Ailleurs (menu, tableau de bord) : compteurs généraux seulement
onUnmounted(() => { dispatchCounts.day = null })

// Rafraîchissement temps réel
watch(orderListChanges, async () => {
  await load(meta.value?.current_page || 1)
  highlighted.value = lastOrderChange.value?.order?.id
  setTimeout(() => { highlighted.value = null }, 3000)
})

onMounted(async () => {
  dispatchCounts.day = filters.day || null
  await load()
  if (isStaff.value) {
    const empty = { data: { data: [] } }
    const [m, c] = await Promise.all([
      http.get('/merchants', { params: { per_page: 200 } }).catch(() => empty),
      auth.can('orders.dispatch') ? http.get('/couriers') : Promise.resolve(empty),
    ])
    merchants.value = m.data.data
    couriers.value = c.data.data
  }
})
</script>

<style scoped>
.editable-cell { cursor: text; border-radius: 0.375rem; }
.editable-cell:hover { background: #fef9c3; box-shadow: inset 0 0 0 1px #facc15; }
</style>
