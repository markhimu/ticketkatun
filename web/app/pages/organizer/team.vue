<script setup lang="ts">
definePageMeta({ layout: 'panel', middleware: 'organizer' })
const { t } = useI18n()
const { isOwner } = useAuth()
const rows = ref<any[]>([])
const err = ref('')
const show = ref(false)
const form = reactive({ name: '', phone: '', email: '', role: 'seller', password: '', display_phone: '' })
const busy = ref(false)

async function load() {
  try { rows.value = (await api('/organizer/members')).data } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)

async function add() {
  busy.value = true
  err.value = ''
  try {
    await api('/organizer/members', { method: 'POST', body: form })
    show.value = false
    Object.assign(form, { name: '', phone: '', email: '', password: '', display_phone: '' })
    load()
  } catch (e) { err.value = errorMessage(e, t) } finally { busy.value = false }
}

async function toggle(m: any) {
  if (m.is_active && !confirm(t('org.deactivate_confirm', { name: m.name }))) return
  try { await api('/organizer/members/' + m.id, { method: 'PATCH', body: { is_active: !m.is_active } }); load() } catch (e) { err.value = errorMessage(e, t) }
}
</script>

<template>
  <div>
    <div class="flex items-center justify-between gap-3">
      <h1 class="font-display text-2xl font-bold text-night">{{ t('org.team') }}</h1>
      <UiButton @click="show = true">{{ t('org.add_member') }}</UiButton>
    </div>
    <UiAlert v-if="err" tone="error" class="mt-4">{{ err }}</UiAlert>
    <div class="mt-4 overflow-x-auto rounded-xl border border-line bg-white">
      <table class="tbl">
        <thead><tr><th>{{ t('auth.name') }}</th><th>{{ t('org.role') }}</th><th>{{ t('checkout.phone') }}</th><th>{{ t('org.display_phone') }}</th><th>2FA</th><th>{{ t('common.status') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
        <tbody>
          <tr v-for="m in rows" :key="m.id">
            <td class="font-semibold">{{ m.name }}<br /><span class="text-xs font-normal text-muted">{{ m.email }}</span></td>
            <td>{{ t('org.roles.' + m.role) }}</td>
            <td>{{ m.phone }}</td>
            <td>{{ m.display_phone }}</td>
            <td><UiIcon v-if="m.two_factor" name="check" class="size-4 text-verify" :aria-label="t('common.yes')" /><span v-else aria-hidden="true">—</span></td>
            <td><UiBadge :tone="m.is_active ? 'green' : 'gray'">{{ m.is_active ? t('org.active') : t('org.inactive') }}</UiBadge></td>
            <td><UiButton size="sm" variant="secondary" @click="toggle(m)">{{ m.is_active ? t('org.deactivate') : t('org.activate') }}</UiButton></td>
          </tr>
        </tbody>
      </table>
    </div>
    <UiModal :open="show" :title="t('org.add_member')" @close="show = false">
      <form class="space-y-3" @submit.prevent="add">
        <UiField v-slot="{ id }" :label="t('auth.name')"><input :id="id" v-model="form.name" class="field-input" required /></UiField>
        <UiField v-slot="{ id }" :label="t('checkout.phone')"><input :id="id" v-model="form.phone" type="tel" class="field-input" required /></UiField>
        <UiField v-slot="{ id }" :label="t('org.role')">
          <select :id="id" v-model="form.role" class="field-input">
            <option value="seller">{{ t('org.roles.seller') }}</option>
            <option value="gate_staff">{{ t('org.roles.gate_staff') }}</option>
            <option value="manager" :disabled="!isOwner">{{ t('org.roles.manager') }}</option>
            <option value="owner" :disabled="!isOwner">{{ t('org.roles.owner') }}</option>
          </select>
        </UiField>
        <UiField v-slot="{ id, describedby }" :label="t('gate.pin')" :hint="t('org.pin_hint')"><input :id="id" v-model="form.password" type="password" minlength="6" class="field-input" required autocomplete="new-password" :aria-describedby="describedby" /></UiField>
        <UiField v-slot="{ id, describedby }" :label="t('org.display_phone')" :hint="t('org.display_phone_hint')" optional><input :id="id" v-model="form.display_phone" type="tel" class="field-input" :aria-describedby="describedby" /></UiField>
        <UiField v-slot="{ id }" :label="t('checkout.email')" optional><input :id="id" v-model="form.email" type="email" class="field-input" /></UiField>
        <UiButton type="submit" block :loading="busy">{{ t('common.add') }}</UiButton>
      </form>
    </UiModal>
  </div>
</template>
