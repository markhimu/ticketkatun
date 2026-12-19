<script setup lang="ts">
import type { EventDetail, EventCardData } from '~/types/api'
const route = useRoute()
definePageMeta({ heroOverlay: true })
const slug = String(route.params.slug)
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const config = useRuntimeConfig()

const { data, error } = await usePublicApi<{ data: EventDetail; related: EventCardData[]; redirect?: string }>('event-' + slug, '/public/events/' + slug)
if (data.value?.redirect) {
  await navigateTo(localePath('/events/' + data.value.redirect), { redirectCode: 301 })
}
if (error.value || !data.value?.data) throw createError({ statusCode: 404, statusMessage: 'Not found', fatal: true })
const e = computed(() => data.value!.data)
const title = computed(() => tx(e.value, 'title'))
const venueText = computed(() => e.value.venue ? `${e.value.venue.name}${tx(e.value.venue, 'city') ? ', ' + tx(e.value.venue, 'city') : ''}` : '')
const prices = computed(() => {
  const r = e.value.price_range
  if (!r) return ''
  const fmt = (p: number) => (p ? formatPaisa(p) : t('event.free'))
  return r.min.paisa === r.max.paisa ? fmt(r.min.paisa) : t('event.price_range', { min: fmt(r.min.paisa), max: fmt(r.max.paisa) })
})
const description = computed(() => e.value.seo_description || tx(e.value, 'summary') || t('event.summary', { title: title.value, date: formatEventDate(e.value.starts_at, locale.value), venue: venueText.value, prices: prices.value }))

useSeo(() => ({ title: e.value.seo_title || title.value, description: description.value, image: e.value.og_image, type: 'website' }))

const eventStatus = computed(() => ({ cancelled: 'EventCancelled', postponed: 'EventPostponed' } as Record<string, string>)[e.value.status] || 'EventScheduled')
useJsonLd(() => ({
  '@context': 'https://schema.org',
  '@type': 'Event',
  name: e.value.title_en,
  alternateName: e.value.title_bn,
  startDate: e.value.starts_at,
  endDate: e.value.ends_at || undefined,
  eventStatus: 'https://schema.org/' + eventStatus.value,
  eventAttendanceMode: 'https://schema.org/OfflineEventAttendanceMode',
  description: description.value,
  image: e.value.og_image || e.value.cover_image || undefined,
  url: config.public.siteUrl + localePath('/events/' + e.value.slug),
  location: e.value.venue ? {
    '@type': 'Place', name: e.value.venue.name,
    address: { '@type': 'PostalAddress', streetAddress: e.value.venue.address || undefined, addressLocality: e.value.venue.city_en || undefined, addressCountry: 'BD' },
    ...(e.value.venue.lat ? { geo: { '@type': 'GeoCoordinates', latitude: e.value.venue.lat, longitude: e.value.venue.lng } } : {}),
  } : undefined,
  organizer: { '@type': 'Organization', name: e.value.organizer.name, url: config.public.siteUrl + localePath('/organizers/' + e.value.organizer.slug) },
  performer: e.value.lineup?.length ? e.value.lineup.map((n) => ({ '@type': 'PerformingGroup', name: n })) : undefined,
  offers: e.value.ticket_types.map((tt) => ({
    '@type': 'Offer', name: tt.name_en, price: (tt.price.paisa / 100).toFixed(2), priceCurrency: 'BDT',
    availability: 'https://schema.org/' + (({ sold_out: 'SoldOut', pre_order: 'PreOrder', ended: 'SoldOut', unavailable: 'OutOfStock' } as Record<string, string>)[tt.availability] || 'InStock'),
    validFrom: tt.sales_start_at || undefined, url: config.public.siteUrl + localePath('/events/' + e.value.slug),
  })),
}))

