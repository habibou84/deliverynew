@extends('marketing.layout')

@section('description', 'Trouvez de nouveaux clients : les marchands de Jibiat Marchand cherchent un livreur, et ils vous trouvent. Jibiat envoie aussi vos courses au bon livreur, vous alerte et fait le point de caisse. '.($delivery ? 'Gestion des courses, des livreurs et de la caisse gratuite, sans limite de durée.' : 'Essai gratuit de '.$trialDays.' jours.'))

@push('head')
    <script type="application/ld+json">
        {!! json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'SoftwareApplication',
            'name' => 'Jibiat',
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web, Android, iOS',
            'description' => 'Logiciel de gestion pour les entreprises de livraison : courses, livreurs, caisse, paie et e-commerçants.',
            'url' => url('/'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>
@endpush

@section('content')
    @php
        // Prix le plus bas d'une course Pro (le plus grand pack)
        $proFrom = $delivery && $delivery['packs'] ? (int) ceil(collect($delivery['packs'])->min(fn ($p) => $p['price'] / max(1, $p['deliveries']))) : null;
    @endphp

    {{-- Présentation : le gratuit d'abord, la vidéo tout de suite --}}
    <section class="relative overflow-hidden bg-slate-950 pt-28 pb-24 text-white sm:pt-32">
        <div class="pointer-events-none absolute -top-40 right-[-10%] size-[36rem] rounded-full bg-brand-600/30 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute bottom-0 left-[-15%] size-[28rem] rounded-full bg-flame/20 blur-3xl" aria-hidden="true"></div>

        <div class="relative mx-auto grid max-w-6xl items-center gap-10 px-4 sm:px-6 lg:grid-cols-[1.1fr_0.9fr] lg:gap-14">
            <div class="text-center lg:text-left">
                @if ($delivery && $delivery['welcome'] > 0)
                    <p class="inline-flex items-center gap-2 rounded-full bg-emerald-500/15 px-3 py-1 text-sm font-semibold text-emerald-300 ring-1 ring-emerald-400/30">
                        <span aria-hidden="true">🎁</span> {{ number_format($delivery['welcome'], 0, ',', ' ') }} courses Pro offertes à l'inscription
                    </p>
                @else
                    <p class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-brand-200 ring-1 ring-white/15">
                        Conçu à Abidjan pour les entreprises de livraison
                    </p>
                @endif
                <h1 class="mt-6 text-4xl font-bold tracking-tight text-balance sm:text-5xl">
                    @if ($delivery)
                        Gérez vos livraisons <span class="bg-gradient-to-r from-brand-400 to-flame bg-clip-text text-transparent">gratuitement.</span><br class="hidden sm:block">
                        Laissez Jibiat <span class="bg-gradient-to-r from-brand-400 to-flame bg-clip-text text-transparent">travailler à votre place.</span>
                    @else
                        Trouvez des clients.
                        <span class="bg-gradient-to-r from-brand-400 to-flame bg-clip-text text-transparent">Livrez plus. Sans effort.</span>
                    @endif
                </h1>
                <p class="mx-auto mt-6 max-w-xl text-lg text-pretty text-slate-300 lg:mx-0">
                    @if ($delivery)
                        Courses, livreurs, caisse et e-commerçants : gratuit, sans limite. Le Pro assigne, surveille et encaisse pour vous,
                        payé seulement à la course livrée.
                    @else
                        Les marchands de Jibiat Marchand cherchent un livreur : ils vous trouvent et vous envoient leurs colis.
                        Et vos courses partent seules au bon livreur, avec des alertes et un point de caisse en deux minutes.
                    @endif
                </p>
                <div class="mt-9 flex flex-col items-center gap-3 sm:flex-row sm:justify-center lg:justify-start">
                    @if ($signupUrl)
                        <a href="{{ $signupUrl }}" class="btn-brand w-full px-7 py-3.5 text-base sm:w-auto">
                            {{ $delivery ? 'Créer mon espace gratuit' : 'Essayer gratuitement'.($trialDays > 0 ? ' '.$trialDays.' jours' : '') }}
                            <x-marketing.icon name="arrow" class="size-5" />
                        </a>
                    @endif
                    @if ($demoUrl)
                        <a href="{{ $demoUrl }}" class="btn-ghost w-full px-7 py-3.5 text-base text-white ring-white/25 hover:bg-white/10 sm:w-auto" rel="noopener" target="_blank">
                            <x-marketing.icon name="whatsapp" class="size-5" /> Demander une démo
                        </a>
                    @endif
                </div>
                <p class="mt-4 text-sm text-slate-400">Sans engagement · Sans carte bancaire · Prêt en 2 minutes</p>
            </div>

            <div id="video" class="scroll-mt-24">
                <x-marketing.video name="entreprise-presentation-w" title="Présentation de Jibiat en deux minutes, avec voix et sous-titres" class="ring-white/10" />
                <p class="mt-3 text-center text-sm text-slate-400">Jibiat en deux minutes, avec les vrais écrans.</p>
            </div>
        </div>
    </section>

    {{-- Trois repères --}}
    <div class="relative mx-auto -mt-12 grid max-w-6xl gap-4 px-4 sm:px-6 md:grid-cols-3">
        @foreach ([
            $delivery
                ? ['0 F, pour toujours', 'Courses, livreurs et e-commerçants illimités']
                : [$trialDays > 0 ? $trialDays.' jours pour essayer' : 'Sans engagement', 'Toutes les fonctions, sans carte bancaire'],
            $delivery
                ? [$proFrom ? 'Pro : dès '.$proFrom.' F la course livrée' : 'Pro : à la course livrée', 'Une course annulée ou échouée ne coûte rien']
                : ['Jibiat travaille à votre place', 'Assignation automatique, alertes, point de caisse'],
            ['De nouveaux clients', 'Les marchands de Jibiat Marchand vous trouvent'],
        ] as [$title, $text])
            <div class="rounded-2xl bg-white p-5 shadow-lg shadow-slate-900/10 ring-1 ring-slate-200">
                <p class="text-lg font-bold">{{ $title }}</p>
                <p class="mt-1 text-sm text-slate-600">{{ $text }}</p>
            </div>
        @endforeach
    </div>

    {{-- Ce que tout le monde reçoit --}}
    <section id="gratuit" class="scroll-mt-20 py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <p class="inline-block rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold tracking-wider text-emerald-800 uppercase">{{ $delivery ? 'Gratuit · sans limite' : 'Chaque jour' }}</p>
            <h2 class="mt-3 text-3xl font-bold tracking-tight text-balance sm:text-4xl">Tout pour gérer votre entreprise</h2>
            <p class="mt-3 max-w-2xl text-lg text-slate-600">Fini les cahiers, les appels et les points à minuit. Chaque vidéo montre les vrais écrans, en moins de 25 secondes.</p>
        </div>
        <div class="mx-auto mt-10 max-w-6xl">
            <div class="flex snap-x snap-mandatory gap-5 overflow-x-auto px-4 pb-4 sm:px-6">
                @foreach ([
                    ['entreprise-suivi', 'Le suivi en direct', 'Chaque étape notée toute seule, avec la photo et le code de livraison.'],
                    ['entreprise-points', 'Les points en deux minutes', 'L\'argent chez chaque livreur au franc près. Il verse, vous cochez.'],
                    ['entreprise-livreur', 'L\'application des livreurs', 'Missions dans l\'ordre, encaissements et gains, même sans réseau.'],
                    ['entreprise-clients-autonomes', 'Vos clients saisissent eux-mêmes', 'Vos e-commerçants créent leurs courses : votre équipe ne ressaisit rien.'],
                    ['entreprise-alertes', 'Des alertes au bon moment', 'Ramassage en retard, course sans livreur, colis gardé trop longtemps.'],
                    ['entreprise-chiffres', 'Vos vrais chiffres', 'Réussite, livreurs et clients, et le rapport de la semaine chaque lundi.'],
                ] as [$video, $title, $text])
                    <div class="w-60 shrink-0 snap-start">
                        <x-marketing.video :name="$video.'-v'" :title="$title" vertical />
                        <h3 class="mt-4 font-semibold">{{ $title }}</h3>
                        <p class="mt-1 text-sm text-slate-600">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
            <p class="px-4 text-sm text-slate-500 sm:px-6"><span aria-hidden="true">←</span> Faites glisser pour voir les six vidéos <span aria-hidden="true">→</span></p>
        </div>
    </section>

    {{-- Le Pro, à part et marqué --}}
    <section id="pro" class="scroll-mt-20 bg-slate-950 py-20 text-white">
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <p class="inline-block rounded-full bg-gradient-to-r from-brand-600 to-flame px-3 py-1 text-xs font-bold tracking-wider text-white uppercase">{{ $delivery ? 'Pro · à la course livrée' : 'Automatisation' }}</p>
            <h2 class="mt-3 text-3xl font-bold tracking-tight text-balance sm:text-4xl">Jibiat travaille à votre place</h2>
            <p class="mt-3 max-w-2xl text-lg text-slate-300">Moins d'appels, moins d'erreurs, plus de courses avec la même équipe.</p>
        </div>
        <div class="mx-auto mt-10 max-w-6xl">
            <div class="flex snap-x snap-mandatory gap-5 overflow-x-auto px-4 pb-4 sm:px-6 lg:grid lg:grid-cols-4 lg:overflow-visible">
                @foreach ([
                    ['Assignation automatique', 'Le planning dit qui ramasse et qui livre où : chaque course part seule au bon livreur, ou à son remplaçant.', null, null, null],
                    ['Paiement à la porte vérifié', 'Le client paie par Wave ou Orange Money. Jibiat vérifie le paiement et le valide à la caisse.', 'wallet', 'Paiement Wave reçu', '12 500 F · validé à la caisse'],
                    ['Contrôle des livreurs', 'Un client dit « injoignable » a-t-il vraiment été appelé ? Preuve d\'appel, écarts de caisse, signaux à traiter.', 'phone', 'Client injoignable ?', 'Aucun appel trouvé · à vérifier'],
                    ['Client confirmé le matin', 'Chaque client reçoit un WhatsApp qui annonce sa livraison. Et les colis du chemin retour sont confiés au livreur.', 'message', 'Votre colis arrive aujourd\'hui', 'Le client a répondu : je paie par Wave'],
                ] as [$title, $text, $icon, $line, $detail])
                    <div class="w-60 shrink-0 snap-start lg:w-auto">
                        @if ($icon)
                            {{-- Pas encore de vidéo : une illustration de l'écran --}}
                            <div class="flex aspect-[9/16] flex-col justify-center rounded-[1.75rem] bg-gradient-to-b from-slate-800 to-slate-900 p-5 ring-1 ring-white/10" aria-hidden="true">
                                <span class="inline-flex size-12 items-center justify-center rounded-2xl bg-brand-500/15 text-brand-400"><x-marketing.icon :name="$icon" /></span>
                                <div class="mt-5 rounded-2xl bg-white p-4 text-slate-900 shadow-xl">
                                    <p class="text-sm font-semibold">{{ $line }}</p>
                                    <p class="mt-1 text-xs text-slate-600">{{ $detail }}</p>
                                </div>
                                <div class="mt-3 h-2 w-3/4 rounded-full bg-white/10"></div>
                                <div class="mt-2 h-2 w-1/2 rounded-full bg-white/10"></div>
                            </div>
                        @else
                            <x-marketing.video name="entreprise-assignation-auto-v" :title="$title" vertical class="ring-white/10" />
                        @endif
                        <h3 class="mt-4 font-semibold">
                            {{ $title }}
                            @if ($delivery)
                                <span class="ml-1 rounded-md bg-gradient-to-r from-brand-600 to-flame px-1.5 py-0.5 align-middle text-[0.65rem] font-bold text-white">PRO</span>
                            @endif
                        </h3>
                        <p class="mt-1 text-sm text-slate-400">{{ $text }}</p>
                    </div>
                @endforeach
            </div>
            <p class="mt-8 px-4 sm:px-6">
                <a href="/fonctionnalites" class="btn-ghost text-white ring-white/25 hover:bg-white/10">Voir toutes les fonctionnalités <x-marketing.icon name="arrow" class="size-5" /></a>
            </p>
        </div>
    </section>

    {{-- L'annuaire : des e-commerçants déjà en ligne trouvent l'entreprise de livraison --}}
    <section id="annuaire" class="scroll-mt-20 bg-brand-50 py-20">
        <div class="mx-auto grid max-w-6xl items-center gap-12 px-4 sm:px-6 lg:grid-cols-2">
            <div>
                <p class="inline-block rounded-full bg-white px-3 py-1 text-xs font-bold tracking-wider text-brand-800 uppercase ring-1 ring-brand-200">{{ $delivery ? 'Compris dans le gratuit' : 'Compris dans toutes les formules' }}</p>
                <h2 class="mt-3 text-3xl font-bold tracking-tight text-balance sm:text-4xl">Trouvez des clients déjà sur Jibiat Marchand</h2>
                <p class="mt-4 text-lg text-slate-700">
                    Les marchands cherchent un livreur dans l'annuaire : ils voient vos villes, vos prix et vos vrais résultats,
                    puis vous envoient leurs colis, sans ressaisie.
                </p>
                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    @if ($signupUrl)
                        <a href="{{ $signupUrl }}" class="btn-brand px-6 py-3">Figurer dans l'annuaire</a>
                    @endif
                    <a href="/annuaire" class="btn-ghost px-6 py-3 ring-slate-300 hover:bg-white">Voir l'annuaire</a>
                </div>
            </div>
            <x-marketing.video name="entreprise-nouveaux-clients-v" title="Vos prochains clients sont déjà sur Jibiat Marchand" vertical large />
        </div>
    </section>

    {{-- Démarrage --}}
    <section class="py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <div class="mx-auto max-w-2xl text-center">
                <h2 class="text-3xl font-bold tracking-tight sm:text-4xl">Opérationnel dès aujourd'hui</h2>
                <p class="mt-4 text-lg text-slate-600">Pas d'installation, pas de matériel : un téléphone et une connexion suffisent.</p>
            </div>
            <ol class="mt-12 grid gap-6 md:grid-cols-3">
                @foreach ([
                    ['Créez votre espace', 'En 2 minutes, avec l\'adresse de votre entreprise : '.'votre-entreprise.'.$domain.'.'],
                    ['Ajoutez vos zones et vos livreurs', 'Communes, tarifs de livraison, comptes des livreurs. Nous vous aidons à tout paramétrer.'],
                    ['Invitez vos e-commerçants', 'Ils s\'inscrivent avec leur numéro et créent leurs premières courses dans la journée.'],
                ] as $i => [$title, $text])
                    <li class="rounded-3xl p-7 ring-1 ring-slate-200">
                        <span class="flex size-10 items-center justify-center rounded-full bg-gradient-to-br from-brand-500 to-flame font-bold text-white">{{ $i + 1 }}</span>
                        <h3 class="mt-5 text-lg font-semibold">{{ $title }}</h3>
                        <p class="mt-2 text-slate-600">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
        </div>
    </section>

    {{-- Témoignages --}}
    @if ($testimonials)
        <section class="bg-brand-50 py-20">
            <div class="mx-auto max-w-6xl px-4 sm:px-6">
                <h2 class="text-center text-3xl font-bold tracking-tight sm:text-4xl">Ils livrent avec Jibiat</h2>
                <div class="mx-auto mt-12 grid max-w-4xl gap-6 md:grid-cols-2">
                    @foreach ($testimonials as $t)
                        <figure class="rounded-3xl bg-white p-8 shadow-sm ring-1 ring-brand-100">
                            <x-marketing.icon name="quote" class="size-8 text-brand-300" />
                            <blockquote class="mt-4 text-lg font-medium text-slate-800">« {{ $t['quote'] }} »</blockquote>
                            <figcaption class="mt-6 flex items-center gap-3">
                                <span class="flex size-10 items-center justify-center rounded-full bg-gradient-to-br from-brand-500 to-flame font-bold text-white">{{ mb_substr($t['author'], 0, 1) }}</span>
                                <span><span class="block font-semibold">{{ $t['author'] }}</span><span class="text-sm text-slate-500">Entreprise de livraison</span></span>
                            </figcaption>
                        </figure>
                    @endforeach
                </div>
            </div>
        </section>
    @endif

    {{-- Tarifs --}}
    <section class="bg-slate-50 py-20">
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <div class="mx-auto mb-12 max-w-2xl text-center">
                <h2 class="text-3xl font-bold tracking-tight sm:text-4xl">Des tarifs simples</h2>
                @if ($delivery)
                    <p class="mt-4 text-lg text-slate-600">Enregistrer vos courses, les suivre, gérer vos livreurs et votre caisse vous-même : c'est gratuit, sans limite de durée. Vous voulez aller plus loin ? Passez à l'offre Pro : Jibiat travaille à votre place.</p>
                @else
                    <p class="mt-4 text-lg text-slate-600">Un abonnement mensuel selon votre activité.{{ $trialDays > 0 ? ' '.$trialDays.' jours d\'essai gratuit pour commencer.' : '' }}</p>
                @endif
            </div>
            @include($delivery ? 'marketing.partials.offer' : 'marketing.partials.plans')
            <p class="mt-8 text-center font-medium text-brand-800">{{ $delivery ? 'Même en gratuit' : 'Dans toutes les formules' }} : les marchands de Jibiat Marchand vous trouvent dans l'annuaire.</p>
            <p class="mt-3 text-center"><a href="/tarifs" class="font-semibold text-brand-700 hover:text-brand-600">{{ $delivery ? 'Voir les tarifs en détail' : 'Comparer les formules en détail' }} →</a></p>
        </div>
    </section>

    {{-- Questions --}}
    <section id="questions" class="scroll-mt-20 py-20">
        <div class="mx-auto max-w-3xl px-4 sm:px-6">
            <h2 class="text-center text-3xl font-bold tracking-tight sm:text-4xl">Questions fréquentes</h2>
            <div class="mt-10 divide-y divide-slate-200 rounded-3xl ring-1 ring-slate-200">
                @foreach ($delivery ? [
                    ['Qu\'est-ce qui est gratuit, qu\'est-ce qui est payant ?', 'Gérer vos courses, vos livreurs, votre caisse et vos e-commerçants est gratuit, sans limite de durée. Le Pro (assignation automatique, paiement à la porte vérifié, surveillance des livreurs, Jibiat IA…) se paie en packs de courses : une course est comptée seulement quand elle est livrée.'],
                    ['Comment je recharge mon solde Pro ?', 'Dans votre espace, page Abonnement : vous choisissez un pack de courses et vous payez par Wave. Votre solde est crédité dès que le paiement est confirmé. Rien n\'est prélevé sans vous.'],
                    ['Que se passe-t-il quand mon solde Pro est à zéro ?', 'Le Pro se met en pause et le gratuit continue : vos courses, vos livreurs, votre caisse et vos données restent en place. Le Pro reprend dès que vous rechargez.'],
                    ['Comment Jibiat m\'aide-t-il à trouver des clients ?', 'Les marchands qui vendent avec Jibiat Marchand, et les visiteurs de '.$domain.'/annuaire, cherchent une entreprise de livraison dans l\'annuaire. Ils voient vos villes, votre prix de départ et vos vrais résultats, puis vous demandent d\'ouvrir un compte ou se connectent à vous en un clic : leurs commandes arrivent chez vous en courses.'],
                    ['Faut-il installer quelque chose ?', 'Non. Jibiat fonctionne dans le navigateur. Vos livreurs et vos e-commerçants peuvent l\'ajouter à l\'écran d\'accueil de leur téléphone (Android ou iPhone) comme une application, sans passer par un magasin d\'applications.'],
                ] : [
                    ['Comment Jibiat m\'aide-t-il à trouver des clients ?', 'Les marchands qui vendent avec Jibiat Marchand, et les visiteurs de '.$domain.'/annuaire, cherchent une entreprise de livraison dans l\'annuaire. Ils voient vos villes, votre prix de départ et vos vrais résultats, puis vous demandent d\'ouvrir un compte ou se connectent à vous en un clic : leurs commandes arrivent chez vous en courses.'],
                    ['Faut-il installer quelque chose ?', 'Non. Jibiat fonctionne dans le navigateur. Vos livreurs et vos e-commerçants peuvent l\'ajouter à l\'écran d\'accueil de leur téléphone (Android ou iPhone) comme une application, sans passer par un magasin d\'applications.'],
                    ['Que se passe-t-il à la fin de l\'essai ?', 'Vous choisissez de continuer avec la formule qui vous convient. Vos données, vos e-commerçants et vos livreurs restent en place.'],
                    ['J\'utilise l\'ancienne version de notre logiciel : puis-je garder mes e-commerçants ?', 'Oui. Nous reprenons vos e-commerçants et vos livreurs : ils se connectent avec le même numéro et le même mot de passe.'],
                    ['Les messages aux clients coûtent-ils cher ?', 'Les e-commerçants et les livreurs reçoivent des notifications gratuites sur leur téléphone. Les messages WhatsApp aux destinataires des colis passent par votre propre numéro WhatsApp Business.'],
                    ['Mes données sont-elles protégées ?', 'Chaque entreprise a son espace séparé, avec une connexion chiffrée et des accès limités selon le rôle de chacun. Les données d\'une entreprise ne sont jamais visibles par une autre.'],
                    ['Je suis e-commerçant ou livreur : comment me connecter ?', 'Ouvrez l\'adresse que vous a donnée votre entreprise de livraison, par exemple votre-entreprise.'.$domain.'.'],
                    ['L\'annuaire est-il payant ?', 'Non. Il est compris '.($delivery ? 'dans le gratuit' : 'dans toutes les formules').' : il suffit de cocher « Figurer dans l\'annuaire » dans Réglages › E-commerçants.'],
                ] as [$question, $answer])
                    <details class="group p-6">
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold">
                            {{ $question }}
                            <span class="text-2xl leading-none text-brand-600 transition group-open:rotate-45" aria-hidden="true">+</span>
                        </summary>
                        <p class="mt-3 text-slate-600">{{ $answer }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Appel final --}}
    <section class="px-4 pb-20 sm:px-6">
        <div class="relative mx-auto max-w-6xl overflow-hidden rounded-3xl bg-gradient-to-br from-brand-600 to-flame px-6 py-14 text-center text-white sm:px-12">
            <img src="/marketing/logo.png" alt="" class="pointer-events-none absolute -right-10 -bottom-16 size-72 opacity-15 brightness-0 invert" loading="lazy">
            <h2 class="relative text-3xl font-bold tracking-tight text-balance sm:text-4xl">{{ $delivery ? 'Commencez gratuitement aujourd\'hui' : 'Prêt à livrer plus sereinement ?' }}</h2>
            <p class="relative mx-auto mt-4 max-w-xl text-lg text-white/90">Créez votre espace en 2 minutes, ou parlons de votre entreprise sur WhatsApp.</p>
            <div class="relative mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                @if ($signupUrl)
                    <a href="{{ $signupUrl }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-white px-7 py-3.5 font-semibold text-brand-700 shadow-lg hover:bg-brand-50">{{ $delivery ? 'Créer mon espace gratuit' : 'Commencer l\'essai gratuit' }}</a>
                @endif
                @if ($demoUrl)
                    <a href="{{ $demoUrl }}" class="inline-flex items-center justify-center gap-2 rounded-xl px-7 py-3.5 font-semibold text-white ring-1 ring-white/50 hover:bg-white/10" rel="noopener" target="_blank">
                        <x-marketing.icon name="whatsapp" class="size-5" /> Nous écrire sur WhatsApp
                    </a>
                @endif
            </div>
        </div>
    </section>
@endsection
