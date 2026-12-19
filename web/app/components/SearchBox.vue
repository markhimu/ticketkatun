<script setup lang="ts">
/**
 * Instant search: starts at 3 characters, 160 ms debounce, cancels stale requests, remembers
 * answers for the visit, full keyboard support (↑ ↓ Enter Esc). Results come from a cached API.
 */
const props = withDefaults(defineProps<{ dark?: boolean; autofocus?: boolean }>(), { dark: false, autofocus: false })
const emit = defineEmits<{ done: [] }>()
const { t } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()

const q = ref('')
const open = ref(false)
const loading = ref(false)
const active = ref(-1)
const results = ref<any | null>(null)
const memo = new Map<string, any>()
let timer: ReturnType<typeof setTimeout> | undefined
let ctrl: AbortController | null = null
const input = ref<HTMLInputElement | null>(null)
const listId = useId()

const items = computed(() => {
  const r = results.value
  if (!r) return [] as Array<{ kind: string; label: string; sub?: string; to: string; image?: string | null }>
  return [
    ...r.events.map((e: any) => ({ kind: 'event', label: tx(e, 'title'), sub: [formatEventDate(e.starts_at, useI18n().locale.value, false), e.venue?.name].filter(Boolean).join(', '), to: localePath('/events/' + e.slug), image: e.cover_image })),
    ...r.categories.map((c: any) => ({ kind: 'category', label: tx(c, 'name'), to: localePath('/category/' + c.slug) })),
    ...r.cities.map((c: any) => ({ kind: 'city', label: tx(c, 'name'), to: localePath('/city/' + c.slug) })),
    ...r.venues.map((v: any) => ({ kind: 'venue', label: v.name, to: localePath('/venues/' + v.slug) })),
    ...r.organizers.map((o: any) => ({ kind: 'organizer', label: o.name, to: localePath('/organizers/' + o.slug) })),
  ]
})

watch(q, (v) => {
  clearTimeout(timer)
  const term = v.trim().toLowerCase()
  active.value = -1
  if (term.length < 3) { results.value = null; loading.value = false; ctrl?.abort(); return }
  open.value = true
  if (memo.has(term)) { results.value = memo.get(term); return }
  loading.value = true
  timer = setTimeout(async () => {
    ctrl?.abort()
    ctrl = new AbortController()
    try {
      const r = await $fetch<{ data: any }>('/api/v1/public/search', { query: { q: term }, signal: ctrl.signal, headers: { Accept: 'application/json' } })
      memo.set(term, r.data)
      if (q.value.trim().toLowerCase() === term) results.value = r.data
    } catch { /* aborted or offline: keep the last results */ }
    finally { if (q.value.trim().toLowerCase() === term) loading.value = false }
  }, 160)
})

function go(to: string) {
  open.value = false
  q.value = ''
  emit('done')
  navigateTo(to)
}
function submit() {
  if (active.value >= 0 && items.value[active.value]) return go(items.value[active.value]!.to)
  if (q.value.trim()) go(localePath('/events') + '?q=' + encodeURIComponent(q.value.trim()))
}
function key(e: KeyboardEvent) {
  if (e.key === 'ArrowDown') { e.preventDefault(); open.value = true; active.value = Math.min(items.value.length - 1, active.value + 1) }
  else if (e.key === 'ArrowUp') { e.preventDefault(); active.value = Math.max(-1, active.value - 1) }
  else if (e.key === 'Escape') { open.value = false; input.value?.blur() }
}
onMounted(() => { if (props.autofocus) input.value?.focus() })
const kindLabel = (k: string) => t('search.kind.' + k)
/** Let a click on a result land before the list closes. */
function closeSoon() {
  setTimeout(() => (open.value = false), 150)
}
</script>

<template>
  <form role="search" class="relative w-full" @submit.prevent="submit">
    <label :for="listId + '-in'" class="sr-only">{{ t('common.search') }}</label>
    <UiIcon name="search" class="pointer-events-none absolute left-3.5 top-1/2 size-[18px] -translate-y-1/2" :class="dark ? 'text-white/70' : 'text-muted'" />
    <input
      :id="listId + '-in'" ref="input" v-model="q" type="search" autocomplete="off" enterkeyhint="search"
      :placeholder="t('nav.search_placeholder')"
      role="combobox" :aria-expanded="open && q.trim().length >= 3" :aria-controls="listId" :aria-activedescendant="active >= 0 ? listId + '-' + active : undefined"
      class="w-full rounded-full py-2.5 pl-10 pr-4 text-[15px] outline-none transition"
      :class="dark ? 'bg-white/10 text-white ring-1 ring-white/20 placeholder:text-white/60 focus:bg-white/15 focus:ring-white/40' : 'bg-white text-ink ring-1 ring-line placeholder:text-muted focus:ring-2 focus:ring-night/30'"
      @focus="open = true" @blur="closeSoon" @keydown="key"
    />
    <div v-if="open && q.trim().length > 0" data-surface="light" class="glass-light absolute inset-x-0 top-full z-50 mt-2 overflow-hidden rounded-2xl text-ink shadow-2xl">
      <p v-if="q.trim().length < 3" class="px-4 py-3 text-sm text-muted">{{ t('search.min_chars') }}</p>
      <div v-else-if="loading && !results" class="flex items-center gap-2 px-4 py-3 text-sm text-muted"><UiSpinner class="size-4" />{{ t('common.loading') }}</div>
      <p v-else-if="results && !items.length" class="px-4 py-3 text-sm text-muted">{{ t('search.none', { q: q.trim() }) }}</p>
      <ul v-else :id="listId" role="listbox" class="max-h-[70vh] overflow-y-auto py-1.5">
        <li v-for="(it, i) in items" :id="listId + '-' + i" :key="it.kind + it.to" role="option" :aria-selected="i === active">
          <a :href="it.to" class="flex items-center gap-3 px-3 py-2" :class="i === active ? 'bg-night/5' : 'hover:bg-night/5'" @mousedown.prevent="go(it.to)">
            <img v-if="it.image" :src="it.image" alt="" width="56" height="36" class="h-9 w-14 shrink-0 rounded-md object-cover" loading="lazy" />
            <span v-else class="grid h-9 w-14 shrink-0 place-items-center rounded-md bg-night/5 text-xs font-semibold text-muted">{{ kindLabel(it.kind) }}</span>
            <span class="min-w-0">
              <span class="block truncate text-[15px] font-semibold">{{ it.label }}</span>
              <span v-if="it.sub" class="block truncate text-xs text-muted">{{ it.sub }}</span>
            </span>
          </a>
        </li>
        <li><button type="submit" class="w-full px-4 py-2.5 text-left text-sm font-semibold text-brand-600 hover:bg-night/5">{{ t('search.all_results', { q: q.trim() }) }}</button></li>
      </ul>
    </div>
  </form>
</template>
