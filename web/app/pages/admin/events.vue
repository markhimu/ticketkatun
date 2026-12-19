<script setup lang="ts">
definePageMeta({ layout: 'panel', middleware: 'admin' })
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const { withConfirm } = usePasswordConfirm()
// All events by default; the overview links straight to the review queue.
const status = ref('')
const rows = ref<any[]>([])
const changes = ref<any[]>([])
const err = ref('')
const ok = ref('')
/** Edit everything about an event in its organizer's panel, acting as admin. */
function manage(e: any, path?: string) {
  useState('tk-org').value = e.organization_id
  sessionStorage.setItem('tk-admin-org', e.organization_id)
  sessionStorage.setItem('tk-admin-org-name', e.organization || '')
  navigateTo(localePath(path || '/organizer/events/' + e.id))
}
async function load() {
  try {
    rows.value = (await api('/admin/events', { query: { status: status.value || undefined } })).data
    changes.value = (await api('/admin/events/changes').catch(() => ({ data: [] }))).data
  } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
watch(status, load)
async function act(fn: () => Promise<any>, msg: string) {
  err.value = ''
  ok.value = ''
  try { await fn(); ok.value = msg; load() } catch (e) { err.value = errorMessage(e, t) }
}
const review = (e: any, decision: string) => act(() => api(`/admin/events/${e.id}/review`, { method: 'POST', body: { decision } }), t('org.saved'))
const feature = (e: any) => act(() => api(`/admin/events/${e.id}/flags`, { method: 'POST', body: { is_featured: !e.is_featured } }), t('org.saved'))
const queue = (e: any) => act(() => api(`/admin/events/${e.id}/flags`, { method: 'POST', body: { queue_enabled: !e.queue_enabled } }), t('org.saved'))
const settle = (e: any) => act(() => api(`/admin/events/${e.id}/settlement`, { method: 'POST', body: {} }), t('admin.settlement_created'))
async function cancel(e: any) {
  const reason = prompt(t('admin.cancel_reason'), e.cancelled_reason || '')
  if (!reason || reason.length < 10) return
  await act(() => withConfirm(() => api(`/admin/events/${e.id}/cancel`, { method: 'POST', body: { reason } })), t('admin.cancelled'))
}
async function bulk(e: any, action: string) {
  if (!confirm(t('admin.bulk_confirm', { action }))) return
  await act(() => withConfirm(() => api(`/admin/events/${e.id}/bulk`, { method: 'POST', body: { action } })), t('org.saved'))
}
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="font-display text-2xl font-bold text-night">{{ t('admin.nav.events') }}</h1>
      <UiButton :to="localePath('/admin/organizations')" variant="secondary"><UiIcon name="plus" class="size-4" />{{ t('admin.events.new_hint') }}</UiButton>
    </div>
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <UiAlert v-if="ok" tone="success">{{ ok }}</UiAlert>
    <UiField v-slot="{ id }" :label="t('common.status')" class="max-w-xs">
      <select :id="id" v-model="status" class="field-input"><option value="">{{ t('common.all') }}</option><option v-for="s in ['pending_review', 'published', 'draft', 'sales_paused', 'postponed', 'cancelled', 'completed']" :key="s" :value="s">{{ t('org.status.' + s) }}</option></select>
    </UiField>
    <div class="overflow-x-auto rounded-xl border border-line bg-white">
      <table class="tbl">
        <thead><tr><th>{{ t('org.f.title') }}</th><th>{{ t('org.event_organizer') }}</th><th>{{ t('event.when') }}</th><th>{{ t('common.status') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
        <tbody>
          <tr v-for="e in rows" :key="e.id">
            <td class="font-semibold"><NuxtLink :to="localePath('/events/' + e.slug)" class="hover:underline" target="_blank">{{ tx(e, 'title') }}</NuxtLink><p v-if="e.cancelled_reason" class="text-xs font-normal text-bad">{{ t('admin.cancel_requested') }}: {{ e.cancelled_reason }}</p></td>
            <td>{{ e.organization }}</td>
            <td class="whitespace-nowrap">{{ formatEventDate(e.starts_at, locale) }}</td>
            <td><UiBadge>{{ t('org.status.' + e.status) }}</UiBadge> <UiBadge v-if="e.is_featured" tone="brand">★</UiBadge> <UiBadge v-if="e.queue_enabled" tone="blue">queue</UiBadge></td>
            <td class="whitespace-nowrap">
              <UiButton size="sm" variant="dark" @click="manage(e)">{{ t('admin.events.manage') }}</UiButton>
              <template v-if="e.status === 'pending_review'"><UiButton size="sm" @click="review(e, 'approve')">{{ t('admin.approve') }}</UiButton><UiButton size="sm" variant="ghost" @click="review(e, 'reject')">{{ t('admin.reject') }}</UiButton></template>
              <UiButton size="sm" variant="ghost" @click="feature(e)">{{ e.is_featured ? t('admin.unfeature') : t('admin.feature') }}</UiButton>
              <UiButton size="sm" variant="ghost" @click="queue(e)">{{ e.queue_enabled ? t('admin.queue_off') : t('admin.queue_on') }}</UiButton>
              <UiButton size="sm" variant="ghost" @click="bulk(e, 'activate')">{{ t('admin.bulk_activate') }}</UiButton>
              <UiButton size="sm" variant="ghost" @click="settle(e)">{{ t('admin.make_settlement') }}</UiButton>
              <UiButton v-if="e.status !== 'cancelled'" size="sm" variant="danger" @click="cancel(e)">{{ t('admin.cancel_event') }}</UiButton>
            </td>
          </tr>
          <tr v-if="!rows.length"><td colspan="5" class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody>
      </table>
    </div>
    <section class="rounded-xl border border-line bg-white p-4">
      <h2 class="font-semibold">{{ t('admin.changes_after_publish') }}</h2>
      <ul class="mt-2 divide-y divide-line text-sm">
        <li v-for="c in changes" :key="c.id" class="py-2">
          <span class="text-muted">{{ formatEventDate(c.created_at, locale) }}</span> — {{ c.subject_id }}
          <div class="mt-1 grid gap-2 sm:grid-cols-2">
            <pre class="overflow-x-auto rounded bg-bad-50 p-2 text-xs">{{ c.before }}</pre>
            <pre class="overflow-x-auto rounded bg-verify-50 p-2 text-xs">{{ c.after }}</pre>
          </div>
        </li>
        <li v-if="!changes.length" class="py-2 text-muted">{{ t('common.empty') }}</li>
      </ul>
    </section>
  </div>
</template>
