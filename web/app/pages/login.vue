<script setup lang="ts">
import type { AuthUser, LoginResult } from '~/composables/useAuth'
const { t, locale } = useI18n()
const localePath = useLocalePath()
const route = useRoute()
const { setUser, homeFor } = useAuth()
const settings = await useSiteSettings()
useHead({ title: t('auth.login_title') + ' | TicketKatun', meta: [{ name: 'robots', content: 'noindex' }] })

type Mode = 'code' | 'password'
const otpEnabled = computed(() => settings.value.auth.email_otp || settings.value.auth.sms_otp)
const mode = ref<Mode>(otpEnabled.value ? 'code' : 'password')
const identifier = ref('')
const password = ref('')
const otp = ref('')
const otpSent = ref<{ channel: string; to: string } | null>(null)
const resendIn = ref(0)
const challenge = ref<string | null>(null)
const totp = ref('')
const turnstile = ref<string | null>(null)
const busy = ref(false)
const err = ref('')
let resendTimer: ReturnType<typeof setInterval> | undefined

const idHint = computed(() => {
  const a = settings.value.auth
  return a.email_otp && a.sms_otp ? t('auth.id_hint_both') : a.email_otp ? t('auth.id_hint_email') : t('auth.id_hint_phone')
})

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

function startResendTimer(seconds: number) {
  resendIn.value = seconds
  clearInterval(resendTimer)
  resendTimer = setInterval(() => { resendIn.value = Math.max(0, resendIn.value - 1); if (!resendIn.value) clearInterval(resendTimer) }, 1000)
}
onBeforeUnmount(() => clearInterval(resendTimer))

const sendCode = () => run(async () => {
  const r = await api<{ channel: string; to: string; resend_in: number }>('/auth/otp/request', { method: 'POST', body: { identifier: identifier.value, locale: locale.value, turnstile_token: turnstile.value } })
  otpSent.value = { channel: r.channel, to: r.to }
  otp.value = ''
  startResendTimer(r.resend_in)
})
const verifyCode = () => run(async () => {
  await finish(await api<LoginResult>('/auth/otp/verify', { method: 'POST', body: { identifier: identifier.value, code: otp.value, locale: locale.value } }))
})
const passwordLogin = () => run(async () => {
  await finish(await api<LoginResult>('/auth/login', { method: 'POST', body: { portal: 'customer', login: identifier.value, password: password.value, turnstile_token: turnstile.value } }))
})
const twoFactor = () => run(async () => {
  await finish(await api<LoginResult>('/auth/two-factor-challenge', { method: 'POST', body: { challenge: challenge.value, code: totp.value } }))
})
watch(otp, (v) => { if (v.replace(/\D/g, '').length === 6 && !busy.value) verifyCode() })

// Google Identity Services: loaded only when the admin turned Google sign-in on.
const googleBtn = ref<HTMLElement | null>(null)
onMounted(() => {
  const clientId = settings.value.auth.google_client_id
  if (!clientId || !googleBtn.value) return
  const s = document.createElement('script')
  s.src = 'https://accounts.google.com/gsi/client'
  s.async = true
  s.onload = () => {
    const g = (window as any).google?.accounts?.id
    if (!g) return
    g.initialize({ client_id: clientId, callback: (resp: { credential: string }) => run(async () => { await finish(await api<LoginResult>('/auth/google', { method: 'POST', body: { credential: resp.credential } })) }) })
    g.renderButton(googleBtn.value, { theme: 'outline', size: 'large', shape: 'pill', width: 320, text: 'continue_with', locale: locale.value === 'bn' ? 'bn' : 'en' })
  }
  document.head.appendChild(s)
})
</script>

