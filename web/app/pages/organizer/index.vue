<script setup lang="ts">
definePageMeta({ layout: 'panel', middleware: 'organizer' })
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const { user, isOwner } = useAuth()
const data = ref<any>(null)
const err = ref('')
async function load() {
  try { data.value = await api('/organizer/dashboard') } catch (e) { err.value = errorMessage(e, t) }
}
async function resolve(id: number) {
  await api('/organizer/flags/' + id + '/resolve', { method: 'POST' })
  load()
}
onMounted(load)
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="font-display text-2xl font-bold text-night">{{ t('org.dashboard') }}</h1>
      <UiButton :to="localePath('/organizer/events/new')">{{ t('org.new_event') }}</UiButton>
    </div>
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <UiAlert v-if="data?.organization_status === 'pending'" tone="warning">{{ t('org.pending_notice') }} <NuxtLink :to="localePath('/organizer/settings')" class="font-semibold underline">{{ t('org.settings') }}</NuxtLink></UiAlert>
    <UiAlert v-if="isOwner && !user?.two_factor_enabled" tone="warning">{{ t('org.twofa_notice') }} <NuxtLink :to="localePath('/organizer/settings')" class="font-semibold underline">{{ t('org.security') }}</NuxtLink></UiAlert>
    <div v-if="!data && !err" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><div v-for="i in 4" :key="i" class="h-24 animate-pulse rounded-xl bg-white" /></div>
    <div v-if="data" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
      <div class="rounded-xl border border-line bg-white p-4"><p class="text-sm text-muted">{{ t('org.sales_today') }}</p><p class="mt-1 text-2xl font-bold">{{ data.sales_today.revenue.formatted }}</p><p class="text-sm text-muted">{{ t('org.orders_n', { n: data.sales_today.orders }) }}</p></div>
      <div class="rounded-xl border border-line bg-white p-4"><p class="text-sm text-muted">{{ t('org.tickets_today') }}</p><p class="mt-1 text-2xl font-bold">{{ data.sales_today.online_tickets + data.sales_today.offline_tickets }}</p><p class="text-sm text-muted">{{ t('org.online_offline', { on: data.sales_today.online_tickets, off: data.sales_today.offline_tickets }) }}</p></div>
      <div class="rounded-xl border border-line bg-white p-4"><p class="text-sm text-muted">{{ t('org.revenue') }}</p><p class="mt-1 text-2xl font-bold">{{ data.totals.revenue_online.formatted }}</p><p class="text-sm text-muted">{{ t('org.offline_collected', { amount: data.totals.revenue_offline.formatted }) }}<span v-if="data.totals.offline_due.paisa > 0" class="block text-bad">{{ t('org.offline_due', { amount: data.totals.offline_due.formatted }) }}</span></p></div>
      <div class="rounded-xl border border-line bg-white p-4"><p class="text-sm text-muted">{{ t('org.checked_in') }}</p><p class="mt-1 text-2xl font-bold">{{ data.totals.checked_in }}</p></div>
    </div>
    <div v-if="data" class="grid gap-6 lg:grid-cols-2">
      <section class="rounded-xl border border-line bg-white p-4">
        <h2 class="font-semibold">{{ t('org.upcoming') }}</h2>
        <ul class="mt-2 divide-y divide-line">
          <li v-for="e in data.upcoming" :key="e.id" class="flex items-center justify-between gap-3 py-2">
            <NuxtLink :to="localePath('/organizer/events/' + e.id)" class="font-semibold hover:underline">{{ tx(e, 'title') }}</NuxtLink>
            <span class="shrink-0 text-sm text-muted">{{ formatEventDate(e.starts_at, locale, false) }}</span>
          </li>
          <li v-if="!data.upcoming.length" class="py-2 text-muted">{{ t('common.empty') }}</li>
        </ul>
      </section>
      <section class="rounded-xl border border-line bg-white p-4">
        <h2 class="font-semibold">{{ t('org.alerts') }}</h2>
        <ul class="mt-2 divide-y divide-line">
          <li v-for="f in data.alerts" :key="f.id" class="flex items-start justify-between gap-3 py-2">
            <div><UiBadge tone="red">{{ f.type }}</UiBadge><p class="mt-1 text-sm">{{ f.message }}</p></div>
            <UiButton size="sm" variant="secondary" @click="resolve(f.id)">{{ t('org.resolve') }}</UiButton>
          </li>
          <li v-if="!data.alerts.length" class="py-2 text-muted">{{ t('org.no_alerts') }}</li>
        </ul>
      </section>
    </div>
  </div>
</template>
