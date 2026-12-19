<script setup lang="ts">
/** Event grid with crawlable filters and pagination, used by /events, /category, /city pages. */
import type { EventCardData } from '~/types/api'
const props = defineProps<{ base: string; fixed?: Record<string, string>; showFilters?: boolean }>()
const route = useRoute()
const { t } = useI18n()
const { tx } = useLocaleText()
const query = computed(() => ({
  q: route.query.q || undefined, category: route.query.category || undefined, city: route.query.city || undefined,
  from: route.query.from || undefined, to: route.query.to || undefined, past: route.query.past || undefined,
  page: route.query.page || undefined, ...props.fixed,
}))
const { data, pending } = await usePublicApi<{ data: EventCardData[]; meta: { page: number; last_page: number; total: number } }>(
  'events-' + props.base, '/public/events', { query: () => query.value, watch: [query] },
)
const { data: cats } = await usePublicApi<{ data: any[] }>('categories', '/public/categories')
const { data: cities } = await usePublicApi<{ data: any[] }>('cities', '/public/cities')
// Faceted filters beyond category/city combos are noindex,follow (§21.1).
const faceted = computed(() => !!(route.query.q || route.query.from || route.query.to || route.query.past))
useHead(() => (faceted.value ? { meta: [{ name: 'robots', content: 'noindex, follow' }] } : {}))
const router = useRouter()
const form = reactive({ q: String(route.query.q || ''), category: String(route.query.category || ''), city: String(route.query.city || ''), from: String(route.query.from || ''), to: String(route.query.to || '') })
function apply() {
  const q: Record<string, string> = {}
  for (const [k, v] of Object.entries(form)) if (v) q[k] = v
  router.push({ path: props.base, query: q })
}
</script>

<template>
  <div>
    <form v-if="showFilters" class="mb-6 grid grid-cols-2 gap-3 rounded-2xl bg-white p-4 ring-1 ring-line lg:grid-cols-6" @submit.prevent="apply">
      <label class="col-span-2"><span class="field-label">{{ t('common.search') }}</span><input v-model="form.q" type="search" class="field-input" :placeholder="t('nav.search_placeholder')" /></label>
      <label><span class="field-label">{{ t('list.filter_category') }}</span>
        <select v-model="form.category" class="field-input"><option value="">{{ t('common.all') }}</option><option v-for="c in cats?.data || []" :key="c.slug" :value="c.slug">{{ tx(c, 'name') }}</option></select></label>
      <label><span class="field-label">{{ t('list.filter_city') }}</span>
        <select v-model="form.city" class="field-input"><option value="">{{ t('common.all') }}</option><option v-for="c in cities?.data || []" :key="c.slug" :value="c.slug">{{ tx(c, 'name') }}</option></select></label>
      <label><span class="field-label">{{ t('list.filter_from') }}</span><input v-model="form.from" type="date" class="field-input" /></label>
      <div class="flex items-end lg:col-span-1"><UiButton type="submit" block>{{ t('common.search') }}</UiButton></div>
    </form>
    <p class="mb-3 text-sm text-muted" aria-live="polite">{{ t('list.results', { n: data?.meta.total ?? 0 }) }}</p>
    <div v-if="pending && !data" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><div v-for="i in 8" :key="i" class="aspect-[4/3] animate-pulse rounded-2xl bg-white ring-1 ring-line" /></div>
    <div v-else-if="data?.data.length" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4"><EventCard v-for="(e, i) in data.data" :key="e.id" :event="e" :eager="i < 2" :heading-level="2" /></div>
    <p v-else class="rounded-2xl bg-white p-8 text-center text-muted ring-1 ring-line">{{ t('list.no_results') }}</p>
    <UiPagination v-if="data" :page="data.meta.page" :last="data.meta.last_page" :base="base" />
  </div>
</template>
