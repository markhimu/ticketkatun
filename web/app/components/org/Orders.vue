<script setup lang="ts">
/** Orders list, CSV export (masked by default; full phones = owner + password), refund requests. */
const props = defineProps<{ event: any }>()
const { t, locale } = useI18n()
const { isOwner } = useAuth()
const { withConfirm } = usePasswordConfirm()
const q = reactive({ status: '', code: '', phone_last4: '' })
const data = ref<any>(null)
const err = ref('')
const ok = ref('')
async function load(page = 1) {
  try { data.value = await api(`/organizer/events/${props.event.id}/orders`, { query: { ...Object.fromEntries(Object.entries(q).filter(([, v]) => v)), page } }) } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(() => load())
const exportPath = (full: boolean) => `/organizer/events/${props.event.id}/export${full ? '?full_phones=1' : ''}`
async function exportCsv(full: boolean) {
  try {
    await withConfirm(() => downloadApi(exportPath(full), full ? 'attendees-full.csv' : 'attendees.csv'))
  } catch (e) { err.value = errorMessage(e, t) }
}
const exportFull = () => exportCsv(true)
const refundFor = ref<any>(null)
const reason = ref('')
async function requestRefund() {
  try { await api(`/organizer/events/${props.event.id}/orders/${refundFor.value.id}/refund`, { method: 'POST', body: { reason: reason.value } }); ok.value = t('org.refund_requested'); refundFor.value = null } catch (e) { err.value = errorMessage(e, t) }
}
</script>

<template>
  <div class="space-y-4">
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <UiAlert v-if="ok" tone="success">{{ ok }}</UiAlert>
    <div class="flex flex-wrap items-end gap-3">
      <form class="flex flex-wrap items-end gap-3" @submit.prevent="load(1)">
        <UiField v-slot="{ id }" :label="t('checkout.order_code')"><input :id="id" v-model="q.code" class="field-input w-36" /></UiField>
        <UiField v-slot="{ id }" :label="t('tickets.phone_last4')"><input :id="id" v-model="q.phone_last4" maxlength="4" class="field-input w-28" /></UiField>
        <UiField v-slot="{ id }" :label="t('common.status')"><select :id="id" v-model="q.status" class="field-input"><option value="">{{ t('common.all') }}</option><option v-for="s in ['paid', 'pending', 'expired', 'refunded', 'partially_refunded', 'needs_review']" :key="s" :value="s">{{ s }}</option></select></UiField>
        <UiButton type="submit" variant="secondary">{{ t('common.search') }}</UiButton>
      </form>
      <a href="#" @click.prevent="exportCsv(false)" class="ml-auto inline-flex items-center gap-1 rounded-lg border border-line bg-white px-3 py-2 text-sm font-semibold"><UiIcon name="download" class="size-4" />{{ t('org.export_csv') }}</a>
      <UiButton v-if="isOwner" size="sm" variant="secondary" @click="exportFull">{{ t('org.export_full') }}</UiButton>
    </div>
    <div class="overflow-x-auto rounded-xl border border-line bg-white">
      <table class="tbl">
        <thead><tr><th>{{ t('checkout.order_code') }}</th><th>{{ t('auth.name') }}</th><th>{{ t('verify.buyer_phone') }}</th><th>{{ t('org.count') }}</th><th>{{ t('checkout.total') }}</th><th>{{ t('org.net') }}</th><th>{{ t('common.status') }}</th><th>{{ t('org.paid_at') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
        <tbody>
          <tr v-for="o in data?.data || []" :key="o.id">
            <td class="font-semibold">{{ o.code }}</td><td>{{ o.buyer_name }}</td><td>{{ o.buyer_phone_masked }}</td><td>{{ o.tickets }}</td><td>{{ o.total.formatted }}</td><td>{{ o.organizer_net.formatted }}</td>
            <td><UiBadge :tone="o.status === 'paid' ? 'green' : o.status === 'needs_review' ? 'orange' : 'gray'">{{ o.status }}</UiBadge></td>
            <td class="whitespace-nowrap">{{ formatEventDate(o.paid_at, locale) }}</td>
            <td><UiButton v-if="isOwner && o.status === 'paid'" size="sm" variant="ghost" @click="refundFor = o; reason = ''">{{ t('org.request_refund') }}</UiButton></td>
          </tr>
          <tr v-if="data && !data.data.length"><td colspan="9" class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody>
      </table>
    </div>
    <div v-if="data?.meta.last_page > 1" class="flex gap-2">
      <UiButton size="sm" variant="secondary" :disabled="data.meta.page <= 1" @click="load(data.meta.page - 1)">{{ t('common.previous') }}</UiButton>
      <UiButton size="sm" variant="secondary" :disabled="data.meta.page >= data.meta.last_page" @click="load(data.meta.page + 1)">{{ t('common.next') }}</UiButton>
    </div>
    <UiModal :open="!!refundFor" :title="t('org.request_refund') + ' — ' + (refundFor?.code || '')" @close="refundFor = null">
      <form class="space-y-3" @submit.prevent="requestRefund">
        <p class="text-sm text-muted">{{ t('org.refund_text') }}</p>
        <UiField v-slot="{ id }" :label="t('org.reason')"><textarea :id="id" v-model="reason" rows="3" minlength="5" class="field-input" required /></UiField>
        <UiButton type="submit" variant="danger">{{ t('org.request_refund') }}</UiButton>
      </form>
    </UiModal>
  </div>
</template>
