<script setup lang="ts">
definePageMeta({ middleware: 'account' })
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const code = String(useRoute().params.code).toUpperCase()
useHead({ title: t('account.order_title', { code }) + ' | TicketKatun' })
const data = ref<any>(null)
const err = ref('')
onMounted(async () => {
  try { data.value = await api('/account/orders/' + code) } catch (e) { err.value = errorMessage(e, t) }
})
const o = computed(() => data.value?.data)
</script>

<template>
  <AccountShell :title="t('account.order_title', { code })">
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <div v-if="!data && !err" class="h-64 animate-pulse rounded-2xl bg-white ring-1 ring-line" />
    <template v-if="o">
      <div class="grid gap-6 lg:grid-cols-[1fr_340px]">
        <div class="space-y-6">
          <AccountTicketView v-for="tk in data.tickets" :key="tk.id" :ticket="tk" />
          <p v-if="!data.tickets.length" class="rounded-2xl bg-white p-6 text-muted ring-1 ring-line">{{ t('account.no_tickets_for_order') }}</p>
        </div>
        <aside class="space-y-4">
          <div class="rounded-2xl bg-white p-5 ring-1 ring-line">
            <h2 class="font-semibold text-night">{{ t('account.receipt') }}</h2>
            <p class="mt-1 text-sm text-muted">{{ tx(o.event, 'title') }}</p>
            <ul class="mt-4 space-y-1.5 text-[15px]">
              <li v-for="i in o.items" :key="i.ticket_type_id" class="flex justify-between gap-3"><span>{{ tx(i, 'name') }} × {{ i.quantity }}</span><span>{{ formatPaisa(i.unit_price.paisa * i.quantity) }}</span></li>
              <li v-if="o.service_fee.paisa" class="flex justify-between text-muted"><span>{{ t('checkout.service_fee') }}</span><span>{{ formatPaisa(o.service_fee.paisa) }}</span></li>
              <li v-if="o.discount.paisa" class="flex justify-between text-muted"><span>{{ t('checkout.discount') }}</span><span>-{{ formatPaisa(o.discount.paisa) }}</span></li>
              <li class="flex justify-between border-t border-line pt-2 font-display text-lg font-bold text-night"><span>{{ t('checkout.total') }}</span><span>{{ formatPaisa(o.total.paisa) }}</span></li>
            </ul>
            <dl class="mt-4 space-y-1 text-sm">
              <div class="flex justify-between"><dt class="text-muted">{{ t('common.status') }}</dt><dd class="font-semibold">{{ t('order_status.' + o.status) }}</dd></div>
              <div v-if="o.paid_at" class="flex justify-between"><dt class="text-muted">{{ t('account.paid_at') }}</dt><dd>{{ formatEventDate(o.paid_at, locale) }}</dd></div>
              <div v-if="o.gateway" class="flex justify-between"><dt class="text-muted">{{ t('account.paid_with') }}</dt><dd>{{ t('checkout.' + o.gateway) }}</dd></div>
              <div class="flex justify-between"><dt class="text-muted">{{ t('checkout.name') }}</dt><dd>{{ o.buyer_name }}</dd></div>
              <div class="flex justify-between"><dt class="text-muted">{{ t('checkout.phone') }}</dt><dd class="tabular">{{ o.buyer_phone_masked }}</dd></div>
            </dl>
            <UiButton v-if="o.pdf_url" :href="o.pdf_url" variant="dark" block class="mt-5"><UiIcon name="download" class="size-4" />{{ t('account.download_all') }}</UiButton>
          </div>
          <div v-if="o.refunds?.length" class="rounded-2xl bg-white p-5 ring-1 ring-line">
            <h2 class="font-semibold text-night">{{ t('account.refunds') }}</h2>
            <ul class="mt-2 space-y-1 text-sm"><li v-for="(r, i) in o.refunds" :key="i" class="flex justify-between"><span>{{ formatPaisa(r.amount.paisa) }}</span><span class="text-muted">{{ r.status }}</span></li></ul>
          </div>
        </aside>
      </div>
    </template>
  </AccountShell>
</template>
