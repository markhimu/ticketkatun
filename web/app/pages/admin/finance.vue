<script setup lang="ts">
/** Refund execution (finance), settlements approve/pay, invoices. */
definePageMeta({ layout: 'panel', middleware: 'admin' })
const { t, locale } = useI18n()
const { withConfirm } = usePasswordConfirm()
const refunds = ref<any[]>([])
const data = ref<any>(null)
const err = ref('')
const ok = ref('')
async function load() {
  try {
    refunds.value = (await api('/admin/refunds')).data
    data.value = await api('/admin/settlements')
  } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
async function run(fn: () => Promise<any>) {
  err.value = ''
  ok.value = ''
  try { await fn(); ok.value = t('org.saved'); load() } catch (e) { err.value = errorMessage(e, t) }
}
const execute = (r: any, manual = false) => run(() => withConfirm(() => api(`/admin/refunds/${r.id}/execute`, { method: 'POST', body: manual ? { manual_reference: prompt(t('admin.manual_ref')) } : {} })))
const reject = (r: any) => run(() => withConfirm(() => api(`/admin/refunds/${r.id}/execute`, { method: 'POST', body: { reject: true } })))
const approve = (s: any) => run(() => api(`/admin/settlements/${s.id}/approve`, { method: 'POST' }))
const pay = (s: any) => { const ref = prompt(t('admin.payout_ref')); if (ref) run(() => withConfirm(() => api(`/admin/settlements/${s.id}/paid`, { method: 'POST', body: { reference: ref } }))) }
const payInvoice = (i: any) => run(() => api(`/admin/invoices/${i.id}/paid`, { method: 'POST' }))
</script>

<template>
  <div class="space-y-6">
    <h1 class="font-display text-2xl font-bold text-night">{{ t('admin.nav.finance') }}</h1>
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <UiAlert v-if="ok" tone="success">{{ ok }}</UiAlert>
    <section class="rounded-xl border border-line bg-white p-4">
      <h2 class="font-semibold">{{ t('org.refunds') }}</h2>
      <div class="mt-2 overflow-x-auto">
        <table class="tbl">
          <thead><tr><th>#</th><th>{{ t('checkout.order_code') }}</th><th>{{ t('org.amount') }}</th><th>{{ t('org.reason') }}</th><th>{{ t('common.status') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
          <tbody>
            <tr v-for="r in refunds" :key="r.id">
              <td>{{ r.id }}</td><td>{{ r.order?.code }}</td><td>{{ formatPaisa(r.amount_paisa) }}</td><td>{{ r.reason }}</td><td><UiBadge>{{ r.status }}</UiBadge> <span class="text-xs">{{ r.gateway_refund_ref }}</span></td>
              <td class="whitespace-nowrap"><template v-if="['requested', 'approved'].includes(r.status)">
                <UiButton size="sm" @click="execute(r)">{{ t('admin.refund_gateway') }}</UiButton>
                <UiButton size="sm" variant="secondary" @click="execute(r, true)">{{ t('admin.refund_manual') }}</UiButton>
                <UiButton size="sm" variant="ghost" @click="reject(r)">{{ t('admin.reject') }}</UiButton></template></td>
            </tr>
            <tr v-if="!refunds.length"><td colspan="6" class="text-muted">{{ t('common.empty') }}</td></tr>
          </tbody>
        </table>
      </div>
    </section>
    <section class="rounded-xl border border-line bg-white p-4">
      <h2 class="font-semibold">{{ t('org.settlements') }}</h2>
      <div class="mt-2 overflow-x-auto">
        <table class="tbl">
          <thead><tr><th>{{ t('org.events') }}</th><th>{{ t('org.gross') }}</th><th>{{ t('org.net') }}</th><th>{{ t('common.status') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
          <tbody>
            <tr v-for="s in data?.data || []" :key="s.id">
              <td>{{ s.event?.title_en }}</td><td>{{ formatPaisa(s.gross_online_paisa) }}</td><td class="font-semibold">{{ formatPaisa(s.net_payable_paisa) }}</td><td><UiBadge>{{ s.status }}</UiBadge> {{ s.payout_reference }}</td>
              <td><UiButton v-if="s.status === 'draft'" size="sm" @click="approve(s)">{{ t('admin.approve') }}</UiButton><UiButton v-if="s.status === 'approved'" size="sm" @click="pay(s)">{{ t('admin.mark_paid') }}</UiButton></td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
    <section class="rounded-xl border border-line bg-white p-4">
      <h2 class="font-semibold">{{ t('org.invoices') }}</h2>
      <table class="tbl mt-2">
        <thead><tr><th>#</th><th>{{ t('org.amount') }}</th><th>{{ t('org.due') }}</th><th>{{ t('common.status') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
        <tbody><tr v-for="i in data?.invoices || []" :key="i.id"><td>{{ i.id }}</td><td>{{ formatPaisa(i.amount_paisa) }}</td><td>{{ formatEventDate(i.due_at, locale, false) }}</td><td>{{ i.status }}</td><td><UiButton v-if="i.status === 'issued'" size="sm" @click="payInvoice(i)">{{ t('admin.mark_paid') }}</UiButton></td></tr></tbody>
      </table>
    </section>
  </div>
</template>
