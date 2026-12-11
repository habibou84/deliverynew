import { ref } from 'vue'

/** Fenêtre « Inviter un e-commerçant » (lien Jibiat Marchand de l'entreprise) : ouverte depuis n'importe quel écran */
export const inviteOpen = ref(false)
export const openInvite = () => { inviteOpen.value = true }
