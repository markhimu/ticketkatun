<script setup lang="ts">
/** Sales by day/channel/type/seller, check-in results and verify-page views (§16). */
const props = defineProps<{ event: any }>()
const { t } = useI18n()
const data = ref<any>(null)
const err = ref('')
onMounted(async () => {
  try { data.value = await api(`/organizer/events/${props.event.id}/reports`) } catch (e) { err.value = errorMessage(e, t) }
})
</script>

<template>
  <div class="space-y-6">
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <template v-if="data">
      <h2 class="font-semibold">{{ t('org.rep.online_title') }}</h2>
      <div class="grid gap-4 sm:grid-cols-3 lg:grid-cols-6">
        <div v-for="k in ['orders', 'gross', 'fees', 'gateway_fees', 'refunds', 'net']" :key="k" class="rounded-xl border border-line bg-white p-4">
          <p class="text-sm text-muted">{{ t('org.rep.' + k) }}</p>
          <p class="mt-1 text-xl font-bold">{{ typeof data.online[k] === 'object' ? data.online[k].formatted : data.online[k] }}</p>
        </div>
      </div>
      <h2 class="font-semibold">{{ t('org.rep.offline_title') }}</h2>
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-line bg-white p-4"><p class="text-sm text-muted">{{ t('org.rep.offline_tickets') }}</p><p class="mt-1 text-xl font-bold">{{ data.offline.tickets }}</p></div>
        <div class="rounded-xl border border-line bg-white p-4"><p class="text-sm text-muted">{{ t('org.rep.offline_collected') }}</p><p class="mt-1 text-xl font-bold">{{ data.offline.collected.formatted }}</p></div>
        <div class="rounded-xl border border-line bg-white p-4"><p class="text-sm text-muted">{{ t('org.rep.offline_due') }}</p><p class="mt-1 text-xl font-bold" :class="data.offline.due.paisa > 0 && 'text-bad'">{{ data.offline.due.formatted }}</p></div>
        <div class="rounded-xl border border-line bg-white p-4"><p class="text-sm text-muted">{{ t('org.rep.complimentary') }}</p><p class="mt-1 text-xl font-bold">{{ data.offline.complimentary }}</p></div>
      </div>
      <div class="grid gap-6 lg:grid-cols-2">
        <section class="min-w-0 rounded-xl border border-line bg-white p-4">
          <h2 class="font-semibold">{{ t('org.rep.by_day') }}</h2>
          <div class="overflow-x-auto mt-2"><table class="tbl"><thead><tr><th>{{ t('org.rep.date') }}</th><th>{{ t('org.channel') }}</th><th>{{ t('org.count') }}</th><th>{{ t('org.amount') }}</th></tr></thead>
            <tbody><tr v-for="(r, i) in data.sales_by_day" :key="i"><td>{{ r.d }}</td><td>{{ t('org.' + r.channel) }}</td><td>{{ r.c }}</td><td>{{ formatPaisa(Number(r.s || 0)) }}</td></tr></tbody></table></div>
        </section>
        <section class="min-w-0 rounded-xl border border-line bg-white p-4">
          <h2 class="font-semibold">{{ t('org.rep.by_seller') }}</h2>
          <div class="overflow-x-auto mt-2"><table class="tbl"><thead><tr><th>{{ t('auth.name') }}</th><th>{{ t('gate.sale_method') }}</th><th>{{ t('org.count') }}</th><th>{{ t('org.amount') }}</th></tr></thead>
            <tbody><tr v-for="(r, i) in data.by_seller" :key="i"><td>{{ r.name }}</td><td>{{ r.sale_method }}</td><td>{{ r.c }}</td><td>{{ formatPaisa(Number(r.s || 0)) }}</td></tr>
              <tr v-if="!data.by_seller.length"><td colspan="4" class="text-muted">{{ t('common.empty') }}</td></tr></tbody></table></div>
        </section>
        <section class="min-w-0 rounded-xl border border-line bg-white p-4">
          <h2 class="font-semibold">{{ t('org.rep.by_type') }}</h2>
          <div class="overflow-x-auto mt-2"><table class="tbl"><thead><tr><th>{{ t('verify.type') }}</th><th>{{ t('org.channel') }}</th><th>{{ t('common.status') }}</th><th>{{ t('org.count') }}</th></tr></thead>
            <tbody><tr v-for="(r, i) in data.by_type" :key="i"><td>{{ r.name }}</td><td>{{ t('org.' + r.channel) }}</td><td>{{ t('org.ticket_status.' + r.status) }}</td><td>{{ r.c }}</td></tr></tbody></table></div>
        </section>
        <section class="min-w-0 rounded-xl border border-line bg-white p-4">
          <h2 class="font-semibold">{{ t('org.rep.checkin') }}</h2>
          <div class="overflow-x-auto mt-2"><table class="tbl"><tbody><tr v-for="(c, r) in data.checkin" :key="r"><td>{{ r }}</td><td class="text-right">{{ c }}</td></tr></tbody></table></div>
          <p class="mt-3 text-sm">{{ t('org.rep.verify_views', { n: data.verify_views }) }}</p>
          <h3 class="mt-3 font-semibold">{{ t('org.rep.funnel') }}</h3>
          <div class="overflow-x-auto mt-1"><table class="tbl"><thead><tr><th>{{ t('org.rep.date') }}</th><th>{{ t('org.rep.views') }}</th><th>{{ t('org.rep.checkouts') }}</th><th>{{ t('org.rep.orders') }}</th></tr></thead>
            <tbody><tr v-for="a in data.analytics" :key="a.date"><td>{{ String(a.date).slice(0, 10) }}</td><td>{{ a.views }}</td><td>{{ a.checkout_starts }}</td><td>{{ a.orders }}</td></tr></tbody></table></div>
        </section>
      </div>
    </template>
  </div>
</template>
