<template>
  <!-- Espace e-commerçant de l'entreprise coupé : les livraisons se gèrent dans Jibiat Marchand -->
  <div class="space-y-4 text-center">
    <div class="mx-auto grid h-16 w-16 place-items-center rounded-2xl bg-emerald-50 text-3xl" aria-hidden="true">🛍️</div>
    <div>
      <h1 class="text-2xl font-extrabold tracking-tight">Vos livraisons sont dans Jibiat Marchand</h1>
      <p class="mt-2 text-slate-600">
        {{ company || 'Cette entreprise' }} livre vos colis comme avant. Pour créer vos courses, les suivre et voir votre argent,
        utilisez l'application Jibiat Marchand : votre boutique s'y relie à {{ company || 'l\'entreprise' }} en un toucher.
      </p>
    </div>
    <a :href="url" class="btn-primary inline-flex w-full justify-center !py-3 text-base" rel="noopener">Ouvrir Jibiat Marchand</a>
    <p class="text-sm text-slate-600">Gratuit pour commencer. Vos courses déjà créées y sont reprises dès que la boutique est reliée.</p>
    <slot />
  </div>
</template>

<script setup>
defineProps({
  url: { type: String, required: true },
  company: { type: String, default: '' },
})
</script>
