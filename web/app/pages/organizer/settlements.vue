<script setup lang="ts">
definePageMeta({ layout: 'panel', middleware: 'organizer' })
const { t, locale } = useI18n()
const { withConfirm } = usePasswordConfirm()
const data = ref<any>(null)
const events = ref<any[]>([])
const err = ref('')
const ok = ref('')
const pick = ref('')
const busy = ref(false)
async function load() {
  try {
    const [s, e] = await Promise.all([api('/organizer/settlements'), api('/organizer/events')])
    data.value = s
    events.value = (e.data || []).filter((x: any) => ['published', 'completed', 'cancelled'].includes(x.status))
  } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
/** Owner asks TicketKatun to settle an event (allowed after the hold period). */
async function request() {
  if (!pick.value) return
  busy.value = true
  err.value = ''
  ok.value = ''
  try {
    await withConfirm(() => api('/organizer/settlements/request', { method: 'POST', body: { event_id: pick.value } }))
    ok.value = t('org.settle.requested')
    pick.value = ''
    load()
  } catch (e) { err.value = errorMessage(e, t) } finally { busy.value = false }
}
</script>

<template>
  <div class="space-y-6">
    <h1 class="font-display text-2xl font-bold text-night">{{ t('org.settlements') }}</h1>
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <UiAlert v-if="ok" tone="success">{{ ok }}</UiAlert>
    <form class="flex flex-wrap items-end gap-3 rounded-xl border border-line bg-white p-4" @submit.prevent="request">
      <div class="min-w-64 flex-1">
        <p class="font-semibold text-night">{{ t('org.settle.title') }}</p>
        <p class="text-sm text-muted">{{ t('org.settle.text') }}</p>
      </div>
      <UiField v-slot="{ id }" :label="t('org.events')" class="min-w-56">
        <select :id="id" v-model="pick" class="field-input"><option value="">—</option><option v-for="e in events" :key="e.id" :value="e.id">{{ e.title_en }}</option></select>
      </UiField>
      <UiButton type="submit" :loading="busy" :disabled="!pick">{{ t('org.settle.request') }}</UiButton>
    </form>
    <div class="overflow-x-auto rounded-xl border border-line bg-white">
      <table class="tbl">
        <thead><tr><th>{{ t('org.events') }}</th><th>{{ t('org.gross') }}</th><th>{{ t('org.fees') }}</th><th>{{ t('org.refunds') }}</th><th>{{ t('org.offline_fee') }}</th><th>{{ t('org.net') }}</th><th>{{ t('common.status') }}</th><th>CSV</th></tr></thead>
        <tbody>
          <tr v-for="s in data?.settlements || []" :key="s.id">
            <td>{{ s.event?.title_en }}</td>
            <td>{{ formatPaisa(s.gross_online_paisa) }}</td>
            <td>{{ formatPaisa(s.platform_fee_paisa + s.gateway_fee_paisa) }}</td>
            <td>{{ formatPaisa(s.refunds_paisa) }}</td>
            <td>{{ formatPaisa(s.offline_fee_invoiced_paisa) }}</td>
            <td class="font-semibold">{{ formatPaisa(s.net_payable_paisa) }}</td>
            <td><UiBadge :tone="s.status === 'paid' ? 'green' : 'orange'">{{ t('org.settlement_status.' + s.status) }}</UiBadge> <span v-if="s.requested_at && s.status === 'draft'" class="text-xs text-muted">{{ t('org.settle.waiting') }}</span> <span v-if="s.payout_reference" class="text-xs text-muted">{{ s.payout_reference }}</span></td>
            <td><a href="#" class="text-brand-600 underline" @click.prevent="downloadApi('/organizer/settlements/' + s.id + '/csv', 'settlement-' + s.id + '.csv')">{{ t('common.download') }}</a></td>
          </tr>
          <tr v-if="data && !data.settlements.length"><td colspan="8" class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody>
      </table>
    </div>
    <h2 class="text-lg font-semibold">{{ t('org.invoices') }}</h2>
    <div class="overflow-x-auto rounded-xl border border-line bg-white">
      <table class="tbl">
        <thead><tr><th>#</th><th>{{ t('org.amount') }}</th><th>{{ t('org.due') }}</th><th>{{ t('common.status') }}</th></tr></thead>
        <tbody>
          <tr v-for="i in data?.invoices || []" :key="i.id"><td>{{ i.id }}</td><td>{{ formatPaisa(i.amount_paisa) }}</td><td>{{ formatEventDate(i.due_at, locale, false) }}</td><td>{{ i.status }}</td></tr>
          <tr v-if="data && !data.invoices.length"><td colspan="4" class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
