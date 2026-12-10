<template>
  <!-- Première connexion après le passage à l'offre gratuite et Pro : ce qui est gratuit, ce qui est Pro -->
  <Modal :open="open" :title="signup ? 'Bienvenue : Jibiat est gratuit' : 'Votre offre a changé : Jibiat est maintenant gratuit'" @close="close()">
    <div class="space-y-4 text-sm">
      <p class="text-slate-700">
        Gérer votre entreprise de livraison vous-même ne coûte rien, sans limite de durée.
        Avec le Pro, Jibiat travaille à votre place, et vous payez seulement à la course livrée.
      </p>
      <div class="grid gap-3 sm:grid-cols-2">
        <div class="rounded-lg border border-slate-200 p-3">
          <p class="font-semibold">Gratuit, pour toujours</p>
          <ul class="mt-2 space-y-1 text-slate-700">
            <li>✓ Créer et suivre vos courses</li>
            <li>✓ Assigner vos livreurs vous-même</li>
            <li>✓ Caisse et paiement de vos e-commerçants</li>
            <li>✓ Vos e-commerçants et leur espace</li>
          </ul>
        </div>
        <div class="rounded-lg border border-amber-300 bg-amber-50 p-3">
          <p class="flex items-center gap-2 font-semibold">Pro <span class="rounded bg-amber-400 px-1.5 py-0.5 text-[10px] font-bold leading-none text-slate-900">PRO</span></p>
          <ul class="mt-2 space-y-1 text-slate-700">
            <li>✓ Courses assignées toutes seules, chemin retour</li>
            <li>✓ Paiement à la porte (Wave, Orange Money)</li>
            <li>✓ Clients prévenus, confirmation le matin</li>
            <li>✓ Contrôle des livreurs, preuve d'appel</li>
          </ul>
        </div>
      </div>
      <p v-if="pro?.welcome && pro.credits > 0" class="rounded-lg bg-emerald-50 p-3 text-emerald-900">
        🎁 <strong>{{ pro.welcome }} courses Pro vous sont offertes</strong> pour l'essayer : il vous en reste {{ pro.credits }}.
        Une course est retirée du solde à chaque livraison réussie.
      </p>
      <p class="text-slate-700">
        <template v-if="!signup">Vos réglages sont gardés : tant que le Pro marche, tout continue comme avant. </template>
        Ce qui dépend du Pro porte la pastille <span class="rounded bg-amber-400 px-1.5 py-0.5 text-[10px] font-bold leading-none text-slate-900">PRO</span>,
        et votre solde s'affiche en bas du menu. Solde épuisé : vos courses continuent, seuls les modules du Pro s'arrêtent.
      </p>
      <div class="flex flex-wrap justify-end gap-2">
        <button type="button" class="btn-secondary" @click="close('/admin/abonnement')">Voir l'offre Pro</button>
        <button type="button" class="btn-primary" @click="close()">J'ai compris</button>
      </div>
    </div>
  </Modal>
</template>

<script setup>
import { computed } from 'vue'
import { useRouter } from 'vue-router'
import http from '../../bootstrap/axios'
import { useAuthStore } from '../../stores/auth'
import Modal from '../Modal.vue'

const auth = useAuthStore()
const router = useRouter()
const pro = computed(() => auth.pro)
// Pas pendant une session d'assistance : le message attend la personne elle-même
const open = computed(() => !!pro.value?.intro && !auth.user?.support_session)
const signup = computed(() => pro.value?.intro === 'signup')

function close(to) {
  if (auth.user?.company?.pro) auth.user.company.pro.intro = null
  http.post('/subscription/pro/intro-seen').catch(() => {})
  if (to) router.push(to)
}
</script>
