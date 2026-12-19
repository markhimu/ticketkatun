<script setup lang="ts">
import type { EventCardData } from '~/types/api'
definePageMeta({ heroOverlay: true })
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const config = useRuntimeConfig()
const settings = await useSiteSettings()
const { data } = await usePublicApi<{ this_week: EventCardData[]; featured: EventCardData[]; upcoming: EventCardData[]; categories: any[]; cities: any[]; guides: any[] }>('home', '/public/home')

const spotlight = computed(() => {
  const list = [...(data.value?.featured || []), ...(data.value?.upcoming || [])].filter((e) => e.cover_image && e.status !== 'cancelled')
  return list.filter((e, i) => list.findIndex((x) => x.id === e.id) === i).slice(0, 4)
})
const idx = ref(0)
const hero = computed(() => spotlight.value[idx.value])
const now = useNow()
const closesIn = computed(() => (hero.value?.sales_end_at ? new Date(hero.value.sales_end_at).getTime() - now.value : 0))

useSeo(() => ({ title: t('home.title'), description: t('home.meta'), image: hero.value?.cover_image }))
useJsonLd(() => ({
  '@context': 'https://schema.org',
  '@graph': [
    { '@type': 'Organization', '@id': config.public.siteUrl + '/#org', name: settings.value.brand_name, url: config.public.siteUrl, logo: config.public.siteUrl + '/brand/logo-600.png', contactPoint: { '@type': 'ContactPoint', telephone: settings.value.contact_phone, email: settings.value.contact_email, contactType: 'customer support', areaServed: 'BD' }, sameAs: [settings.value.facebook_url, settings.value.instagram_url, settings.value.linkedin_url, settings.value.x_url, settings.value.youtube_url].filter(Boolean) },
    { '@type': 'WebSite', '@id': config.public.siteUrl + '/#site', url: config.public.siteUrl, name: settings.value.brand_name, inLanguage: ['en', 'bn-BD'],
      potentialAction: { '@type': 'SearchAction', target: { '@type': 'EntryPoint', urlTemplate: config.public.siteUrl + '/events?q={search_term_string}' }, 'query-input': 'required name=search_term_string' } },
  ],
}))
useHead(() => (hero.value?.cover_image ? { link: [{ rel: 'preload', as: 'image', href: hero.value.cover_image, fetchpriority: 'high' } as any] } : {}))
</script>

