<script setup lang="ts">
const { t, locale } = useI18n()
const localePath = useLocalePath()
const { user } = useAuth()
useHead({ title: t('auth.register_title') + ' | TicketKatun', meta: [{ name: 'robots', content: 'noindex' }] })
const form = reactive({ name: '', email: '', phone: '', password: '' })
const turnstile = ref<string | null>(null)
const busy = ref(false)
const err = ref('')
const fields = ref<Record<string, string[]>>({})
async function submit() {
  busy.value = true
  err.value = ''
  fields.value = {}
  try {
    const r = await api('/auth/register', { method: 'POST', body: { ...form, locale: locale.value, turnstile_token: turnstile.value } })
    user.value = r.user
    await navigateTo(localePath('/my-tickets'))
  } catch (e) {
    if (e instanceof ApiError) fields.value = e.fields
    err.value = errorMessage(e, t)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="container-page max-w-md py-10">
    <h1 class="font-display text-2xl font-bold text-night">{{ t('auth.register_title') }}</h1>
    <p class="mt-1 text-sm text-muted">{{ t('auth.account_optional') }}</p>
    <form class="mt-6 space-y-4" @submit.prevent="submit">
      <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
      <UiField v-slot="{ id }" :label="t('auth.name')" :error="fields.name"><input :id="id" v-model.trim="form.name" class="field-input" autocomplete="name" required /></UiField>
      <UiField v-slot="{ id }" :label="t('checkout.email')" :error="fields.email"><input :id="id" v-model.trim="form.email" type="email" class="field-input" autocomplete="email" /></UiField>
      <UiField v-slot="{ id }" :label="t('checkout.phone')" :error="fields.phone" optional><input :id="id" v-model.trim="form.phone" type="tel" class="field-input" autocomplete="tel" /></UiField>
      <UiField v-slot="{ id, describedby }" :label="t('auth.password')" :hint="t('auth.password_hint')" :error="fields.password"><input :id="id" v-model="form.password" type="password" minlength="10" class="field-input" autocomplete="new-password" required :aria-describedby="describedby" /></UiField>
      <TurnstileWidget v-model="turnstile" />
      <UiButton type="submit" block size="lg" :loading="busy">{{ t('auth.register') }}</UiButton>
    </form>
    <p class="mt-4 text-sm">{{ t('auth.have_account') }} <NuxtLink :to="localePath('/login')" class="font-semibold text-brand-600 underline">{{ t('auth.login') }}</NuxtLink></p>
  </div>
</template>
