<script setup lang="ts">
definePageMeta({ middleware: 'account' })
const { t } = useI18n()
const { user, setUser } = useAuth()
useHead({ title: t('account.nav.profile') + ' | TicketKatun' })
const form = reactive({ name: '', email: '', locale: 'en', marketing_opt_in: false })
const ok = ref('')
const err = ref('')
const fieldErrors = ref<Record<string, string[]>>({})
const busy = ref(false)
watchEffect(() => {
  if (!user.value) return
  form.name = user.value.name
  form.email = user.value.email || ''
  form.locale = user.value.locale
  form.marketing_opt_in = user.value.marketing_opt_in
})
async function save() {
  busy.value = true; ok.value = ''; err.value = ''; fieldErrors.value = {}
  try {
    setUser((await api('/auth/profile', { method: 'PUT', body: { ...form, email: form.email || null } })).user)
    ok.value = t('account.saved')
  } catch (e) {
    if (e instanceof ApiError) fieldErrors.value = e.fields
    err.value = errorMessage(e, t)
  } finally { busy.value = false }
}

// Phone: proven with a code sent to the new number.
const phone = ref('')
const phoneCode = ref('')
const phoneSent = ref(false)
const phoneBusy = ref(false)
const phoneErr = ref('')
async function sendPhone() {
  phoneBusy.value = true; phoneErr.value = ''
  try { await api('/auth/phone/request', { method: 'POST', body: { phone: phone.value } }); phoneSent.value = true } catch (e) { phoneErr.value = errorMessage(e, t) } finally { phoneBusy.value = false }
}
async function verifyPhone() {
  phoneBusy.value = true; phoneErr.value = ''
  try {
    setUser((await api('/auth/phone/verify', { method: 'POST', body: { phone: phone.value, code: phoneCode.value } })).user)
    phoneSent.value = false; phone.value = ''; phoneCode.value = ''; ok.value = t('account.phone_saved')
  } catch (e) { phoneErr.value = errorMessage(e, t) } finally { phoneBusy.value = false }
}
</script>

<template>
  <AccountShell :title="t('account.nav.profile')">
    <div class="grid gap-6 lg:grid-cols-2">
      <form class="space-y-4 rounded-2xl bg-white p-6 ring-1 ring-line" @submit.prevent="save">
        <div>
          <h2 class="font-semibold text-night">{{ t('account.details_title') }}</h2>
          <p class="mt-1 text-sm text-muted">{{ t('account.details_text') }}</p>
        </div>
        <UiAlert v-if="ok" tone="success">{{ ok }}</UiAlert>
        <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
        <UiField v-slot="{ id }" :label="t('checkout.name')" :error="fieldErrors.name"><input :id="id" v-model.trim="form.name" class="field-input" autocomplete="name" maxlength="120" required /></UiField>
        <UiField v-slot="{ id }" :label="t('checkout.email')" :error="fieldErrors.email" :hint="user?.email && !user.email_verified ? t('account.email_unverified') : undefined" optional>
          <input :id="id" v-model.trim="form.email" type="email" class="field-input" autocomplete="email" maxlength="191" />
        </UiField>
        <UiField v-slot="{ id }" :label="t('account.language')">
          <select :id="id" v-model="form.locale" class="field-input"><option value="en">English</option><option value="bn">বাংলা</option></select>
        </UiField>
        <label class="flex items-start gap-3 text-[15px]"><input v-model="form.marketing_opt_in" type="checkbox" class="mt-1" />{{ t('account.marketing') }}</label>
        <UiButton type="submit" :loading="busy">{{ t('common.save') }}</UiButton>
      </form>

      <div class="space-y-4 rounded-2xl bg-white p-6 ring-1 ring-line">
        <div>
          <h2 class="font-semibold text-night">{{ t('account.phone_title') }}</h2>
          <p class="mt-1 text-sm text-muted">{{ t('account.phone_text') }}</p>
        </div>
        <p v-if="user?.phone" class="flex items-center gap-2 text-[16px] font-semibold text-night">
          <span class="tabular">{{ user.phone }}</span>
          <span v-if="user.phone_verified" class="inline-flex items-center gap-1 rounded-full bg-verify-50 px-2 py-0.5 text-xs text-verify"><UiIcon name="check" class="size-3" />{{ t('account.verified') }}</span>
        </p>
        <UiAlert v-if="phoneErr" tone="error">{{ phoneErr }}</UiAlert>
        <form v-if="!phoneSent" class="flex items-end gap-2" @submit.prevent="sendPhone">
          <UiField v-slot="{ id }" :label="user?.phone ? t('account.phone_change') : t('account.phone_add')" class="flex-1"><input :id="id" v-model.trim="phone" type="tel" inputmode="numeric" class="field-input" placeholder="01XXXXXXXXX" maxlength="20" required /></UiField>
          <UiButton type="submit" variant="secondary" :loading="phoneBusy">{{ t('auth.send_code') }}</UiButton>
        </form>
        <form v-else class="flex items-end gap-2" @submit.prevent="verifyPhone">
          <UiField v-slot="{ id }" :label="t('auth.code_label')" class="flex-1"><input :id="id" v-model="phoneCode" inputmode="numeric" autocomplete="one-time-code" class="field-input tabular tracking-[0.3em]" maxlength="6" required /></UiField>
          <UiButton type="submit" :loading="phoneBusy">{{ t('auth.verify') }}</UiButton>
        </form>
        <p class="rounded-xl bg-paper p-3 text-sm text-muted">{{ t('account.phone_why') }}</p>
      </div>
    </div>
  </AccountShell>
</template>