<template>
  <div>
    <!-- Hero: the next big event, full-bleed, with a glass ticket carrying the price and the sales deadline. -->
    <section class="relative isolate overflow-hidden bg-night text-white">
      <template v-for="(e, i) in spotlight" :key="e.id">
        <img :src="e.cover_image!" alt="" width="1600" height="900" class="absolute inset-0 -z-10 h-full w-full object-cover transition-opacity duration-700" :class="i === idx ? 'opacity-100' : 'opacity-0'" :fetchpriority="i === 0 ? 'high' : 'low'" :loading="i === 0 ? 'eager' : 'lazy'" />
      </template>
      <div class="absolute inset-0 -z-10 bg-[linear-gradient(90deg,rgb(14_24_46/0.92)_0%,rgb(14_24_46/0.65)_45%,rgb(14_24_46/0.25)_100%)]" />
      <div class="absolute inset-x-0 bottom-0 -z-10 h-40 bg-gradient-to-t from-night to-transparent" />

      <div class="container-page grid min-h-[640px] items-end gap-10 pb-14 pt-28 lg:min-h-[700px] lg:grid-cols-[1fr_400px] lg:items-center lg:pb-20">
        <div v-if="hero" class="max-w-2xl">
          <p class="flex flex-wrap items-center gap-2 text-sm">
            <span v-if="hero.category" class="rounded-full bg-white/15 px-3 py-1 font-semibold">{{ tx(hero.category, 'name') }}</span>
            <span class="inline-flex items-center gap-1.5 text-white/80"><UiIcon name="calendar" class="size-4" />{{ formatEventDate(hero.starts_at, locale) }}</span>
          </p>
          <h1 class="font-display mt-4 text-[38px] font-bold leading-[1.05] sm:text-[56px] lg:text-[64px]">{{ tx(hero, 'title') }}</h1>
          <p v-if="hero.venue" class="mt-4 flex items-center gap-2 text-lg text-white/85"><UiIcon name="pin" class="size-5 text-marigold" />{{ hero.venue.name }}<template v-if="hero.city">, {{ tx(hero.city, 'name') }}</template></p>
          <div class="mt-8 flex flex-wrap gap-3">
            <UiButton :to="localePath('/events/' + hero.slug)" size="lg"><UiIcon name="ticket" class="size-5" />{{ t('home.get_tickets') }}</UiButton>
            <UiButton :to="localePath('/events')" size="lg" variant="light">{{ t('home.browse_all') }}</UiButton>
          </div>
        </div>
        <div v-else class="max-w-2xl">
          <h1 class="font-display text-[40px] font-bold leading-tight sm:text-[56px]">{{ t('home.hero_title') }}</h1>
          <p class="mt-4 text-lg text-white/80">{{ t('home.hero_sub') }}</p>
        </div>

        <!-- Glass ticket -->
        <div v-if="hero" data-surface="dark" class="glass ticket-shape rounded-[var(--radius-ticket)] p-6 shadow-2xl">
          <div class="flex items-start justify-between gap-4">
            <div>
              <p class="text-sm text-white/70">{{ t('event.from_label') }}</p>
              <p class="font-display text-4xl font-bold">{{ hero.min_price ? (hero.min_price.paisa ? formatPaisa(hero.min_price.paisa) : t('event.free')) : '—' }}</p>
            </div>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-verify/90 px-3 py-1 text-xs font-semibold"><UiIcon name="shield" class="size-3.5" />{{ t('home.verified_qr') }}</span>
          </div>
          <div class="perforation-x my-5 text-white/25" />
          <SalesCountdown v-if="hero.sales_phase === 'open' && closesIn > 0" :target="hero.sales_end_at!" />
          <SalesCountdown v-else-if="hero.sales_phase === 'upcoming' && hero.sales_start_at" :target="hero.sales_start_at" mode="opens" />
          <p v-else class="text-sm text-white/80">{{ t('event.sales_closed') }}</p>
          <div v-if="spotlight.length > 1" class="mt-6 flex gap-2" role="tablist" :aria-label="t('home.featured')">
            <button v-for="(e, i) in spotlight" :key="e.id" type="button" role="tab" :aria-selected="i === idx" :aria-label="tx(e, 'title')"
              class="h-14 flex-1 overflow-hidden rounded-lg ring-2 transition" :class="i === idx ? 'ring-marigold' : 'opacity-60 ring-transparent hover:opacity-100'" @click="idx = i">
              <img :src="e.cover_image!" alt="" width="120" height="56" class="h-full w-full object-cover" loading="lazy" />
            </button>
          </div>
        </div>
      </div>
    </section>

    <!-- Categories -->
    <section class="container-page -mt-6 relative z-10">
      <ul class="scroll-rail rounded-2xl bg-white p-3 shadow-[var(--shadow-lift)] ring-1 ring-line" :aria-label="t('home.by_category')">
        <li v-for="c in (data?.categories || []).filter((x) => x.upcoming_count > 0)" :key="c.slug" class="shrink-0">
          <NuxtLink :to="localePath('/category/' + c.slug)" class="flex items-center gap-2 rounded-xl px-4 py-2.5 text-[15px] font-semibold text-night hover:bg-night/5">
            {{ tx(c, 'name') }} <span class="rounded-full bg-night/5 px-2 text-xs text-muted">{{ c.upcoming_count }}</span>
          </NuxtLink>
        </li>
        <li class="shrink-0"><NuxtLink :to="localePath('/events')" class="flex items-center rounded-xl px-4 py-2.5 text-[15px] font-semibold text-brand-600 hover:bg-brand-50">{{ t('common.view_all') }}</NuxtLink></li>
      </ul>
    </section>

    <!-- This week -->
    <section v-if="data?.this_week?.length" class="container-page mt-16">
      <div class="flex items-end justify-between gap-4">
        <h2 class="font-display text-2xl font-bold text-night sm:text-3xl">{{ t('home.this_week') }}</h2>
        <NuxtLink :to="localePath('/events')" class="text-[15px] font-semibold text-brand-600 hover:underline">{{ t('common.view_all') }}</NuxtLink>
      </div>
      <div class="scroll-rail mt-6">
        <div v-for="e in data.this_week" :key="e.id" class="w-[290px] shrink-0 sm:w-[320px]"><EventCard :event="e" /></div>
      </div>
    </section>

    <!-- Upcoming -->
    <section class="container-page mt-16">
      <div class="flex items-end justify-between gap-4">
        <h2 class="font-display text-2xl font-bold text-night sm:text-3xl">{{ t('home.upcoming') }}</h2>
        <NuxtLink :to="localePath('/events')" class="text-[15px] font-semibold text-brand-600 hover:underline">{{ t('common.view_all') }}</NuxtLink>
      </div>
      <div v-if="data?.upcoming?.length" class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        <EventCard v-for="e in data.upcoming.slice(0, Math.max(4, data.upcoming.length - (data.upcoming.length % 4)))" :key="e.id" :event="e" />
      </div>
      <p v-else class="mt-6 rounded-2xl bg-white p-8 text-center text-muted ring-1 ring-line">{{ t('home.no_events') }}</p>
    </section>

    <!-- Cities -->
    <section v-if="data?.cities?.some((c) => c.upcoming_count)" class="container-page mt-16">
      <h2 class="font-display text-2xl font-bold text-night sm:text-3xl">{{ t('home.by_city') }}</h2>
      <ul class="mt-6 flex flex-wrap gap-3">
        <li v-for="c in data.cities.filter((x) => x.upcoming_count)" :key="c.slug">
          <NuxtLink :to="localePath('/city/' + c.slug)" class="inline-flex items-center gap-2 rounded-full bg-white px-5 py-2.5 text-[15px] font-semibold text-night ring-1 ring-line hover:ring-night/40">
            <UiIcon name="pin" class="size-4 text-brand-500" />{{ tx(c, 'name') }}<span class="text-muted">{{ c.upcoming_count }}</span>
          </NuxtLink>
        </li>
      </ul>
    </section>

    <!-- How a ticket is checked: a real 3-step sequence, next to a ticket that shows it. -->
    <section class="container-page mt-20">
      <div class="grid items-center gap-10 overflow-hidden rounded-[28px] bg-white p-6 ring-1 ring-line sm:p-10 lg:grid-cols-2 lg:p-14">
        <div>
          <h2 class="font-display text-2xl font-bold text-night sm:text-[34px] sm:leading-tight">{{ t('home.trust_title') }}</h2>
          <p class="mt-3 max-w-lg text-[16px] text-muted">{{ t('home.trust_text') }}</p>
          <ol class="mt-8 space-y-5">
            <li v-for="n in 3" :key="n" class="flex gap-4">
              <span class="font-display grid size-9 shrink-0 place-items-center rounded-full bg-verify text-sm font-bold text-white">{{ n }}</span>
              <div>
                <p class="font-semibold text-night">{{ t('home.step' + n + '_title') }}</p>
                <p class="mt-0.5 text-[15px] text-muted">{{ t('home.step' + n + '_text') }}</p>
              </div>
            </li>
          </ol>
          <UiButton :to="localePath('/verify-ticket-guide')" variant="secondary" class="mt-8">{{ t('home.trust_cta') }}</UiButton>
        </div>
        <div class="relative mx-auto w-full max-w-md" aria-hidden="true">
          <div class="ticket-shape-x flex overflow-hidden rounded-[22px] bg-night text-white shadow-2xl" style="--notch-x: 62%">
            <div class="flex-1 p-6">
              <AppLogo dark size="sm" />
              <p class="font-display mt-6 text-xl font-bold leading-tight">{{ hero ? tx(hero, 'title') : 'Artcell Live' }}</p>
              <p class="mt-2 text-sm text-white/70">{{ t('home.sample_holder') }}</p>
              <p class="tabular mt-1 text-lg font-semibold">017 <span class="text-white/40">*****</span> 678</p>
              <p class="mt-4 inline-flex items-center gap-1.5 rounded-full bg-verify px-3 py-1 text-xs font-semibold"><UiIcon name="check" class="size-3.5" />{{ t('home.sample_valid') }}</p>
            </div>
            <div class="perforation-y my-4 text-white/25" />
            <div class="grid w-[38%] place-items-center p-5">
              <img src="/images/sample-qr.svg" alt="" width="112" height="112" class="size-28 rounded-lg bg-white p-2" loading="lazy" />
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- Organizers -->
    <section class="container-page mt-20">
      <div class="relative isolate overflow-hidden rounded-[28px] bg-night px-6 py-14 text-white sm:px-12 lg:py-20">
        <img src="/images/crowd.webp" alt="" width="1600" height="900" loading="lazy" class="absolute inset-0 -z-10 h-full w-full object-cover opacity-35" />
        <div class="absolute inset-0 -z-10 bg-gradient-to-r from-night via-night/85 to-night/30" />
        <div class="max-w-xl">
          <h2 class="font-display text-3xl font-bold sm:text-[40px] sm:leading-tight">{{ t('home.sell_title') }}</h2>
          <p class="mt-4 text-[17px] text-white/80">{{ t('home.sell_text') }}</p>
          <div class="mt-8 flex flex-wrap gap-3">
            <UiButton :to="localePath('/register-organizer')" size="lg">{{ t('home.sell_cta') }}</UiButton>
            <UiButton :to="localePath('/sell-tickets')" size="lg" variant="light">{{ t('home.sell_more') }}</UiButton>
          </div>
        </div>
      </div>
    </section>

    <!-- Guides -->
    <section v-if="data?.guides?.length" class="container-page mt-20">
      <h2 class="font-display text-2xl font-bold text-night sm:text-3xl">{{ t('home.guides') }}</h2>
      <div class="mt-6 grid gap-5 md:grid-cols-3">
        <article v-for="g in data.guides" :key="g.slug" class="relative rounded-2xl bg-white p-6 ring-1 ring-line hover:ring-night/30">
          <h3 class="text-lg font-bold text-night"><NuxtLink :to="localePath('/blog/' + g.slug)" class="after:absolute after:inset-0">{{ tx(g, 'title') }}</NuxtLink></h3>
          <p class="mt-2 line-clamp-3 text-[15px] text-muted">{{ tx(g, 'excerpt') }}</p>
        </article>
      </div>
    </section>
  </div>
</template>
