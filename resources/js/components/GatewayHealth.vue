<template>
  <!-- Signe de vie du téléphone des paiements (application Passerelle) : batterie, branchement, problèmes en cours -->
  <div class="space-y-1 text-xs">
    <p v-if="app">
      <a :href="app.download_url" class="font-medium text-blue-600 underline">⬇ Télécharger l'application Passerelle (version {{ app.version_name }})</a>
      <span class="text-slate-600"> · à ouvrir depuis le téléphone des paiements.</span>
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
      <!-- Protection : envois signés par la clé du téléphone, code choisi sur le téléphone pour répondre -->
      <p v-if="health?.protected" :class="health.pin_set ? 'text-emerald-700' : 'text-amber-700'">
        🔒 Téléphone protégé : seul ce téléphone peut annoncer un paiement avec ce code de liaison.
        {{ health.pin_set ? 'Un code est demandé pour répondre « Reçu » depuis le téléphone.' : 'Choisissez le code de validation dans l\'application pour répondre depuis le téléphone.' }}
      </p>
      <p v-else class="rounded-lg bg-amber-50 p-2 font-medium text-amber-800">
        ⚠ Ancienne application : ses envois ne sont pas signés et elle ne peut plus répondre « Reçu » depuis le téléphone. Désinstallez-la du téléphone,
        installez la nouvelle version, puis reliez de nouveau le téléphone (nouveau code de liaison).
      </p>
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
