<script setup lang="ts">
/** Password + authenticator login for the organizer and admin portals (each reads only its own account table). */
import type { LoginResult, Portal } from '~/composables/useAuth'
const props = defineProps<{ portal: Exclude<Portal, 'customer'>; title: string; subtitle: string }>()
const { t } = useI18n()
const localePath = useLocalePath()
const route = useRoute()
const { setUser, homeFor } = useAuth()

const identifier = ref('')
const password = ref('')
const challenge = ref<string | null>(null)
const totp = ref('')
const turnstile = ref<string | null>(null)
const busy = ref(false)
const err = ref('')

async function finish(r: LoginResult) {
  if (r.two_factor_required && r.challenge) {
    challenge.value = r.challenge
    return
  }
  if (r.user) {
    setUser(r.user)
    await navigateTo(safeRedirect(route.query.redirect, localePath(homeFor(r.user))))
  }
}
async function run(fn: () => Promise<void>) {
  busy.value = true
  err.value = ''
  try { await fn() } catch (e) { err.value = errorMessage(e, t) } finally { busy.value = false }
}
const passwordLogin = () => run(async () => {
  await finish(await api<LoginResult>('/auth/login', { method: 'POST', body: { portal: props.portal, login: identifier.value, password: password.value, turnstile_token: turnstile.value } }))
  password.value = ''
})
const twoFactor = () => run(async () => {
  await finish(await api<LoginResult>('/auth/two-factor-challenge', { method: 'POST', body: { challenge: challenge.value, code: totp.value } }))
})
watch(totp, (v) => { if (v.replace(/\D/g, '').length === 6 && !busy.value) twoFactor() })
</script>

<template>
  <div class="container-page flex justify-center py-12 sm:py-16">
    <div class="w-full max-w-md rounded-3xl bg-white p-6 shadow-sm ring-1 ring-line sm:p-8">
      <AppLogo />
      <h1 class="mt-6 font-display text-2xl font-bold text-night">{{ challenge ? t('auth.two_factor_title') : title }}</h1>
      <p class="mt-1.5 text-[15px] text-muted">{{ challenge ? t('auth.two_factor_text') : subtitle }}</p>
      <UiAlert v-if="err" tone="error" class="mt-5">{{ err }}</UiAlert>

      <form v-if="challenge" class="mt-6 space-y-4" @submit.prevent="twoFactor">
        <UiField v-slot="{ id }" :label="t('auth.two_factor_code')">
          <input :id="id" v-model="totp" class="field-input tabular text-center text-2xl tracking-[0.4em]" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus />
        </UiField>
        <UiButton type="submit" size="lg" block :loading="busy">{{ t('auth.verify') }}</UiButton>
        <button type="button" class="w-full text-sm font-semibold text-muted hover:text-ink" @click="challenge = null; totp = ''">{{ t('common.back') }}</button>
      </form>

      <form v-else class="mt-6 space-y-4" @submit.prevent="passwordLogin">
        <UiField v-slot="{ id }" :label="t('auth.login_field')">
          <input :id="id" v-model.trim="identifier" class="field-input" autocomplete="username" required maxlength="191" />
        </UiField>
        <UiField v-slot="{ id }" :label="t('auth.password')">
          <input :id="id" v-model="password" type="password" class="field-input" autocomplete="current-password" required maxlength="191" />
        </UiField>
        <TurnstileWidget v-model="turnstile" />
        <UiButton type="submit" size="lg" block :loading="busy">{{ t('nav.login') }}</UiButton>
        <NuxtLink :to="localePath('/forgot-password') + '?portal=' + portal" class="block text-center text-sm font-semibold text-brand-600 hover:underline">{{ t('auth.forgot') }}</NuxtLink>
      </form>
      <slot />
    </div>
  </div>
</template>
