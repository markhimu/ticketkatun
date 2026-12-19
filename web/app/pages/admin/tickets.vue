<script setup lang="ts">
const route = useRoute()
/**
 * Admin tickets: pick an organizer and an event to open its ticket board (same board the organizer
 * sees: issue, holder, suspend, watch, PDF), plus a search across all events.
 */
definePageMeta({ layout: 'panel', middleware: 'admin' })
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const { user, org } = useAuth()

// Organizer -> event -> board. The board calls the organizer API with X-Organization-Id.
const orgs = ref<any[]>([])
const events = ref<any[]>([])
const pickOrg = ref<string>(org.value || '')
const pickEvent = ref<string>(String(route.query.event || ''))
onMounted(async () => {
  try { orgs.value = (await api('/admin/organizations', { query: { status: 'approved' } })).data } catch (e) { err.value = errorMessage(e, t) }
  if (pickOrg.value) loadEvents()
})
async function loadEvents() {
  events.value = []
  if (!pickOrg.value) return
  org.value = pickOrg.value
  sessionStorage.setItem('tk-admin-org', pickOrg.value)
  sessionStorage.setItem('tk-admin-org-name', orgs.value.find((o) => o.id === pickOrg.value)?.name || '')
  try { events.value = (await api('/admin/events', { query: { organization_id: pickOrg.value } })).data } catch (e) { err.value = errorMessage(e, t) }
  if (!events.value.some((e) => e.id === pickEvent.value)) pickEvent.value = events.value[0]?.id || ''
}
watch(pickOrg, () => { pickEvent.value = ''; loadEvents() })
const { withConfirm } = usePasswordConfirm()
const q = reactive({ serial: '', event_id: '', order_code: String(route.query.order || ''), phone: '' })
onMounted(() => { if (q.order_code) search() })
const rows = ref<any[]>([])
const detail = ref<any>(null)
const err = ref('')
const reason = ref('')
async function search() {
  err.value = ''
  try { rows.value = (await api('/admin/tickets/search', { query: Object.fromEntries(Object.entries(q).filter(([, v]) => v)) })).data } catch (e) { err.value = errorMessage(e, t) }
}
async function open(id: string) {
  try { detail.value = (await api('/admin/tickets/' + id)).data } catch (e) { err.value = errorMessage(e, t) }
}
/** Block / unblock / void / reissue a single ticket (needs a reason, audited). */
async function ticketAction(action: 'suspend' | 'unsuspend' | 'void' | 'reissue') {
  if (reason.value.trim().length < 3) { err.value = t('admin.tickets.reason_needed'); return }
  err.value = ''
  try { await withConfirm(() => api(`/admin/tickets/${detail.value.id}/action`, { method: 'POST', body: { action, reason: reason.value } })); await open(detail.value.id) } catch (e) { err.value = errorMessage(e, t) }
}
async function act(path: string) {
  if (reason.value.trim().length < 10) { err.value = t('org.override_reason'); return }
  try { await withConfirm(() => api(`/admin/tickets/${detail.value.id}/${path}`, { method: 'POST', body: { reason: reason.value } })); open(detail.value.id) } catch (e) { err.value = errorMessage(e, t) }
}
</script>

