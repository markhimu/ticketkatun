<script setup lang="ts">
/** Big countdown to the end (or start) of online ticket sales. */
const props = withDefaults(defineProps<{ target: string; mode?: 'closes' | 'opens'; tone?: 'dark' | 'light' }>(), { mode: 'closes', tone: 'dark' })
const { t } = useI18n()
const now = useNow()
const left = computed(() => new Date(props.target).getTime() - now.value)
const parts = computed(() => splitDuration(left.value))
const units = computed(() => [
  { v: parts.value.days, k: 'time.days' },
  { v: parts.value.hours, k: 'time.hours' },
  { v: parts.value.minutes, k: 'time.minutes' },
  { v: parts.value.seconds, k: 'time.seconds' },
])
const urgent = computed(() => props.mode === 'closes' && left.value < 48 * 3600 * 1000)
</script>

<template>
  <div v-if="left > 0" role="timer" :aria-label="t(mode === 'closes' ? 'countdown.closes_in' : 'countdown.opens_in')">
    <p class="text-sm font-semibold" :class="tone === 'dark' ? (urgent ? 'text-marigold' : 'text-white/80') : (urgent ? 'text-brand-600' : 'text-muted')">
      {{ t(mode === 'closes' ? 'countdown.closes_in' : 'countdown.opens_in') }}
    </p>
    <div class="mt-2 grid grid-cols-4 gap-2">
      <div v-for="u in units" :key="u.k" class="rounded-xl px-1 py-2 text-center" :class="tone === 'dark' ? 'bg-white/10' : 'bg-night/5'">
        <span class="font-display tabular block text-[26px] font-bold leading-none" :class="tone === 'dark' ? 'text-white' : 'text-night'">{{ String(u.v).padStart(2, '0') }}</span>
        <span class="mt-1 block text-[11px]" :class="tone === 'dark' ? 'text-white/65' : 'text-muted'">{{ t(u.k) }}</span>
      </div>
    </div>
  </div>
</template>
