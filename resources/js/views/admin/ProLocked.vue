<template>
  <!-- Module du Pro à l'arrêt, ou d'une formule payante : la page reste dans le menu et dit pourquoi elle est fermée -->
  <div class="mx-auto max-w-xl">
    <section v-if="!pro" class="card space-y-4 p-6 text-center">
      <p class="text-4xl" aria-hidden="true">🔒</p>
      <h1 class="text-xl font-bold">{{ module.label }}</h1>
      <p class="font-semibold text-amber-700">Disponible avec {{ planName ? `la formule ${planName}` : 'une formule payante' }}</p>
      <p class="text-slate-600">{{ module.text }}</p>
      <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
        Votre formule actuelle ne le comprend pas. Vos courses, vos livreurs et votre caisse continuent comme d'habitude :
        prenez {{ planName ? `la formule ${planName}` : 'une formule payante' }} pour l'ouvrir, dès le paiement validé.
      </p>
      <div class="flex flex-wrap justify-center gap-2">
        <RouterLink v-if="auth.can('settings.manage')" to="/admin/abonnement" class="btn-primary">Voir les formules</RouterLink>
        <p v-else class="text-sm text-slate-600">Parlez-en à l'administrateur de votre entreprise.</p>
        <RouterLink to="/admin" class="btn-secondary">Retour à l'accueil</RouterLink>
      </div>
    </section>
    <section v-else class="card space-y-4 p-6 text-center">
      <p class="text-4xl" aria-hidden="true">🔒</p>
      <h1 class="text-xl font-bold">{{ module.label }} fait partie du Pro</h1>
      <p class="text-slate-600">{{ module.text }}</p>
      <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900">
        {{ pro?.enabled === false ? 'Le Pro est éteint.' : 'Votre solde Pro est épuisé.' }}
        Vos courses, vos livreurs et votre caisse continuent comme d'habitude. Vos réglages et vos données de ce module sont gardés :
        tout reprend dès que le Pro marche.
      </p>
      <div class="flex flex-wrap justify-center gap-2">
        <RouterLink v-if="auth.can('settings.manage')" to="/admin/abonnement" class="btn-primary">{{ pro?.enabled === false ? 'Allumer le Pro' : 'Recharger mon solde' }}</RouterLink>
        <p v-else class="text-sm text-slate-600">Parlez-en à l'administrateur de votre entreprise.</p>
        <RouterLink to="/admin" class="btn-secondary">Retour à l'accueil</RouterLink>
      </div>
    </section>
  </div>
</template>

<script setup>
import { computed, watchEffect } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '../../stores/auth'

const MODULES = {
  stock: { label: 'Le stock', text: 'Les produits de vos e-commerçants gardés dans votre entrepôt : entrées, sorties, inventaire, et les courses préparées depuis le stock.' },
  api: { label: 'L\'API', text: 'Clés API et webhooks : les boutiques en ligne de vos e-commerçants envoient leurs courses et reçoivent leur suivi toutes seules.' },
  whatsapp_bot: { label: 'Les courses par WhatsApp', text: 'Vos e-commerçants créent leurs courses en écrivant à votre numéro WhatsApp : le robot demande ce qui manque et crée la course.' },
}

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const pro = computed(() => auth.pro)
const key = computed(() => String(route.query.module || ''))
const planName = computed(() => auth.planPro?.plans?.[key.value] ?? null)
const module = computed(() => MODULES[key.value]
  ?? { label: auth.planPro?.labels?.[key.value] ?? 'Ce module', text: pro.value ? 'Avec le Pro, Jibiat travaille à votre place.' : 'Un module de plus pour que Jibiat travaille à votre place.' })

// Le Pro marche (de nouveau) : on va à la page demandée
watchEffect(() => {
  if (!key.value || auth.hasFeature(key.value)) {
    const back = String(route.query.vers || '')
    router.replace(back.startsWith('/admin') && !back.startsWith('/admin/pro') ? back : '/admin')
  }
})
</script>
