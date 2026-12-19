<script setup lang="ts">
definePageMeta({ middleware: 'account' })
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
useHead({ title: t('account.nav.overview') + ' | TicketKatun' })
const data = ref<any>(null)
const err = ref('')
onMounted(async () => {
  try { data.value = await api('/account/overview') } catch (e) { err.value = errorMessage(e, t) }
})
const next = computed(() => data.value?.next?.[0])
const now = useNow()
const until = computed(() => (next.value ? new Date(next.value.event.starts_at).getTime() - now.value : 0))
</script>

<template>
  <AccountShell :title="t('account.nav.overview')">
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <div v-if="!data && !err" class="grid gap-4 sm:grid-cols-4"><div v-for="i in 4" :key="i" class="h-24 animate-pulse rounded-2xl bg-white ring-1 ring-line" /></div>
    <template v-if="data">
      <dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-2xl bg-white p-5 ring-1 ring-line"><dt class="text-sm text-muted">{{ t('account.stats.upcoming') }}</dt><dd class="font-display mt-1 text-3xl font-bold text-night">{{ data.stats.upcoming_tickets }}</dd></div>
        <div class="rounded-2xl bg-white p-5 ring-1 ring-line"><dt class="text-sm text-muted">{{ t('account.stats.events') }}</dt><dd class="font-display mt-1 text-3xl font-bold text-night">{{ data.stats.upcoming_events }}</dd></div>
        <div class="rounded-2xl bg-white p-5 ring-1 ring-line"><dt class="text-sm text-muted">{{ t('account.stats.attended') }}</dt><dd class="font-display mt-1 text-3xl font-bold text-night">{{ data.stats.attended }}</dd></div>
        <div class="rounded-2xl bg-white p-5 ring-1 ring-line"><dt class="text-sm text-muted">{{ t('account.stats.spent') }}</dt><dd class="font-display mt-1 text-3xl font-bold text-night">{{ formatPaisa(data.stats.spent.paisa) }}</dd></div>
      </dl>

      <section v-if="next" class="relative mt-8 overflow-hidden rounded-[var(--radius-ticket)] bg-night text-white">
        <img v-if="next.event.cover_image" :src="next.event.cover_image" alt="" width="1200" height="400" class="absolute inset-0 h-full w-full object-cover opacity-35" />
        <div class="absolute inset-0 bg-gradient-to-r from-night via-night/80 to-transparent" />
        <div class="relative grid gap-6 p-6 sm:p-8 md:grid-cols-[1fr_300px] md:items-center">
          <div>
            <p class="text-sm font-semibold text-marigold">{{ t('account.next_event') }}</p>
            <h2 class="font-display mt-2 text-2xl font-bold sm:text-3xl">{{ tx(next.event, 'title') }}</h2>
            <p class="mt-2 text-white/80">{{ formatEventDate(next.event.starts_at, locale) }}<template v-if="next.event.venue">, {{ next.event.venue.name }}</template></p>
            <div class="mt-5 flex flex-wrap gap-2">
              <UiButton :to="localePath('/account/tickets')" size="sm">{{ t('account.view_tickets') }}</UiButton>
              <UiButton v-if="next.pdf_url" :href="next.pdf_url" size="sm" variant="light"><UiIcon name="download" class="size-4" />{{ t('ticket.download_pdf') }}</UiButton>
            </div>
          </div>
          <SalesCountdown v-if="until > 0" :target="next.event.starts_at" mode="opens" class="[&>p]:hidden" />
        </div>
      </section>
      <div v-else class="mt-8 rounded-2xl bg-white p-8 text-center ring-1 ring-line">
        <p class="font-semibold text-night">{{ t('account.no_upcoming') }}</p>
        <UiButton :to="localePath('/events')" class="mt-4">{{ t('home.browse_all') }}</UiButton>
      </div>

      <section v-if="data.recent_orders.length" class="mt-10">
        <div class="flex items-end justify-between"><h2 class="font-display text-xl font-bold text-night">{{ t('account.recent_orders') }}</h2><NuxtLink :to="localePath('/account/orders')" class="text-sm font-semibold text-brand-600 hover:underline">{{ t('common.view_all') }}</NuxtLink></div>
        <AccountOrderList class="mt-4" :orders="data.recent_orders" />
      </section>
    </template>
  </AccountShell>
</template>
