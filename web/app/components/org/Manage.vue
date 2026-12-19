<script setup lang="ts">
/** Bulk activate/deactivate, activation setting, reallocation, ticket search + reissue/void/override (§9.2, §10.2, §12.4). */
const props = defineProps<{ event: any }>()
const emit = defineEmits<{ changed: [] }>()
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const { isOwner } = useAuth()
const { withConfirm } = usePasswordConfirm()
const err = ref('')
const ok = ref('')

// Bulk
const bulk = reactive({ action: 'activate', ticket_type_id: '', batch_id: '', serial_from: '', serial_to: '' })
const preview = ref<any>(null)
const scope = () => Object.fromEntries(Object.entries(bulk).filter(([, v]) => v !== '' && v !== null))
async function doPreview() {
  err.value = ''
  try { preview.value = (await api(`/organizer/events/${props.event.id}/bulk/preview`, { method: 'POST', body: scope() })).data } catch (e) { err.value = errorMessage(e, t) }
}
async function doApply() {
  err.value = ''
  ok.value = ''
  try {
    const r = await withConfirm(() => api(`/organizer/events/${props.event.id}/bulk/apply`, { method: 'POST', body: scope() }))
    ok.value = r.queued ? t('org.bulk.queued') : t('org.bulk.done', { n: r.data.changed, used: r.data.skipped_used })
    preview.value = null
    emit('changed')
  } catch (e) { err.value = errorMessage(e, t) }
}
async function toggleActivation() {
  const required = !props.event.settings.offline_activation_required
  if (!required && !confirm(t('org.bulk.disable_confirm'))) return
  try { await withConfirm(() => api(`/organizer/events/${props.event.id}/activation-required`, { method: 'POST', body: { required } })); emit('changed') } catch (e) { err.value = errorMessage(e, t) }
}

// Reallocation
const realloc = reactive({ ticket_type_id: '', direction: 'to_offline', quantity: 1 })
const printedConflict = ref(false)
async function doRealloc(voidPrinted = false) {
  err.value = ''
  ok.value = ''
  try {
    const r = await api(`/organizer/events/${props.event.id}/reallocate`, { method: 'POST', body: { ...realloc, void_printed: voidPrinted } })
    ok.value = t('org.realloc.done', r.data)
    printedConflict.value = false
    emit('changed')
  } catch (e) {
    if (e instanceof ApiError && e.code === 'PRINTED_TICKETS') printedConflict.value = true
    err.value = errorMessage(e, t)
  }
}

// Search
const q = reactive({ serial: '', phone_last4: '', order_code: '', status: '', channel: '' })
const results = ref<any>(null)
async function search(page = 1) {
  err.value = ''
  const query = Object.fromEntries(Object.entries({ ...q, page }).filter(([, v]) => v !== ''))
  try { results.value = await api(`/organizer/events/${props.event.id}/tickets`, { query }) } catch (e) { err.value = errorMessage(e, t) }
}
const detail = ref<any>(null)
async function open(tk: any) {
  try { detail.value = (await api(`/organizer/events/${props.event.id}/tickets/${tk.id}`)).data } catch (e) { err.value = errorMessage(e, t) }
}
const reason = ref('')
async function reissue() {
  if (reason.value.length < 5) { err.value = t('org.reason_required'); return }
  try {
    const r = await withConfirm(() => api(`/organizer/events/${props.event.id}/tickets/${detail.value.id}/reissue`, { method: 'POST', body: { reason: reason.value } }))
    ok.value = t('org.reissued')
    window.open(r.pdf_url, '_blank', 'noopener')
    open(detail.value)
  } catch (e) { err.value = errorMessage(e, t) }
}
async function voidTicket() {
  if (reason.value.length < 5) { err.value = t('org.reason_required'); return }
  if (!confirm(t('org.void_confirm'))) return
  try { await withConfirm(() => api(`/organizer/events/${props.event.id}/void`, { method: 'POST', body: { ticket_ids: [detail.value.id], reason: reason.value } })); open(detail.value); search() } catch (e) { err.value = errorMessage(e, t) }
}
async function override() {
  if (reason.value.trim().length < 10) { err.value = t('org.override_reason'); return }
  try { await withConfirm(() => api(`/organizer/events/${props.event.id}/tickets/${detail.value.id}/override`, { method: 'POST', body: { reason: reason.value } })); ok.value = t('org.overridden'); open(detail.value) } catch (e) { err.value = errorMessage(e, t) }
}
const statusTone = (s: string) => (({ active: 'green', used: 'blue', inactive: 'orange', void: 'red', reserved: 'gray', available: 'gray' } as Record<string, any>)[s])
</script>

