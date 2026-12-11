{{-- Offre « à la course livrée » : le gratuit sans limite, le Pro payé en packs de courses --}}
<div class="mx-auto grid max-w-4xl gap-6 md:grid-cols-2">
    <div class="relative flex flex-col rounded-3xl bg-white p-7 shadow-sm ring-1 ring-slate-200">
        <h3 class="text-lg font-semibold">Gratuit</h3>
        <p class="mt-1 text-sm text-slate-600">Tout pour gérer votre entreprise, sans limite de durée.</p>
        <p class="mt-5 flex items-baseline gap-1">
            <span class="text-4xl font-bold tracking-tight">0</span>
            <span class="text-sm font-medium text-slate-500">F CFA, pour toujours</span>
        </p>
        <ul class="mt-6 space-y-3 text-sm text-slate-700">
            @foreach ([
                'Courses illimitées',
                'Livreurs et e-commerçants illimités',
                'Application livreur et application e-commerçant',
                'Caisse, reversements et paie des livreurs',
                'Étiquettes et lien de suivi du colis',
                'Présence dans l\'annuaire des entreprises de livraison',
            ] as $line)
                <li class="flex gap-2"><x-marketing.icon name="check" class="mt-0.5 size-4 shrink-0 text-brand-600" /><span>{{ $line }}</span></li>
            @endforeach
        </ul>
        @if ($signupUrl || $demoUrl)
            <div class="mt-auto pt-8">
                <a href="{{ $signupUrl ?: $demoUrl }}" class="btn-ghost w-full ring-slate-300 hover:bg-slate-50" @unless ($signupUrl) rel="noopener" target="_blank" @endunless>
                    {{ $signupUrl ? 'Créer mon espace gratuit' : 'Nous contacter' }}
                </a>
            </div>
        @endif
    </div>

    <div class="relative flex flex-col rounded-3xl bg-white p-7 shadow-xl shadow-brand-500/10 ring-2 ring-brand-500">
        <span class="absolute -top-3 left-7 rounded-full bg-gradient-to-r from-brand-600 to-flame px-3 py-1 text-xs font-semibold text-white">Pour aller plus loin</span>
        <h3 class="text-lg font-semibold">Pro</h3>
        <p class="mt-1 text-sm text-slate-600">Jibiat travaille à votre place. Payé seulement à la course livrée.</p>
        @if ($delivery['packs'])
            {{-- Les packs en chiffres : prix, courses, prix de la course --}}
            <div class="mt-5 grid grid-cols-3 gap-2">
                @foreach ($delivery['packs'] as $pack)
                    <div class="rounded-2xl bg-brand-50 px-2 py-3 text-center ring-1 ring-brand-200">
                        <p class="text-lg font-bold tracking-tight whitespace-nowrap sm:text-xl">{{ number_format($pack['price'], 0, ',', ' ') }} F</p>
                        <p class="text-xs text-brand-900">{{ number_format($pack['deliveries'], 0, ',', ' ') }} courses</p>
                        <p class="text-xs text-slate-600">{{ (int) ceil($pack['price'] / max(1, $pack['deliveries'])) }} F la course</p>
                    </div>
                @endforeach
            </div>
            <p class="mt-2 text-xs text-slate-500">Vous rechargez quand vous voulez, par Wave.</p>
        @endif
        <ul class="mt-6 space-y-3 text-sm text-slate-700">
            @foreach ([
                'Tout le gratuit',
                'Assignation automatique : chaque course va seule au bon livreur',
                'Paiement à la porte vérifié (Wave, Orange Money)',
                'Surveillance des livreurs et preuve d\'appel',
                'Confirmation du client le matin',
                'Jibiat IA et les autres modules avancés',
            ] as $line)
                <li class="flex gap-2"><x-marketing.icon name="check" class="mt-0.5 size-4 shrink-0 text-brand-600" /><span>{{ $line }}</span></li>
            @endforeach
            <li class="flex gap-2"><x-marketing.icon name="check" class="mt-0.5 size-4 shrink-0 text-brand-600" /><span>Une course annulée ou échouée ne coûte rien</span></li>
        </ul>
        @if ($delivery['welcome'] > 0)
            <p class="mt-5 text-sm font-semibold text-emerald-700">{{ number_format($delivery['welcome'], 0, ',', ' ') }} courses Pro offertes à l'inscription.</p>
        @endif
        @if ($signupUrl || $demoUrl)
            <div class="mt-auto pt-8">
                <a href="{{ $signupUrl ?: $demoUrl }}" class="btn-brand w-full" @unless ($signupUrl) rel="noopener" target="_blank" @endunless>
                    {{ $signupUrl ? 'Créer mon espace gratuit' : 'Nous contacter' }}
                </a>
            </div>
        @endif
    </div>
</div>