<template>
  <div class="container-page grid py-10 sm:py-14 lg:min-h-[calc(100vh-4rem)] lg:grid-cols-2 lg:items-center lg:gap-16">
    <div class="mx-auto w-full max-w-md">
      <h1 class="font-display text-3xl font-bold text-night">{{ challenge ? t('auth.two_factor_title') : t('auth.login_title') }}</h1>
      <p class="mt-2 text-[15px] text-muted">{{ challenge ? t('auth.two_factor_text') : t('auth.login_sub') }}</p>

      <UiAlert v-if="err" tone="error" class="mt-6">{{ err }}</UiAlert>

      <!-- 2FA -->
      <form v-if="challenge" class="mt-6 space-y-4" @submit.prevent="twoFactor">
        <UiField v-slot="{ id }" :label="t('auth.two_factor_code')">
          <input :id="id" v-model="totp" class="field-input tabular text-center text-2xl tracking-[0.4em]" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus />
        </UiField>
        <UiButton type="submit" size="lg" block :loading="busy">{{ t('auth.verify') }}</UiButton>
        <button type="button" class="w-full text-sm font-semibold text-muted hover:text-ink" @click="challenge = null">{{ t('common.back') }}</button>
      </form>

      <template v-else>
        <div v-if="otpEnabled" class="mt-6 grid grid-cols-2 rounded-xl bg-white p-1 ring-1 ring-line" role="tablist">
          <button v-for="m in (['code', 'password'] as Mode[])" :key="m" type="button" role="tab" :aria-selected="mode === m" class="rounded-lg py-2 text-[15px] font-semibold transition" :class="mode === m ? 'bg-night text-white' : 'text-muted hover:text-ink'" @click="mode = m; err = ''">
            {{ t(m === 'code' ? 'auth.tab_code' : 'auth.tab_password') }}
          </button>
        </div>

        <!-- One-time code -->
        <form v-if="mode === 'code' && !otpSent" class="mt-6 space-y-4" @submit.prevent="sendCode">
          <UiField v-slot="{ id }" :label="t('auth.id_label')" :hint="idHint">
            <input :id="id" v-model.trim="identifier" class="field-input" autocomplete="username" required maxlength="191" />
          </UiField>
          <TurnstileWidget v-model="turnstile" />
          <UiButton type="submit" size="lg" block :loading="busy" :disabled="!identifier">{{ t('auth.send_code') }}</UiButton>
        </form>
        <form v-else-if="mode === 'code' && otpSent" class="mt-6 space-y-4" @submit.prevent="verifyCode">
          <p class="rounded-xl bg-verify-50 px-4 py-3 text-[15px] text-verify">{{ t(otpSent.channel === 'sms' ? 'auth.code_sent_sms' : 'auth.code_sent_email', { to: otpSent.to }) }}</p>
          <UiField v-slot="{ id }" :label="t('auth.code_label')">
            <input :id="id" v-model="otp" autofocus class="field-input tabular text-center text-2xl tracking-[0.4em]" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required />
          </UiField>
          <UiButton type="submit" size="lg" block :loading="busy" :disabled="otp.length < 6">{{ t('auth.verify') }}</UiButton>
          <div class="flex items-center justify-between text-sm">
            <button type="button" class="font-semibold text-muted hover:text-ink" @click="otpSent = null">{{ t('auth.change_id') }}</button>
            <button type="button" class="font-semibold text-brand-600 disabled:text-muted" :disabled="resendIn > 0 || busy" @click="sendCode">{{ resendIn > 0 ? t('auth.resend_in', { s: resendIn }) : t('auth.resend') }}</button>
          </div>
        </form>

        <!-- Password -->
        <form v-if="mode === 'password'" class="mt-6 space-y-4" @submit.prevent="passwordLogin">
          <UiField v-slot="{ id }" :label="t('auth.login_field')">
            <input :id="id" v-model.trim="identifier" class="field-input" autocomplete="username" required maxlength="191" />
          </UiField>
          <UiField v-slot="{ id }" :label="t('auth.password')">
            <input :id="id" v-model="password" type="password" class="field-input" autocomplete="current-password" required maxlength="191" />
          </UiField>
          <TurnstileWidget v-model="turnstile" />
          <UiButton type="submit" size="lg" block :loading="busy">{{ t('nav.login') }}</UiButton>
          <NuxtLink :to="localePath('/forgot-password')" class="block text-center text-sm font-semibold text-brand-600 hover:underline">{{ t('auth.forgot') }}</NuxtLink>
        </form>

        <div v-if="settings.auth.google_client_id" class="mt-6">
          <div class="flex items-center gap-3 text-sm text-muted"><span class="h-px flex-1 bg-line" />{{ t('auth.or') }}<span class="h-px flex-1 bg-line" /></div>
          <div ref="googleBtn" class="mt-4 flex justify-center" />
        </div>
        <div v-else ref="googleBtn" class="hidden" />

        <p class="mt-8 text-center text-[15px] text-muted">{{ t('auth.organizer_q') }} <NuxtLink :to="localePath('/organizer/login')" class="font-semibold text-brand-600 hover:underline">{{ t('auth.organizer_login_link') }}</NuxtLink></p>
      </template>
    </div>

    <aside class="relative hidden overflow-hidden rounded-[28px] bg-night p-10 text-white lg:block">
      <img src="/images/crowd.webp" alt="" width="1600" height="900" class="absolute inset-0 h-full w-full object-cover opacity-30" />
      <div class="relative">
        <h2 class="font-display text-[30px] font-bold leading-tight">{{ t('auth.side_title') }}</h2>
        <ul class="mt-8 space-y-4 text-[16px] text-white/85">
          <li v-for="k in ['auth.side_1', 'auth.side_2', 'auth.side_3']" :key="k" class="flex gap-3"><UiIcon name="check" class="mt-1 size-5 shrink-0 text-marigold" />{{ t(k) }}</li>
        </ul>
      </div>
    </aside>
  </div>
</template>
