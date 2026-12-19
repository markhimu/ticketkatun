<script setup lang="ts">
import type { TicketTypePublic } from '~/types/api'
/** One ticket tier with a quantity stepper (event page). */
const props = withDefaults(defineProps<{ tier: TicketTypePublic; qty: number; buyable: boolean; compact?: boolean }>(), { compact: false })
const emit = defineEmits<{ step: [dir: 1 | -1] }>()
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const state = computed(() => ({
  available: null,
  few_left: { cls: 'bg-marigold-100 text-warn', text: t('event.few_left') },
  sold_out: { cls: 'bg-night/5 text-muted', text: t('event.sold_out') },
  pre_order: { cls: 'bg-night/5 text-muted', text: props.tier.sales_start_at ? t('event.pre_order', { date: formatEventDate(props.tier.sales_start_at, locale.value, false) }) : t('event.sales_soon') },
  ended: { cls: 'bg-night/5 text-muted', text: t('event.sales_ended') },
  unavailable: { cls: 'bg-night/5 text-muted', text: t('event.unavailable') },
} as Record<string, { cls: string; text: string } | null>)[props.tier.availability])
</script>

<template>
  <!-- compact: a flat row inside the ticket panel (no card in a card); selected rows get a warm tint. -->
  <div class="flex items-center gap-3 transition-colors" :class="compact ? ['-mx-2 rounded-xl px-2 py-3', qty ? 'bg-marigold-100' : ''] : ['rounded-2xl bg-white p-4 ring-1', qty ? 'ring-2 ring-night' : 'ring-line']">
    <div class="min-w-0 flex-1">
      <p class="flex items-center gap-2 font-bold text-night" :class="compact ? 'text-[15px]' : 'text-[16px]'"><span class="size-2.5 shrink-0 rounded-full" :style="{ background: tier.color || 'var(--color-night)' }" aria-hidden="true" />{{ tx(tier, 'name') }}</p>
      <p v-if="tier.description" class="mt-0.5 text-sm text-muted">{{ tier.description }}</p>
      <p class="mt-1 flex flex-wrap items-center gap-2">
        <span class="font-display text-[17px] font-bold" :class="tier.price.paisa ? 'text-night' : 'text-verify'">{{ tier.price.paisa ? formatPaisa(tier.price.paisa) : t('event.free') }}</span>
        <span v-if="state" class="rounded-full px-2 py-0.5 text-xs font-semibold" :class="state.cls">{{ state.text }}</span>
      </p>
    </div>
    <div v-if="buyable" class="flex shrink-0 items-center gap-1 rounded-full bg-night/5 p-1" role="group" :aria-label="t('event.quantity_for', { name: tx(tier, 'name') })">
      <button type="button" class="grid size-9 place-items-center rounded-full text-night hover:bg-white disabled:opacity-30" :disabled="qty === 0" :aria-label="t('event.less')" @click="emit('step', -1)"><UiIcon name="minus" class="size-4" /></button>
      <span class="font-display tabular w-6 text-center text-[15px] font-bold" aria-live="polite">{{ qty }}</span>
      <button type="button" class="grid size-9 place-items-center rounded-full bg-night text-white hover:bg-night-700 disabled:opacity-30" :disabled="qty >= tier.max_per_order" :aria-label="t('event.more')" @click="emit('step', 1)"><UiIcon name="plus" class="size-4" /></button>
    </div>
  </div>
</template>