const doors = computed(() => (e.value.doors_open_at ? formatTime(e.value.doors_open_at, locale.value) : ''))
const canBuy = computed(() => e.value.on_sale && e.value.ticket_types.some((x) => ['available', 'few_left'].includes(x.availability)))
const now = useNow()
const salesCloseIn = computed(() => (e.value.sales_end_at ? new Date(e.value.sales_end_at).getTime() - now.value : 0))

// Ticket selection (carried to checkout in the URL: ?sel=typeId:qty,typeId:qty).
const qty = reactive<Record<number, number>>({})
const buyable = (tt: { availability: string }) => e.value.on_sale && ['available', 'few_left'].includes(tt.availability)
function step(tt: { id: number; min_per_order: number; max_per_order: number }, dir: 1 | -1) {
  const cur = qty[tt.id] || 0
  let next = cur + dir
  if (dir === 1 && cur === 0) next = Math.max(1, tt.min_per_order)
  if (dir === -1 && next < tt.min_per_order) next = 0
  qty[tt.id] = Math.min(tt.max_per_order, Math.max(0, next))
}
const selected = computed(() => e.value.ticket_types.filter((tt) => (qty[tt.id] || 0) > 0))
const count = computed(() => selected.value.reduce((n, tt) => n + (qty[tt.id] || 0), 0))
const subtotal = computed(() => selected.value.reduce((n, tt) => n + (qty[tt.id] || 0) * tt.price.paisa, 0))
const checkoutTo = computed(() => localePath('/checkout/' + e.value.slug) + (selected.value.length ? '?sel=' + selected.value.map((tt) => tt.id + ':' + qty[tt.id]).join(',') : ''))
function goTickets() { document.getElementById('tickets')?.scrollIntoView({ behavior: 'smooth', block: 'start' }) }
const mapLink = computed(() => e.value.venue?.map_url || (e.value.venue ? 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(e.value.venue.name + ', ' + (e.value.venue.city_en || 'Bangladesh')) : ''))
useHead(() => (e.value.cover_image ? { link: [{ rel: 'preload', as: 'image', href: e.value.cover_image, fetchpriority: 'high' } as any] } : {}))
const shareUrl = computed(() => config.public.siteUrl + localePath('/events/' + e.value.slug))
const copied = ref(false)
async function copy() {
  await navigator.clipboard?.writeText(shareUrl.value)
  copied.value = true
  setTimeout(() => (copied.value = false), 2000)
}
onMounted(() => { api('/public/events/' + e.value.id + '/view', { method: 'POST' }).catch(() => {}) })
const badge: Record<string, { tone: 'green' | 'orange' | 'red' | 'gray'; key: string }> = {
  available: { tone: 'green', key: 'event.available' }, few_left: { tone: 'orange', key: 'event.few_left' }, sold_out: { tone: 'red', key: 'event.sold_out' },
  pre_order: { tone: 'gray', key: 'event.pre_order' }, ended: { tone: 'gray', key: 'event.sales_ended' }, unavailable: { tone: 'gray', key: 'event.unavailable' },
}
</script>