<template>
  <div class="space-y-6">
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <UiAlert v-if="ok" tone="success">{{ ok }}</UiAlert>

    <section class="rounded-xl border border-line bg-white p-5">
      <h2 class="text-lg font-semibold">{{ t('org.bulk.title') }}</h2>
      <p class="mt-1 text-sm">{{ t('org.bulk.activation_required') }}: <strong>{{ event.settings.offline_activation_required ? t('common.yes') : t('common.no') }}</strong>
        <UiButton size="sm" variant="ghost" @click="toggleActivation">{{ t('org.bulk.toggle') }}</UiButton></p>
      <form class="mt-3 grid gap-3 sm:grid-cols-3 lg:grid-cols-6" @submit.prevent="doPreview">
        <UiField v-slot="{ id }" :label="t('common.actions')"><select :id="id" v-model="bulk.action" class="field-input"><option value="activate">{{ t('org.activate') }}</option><option value="deactivate">{{ t('org.deactivate') }}</option></select></UiField>
        <UiField v-slot="{ id }" :label="t('verify.type')"><select :id="id" v-model="bulk.ticket_type_id" class="field-input"><option value="">{{ t('common.all') }}</option><option v-for="tt in event.ticket_types" :key="tt.id" :value="tt.id">{{ tx(tt, 'name') }}</option></select></UiField>
        <UiField v-slot="{ id }" :label="t('org.batch')"><input :id="id" v-model="bulk.batch_id" type="number" class="field-input" /></UiField>
        <UiField v-slot="{ id }" :label="t('org.serial_from')"><input :id="id" v-model="bulk.serial_from" type="number" min="1" class="field-input" /></UiField>
        <UiField v-slot="{ id }" :label="t('org.serial_to')"><input :id="id" v-model="bulk.serial_to" type="number" min="1" class="field-input" /></UiField>
        <div class="flex items-end"><UiButton type="submit" variant="secondary" block>{{ t('org.bulk.preview') }}</UiButton></div>
      </form>
      <div v-if="preview" class="mt-3 rounded-lg bg-surface p-3 text-sm">
        <p>{{ t('org.bulk.will_change', { n: preview.will_change }) }} <span v-if="preview.skipped_used">{{ t('org.bulk.skipped_used', { n: preview.skipped_used }) }}</span></p>
        <UiButton class="mt-2" :variant="bulk.action === 'deactivate' ? 'danger' : 'primary'" :disabled="!preview.will_change" @click="doApply">{{ t('common.confirm') }}</UiButton>
      </div>
    </section>

    <section class="rounded-xl border border-line bg-white p-5">
      <h2 class="text-lg font-semibold">{{ t('org.realloc.title') }}</h2>
      <p class="mt-1 text-sm text-muted">{{ t('org.realloc.rule') }}</p>
      <form class="mt-3 grid gap-3 sm:grid-cols-4" @submit.prevent="doRealloc(false)">
        <UiField v-slot="{ id }" :label="t('verify.type')"><select :id="id" v-model="realloc.ticket_type_id" class="field-input" required><option v-for="tt in event.ticket_types" :key="tt.id" :value="tt.id">{{ tx(tt, 'name') }}</option></select></UiField>
        <UiField v-slot="{ id }" :label="t('org.realloc.direction')"><select :id="id" v-model="realloc.direction" class="field-input"><option value="to_offline">{{ t('org.realloc.to_offline') }}</option><option value="to_online">{{ t('org.realloc.to_online') }}</option></select></UiField>
        <UiField v-slot="{ id }" :label="t('org.quantity')"><input :id="id" v-model.number="realloc.quantity" type="number" min="1" class="field-input" /></UiField>
        <div class="flex items-end"><UiButton type="submit" block>{{ t('org.realloc.move') }}</UiButton></div>
      </form>
      <UiAlert v-if="printedConflict" tone="warning" class="mt-3">{{ t('org.realloc.printed') }} <UiButton size="sm" variant="danger" class="ml-2" @click="doRealloc(true)">{{ t('org.realloc.void_and_issue') }}</UiButton></UiAlert>
    </section>

    <section class="rounded-xl border border-line bg-white p-5">
      <h2 class="text-lg font-semibold">{{ t('org.search.title') }}</h2>
      <form class="mt-3 grid gap-3 sm:grid-cols-3 lg:grid-cols-6" @submit.prevent="search(1)">
        <UiField v-slot="{ id }" :label="t('verify.serial')"><input :id="id" v-model="q.serial" type="number" class="field-input" /></UiField>
        <UiField v-slot="{ id }" :label="t('tickets.phone_last4')"><input :id="id" v-model="q.phone_last4" maxlength="4" inputmode="numeric" class="field-input" /></UiField>
        <UiField v-slot="{ id }" :label="t('checkout.order_code')"><input :id="id" v-model="q.order_code" class="field-input" /></UiField>
        <UiField v-slot="{ id }" :label="t('common.status')"><select :id="id" v-model="q.status" class="field-input"><option value="">{{ t('common.all') }}</option><option v-for="s in ['available', 'reserved', 'inactive', 'active', 'used', 'void']" :key="s" :value="s">{{ t('org.ticket_status.' + s) }}</option></select></UiField>
        <UiField v-slot="{ id }" :label="t('org.channel')"><select :id="id" v-model="q.channel" class="field-input"><option value="">{{ t('common.all') }}</option><option value="online">{{ t('org.online') }}</option><option value="offline">{{ t('org.offline') }}</option></select></UiField>
        <div class="flex items-end"><UiButton type="submit" block>{{ t('common.search') }}</UiButton></div>
      </form>
      <div v-if="results" class="mt-4 overflow-x-auto">
        <table class="tbl">
          <thead><tr><th>{{ t('verify.serial') }}</th><th>{{ t('verify.type') }}</th><th>{{ t('org.channel') }}</th><th>{{ t('common.status') }}</th><th>{{ t('verify.buyer_phone') }}</th><th>{{ t('verify.sold_via') }}</th><th>{{ t('org.used') }}</th></tr></thead>
          <tbody>
            <tr v-for="r in results.data" :key="r.id" class="cursor-pointer hover:bg-surface" tabindex="0" @click="open(r)" @keydown.enter="open(r)">
              <td class="font-semibold">{{ r.serial_label }}</td><td>{{ r.ticket_type }}</td><td>{{ t('org.' + r.channel) }}</td>
              <td><UiBadge :tone="statusTone(r.status)">{{ t('org.ticket_status.' + r.status) }}</UiBadge></td>
              <td>{{ r.holder_phone_masked }}</td><td>{{ r.order_code || r.seller }}</td><td>{{ r.used_at ? formatEventDate(r.used_at, locale) + ' • ' + r.used_gate : '' }}</td>
            </tr>
            <tr v-if="!results.data.length"><td colspan="7" class="text-muted">{{ t('common.empty') }}</td></tr>
          </tbody>
        </table>
        <div v-if="results.meta.last_page > 1" class="mt-3 flex gap-2">
          <UiButton size="sm" variant="secondary" :disabled="results.meta.page <= 1" @click="search(results.meta.page - 1)">{{ t('common.previous') }}</UiButton>
          <UiButton size="sm" variant="secondary" :disabled="results.meta.page >= results.meta.last_page" @click="search(results.meta.page + 1)">{{ t('common.next') }}</UiButton>
        </div>
      </div>
    </section>

    <UiModal :open="!!detail" :title="detail ? 'No. ' + detail.serial_label : ''" @close="detail = null">
      <div v-if="detail" class="space-y-3 text-sm">
        <p><UiBadge :tone="statusTone(detail.status)">{{ t('org.ticket_status.' + detail.status) }}</UiBadge> • {{ tx(detail.ticket_type, 'name') }} • {{ t('org.' + detail.channel) }}</p>
        <p>{{ t('tickets.manual_code') }}: <span class="font-mono font-bold">{{ detail.manual_code }}</span> • v{{ detail.token_version }}</p>
        <p v-if="detail.holder_phone_masked">{{ t('verify.buyer_phone') }}: {{ detail.holder_phone_masked }} <span v-if="detail.holder_name">({{ detail.holder_name }})</span></p>
        <details><summary class="cursor-pointer font-semibold">{{ t('org.timeline') }}</summary>
          <ol class="mt-2 space-y-1 border-l-2 border-line pl-3">
            <li v-for="(ev, i) in detail.timeline" :key="i"><span class="text-muted">{{ formatEventDate(ev.at, locale) }}</span> — {{ ev.type }}<span v-if="ev.detail?.gate"> • {{ ev.detail.gate }}</span><span v-if="ev.detail?.by"> • {{ ev.detail.by }}</span></li>
          </ol>
        </details>
        <UiField v-slot="{ id }" :label="t('org.reason')"><input :id="id" v-model="reason" class="field-input" maxlength="255" /></UiField>
        <div class="flex flex-wrap gap-2">
          <UiButton v-if="!['used', 'void'].includes(detail.status)" size="sm" variant="secondary" @click="reissue">{{ t('org.reissue') }}</UiButton>
          <UiButton v-if="!['used', 'void'].includes(detail.status) && detail.channel === 'offline'" size="sm" variant="danger" @click="voidTicket">{{ t('org.void') }}</UiButton>
          <UiButton v-if="detail.status === 'used' && isOwner" size="sm" variant="danger" @click="override">{{ t('org.override') }}</UiButton>
        </div>
        <p v-if="detail.status === 'used' && !isOwner" class="text-xs text-muted">{{ t('org.override_owner_only') }}</p>
      </div>
    </UiModal>
  </div>
</template>
