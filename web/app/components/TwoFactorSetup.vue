<script setup lang="ts">
const { t } = useI18n()
const { user, fetchUser } = useAuth()
const secret = ref<{ secret: string; otpauth_url: string } | null>(null)
const code = ref('')
const err = ref('')
const busy = ref(false)
async function start() {
  err.value = ''
  try { secret.value = await api('/auth/two-factor/setup', { method: 'POST' }) } catch (e) { err.value = errorMessage(e, t) }
}
async function confirm() {
  busy.value = true
  err.value = ''
  try {
    await api('/auth/two-factor/confirm', { method: 'POST', body: { code: code.value } })
    secret.value = null
    await fetchUser(true)
  } catch (e) { err.value = errorMessage(e, t) } finally { busy.value = false }
}
</script>

<template>
  <section class="rounded-xl border border-line bg-white p-5">
    <h2 class="text-lg font-semibold">{{ t('org.twofa.title') }}</h2>
    <UiAlert v-if="err" tone="error" class="mt-3">{{ err }}</UiAlert>
    <p v-if="user?.two_factor_enabled" class="mt-2 flex items-center gap-2 text-ok"><UiIcon name="check" class="size-5" />{{ t('org.twofa.on') }}</p>
    <template v-else>
      <p class="mt-2 text-sm text-muted">{{ t('org.twofa.text') }}</p>
      <UiButton v-if="!secret" class="mt-3" @click="start">{{ t('org.twofa.start') }}</UiButton>
      <form v-else class="mt-3 space-y-3" @submit.prevent="confirm">
        <p class="text-sm">{{ t('org.twofa.key') }}</p>
        <p class="break-all rounded bg-surface p-3 font-mono text-sm">{{ secret.secret }}</p>
        <a :href="secret.otpauth_url" class="text-sm text-brand-600 underline">{{ t('org.twofa.open_app') }}</a>
        <UiField v-slot="{ id }" :label="t('auth.two_factor')"><input :id="id" v-model="code" class="field-input w-40 text-center tracking-widest" inputmode="numeric" maxlength="6" required /></UiField>
        <UiButton type="submit" :loading="busy">{{ t('auth.verify') }}</UiButton>
      </form>
    </template>
  </section>
</template>
