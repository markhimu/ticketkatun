<script setup lang="ts">
const { t } = useI18n()
const localePath = useLocalePath()
const { user, org } = useAuth()
useHead({ title: t('auth.organizer_title') + ' | TicketKatun', meta: [{ name: 'robots', content: 'noindex' }] })
const form = reactive({ name: '', email: '', phone: '', password: '', organization_name: '', accept_terms: false })
const turnstile = ref<string | null>(null)
const busy = ref(false)
const err = ref('')
const fields = ref<Record<string, string[]>>({})
async function submit() {
  busy.value = true
  err.value = ''
  fields.value = {}
  try {
    const r = await api('/auth/register-organizer', { method: 'POST', body: { ...form, turnstile_token: turnstile.value } })
    user.value = r.user
    org.value = r.user.memberships[0]?.organization_id ?? null
    await navigateTo(localePath('/organizer/settings'))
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
    <h1 class="font-display text-2xl font-bold text-night">{{ t('auth.organizer_title') }}</h1>
    <form class="mt-6 space-y-4" @submit.prevent="submit">
      <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
      <UiField v-slot="{ id }" :label="t('auth.organization_name')" :error="fields.organization_name"><input :id="id" v-model.trim="form.organization_name" class="field-input" required /></UiField>
      <UiField v-slot="{ id }" :label="t('auth.name')" :error="fields.name"><input :id="id" v-model.trim="form.name" class="field-input" autocomplete="name" required /></UiField>
      <UiField v-slot="{ id }" :label="t('checkout.email')" :error="fields.email"><input :id="id" v-model.trim="form.email" type="email" class="field-input" autocomplete="email" required /></UiField>
      <UiField v-slot="{ id }" :label="t('checkout.phone')" :error="fields.phone"><input :id="id" v-model.trim="form.phone" type="tel" class="field-input" autocomplete="tel" required /></UiField>
      <UiField v-slot="{ id, describedby }" :label="t('auth.password')" :hint="t('auth.password_hint')" :error="fields.password"><input :id="id" v-model="form.password" type="password" minlength="10" class="field-input" autocomplete="new-password" required :aria-describedby="describedby" /></UiField>
      <label class="flex items-start gap-2 text-sm"><input v-model="form.accept_terms" type="checkbox" class="mt-1" required /> {{ t('auth.accept_terms') }}</label>
      <TurnstileWidget v-model="turnstile" />
      <UiButton type="submit" block size="lg" :loading="busy">{{ t('auth.register') }}</UiButton>
    </form>
  </div>
</template>
