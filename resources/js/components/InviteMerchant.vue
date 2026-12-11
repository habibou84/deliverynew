<template>
  <Modal :open="inviteOpen" title="Inviter un e-commerçant" @close="inviteOpen = false">
    <div class="space-y-4">
      <p class="text-sm text-slate-600">
        Il crée sa boutique sur Jibiat Marchand avec votre lien : <strong>vous êtes aussitôt son entreprise de livraison</strong>,
        sans rien valider, et ses courses arrivent chez vous toutes seules.
      </p>

      <!-- Envoi à un numéro : WhatsApp s'ouvre sur sa conversation, message prêt -->
      <form class="space-y-2" @submit.prevent="send">
        <label class="label" for="invite-phone">Son numéro WhatsApp</label>
        <div class="flex gap-2">
          <input id="invite-phone" ref="phoneInput" v-model="phone" type="tel" inputmode="tel" autocomplete="off" class="input min-w-0 flex-1" placeholder="07 00 00 00 00">
          <button class="btn-primary shrink-0" :disabled="sending">{{ sending ? 'Un instant…' : 'Envoyer par WhatsApp' }}</button>
        </div>
        <p v-if="error" class="text-sm text-red-700" role="alert">{{ error }}</p>
        <p v-else class="text-xs text-slate-600">Sans numéro, WhatsApp vous laisse choisir le contact ou le groupe.</p>
      </form>

      <div class="flex flex-wrap items-center gap-2 border-t pt-3">
        <input :value="url" class="input min-w-0 flex-1 text-sm" readonly aria-label="Lien d'invitation" @focus="$event.target.select()">
        <button type="button" class="btn-secondary" @click="copy">{{ copied ? 'Copié ✓' : 'Copier' }}</button>
        <button v-if="canShare" type="button" class="btn-secondary" @click="share">Partager</button>
      </div>

      <div v-if="qr" class="flex items-center gap-3 border-t pt-3">
        <img :src="qr" alt="QR code du lien d'invitation" class="h-36 w-36 shrink-0 rounded-lg border border-slate-200 bg-white p-1">
        <p class="text-sm text-slate-600">Au ramassage, montrez ce QR code : l'e-commerçant le scanne avec son téléphone et crée sa boutique.</p>
      </div>
    </div>
  </Modal>
</template>

<script setup>
import { computed, nextTick, ref, watch } from 'vue'
import QRCode from 'qrcode'
import http from '../bootstrap/axios'
import Modal from './Modal.vue'
import { inviteOpen } from '../composables/useInviteMerchant'
import { useAuthStore } from '../stores/auth'

/**
 * Invitation d'un e-commerçant sur Jibiat Marchand, à un toucher depuis tout l'espace de l'équipe : envoi WhatsApp à
 * son numéro, copie, partage du téléphone, QR code. Inscrit avec ce lien, il est relié à l'entreprise sans validation.
 */
const auth = useAuthStore()
const url = computed(() => auth.user?.company?.jibiat_marchand_short_url || auth.user?.company?.jibiat_marchand_url || '')
const fallbackText = computed(() => `Gérez vos commandes, votre stock et votre boutique en ligne avec Jibiat Marchand, et envoyez-nous vos courses en un clic. Avec notre lien, nous sommes déjà votre entreprise de livraison : ${url.value}`)

const phone = ref('')
const phoneInput = ref(null)
const sending = ref(false)
const error = ref('')
const copied = ref(false)
const qr = ref(null)
const canShare = typeof navigator !== 'undefined' && typeof navigator.share === 'function'

watch(inviteOpen, async (open) => {
  if (!open) return
  phone.value = ''
  error.value = ''
  copied.value = false
  qr.value = url.value ? await QRCode.toDataURL(url.value, { margin: 1, width: 320 }).catch(() => null) : null
  await nextTick()
  phoneInput.value?.focus()
})

// Message et lien WhatsApp préparés par le serveur (numéro mis au format international)
async function invitation() {
  return (await http.post('/jibiat-marchand/invitation', { phone: phone.value.trim() || null })).data.data
}

async function send() {
  error.value = ''
  sending.value = true
  // Fenêtre ouverte dans le geste de l'utilisateur, sinon le navigateur la bloque après l'appel au serveur
  const tab = window.open('', '_blank')
  try {
    const { whatsapp_link: link } = await invitation()
    if (tab) tab.location = link
    else window.location.href = link
    phone.value = ''
  } catch (e) {
    tab?.close()
    error.value = e.response?.data?.errors?.phone?.[0] || e.response?.data?.message || 'Envoi impossible : copiez le lien ci-dessous.'
  } finally {
    sending.value = false
  }
}

async function copy() {
  try {
    await navigator.clipboard.writeText(url.value)
    copied.value = true
    setTimeout(() => (copied.value = false), 2000)
  } catch {
    // Copie refusée par le navigateur : le lien reste sélectionnable
  }
}

async function share() {
  let text = fallbackText.value
  try {
    text = (await invitation()).text
  } catch {
    // Serveur injoignable ou numéro mal saisi : message de secours
  }
  navigator.share({ text }).catch(() => {})
}
</script>
