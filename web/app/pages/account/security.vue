<script setup lang="ts">
definePageMeta({ middleware: 'account' })
const { t, locale } = useI18n()
const { user, setUser, logout } = useAuth()
const localePath = useLocalePath()
useHead({ title: t('account.nav.security') + ' | TicketKatun' })
const sessions = ref<any[] | null>(null)
const err = ref('')
const ok = ref('')
async function load() {
  try { sessions.value = (await api<{ data: any[] }>('/auth/sessions')).data } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
async function revoke(id: number) {
  try { await api('/auth/sessions/' + id, { method: 'DELETE' }); await load() } catch (e) { err.value = errorMessage(e, t) }
}
async function revokeOthers() {
  try { await api('/auth/sessions/revoke-others', { method: 'POST' }); ok.value = t('account.signed_out_others'); await load() } catch (e) { err.value = errorMessage(e, t) }
}
const pw = reactive({ current_password: '', password: '' })
const pwBusy = ref(false)
async function changePassword() {
  pwBusy.value = true; err.value = ''; ok.value = ''
  try {
    setUser((await api('/auth/password', { method: 'PUT', body: pw })).user)
    pw.current_password = ''; pw.password = ''; ok.value = t('account.password_saved'); await load()
  } catch (e) { err.value = errorMessage(e, t) } finally { pwBusy.value = false }
}
function device(ua: string | null) {
  const s = ua || ''
  const os = /Android/i.test(s) ? 'Android' : /iPhone|iPad/i.test(s) ? 'iOS' : /Windows/i.test(s) ? 'Windows' : /Mac OS/i.test(s) ? 'macOS' : /Linux/i.test(s) ? 'Linux' : t('account.unknown_device')
  const br = /Edg\//.test(s) ? 'Edge' : /Chrome\//.test(s) ? 'Chrome' : /Firefox\//.test(s) ? 'Firefox' : /Safari\//.test(s) ? 'Safari' : ''
  return [br, os].filter(Boolean).join(' on ')
}
async function signOut() { await logout(); await navigateTo(localePath('/')) }
</script>

<template>
  <AccountShell :title="t('account.nav.security')">
    <UiAlert v-if="ok" tone="success" class="mb-4">{{ ok }}</UiAlert>
    <UiAlert v-if="err" tone="error" class="mb-4">{{ err }}</UiAlert>
    <div class="grid gap-6 lg:grid-cols-2">
      <section class="rounded-2xl bg-white p-6 ring-1 ring-line">
        <div class="flex items-start justify-between gap-3">
          <div><h2 class="font-semibold text-night">{{ t('account.sessions') }}</h2><p class="mt-1 text-sm text-muted">{{ t('account.sessions_text') }}</p></div>
          <UiButton v-if="(sessions?.length || 0) > 1" size="sm" variant="secondary" @click="revokeOthers">{{ t('account.sign_out_others') }}</UiButton>
        </div>
        <ul class="mt-4 divide-y divide-line">
          <li v-for="s in sessions || []" :key="s.id" class="flex items-center gap-3 py-3">
            <UiIcon name="globe" class="size-5 text-muted" />
            <div class="min-w-0 flex-1">
              <p class="font-semibold text-night">{{ device(s.user_agent) }} <span v-if="s.current" class="ml-1 rounded-full bg-verify-50 px-2 py-0.5 text-xs text-verify">{{ t('account.this_device') }}</span></p>
              <p class="text-sm text-muted">{{ s.ip }}, {{ t('account.last_active', { time: formatEventDate(s.last_used_at || s.created_at, locale) }) }}</p>
            </div>
            <button v-if="!s.current" type="button" class="text-sm font-semibold text-brand-600 hover:underline" @click="revoke(s.id)">{{ t('account.sign_out') }}</button>
          </li>
        </ul>
        <UiButton variant="secondary" class="mt-4" @click="signOut"><UiIcon name="logout" class="size-4" />{{ t('nav.logout') }}</UiButton>
      </section>

      <form class="space-y-4 rounded-2xl bg-white p-6 ring-1 ring-line" @submit.prevent="changePassword">
        <div><h2 class="font-semibold text-night">{{ user?.has_password ? t('account.change_password') : t('account.set_password') }}</h2><p class="mt-1 text-sm text-muted">{{ t('account.password_text') }}</p></div>
        <UiField v-if="user?.has_password" v-slot="{ id }" :label="t('account.current_password')"><input :id="id" v-model="pw.current_password" type="password" class="field-input" autocomplete="current-password" required /></UiField>
        <UiField v-slot="{ id }" :label="t('account.new_password')" :hint="t('auth.password_hint')"><input :id="id" v-model="pw.password" type="password" class="field-input" autocomplete="new-password" minlength="10" required /></UiField>
        <UiButton type="submit" :loading="pwBusy">{{ t('common.save') }}</UiButton>
        <p v-if="user?.google_linked" class="flex items-center gap-2 text-sm text-muted"><UiIcon name="check" class="size-4 text-verify" />{{ t('account.google_linked') }}</p>
      </form>

      <section v-if="user" class="rounded-2xl bg-white p-6 ring-1 ring-line lg:col-span-2">
        <h2 class="font-semibold text-night">{{ t('account.two_factor') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ t('account.two_factor_text') }}</p>
        <TwoFactorSetup class="mt-4" />
      </section>
    </div>
  </AccountShell>
</template>
