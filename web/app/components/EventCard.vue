<script setup lang="ts">
import type { EventCardData } from '~/types/api'
/** headingLevel: 2 when the card list sits directly under the page h1 (no section heading between). */
const props = withDefaults(defineProps<{ event: EventCardData; eager?: boolean; wide?: boolean; headingLevel?: 2 | 3 }>(), { eager: false, wide: false, headingLevel: 3 })
const { tx, locale } = useLocaleText()
const localePath = useLocalePath()
const { t } = useI18n()
const now = useNow()
const dm = computed(() => dayMonth(props.event.starts_at, locale.value))
const closesIn = computed(() => (props.event.sales_end_at ? new Date(props.event.sales_end_at).getTime() - now.value : Infinity))
const salesNote = computed(() => {
  const e = props.event
  if (e.status === 'cancelled') return { tone: 'bg-bad text-white', text: t('event.cancelled_short') }
  if (e.sales_phase === 'upcoming' && e.sales_start_at) return { tone: 'bg-white text-night', text: t('event.sales_open_on', { date: formatEventDate(e.sales_start_at, locale.value, false) }) }
  if (e.sales_phase === 'closed') return { tone: 'bg-night/80 text-white', text: t('event.sales_closed') }
  if (closesIn.value < 7 * 86400 * 1000) return { tone: 'bg-marigold text-night', text: t('event.closes_in_short', { time: shortDuration(closesIn.value, t) }) }
  return null
})
</script>

<template>
  <article class="group relative flex h-full flex-col overflow-hidden rounded-2xl bg-white ring-1 ring-line transition-shadow hover:shadow-[0_18px_40px_-20px_rgb(20_20_20/0.45)] has-[a:focus-visible]:ring-[3px] has-[a:focus-visible]:ring-night">
    <div class="relative overflow-hidden bg-night" :class="wide ? 'aspect-[16/9]' : 'aspect-[4/3]'">
      <img v-if="event.cover_image" :src="event.cover_image" :alt="tx(event, 'title')" width="640" height="480" class="h-full w-full object-cover transition-transform duration-500 group-hover:scale-[1.03]" :loading="eager ? 'eager' : 'lazy'" decoding="async" />
      <div v-else class="flex h-full items-center justify-center text-white/40" aria-hidden="true"><UiIcon name="ticket" class="size-12" /></div>
      <div class="absolute left-3 top-3 grid min-w-12 place-items-center rounded-xl bg-white px-2 py-1.5 text-center leading-none shadow-md">
        <span class="font-display text-lg font-bold text-night">{{ dm.day }}</span>
        <span class="mt-1 text-[11px] font-semibold text-brand-600">{{ dm.month }}</span>
      </div>
      <span v-if="salesNote" class="absolute bottom-3 left-3 rounded-full px-2.5 py-1 text-xs font-semibold" :class="salesNote.tone">{{ salesNote.text }}</span>
    </div>
    <div class="flex flex-1 flex-col p-4">
      <component :is="'h' + headingLevel" class="text-[17px] font-bold leading-snug text-night">
        <NuxtLink :to="localePath('/events/' + event.slug)" class="after:absolute after:inset-0 focus:outline-none">{{ tx(event, 'title') }}</NuxtLink>
      </component>
      <p class="mt-1.5 flex items-center gap-1.5 text-sm text-muted"><UiIcon name="clock" class="size-3.5 shrink-0" />{{ formatEventDate(event.starts_at, locale) }}</p>
      <p v-if="event.venue" class="mt-0.5 flex items-center gap-1.5 text-sm text-muted"><UiIcon name="pin" class="size-3.5 shrink-0" /><span class="truncate">{{ event.venue.name }}<template v-if="event.city">, {{ tx(event.city, 'name') }}</template></span></p>
      <p v-if="event.category" class="mt-0.5 flex items-center gap-1.5 text-sm font-semibold text-verify"><UiIcon name="ticket" class="size-3.5 shrink-0" />{{ tx(event.category, 'name') }}</p>
      <p v-if="event.min_price && !event.min_price.paisa" class="mt-auto pt-3"><span class="font-display text-[17px] font-bold text-verify">{{ t('event.free') }}</span></p>
      <p v-else-if="event.min_price" class="mt-auto pt-3 text-[15px] text-muted">{{ t('event.from_label') }} <span class="font-display text-[17px] font-bold text-night">{{ formatPaisa(event.min_price.paisa) }}</span></p>
    </div>
  </article>
</template>
