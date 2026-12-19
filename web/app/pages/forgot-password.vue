<script setup lang="ts">
const { t } = useI18n()
useHead({ title: t('auth.forgot') + ' | TicketKatun', meta: [{ name: 'robots', content: 'noindex' }] })
const route = useRoute()
// Which login page asked: each account table has its own reset links.
const portal = computed(() => (['customer', 'organizer', 'admin'].includes(String(route.query.portal)) ? String(route.query.portal) : 'customer'))
const email = ref('')
const sent = ref(false)
const busy = ref(false)
async function submit() {
  busy.value = true
  try { await api('/auth/forgot-password', { method: 'POST', body: { email: email.value, portal: portal.value } }) } catch { /* same answer either way */ }
  sent.value = true
  busy.value = false
}
</script>

<template>
  <div class="container-page max-w-md py-10">
    <h1 class="font-display text-2xl font-bold text-night">{{ t('auth.forgot') }}</h1>
    <UiAlert v-if="sent" tone="success" class="mt-6">{{ t('auth.reset_sent') }}</UiAlert>
    <form v-else class="mt-6 space-y-4" @submit.prevent="submit">
      <UiField v-slot="{ id }" :label="t('checkout.email')"><input :id="id" v-model.trim="email" type="email" class="field-input" required autocomplete="email" /></UiField>
      <UiButton type="submit" block :loading="busy">{{ t('checkout.continue') }}</UiButton>
    </form>
  </div>
</template>
