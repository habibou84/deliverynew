<template>
  <SettingsPage icon="⚡" title="Automatisation" intro="Ce qui se fait tout seul pour les livraisons : validation des courses, journée, ramassages et livraisons confiés aux livreurs." back="/admin" back-label="Accueil">
    <!-- Tout ce qui règle le travail des livreurs, à un clic -->
    <div class="grid gap-2 sm:grid-cols-2">
      <RouterLink v-for="l in links" :key="l.to" :to="l.to" class="card flex items-center gap-3 p-4 hover:border-slate-400">
        <Icone :nom="l.icon" class="text-slate-700" />
        <span class="min-w-0 flex-1">
          <span class="block font-semibold">{{ l.title }}</span>
          <span class="block text-sm text-slate-600">{{ l.text }}</span>
        </span>
        <span class="text-slate-600" aria-hidden="true">›</span>
      </RouterLink>
    </div>
    <template v-if="form">
      <component :is="BLOCKS[key].component" :data-guide="`block-${key}`" v-for="key in KEYS" :key="key" :form="form" />
      <SaveBar :dirty="dirty" :saving="saving" :error="error" @save="save" @reset="reset" />
    </template>
  </SettingsPage>
</template>

<script setup>
import { computed } from 'vue'
import { RouterLink } from 'vue-router'
import SettingsPage from '../../../components/settings/SettingsPage.vue'
import SaveBar from '../../../components/settings/SaveBar.vue'
import { BLOCKS, fieldsOf } from '../../../components/settings/blocks'
import Icone from '../../../components/ui/Icone.vue'
import { useCompanySettings } from '../../../composables/useCompanySettings'
import { useAuthStore } from '../../../stores/auth'

/**
 * Livraison › Automatisation : validation automatique, journée (heure limite, conseil d'ouverture ou de fermeture),
 * ramassage et livraison confiés automatiquement, acceptation des missions. Mêmes blocs que les panneaux ⚙️.
 */
const auth = useAuthStore()
const links = computed(() => [
  { to: '/admin/planning', icon: 'planning', title: 'Planning', text: 'Qui ramasse et qui livre où et quand, les remplaçants, et le bouton pour suspendre l\'automatisation.', permission: 'orders.dispatch' },
  { to: '/admin/reglages/courses', icon: 'regles-livreurs', title: 'Règles de livraison', text: 'Relais entre livreurs, code de livraison, hors connexion, retours, dépôt.', permission: 'settings.manage' },
  { to: '/admin/paie-livreurs', icon: 'paie', title: 'Règles de paie', text: 'Salaire, montant par étape, primes d\'objectifs.', permission: 'settings.manage' },
  { to: '/admin/livreurs', icon: 'livreur', title: 'Livreurs', text: 'Zones, limites de colis et d\'argent, fin de service de chaque livreur.', permission: 'orders.dispatch' },
].filter((l) => auth.can(l.permission)))

const KEYS = ['validation', 'day', 'autoPickup', 'autoDelivery', 'returnTrip', 'acceptance']
const { form, dirty, saving, error, save, reset } = useCompanySettings(fieldsOf(KEYS))
</script>
