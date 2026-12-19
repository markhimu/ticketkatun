<script setup lang="ts">
/** Live check-in dashboard, polling every 5 s (§12.5). */
const props = defineProps<{ event: any }>()
const { t, locale } = useI18n()
const data = ref<any>(null)
const err = ref('')
let timer: ReturnType<typeof setTimeout> | undefined
async function load() {
  try { data.value = await api(`/organizer/events/${props.event.id}/live`); err.value = '' } catch (e) { err.value = errorMessage(e, t) }
  timer = setTimeout(load, 5000)
}
onMounted(load)
onUnmounted(() => clearTimeout(timer))
const pct = computed(() => (data.value?.valid_total ? Math.round((data.value.entered / data.value.valid_total) * 100) : 0))
const minutes = computed(() => Object.entries(data.value?.per_minute || {}) as [string, number][])
const maxPerMin = computed(() => Math.max(1, ...minutes.value.map(([, c]) => Number(c))))
const resultTone = (r: string) => (r === 'approved' ? 'green' : r === 'valid_pending' ? 'blue' : r === 'inactive' || r === 'wrong_gate' ? 'orange' : 'red')
</script>

<template>
  <div class="space-y-6">
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <div v-if="data" class="grid gap-4 sm:grid-cols-3">
      <div class="rounded-xl border border-line bg-white p-4 sm:col-span-2">
        <p class="text-sm text-muted">{{ t('gate.entered') }}</p>
        <p class="text-4xl font-bold">{{ data.entered }} <span class="text-lg font-normal text-muted">/ {{ data.valid_total }}</span></p>
        <div class="mt-2 h-3 overflow-hidden rounded-full bg-surface" role="progressbar" :aria-valuenow="pct" aria-valuemin="0" aria-valuemax="100"><div class="h-full bg-ok" :style="{ width: pct + '%' }" /></div>
      </div>
      <div class="rounded-xl border border-line bg-white p-4">
        <p class="text-sm text-muted">{{ t('org.live.by_gate') }}</p>
        <ul class="mt-1"><li v-for="(c, g) in data.by_gate" :key="g" class="flex justify-between"><span>{{ g }}</span><strong>{{ c }}</strong></li></ul>
      </div>
    </div>
    <div v-if="data" class="grid gap-6 lg:grid-cols-2">
      <section class="min-w-0 rounded-xl border border-line bg-white p-4">
        <h2 class="font-semibold">{{ t('org.live.per_minute') }}</h2>
        <div class="mt-3 flex h-32 items-end gap-0.5" role="img" :aria-label="t('org.live.per_minute')">
          <div v-for="[m, c] in minutes" :key="m" class="flex-1 rounded-t bg-brand-500" :style="{ height: (Number(c) / maxPerMin) * 100 + '%' }" :title="formatTime(m, locale) + ': ' + c" />
          <p v-if="!minutes.length" class="text-sm text-muted">{{ t('common.empty') }}</p>
        </div>
      </section>
      <section class="min-w-0 rounded-xl border border-line bg-white p-4">
        <h2 class="font-semibold">{{ t('org.live.by_type') }}</h2>
        <div class="overflow-x-auto mt-2"><table class="tbl"><tbody><tr v-for="r in data.by_type" :key="r.name"><td>{{ r.name }}</td><td class="text-right">{{ r.entered }} / {{ r.valid }}</td></tr></tbody></table></div>
      </section>
      <section class="min-w-0 rounded-xl border border-line bg-white p-4">
        <h2 class="font-semibold">{{ t('org.live.problems') }}</h2>
        <div class="overflow-x-auto mt-2"><table class="tbl"><tbody><tr v-for="(p, i) in data.problems" :key="i"><td><UiBadge :tone="resultTone(p.result)">{{ p.result }}</UiBadge></td><td>{{ p.serial ? 'No. ' + p.serial : '—' }}</td><td class="text-right">{{ p.c }}</td></tr>
          <tr v-if="!data.problems.length"><td class="text-muted">{{ t('common.empty') }}</td></tr></tbody></table></div>
        <h3 class="mt-4 font-semibold">{{ t('org.live.suspicious') }}</h3>
        <ul class="mt-1 space-y-1 text-sm"><li v-for="s in data.suspicious" :key="s.serial" class="flex flex-wrap items-center gap-2">No. {{ s.serial }}: {{ t('org.live.scanned_times', { n: s.c }) }} <NuxtLink :to="{ query: { tab: 'generate', tq: s.serial } }" class="font-semibold text-brand-600 hover:underline">{{ t('live.open_on_board') }}</NuxtLink></li></ul>
        <ul class="mt-2 text-sm text-bad"><li v-for="f in data.flags" :key="f.id">{{ f.message }}</li></ul>
      </section>
      <section class="min-w-0 rounded-xl border border-line bg-white p-4">
        <h2 class="font-semibold">{{ t('org.live.last_scans') }}</h2>
        <div class="mt-2 max-h-80 overflow-y-auto">
          <div class="overflow-x-auto"><table class="tbl"><tbody><tr v-for="(s, i) in data.last_scans" :key="i"><td class="whitespace-nowrap text-muted">{{ formatTime(s.created_at, locale) }}</td><td>{{ s.serial ? 'No. ' + s.serial : '—' }}</td><td>{{ s.gate }}</td><td><UiBadge :tone="resultTone(s.result)">{{ s.result }}</UiBadge></td></tr></tbody></table></div>
        </div>
      </section>
    </div>
  </div>
</template>
