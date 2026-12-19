<script setup lang="ts">
definePageMeta({ layout: 'panel', middleware: 'organizer' })
const { t, locale } = useI18n()
const rows = ref<any[]>([])
const err = ref('')
async function load() {
  try { rows.value = (await api('/organizer/devices')).data } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
async function revoke(d: any) {
  if (!confirm(t('org.revoke_confirm', { name: d.name }))) return
  try { await api('/organizer/devices/' + d.id + '/revoke', { method: 'POST' }); load() } catch (e) { err.value = errorMessage(e, t) }
}
</script>

<template>
  <div>
    <h1 class="font-display text-2xl font-bold text-night">{{ t('org.devices') }}</h1>
    <p class="mt-1 text-sm text-muted">{{ t('org.devices_text') }}</p>
    <UiAlert v-if="err" tone="error" class="mt-4">{{ err }}</UiAlert>
    <div class="mt-4 overflow-x-auto rounded-xl border border-line bg-white">
      <table class="tbl">
        <thead><tr><th>{{ t('org.device') }}</th><th>{{ t('auth.name') }}</th><th>{{ t('org.last_seen') }}</th><th>IP</th><th>{{ t('common.status') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
        <tbody>
          <tr v-for="d in rows" :key="d.id">
            <td class="font-semibold">{{ d.name }} <span class="text-xs font-normal text-muted">{{ d.platform }}</span></td>
            <td>{{ d.user }} <span class="text-xs text-muted">{{ d.role ? t('org.roles.' + d.role) : '' }}</span></td>
            <td>{{ formatEventDate(d.last_seen_at, locale) }}</td>
            <td>{{ d.last_ip }}</td>
            <td><UiBadge :tone="d.revoked_at ? 'red' : 'green'">{{ d.revoked_at ? t('org.revoked') : t('org.active') }}</UiBadge></td>
            <td><UiButton v-if="!d.revoked_at" size="sm" variant="danger" @click="revoke(d)">{{ t('org.revoke') }}</UiButton></td>
          </tr>
          <tr v-if="!rows.length"><td colspan="6" class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
