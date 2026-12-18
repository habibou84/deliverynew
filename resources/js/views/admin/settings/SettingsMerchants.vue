<template>
  <SettingsPage icon="🏪" title="Réglages clients" intro="Comment les e-commerçants rejoignent votre entreprise et ce qu'ils peuvent changer sur leurs courses." back="/admin/marchands" back-label="E-commerçants">
    <template v-if="form">
      <MerchantSignupBlock :form="form" />
      <DirectoryBlock :form="form" />
      <EditApprovalBlock :form="form" />
      <LiveOfferBlock />

      <ReferralDue />

      <!-- Invitation sur Jibiat Marchand (le parrainage, sa part d'abonnement et sa liste ne s'affichent plus) -->
      <section v-if="inviteUrl" class="card p-4 space-y-3">
        <h2 class="font-semibold">Inviter vos e-commerçants sur Jibiat Marchand</h2>
        <p class="text-sm text-slate-600">
          Jibiat Marchand gère leurs commandes, leur stock et leur boutique en ligne, et vous envoie leurs courses toutes seules.
          Avec votre lien, vous êtes <strong>aussitôt leur entreprise de livraison</strong> : dès qu'ils créent leur boutique,
          elle est reliée à vous, sans rien valider.
        </p>
        <div class="flex flex-wrap items-start gap-4">
          <img v-if="qr" :src="qr" alt="QR code du lien d'invitation" class="h-32 w-32 rounded-lg border border-slate-200 bg-white p-1">
          <div class="min-w-0 flex-1 space-y-2">
            <div class="flex flex-wrap items-center gap-2">
              <input :value="inviteUrl" class="input flex-1 min-w-0 text-sm" readonly aria-label="Lien d'invitation" @focus="$event.target.select()">
              <button type="button" class="btn-secondary" @click="copy">{{ copied ? 'Copié ✓' : 'Copier' }}</button>
              <button type="button" class="btn-primary" @click="openInvite">Envoyer à un e-commerçant</button>
            </div>
            <p class="text-xs text-slate-600">Le QR code s'imprime ou se montre au ramassage : l'e-commerçant le scanne avec son téléphone. Le bouton « Inviter un e-commerçant » du menu fait la même chose depuis n'importe quel écran, pour toute votre équipe.</p>
          </div>
        </div>
      </section>
      <SaveBar :dirty="dirty" :saving="saving" :error="error" @save="save" @reset="reset" />
    </template>
  </SettingsPage>
</template>

<script setup>
import SettingsPage from '../../../components/settings/SettingsPage.vue'
import SaveBar from '../../../components/settings/SaveBar.vue'
import DirectoryBlock from '../../../components/settings/blocks/DirectoryBlock.vue'
import EditApprovalBlock from '../../../components/settings/blocks/EditApprovalBlock.vue'
import LiveOfferBlock from '../../../components/settings/LiveOfferBlock.vue'
import MerchantSignupBlock from '../../../components/settings/blocks/MerchantSignupBlock.vue'
import ReferralDue from '../../../components/merchant/ReferralDue.vue'
import { useCompanySettings } from '../../../composables/useCompanySettings'
import { computed, ref, watch } from 'vue'
import QRCode from 'qrcode'
import { useAuthStore } from '../../../stores/auth'
import { openInvite } from '../../../composables/useInviteMerchant'

const auth = useAuthStore()

// Lien d'invitation Jibiat Marchand (entreprise reliée dès l'inscription) : le lien court
const inviteUrl = computed(() => auth.user?.company?.jibiat_marchand_short_url || auth.user?.company?.jibiat_marchand_invite_url)
const qr = ref(null)
watch(inviteUrl, async (url) => {
  qr.value = url ? await QRCode.toDataURL(url, { margin: 1, width: 256 }).catch(() => null) : null
}, { immediate: true })

const copied = ref(false)
async function copy() {
  try {
    await navigator.clipboard.writeText(inviteUrl.value)
    copied.value = true
    setTimeout(() => (copied.value = false), 2000)
  } catch {
    // Copie refusée par le navigateur : le lien reste sélectionnable
  }
}

const { form, dirty, saving, error, save, reset } = useCompanySettings(['merchant_signup', 'merchant_signup_verify', 'directory_listed', 'directory_pitch', 'merchant_edit_approval'])
</script>
