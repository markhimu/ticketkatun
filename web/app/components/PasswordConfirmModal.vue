<script setup lang="ts">
const { open, pending } = usePasswordConfirm()
const { t } = useI18n()
const password = ref('')
const error = ref('')
const busy = ref(false)
async function submit() {
  busy.value = true
  error.value = ''
  try {
    await api('/auth/confirm-password', { method: 'POST', body: { password: password.value } })
    open.value = false
    password.value = ''
    pending.value?.()
    pending.value = null
  } catch (e) {
    error.value = errorMessage(e, t)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <UiModal :open="open" :title="t('common.password_confirm_title')" @close="open = false">
    <form class="space-y-4" @submit.prevent="submit">
      <p class="text-sm text-muted">{{ t('common.password_confirm_text') }}</p>
      <UiField v-slot="{ id }" :label="t('auth.password')" :error="error">
        <input :id="id" v-model="password" type="password" class="field-input" autocomplete="current-password" required />
      </UiField>
      <UiButton type="submit" block :loading="busy">{{ t('common.confirm') }}</UiButton>
    </form>
  </UiModal>
</template>