<template>
  <div class="pb-28 lg:pb-0">
    <!-- Hero -->
    <section class="relative isolate overflow-hidden bg-night text-white">
      <img v-if="e.cover_image" :src="e.cover_image" alt="" width="1600" height="900" fetchpriority="high" class="absolute inset-0 -z-10 h-full w-full scale-105 object-cover opacity-60 blur-[2px]" />
      <div class="absolute inset-0 -z-10 bg-gradient-to-t from-night via-night/70 to-night/40" />
      <div class="container-page pb-10 pt-24 sm:pt-28">
        <Breadcrumbs dark :items="[{ label: t('nav.events'), to: localePath('/events') }, ...(e.category ? [{ label: tx(e.category, 'name'), to: localePath('/category/' + e.category.slug) }] : []), { label: title }]" />
        <div class="mt-6 grid items-end gap-8 lg:grid-cols-[1fr_minmax(0,560px)]">
          <div class="order-2 lg:order-1">
            <p class="flex flex-wrap gap-2 text-sm">
              <span v-if="e.category" class="rounded-full bg-white/15 px-3 py-1 font-semibold">{{ tx(e.category, 'name') }}</span>
              <span v-if="e.age_limit" class="rounded-full bg-white/15 px-3 py-1 font-semibold">{{ t('event.age_limit', { age: e.age_limit }) }}</span>
              <span v-if="e.status === 'cancelled'" class="rounded-full bg-bad px-3 py-1 font-semibold">{{ t('event.cancelled_short') }}</span>
            </p>
            <h1 class="font-display mt-4 text-[32px] font-bold leading-[1.08] sm:text-[48px]">{{ title }}</h1>
            <ul class="mt-6 grid gap-3 text-[16px] sm:grid-cols-2">
              <li class="flex items-start gap-3"><span class="grid size-10 shrink-0 place-items-center rounded-xl bg-white/10"><UiIcon name="calendar" class="size-5 text-marigold" /></span>
                <span><span class="block font-semibold">{{ formatEventDate(e.starts_at, locale, false) }}</span><span class="text-sm text-white/75">{{ formatTime(e.starts_at, locale) }}<template v-if="e.ends_at"> – {{ formatTime(e.ends_at, locale) }}</template><template v-if="doors">, {{ t('event.doors_open', { time: doors }) }}</template></span></span></li>
              <li v-if="e.venue" class="flex items-start gap-3"><span class="grid size-10 shrink-0 place-items-center rounded-xl bg-white/10"><UiIcon name="pin" class="size-5 text-marigold" /></span>
                <span><span class="block font-semibold">{{ e.venue.name }}</span><span class="text-sm text-white/75">{{ tx(e.venue, 'city') || (e.city ? tx(e.city, 'name') : '') }}</span> <a :href="mapLink" target="_blank" rel="noopener" class="text-sm text-marigold underline-offset-2 hover:underline">{{ t('event.map') }}</a></span></li>
            </ul>
          </div>
          <div class="order-1 overflow-hidden rounded-2xl shadow-2xl ring-1 ring-white/15 lg:order-2">
            <img v-if="e.cover_image" :src="e.cover_image" :alt="title" width="1280" height="720" class="aspect-[16/9] w-full object-cover" />
          </div>
        </div>
      </div>
    </section>

    <div class="container-page mt-10 grid gap-10 lg:grid-cols-[1fr_400px]">
      <div class="min-w-0">
        <UiAlert v-if="e.status === 'cancelled'" tone="error"><strong>{{ t('event.cancelled') }}</strong><span v-if="e.cancelled_reason"> {{ e.cancelled_reason }}</span></UiAlert>
        <UiAlert v-else-if="e.status === 'postponed'" tone="warning">{{ t('event.postponed') }}</UiAlert>
        <UiAlert v-else-if="e.status === 'sales_paused'" tone="warning">{{ t('event.sales_paused') }}</UiAlert>
        <UiAlert v-else-if="e.has_ended" tone="info"><strong>{{ t('event.ended') }}</strong> {{ t('event.ended_text') }}</UiAlert>

        <!-- Tickets (mobile/tablet: inline; desktop: in the sticky panel) -->
        <section id="tickets" class="scroll-mt-24 lg:hidden">
          <h2 class="font-display text-xl font-bold text-night">{{ t('event.tickets') }}</h2>
          <div class="mt-4"><SalesCountdown v-if="e.sales_phase === 'open' && salesCloseIn > 0 && !e.has_ended" :target="e.sales_end_at!" tone="light" /></div>
          <div class="mt-4 space-y-3">
            <TicketTier v-for="tt in e.ticket_types" :key="tt.id" :tier="tt" :qty="qty[tt.id] || 0" :buyable="buyable(tt)" @step="(d: 1 | -1) => step(tt, d)" />
          </div>
        </section>

        <section class="mt-10 lg:mt-0">
          <h2 class="font-display text-xl font-bold text-night">{{ t('event.about') }}</h2>
          <!-- eslint-disable-next-line vue/no-v-html -- sanitized server-side (HtmlSanitizer) -->
          <div class="prose-tk mt-3" v-html="tx(e, 'description')" />
          <p class="mt-4 rounded-2xl bg-white p-5 text-[15px] text-muted ring-1 ring-line">{{ description }}</p>
        </section>

        <section v-if="e.lineup?.length" class="mt-10">
          <h2 class="font-display text-xl font-bold text-night">{{ t('event.lineup') }}</h2>
          <ul class="mt-4 flex flex-wrap gap-2"><li v-for="n in e.lineup" :key="n" class="rounded-full bg-night px-4 py-2 text-[15px] font-semibold text-white">{{ n }}</li></ul>
        </section>

        <section v-if="e.venue" class="mt-10">
          <h2 class="font-display text-xl font-bold text-night">{{ t('event.venue') }}</h2>
          <div class="mt-4 flex flex-wrap items-center justify-between gap-4 rounded-2xl bg-white p-5 ring-1 ring-line">
            <div>
              <p class="font-semibold text-night">{{ e.venue.name }}</p>
              <p class="text-[15px] text-muted">{{ e.venue.address || tx(e.venue, 'city') }}</p>
            </div>
            <div class="flex gap-2">
              <UiButton :href="mapLink" variant="secondary" size="sm"><UiIcon name="pin" class="size-4" />{{ t('event.map') }}</UiButton>
              <UiButton :href="'/api/v1/public/events/' + e.slug + '/ics'" variant="secondary" size="sm"><UiIcon name="calendar_plus" class="size-4" />{{ t('event.add_calendar') }}</UiButton>
            </div>
          </div>
        </section>

        <section v-if="tx(e, 'terms')" class="mt-10">
          <h2 class="font-display text-xl font-bold text-night">{{ t('event.rules') }}</h2>
          <p class="mt-3 whitespace-pre-line text-[15px] leading-7 text-ink">{{ tx(e, 'terms') }}</p>
        </section>

        <section class="mt-10">
          <h2 class="font-display text-xl font-bold text-night">{{ t('event.refund_policy') }}</h2>
          <p class="mt-3 text-[15px] text-ink">{{ e.refund_policy && !/^[a-z_]+$/.test(e.refund_policy) ? e.refund_policy : t('event.refund_default') }} <NuxtLink :to="localePath('/refund-policy')" class="font-semibold text-brand-600 underline">{{ t('footer.refund') }}</NuxtLink></p>
        </section>

        <FaqList class="mt-10" :items="e.faq" :title="t('event.faq')" />

        <section class="mt-10 flex flex-wrap items-center gap-4 rounded-2xl bg-white p-5 ring-1 ring-line">
          <img v-if="e.organizer.logo" :src="e.organizer.logo" alt="" width="56" height="56" class="size-14 rounded-full object-cover ring-1 ring-line" loading="lazy" />
          <div class="min-w-0 flex-1">
            <p class="text-sm text-muted">{{ t('event.presented_by') }}</p>
            <NuxtLink :to="localePath('/organizers/' + e.organizer.slug)" class="text-lg font-bold text-night hover:underline">{{ e.organizer.name }}</NuxtLink>
            <p v-if="e.organizer.phone" class="text-sm text-muted">{{ t('event.helpline') }}: <a :href="'tel:' + e.organizer.phone.replace(/\D/g, '')" class="font-semibold text-ink">{{ e.organizer.phone }}</a></p>
          </div>
          <div class="flex w-full gap-2 sm:w-auto">
            <UiButton variant="secondary" size="sm" @click="copy"><UiIcon :name="copied ? 'check' : 'link'" class="size-4" />{{ copied ? t('event.copied') : t('event.copy_link') }}</UiButton>
            <UiButton :href="'https://www.facebook.com/sharer/sharer.php?u=' + encodeURIComponent(shareUrl)" variant="secondary" size="sm"><UiIcon name="facebook" class="size-4" />{{ t('event.share') }}</UiButton>
          </div>
        </section>
      </div>

      <!-- Sticky ticket panel (desktop) -->
      <aside class="hidden lg:block">
        <div class="sticky top-24 overflow-hidden rounded-[var(--radius-ticket)] bg-white shadow-[0_24px_60px_-30px_rgb(20_20_20/0.55)] ring-1 ring-line">
          <div class="bg-night p-5 text-white">
            <p class="text-sm text-white/70">{{ t('event.from_label') }}</p>
            <p class="font-display text-3xl font-bold">{{ e.price_range ? (e.price_range.min.paisa ? formatPaisa(e.price_range.min.paisa) : t('event.free')) : '—' }}</p>
            <div v-if="e.sales_phase === 'open' && salesCloseIn > 0 && !e.has_ended" class="mt-4"><SalesCountdown :target="e.sales_end_at!" /></div>
            <div v-else-if="e.sales_phase === 'upcoming' && e.sales_start_at" class="mt-4"><SalesCountdown :target="e.sales_start_at" mode="opens" /></div>
            <p v-else-if="e.sales_phase === 'closed'" class="mt-3 text-sm font-semibold text-marigold">{{ t('event.sales_closed') }}</p>
          </div>
          <div class="max-h-[50vh] divide-y divide-line overflow-y-auto px-4 py-1">
            <TicketTier v-for="tt in e.ticket_types" :key="tt.id" :tier="tt" :qty="qty[tt.id] || 0" :buyable="buyable(tt)" compact @step="(d: 1 | -1) => step(tt, d)" />
          </div>
          <div class="border-t border-line p-4">
            <div v-if="count" class="mb-3 flex items-baseline justify-between text-[15px]"><span class="text-muted">{{ t('event.n_tickets', { n: count }) }}</span><span class="font-display text-xl font-bold text-night">{{ formatPaisa(subtotal) }}</span></div>
            <UiButton v-if="canBuy" :to="checkoutTo" size="lg" block>{{ count ? t('event.continue') : t('event.buy') }}</UiButton>
            <p v-if="count" class="mt-2 text-center text-xs text-muted">{{ t('event.fee_note') }}</p>
            <p class="mt-3 flex items-center justify-center gap-1.5 text-xs text-muted"><UiIcon name="shield" class="size-3.5 text-verify" />{{ t('event.secure_checkout') }}</p>
          </div>
        </div>
      </aside>
    </div>

    <section v-if="data?.related?.length" class="container-page mt-16">
      <h2 class="font-display text-2xl font-bold text-night">{{ t('event.related') }}</h2>
      <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4"><EventCard v-for="r in data.related" :key="r.id" :event="r" /></div>
    </section>

    <!-- Mobile buy bar -->
    <div v-if="canBuy" data-surface="dark" class="glass fixed inset-x-3 bottom-3 z-30 flex items-center gap-3 rounded-2xl p-3 text-white shadow-2xl lg:hidden" style="padding-bottom: max(0.75rem, env(safe-area-inset-bottom))">
      <div class="min-w-0 flex-1">
        <p class="text-xs text-white/70">{{ count ? t('event.n_tickets', { n: count }) : t('event.from_label') }}</p>
        <p class="font-display text-lg font-bold">{{ count ? (subtotal ? formatPaisa(subtotal) : t('event.free')) : (e.price_range ? (e.price_range.min.paisa ? formatPaisa(e.price_range.min.paisa) : t('event.free')) : '') }}</p>
      </div>
      <UiButton v-if="count" :to="checkoutTo">{{ t('event.continue') }}</UiButton>
      <UiButton v-else @click="goTickets">{{ t('event.choose_tickets') }}</UiButton>
    </div>
  </div>
</template>
