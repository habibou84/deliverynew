<template>
  <!-- Signe de vie du téléphone des paiements (application Passerelle) : batterie, branchement, problèmes en cours -->
  <div class="space-y-1 text-xs">
    <p v-if="app">
      <a :href="app.download_url" class="font-medium text-blue-600 underline">⬇ Télécharger l'application Passerelle (version {{ app.version_name }})</a>
      <span class="text-slate-600"> · à ouvrir depuis le téléphone des paiements ; elle s'installe par-dessus l'ancienne version.</span>
    </p>
    <template v-if="linked">
    <p v-if="!health?.monitored" class="text-slate-600">
      Ce téléphone n'est pas encore surveillé : installez la dernière version de l'application Passerelle pour être prévenu s'il s'éteint ou se débranche.
    </p>
    <template v-else>
      <p v-for="problem in health.problems" :key="problem.code" class="rounded-lg bg-red-50 p-2 font-medium text-red-800">📵 {{ problem.label }}</p>
      <p v-if="!health.problems.length" class="text-emerald-700">
        ✓ Téléphone surveillé<span v-if="health.battery !== null"> · batterie {{ health.battery }} %{{ health.charging ? ', branché' : (health.charging === false ? ', débranché' : '') }}</span><span v-if="health.version"> · version {{ health.version }}</span>
      </p>
      </template>
    </template>
  </div>
</template>

<script setup>
defineProps({
  linked: { type: Boolean, default: false },
  health: { type: Object, default: null },
  app: { type: Object, default: null },
})
</script>
