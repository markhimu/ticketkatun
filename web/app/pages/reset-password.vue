<script setup lang="ts">
const { t } = useI18n()
const route = useRoute()
const localePath = useLocalePath()
useHead({ title: t('auth.reset_title') + ' | TicketKatun', meta: [{ name: 'robots', content: 'noindex' }] })
const portal = computed(() => (['customer', 'organizer', 'admin'].includes(String(route.query.portal)) ? String(route.query.portal) : 'customer') as 'customer' | 'organizer' | 'admin')
const { loginPathFor } = useAuth()
const password = ref('')
const busy = ref(false)
const err = ref('')
async function submit() {
  busy.value = true
  err.value = ''
  try {
    await api('/auth/reset-password', { method: 'POST', body: { token: route.query.token, email: route.query.email, password: password.value, portal: portal.value } })
    await navigateTo(localePath(loginPathFor(portal.value)))
  } catch (e) {
    err.value = errorMessage(e, t)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="container-page max-w-md py-10">
    <h1 class="font-display text-2xl font-bold text-night">{{ t('auth.reset_title') }}</h1>
    <form class="mt-6 space-y-4" @submit.prevent="submit">
      <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
      <UiField v-slot="{ id, describedby }" :label="t('auth.new_password')" :hint="t('auth.password_hint')"><input :id="id" v-model="password" type="password" minlength="10" class="field-input" required autocomplete="new-password" :aria-describedby="describedby" /></UiField>
      <UiButton type="submit" block :loading="busy">{{ t('common.save') }}</UiButton>
    </form>
  </div>
</template>