<template>
  <div class="space-y-4">
    <h1 class="font-display text-2xl font-bold text-night">{{ t('admin.nav.tickets') }}</h1>
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>

    <section class="space-y-4 rounded-xl border border-line bg-white p-4">
      <div class="grid gap-3 sm:grid-cols-2">
        <UiField v-slot="{ id }" :label="t('board.pick_org')">
          <select :id="id" v-model="pickOrg" class="field-input"><option value="">—</option><option v-for="o in orgs" :key="o.id" :value="o.id">{{ o.name }}</option></select>
        </UiField>
        <UiField v-slot="{ id }" :label="t('board.pick_event')">
          <select :id="id" v-model="pickEvent" class="field-input" :disabled="!events.length"><option v-for="e in events" :key="e.id" :value="e.id">{{ e.title_en }} ({{ formatEventDate(e.starts_at, locale, false) }})</option></select>
        </UiField>
      </div>
      <TicketBoard v-if="pickOrg && pickEvent" :key="pickOrg + pickEvent" :event-id="pickEvent" />
      <p v-else class="text-sm text-muted">{{ t('board.pick_hint') }}</p>
    </section>

    <h2 class="pt-2 text-lg font-semibold text-night">{{ t('board.global_search') }}</h2>
    <form class="grid gap-3 rounded-xl border border-line bg-white p-4 sm:grid-cols-5" @submit.prevent="search">
      <UiField v-slot="{ id }" :label="t('verify.serial')"><input :id="id" v-model="q.serial" type="number" class="field-input" /></UiField>
      <UiField v-slot="{ id }" :label="t('admin.event_id')"><input :id="id" v-model="q.event_id" class="field-input" maxlength="26" /></UiField>
      <UiField v-slot="{ id }" :label="t('checkout.order_code')"><input :id="id" v-model="q.order_code" class="field-input" /></UiField>
      <UiField v-slot="{ id, describedby }" :label="t('checkout.phone')" :hint="t('admin.phone_hash_hint')"><input :id="id" v-model="q.phone" type="tel" class="field-input" :aria-describedby="describedby" /></UiField>
      <div class="flex items-end"><UiButton type="submit" block>{{ t('common.search') }}</UiButton></div>
    </form>
    <div class="overflow-x-auto rounded-xl border border-line bg-white">
      <table class="tbl">
        <thead><tr><th>{{ t('verify.serial') }}</th><th>{{ t('org.events') }}</th><th>{{ t('verify.type') }}</th><th>{{ t('common.status') }}</th><th>{{ t('checkout.order_code') }}</th></tr></thead>
        <tbody>
          <tr v-for="r in rows" :key="r.id" class="cursor-pointer hover:bg-surface" tabindex="0" @click="open(r.id)" @keydown.enter="open(r.id)">
            <td class="font-semibold">{{ r.serial_label }}</td><td>{{ tx(r.event, 'title') }}</td><td>{{ tx(r.ticket_type, 'name') }}</td><td>{{ t('org.ticket_status.' + r.status) }}</td><td>{{ r.order_code }}</td>
          </tr>
          <tr v-if="!rows.length"><td colspan="5" class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody>
      </table>
    </div>
    <UiModal :open="!!detail" :title="detail ? 'No. ' + detail.serial_label : ''" @close="detail = null">
      <div v-if="detail" class="space-y-3 text-sm">
        <p>{{ tx(detail.event, 'title') }} • {{ t('org.ticket_status.' + detail.status) }} • v{{ detail.token_version }}</p>
        <ol class="space-y-1 border-l-2 border-line pl-3">
          <li v-for="(ev, i) in detail.timeline" :key="i"><span class="text-muted">{{ formatEventDate(ev.at, locale) }}</span> — {{ ev.type }}<span v-if="ev.detail?.gate"> • {{ ev.detail.gate }}</span><span v-if="ev.detail?.by"> • {{ ev.detail.by }}</span></li>
        </ol>
        <template v-if="user?.type === 'admin'">
          <UiField v-slot="{ id }" :label="t('org.reason')"><input :id="id" v-model="reason" class="field-input" /></UiField>
          <UiButton v-if="['active', 'inactive'].includes(detail.status)" size="sm" variant="secondary" @click="ticketAction('suspend')"><UiIcon name="ban" class="size-4" />{{ t('board.suspend') }}</UiButton>
          <UiButton v-if="detail.status === 'suspended'" size="sm" variant="secondary" @click="ticketAction('unsuspend')"><UiIcon name="check" class="size-4" />{{ t('board.restore') }}</UiButton>
          <UiButton v-if="['active', 'inactive'].includes(detail.status)" size="sm" variant="secondary" @click="ticketAction('reissue')"><UiIcon name="refresh" class="size-4" />{{ t('admin.tickets.reissue') }}</UiButton>
          <UiButton v-if="!['void', 'used'].includes(detail.status)" size="sm" variant="danger" @click="ticketAction('void')">{{ t('admin.tickets.void') }}</UiButton>
          <UiButton v-if="detail.status === 'used'" size="sm" variant="danger" @click="act('override')">{{ t('org.override') }}</UiButton>
          <UiButton v-if="detail.status === 'void'" size="sm" variant="secondary" @click="act('restore')">{{ t('admin.restore') }}</UiButton>
        </template>
      </div>
    </UiModal>
  </div>
</template>
