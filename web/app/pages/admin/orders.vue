<script setup lang="ts">
/** Orders: search, needs-review queue, edit buyer, mark paid, cancel, resend, refunds, manual bookings. */
definePageMeta({ layout: 'panel', middleware: 'admin' })
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const { withConfirm } = usePasswordConfirm()
const localePath = useLocalePath()
const route = useRoute()
const code = ref(String(route.query.code || ''))
const status = ref(code.value ? '' : 'needs_review')
const rows = ref<any[]>([])
const detail = ref<any>(null)
const err = ref('')
const ok = ref('')
const note = ref('')
async function load() {
  try { rows.value = (await api('/admin/orders', { query: { status: status.value || undefined, code: code.value || undefined } })).data } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(async () => { await load(); if (code.value && rows.value.length === 1) open(rows.value[0]) })
watch(status, load)
const edit = reactive({ buyer_name: '', buyer_phone: '', buyer_email: '', admin_note: '' })
const reference = ref('')
async function open(o: any) {
  err.value = ''; ok.value = ''
  try {
    detail.value = (await api('/admin/orders/' + o.id)).data
    note.value = ''; reference.value = ''
    Object.assign(edit, { buyer_name: detail.value.buyer_name, buyer_phone: '', buyer_email: detail.value.buyer_email || '', admin_note: detail.value.admin_note || '' })
  } catch (e) { err.value = errorMessage(e, t) }
}
async function act(fn: () => Promise<any>, msg: string) {
  err.value = ''; ok.value = ''
  try { await withConfirm(fn); ok.value = msg; await load(); if (detail.value) await open(detail.value) } catch (e) { err.value = errorMessage(e, t) }
}
const resolve = (decision: 'issue' | 'cancel') => act(() => api(`/admin/orders/${detail.value.id}/review`, { method: 'POST', body: { decision, note: note.value } }), t('admin.orders.done'))
const refund = () => act(() => api(`/admin/orders/${detail.value.id}/refund`, { method: 'POST', body: { reason: note.value } }), t('org.refund_requested'))
const saveBuyer = () => act(() => api(`/admin/orders/${detail.value.id}`, { method: 'PUT', body: { buyer_name: edit.buyer_name, buyer_email: edit.buyer_email || null, admin_note: edit.admin_note || null, ...(edit.buyer_phone ? { buyer_phone: edit.buyer_phone } : {}) } }), t('org.saved'))
const markPaid = () => act(() => api(`/admin/orders/${detail.value.id}/mark-paid`, { method: 'POST', body: { reference: reference.value, note: note.value } }), t('admin.orders.marked_paid'))
const cancel = () => act(() => api(`/admin/orders/${detail.value.id}/cancel`, { method: 'POST' }), t('admin.orders.cancelled'))
const resend = () => act(() => api(`/admin/orders/${detail.value.id}/resend`, { method: 'POST' }), t('admin.orders.resent'))

// Manual booking (complimentary or paid offline)
const bookOpen = ref(false)
const evQ = ref('')
const evResults = ref<any[]>([])
const bookEvent = ref<any>(null)
const book = reactive<{ mode: 'complimentary' | 'manual'; qty: Record<number, number>; buyer: { name: string; phone: string; email: string }; note: string }>({ mode: 'complimentary', qty: {}, buyer: { name: '', phone: '', email: '' }, note: '' })
async function findEvents() {
  try { evResults.value = (await api('/admin/events', { query: { q: evQ.value || undefined } })).data.slice(0, 8) } catch (e) { err.value = errorMessage(e, t) }
}
async function pickEvent(e: any) {
  try { bookEvent.value = (await api('/public/events/' + e.slug)).data; book.qty = {} } catch { err.value = t('admin.orders.event_not_public') }
}
async function submitBooking() {
  const items = Object.entries(book.qty).filter(([, n]) => n > 0).map(([id, n]) => ({ ticket_type_id: Number(id), quantity: n }))
  err.value = ''
  try {
    const r = await withConfirm(() => api('/admin/bookings', { method: 'POST', body: { event_id: bookEvent.value.id, mode: book.mode, items, buyer: { ...book.buyer, email: book.buyer.email || null }, note: book.note } }))
    bookOpen.value = false
    ok.value = t('admin.orders.booked', { code: r.data.code })
    code.value = r.data.code; status.value = ''
    await load()
  } catch (e) { err.value = errorMessage(e, t) }
}
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="font-display text-2xl font-bold text-night">{{ t('admin.nav.orders') }}</h1>
      <UiButton @click="bookOpen = true; findEvents()"><UiIcon name="ticket" class="size-4" />{{ t('admin.orders.new_booking') }}</UiButton>
    </div>
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <UiAlert v-if="ok" tone="success">{{ ok }}</UiAlert>
    <form class="flex flex-wrap items-end gap-3" @submit.prevent="load">
      <UiField v-slot="{ id }" :label="t('common.status')"><select :id="id" v-model="status" class="field-input"><option value="">{{ t('common.all') }}</option><option v-for="s in ['needs_review', 'paid', 'pending', 'expired', 'failed', 'refunded', 'partially_refunded', 'cancelled']" :key="s" :value="s">{{ t('order_status.' + s) }}</option></select></UiField>
      <UiField v-slot="{ id }" :label="t('checkout.order_code')"><input :id="id" v-model="code" class="field-input uppercase" maxlength="16" /></UiField>
      <UiButton type="submit" variant="secondary">{{ t('common.search') }}</UiButton>
    </form>
    <div class="overflow-x-auto rounded-2xl bg-white ring-1 ring-line">
      <table class="tbl">
        <thead><tr><th>{{ t('checkout.order_code') }}</th><th>{{ t('org.events') }}</th><th>{{ t('auth.name') }}</th><th>{{ t('checkout.total') }}</th><th>{{ t('common.status') }}</th><th>{{ t('admin.reason') }}</th><th>{{ t('org.paid_at') }}</th></tr></thead>
        <tbody>
          <tr v-for="o in rows" :key="o.id" class="cursor-pointer hover:bg-surface" tabindex="0" @click="open(o)" @keydown.enter="open(o)">
            <td class="font-display tabular font-bold">{{ o.code }}</td><td>{{ o.event }}</td><td>{{ o.buyer_name }} <span class="text-xs text-muted">{{ o.buyer_phone_masked }}</span></td>
            <td>{{ formatPaisa(o.total.paisa) }}</td><td><UiBadge :tone="o.status === 'needs_review' ? 'orange' : o.status === 'paid' ? 'green' : 'gray'">{{ t('order_status.' + o.status) }}</UiBadge> <span v-if="o.gateway === 'complimentary' || o.gateway === 'manual'" class="text-xs text-muted">{{ t('admin.orders.gw.' + o.gateway) }}</span></td><td class="text-xs">{{ o.review_reason }}</td><td>{{ formatEventDate(o.paid_at, locale) }}</td>
          </tr>
          <tr v-if="!rows.length"><td colspan="7" class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody>
      </table>
    </div>

    <UiModal :open="!!detail" :title="detail ? t('account.order_title', { code: detail.code }) : ''" @close="detail = null">
      <div v-if="detail" class="space-y-5 text-[15px]">
        <p>{{ detail.event }}, {{ formatPaisa(detail.total.paisa) }} <UiBadge>{{ t('order_status.' + detail.status) }}</UiBadge></p>
        <p v-if="detail.review_reason" class="text-bad">{{ detail.review_reason }}</p>

        <form class="grid gap-3 rounded-xl bg-paper p-3 sm:grid-cols-2" @submit.prevent="saveBuyer">
          <UiField v-slot="{ id }" :label="t('checkout.name')"><input :id="id" v-model="edit.buyer_name" class="field-input" /></UiField>
          <UiField v-slot="{ id }" :label="t('admin.orders.new_phone')" :hint="t('admin.orders.phone_now', { phone: detail.buyer_phone_masked })" optional><input :id="id" v-model="edit.buyer_phone" class="field-input" placeholder="01XXXXXXXXX" /></UiField>
          <UiField v-slot="{ id }" :label="t('checkout.email')" optional class="sm:col-span-2"><input :id="id" v-model="edit.buyer_email" type="email" class="field-input" /></UiField>
          <UiField v-slot="{ id }" :label="t('admin.orders.internal_note')" optional class="sm:col-span-2"><textarea :id="id" v-model="edit.admin_note" rows="2" class="field-input" /></UiField>
          <div><UiButton type="submit" size="sm">{{ t('common.save') }}</UiButton></div>
        </form>

        <div class="space-y-3">
          <UiField v-slot="{ id }" :label="t('admin.note')"><textarea :id="id" v-model="note" rows="2" class="field-input" /></UiField>
          <div class="flex flex-wrap gap-2">
            <template v-if="detail.status === 'needs_review'"><UiButton size="sm" @click="resolve('issue')">{{ t('admin.issue_tickets') }}</UiButton><UiButton size="sm" variant="danger" @click="resolve('cancel')">{{ t('admin.refund_reject') }}</UiButton></template>
            <UiButton v-if="['paid', 'partially_refunded'].includes(detail.status)" size="sm" variant="secondary" @click="resend"><UiIcon name="send" class="size-4" />{{ t('admin.orders.resend') }}</UiButton>
            <UiButton v-if="['paid', 'partially_refunded'].includes(detail.status)" size="sm" variant="secondary" @click="refund">{{ t('org.request_refund') }}</UiButton>
            <UiButton v-if="['pending', 'needs_review'].includes(detail.status)" size="sm" variant="ghost" @click="cancel">{{ t('admin.orders.cancel') }}</UiButton>
            <UiButton size="sm" variant="ghost" :to="localePath('/admin/tickets') + '?order=' + detail.code">{{ t('admin.orders.view_tickets') }}</UiButton>
          </div>
          <div v-if="['pending', 'expired', 'failed', 'cancelled', 'needs_review'].includes(detail.status)" class="flex flex-wrap items-end gap-2 rounded-xl bg-marigold-100/60 p-3">
            <UiField v-slot="{ id }" :label="t('admin.orders.payment_ref')" class="flex-1"><input :id="id" v-model="reference" class="field-input" :placeholder="t('admin.orders.payment_ref_ph')" /></UiField>
            <UiButton size="sm" :disabled="!reference" @click="markPaid">{{ t('admin.orders.mark_paid') }}</UiButton>
          </div>
        </div>
        <details><summary class="cursor-pointer font-semibold">{{ t('admin.payments') }} ({{ detail.payments.length }})</summary><pre class="mt-2 max-h-60 overflow-auto rounded bg-surface p-2 text-xs">{{ detail.payments }}</pre></details>
        <details><summary class="cursor-pointer font-semibold">{{ t('admin.gateway_events') }}</summary><pre class="mt-2 max-h-60 overflow-auto rounded bg-surface p-2 text-xs">{{ detail.payment_events }}</pre></details>
      </div>
    </UiModal>

    <UiModal :open="bookOpen" :title="t('admin.orders.new_booking')" @close="bookOpen = false">
      <div class="space-y-4">
        <form v-if="!bookEvent" class="space-y-3" @submit.prevent="findEvents">
          <div class="flex items-end gap-2"><UiField v-slot="{ id }" :label="t('admin.orders.find_event')" class="flex-1"><input :id="id" v-model="evQ" class="field-input" /></UiField><UiButton type="submit" variant="secondary">{{ t('common.search') }}</UiButton></div>
          <ul class="divide-y divide-line rounded-xl ring-1 ring-line"><li v-for="e in evResults" :key="e.id"><button type="button" class="w-full px-3 py-2 text-left hover:bg-paper" @click="pickEvent(e)"><span class="font-semibold">{{ e.title_en }}</span> <span class="text-sm text-muted">{{ formatEventDate(e.starts_at, locale, false) }}, {{ e.organization }}</span></button></li></ul>
        </form>
        <form v-else class="space-y-4" @submit.prevent="submitBooking">
          <p class="flex items-center justify-between gap-2 rounded-xl bg-paper p-3"><span class="font-semibold">{{ tx(bookEvent, 'title') }}</span><button type="button" class="text-sm font-semibold text-brand-600" @click="bookEvent = null">{{ t('common.edit') }}</button></p>
          <div class="grid grid-cols-2 gap-2">
            <label v-for="m in (['complimentary', 'manual'] as const)" :key="m" class="flex cursor-pointer items-start gap-2 rounded-xl p-3 ring-1" :class="book.mode === m ? 'ring-2 ring-night' : 'ring-line'"><input v-model="book.mode" type="radio" :value="m" class="mt-1" /><span><span class="block font-semibold">{{ t('admin.orders.gw.' + m) }}</span><span class="text-xs text-muted">{{ t('admin.orders.mode_hint.' + m) }}</span></span></label>
          </div>
          <div class="space-y-2">
            <div v-for="tt in bookEvent.ticket_types" :key="tt.id" class="flex items-center justify-between gap-3 rounded-xl p-3 ring-1 ring-line">
              <span><span class="font-semibold">{{ tx(tt, 'name') }}</span> <span class="text-sm text-muted">{{ formatPaisa(tt.price.paisa) }}</span></span>
              <input v-model.number="book.qty[tt.id]" type="number" min="0" max="50" class="field-input w-24" :aria-label="t('checkout.qty')" />
            </div>
          </div>
          <div class="grid gap-3 sm:grid-cols-2">
            <UiField v-slot="{ id }" :label="t('checkout.name')"><input :id="id" v-model.trim="book.buyer.name" class="field-input" required /></UiField>
            <UiField v-slot="{ id }" :label="t('checkout.phone')"><input :id="id" v-model.trim="book.buyer.phone" class="field-input" placeholder="01XXXXXXXXX" required /></UiField>
            <UiField v-slot="{ id }" :label="t('checkout.email')" optional class="sm:col-span-2"><input :id="id" v-model.trim="book.buyer.email" type="email" class="field-input" /></UiField>
            <UiField v-slot="{ id }" :label="t('admin.orders.internal_note')" optional class="sm:col-span-2"><input :id="id" v-model="book.note" class="field-input" /></UiField>
          </div>
          <UiButton type="submit" block>{{ t('admin.orders.book_now') }}</UiButton>
        </form>
      </div>
    </UiModal>
  </div>
</template>
