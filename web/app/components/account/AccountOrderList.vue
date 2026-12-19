<script setup lang="ts">
defineProps<{ orders: any[] }>()
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const tone = (s: string) => ({ paid: 'bg-verify-50 text-verify', refunded: 'bg-night/5 text-muted', partially_refunded: 'bg-marigold-100 text-warn', cancelled: 'bg-night/5 text-muted', failed: 'bg-brand-50 text-brand-700', needs_review: 'bg-marigold-100 text-warn' } as Record<string, string>)[s] || 'bg-night/5 text-muted'
</script>

<template>
  <ul class="divide-y divide-line overflow-hidden rounded-2xl bg-white ring-1 ring-line">
    <li v-for="o in orders" :key="o.code" class="relative flex items-center gap-4 p-4 hover:bg-paper">
      <img v-if="o.event?.cover_image" :src="o.event.cover_image" alt="" width="96" height="64" class="hidden h-16 w-24 shrink-0 rounded-xl object-cover sm:block" loading="lazy" />
      <div class="min-w-0 flex-1">
        <p class="truncate font-semibold text-night"><NuxtLink :to="localePath('/account/orders/' + o.code)" class="after:absolute after:inset-0">{{ o.event ? tx(o.event, 'title') : o.code }}</NuxtLink></p>
        <p class="text-sm text-muted"><span class="font-display tabular font-semibold text-ink">{{ o.code }}</span><span class="ml-3">{{ formatEventDate(o.created_at, locale) }}</span></p>
      </div>
      <div class="text-right">
        <p class="font-display font-bold text-night">{{ formatPaisa(o.total.paisa) }}</p>
        <span class="mt-1 inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="tone(o.status)">{{ t('order_status.' + o.status) }}</span>
      </div>
    </li>
  </ul>
</template>
