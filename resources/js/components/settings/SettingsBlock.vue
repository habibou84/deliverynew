<template>
  <!-- Un bloc de réglages : carte dans la page Réglages, section simple dans le panneau d'une page -->
  <section :class="panel ? 'space-y-3 border-b border-slate-100 pb-4 last:border-0' : 'card p-4 space-y-3'">
    <component :is="panel ? 'h3' : 'h2'" v-if="title" class="flex flex-wrap items-center gap-2 font-semibold">{{ title }}<ProBadge v-if="pro" :feature="pro" /></component>
    <slot />
  </section>
</template>

<script setup>
import ProBadge from '../pro/ProBadge.vue'

// « pro » : clé du module dont dépend ce réglage (pastille « PRO » pour une entreprise à la course livrée)
defineProps({ title: { type: String, default: '' }, panel: Boolean, pro: { type: String, default: '' } })
</script>
