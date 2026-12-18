<template>
  <SettingsPage icon="🛵" title="Règles de livraison" intro="Le travail des livreurs sur le terrain (relais entre livreurs, code de livraison, hors connexion, retours, dépôt) la confirmation du client le matin et les courses pas ramassées à leur date. La validation, la journée et l'automatisation sont dans Livraison › Automatisation.">
    <template v-if="form">
      <component :is="BLOCKS[key].component" :data-guide="`block-${key}`" v-for="key in KEYS" :key="key" :form="form" />
      <SaveBar :dirty="dirty" :saving="saving" :error="error" @save="save" @reset="reset" />
    </template>
  </SettingsPage>
</template>

<script setup>
import SettingsPage from '../../../components/settings/SettingsPage.vue'
import SaveBar from '../../../components/settings/SaveBar.vue'
import { BLOCKS, fieldsOf } from '../../../components/settings/blocks'
import { useCompanySettings } from '../../../composables/useCompanySettings'

// Livraison › Règles de livraison. Mêmes blocs que les panneaux ⚙️ des pages Livreurs et Planning des livreurs
// (automatisation : page Automatisation ; modifications des e-commerçants : Réglages clients)
const KEYS = ['couriers', 'paymentAsk', 'doorPayment', 'reschedule']
const { form, dirty, saving, error, save, reset } = useCompanySettings(fieldsOf(KEYS))
</script>
