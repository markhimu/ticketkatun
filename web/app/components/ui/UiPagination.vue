<script setup lang="ts">
/** Crawlable pagination: real <a href> links (§21.1). */
const props = defineProps<{ page: number; last: number; base: string; query?: Record<string, any> }>()
const route = useRoute()
function href(p: number) {
  const q = new URLSearchParams()
  for (const [k, v] of Object.entries(props.query ?? route.query)) if (v !== undefined && v !== null && v !== '' && k !== 'page') q.set(k, String(v))
  if (p > 1) q.set('page', String(p))
  const s = q.toString()
  return props.base + (s ? '?' + s : '')
}
useHead(() => ({
  link: [
    ...(props.page > 1 ? [{ rel: 'prev' as const, href: href(props.page - 1) }] : []),
    ...(props.page < props.last ? [{ rel: 'next' as const, href: href(props.page + 1) }] : []),
  ],
}))
</script>

<template>
  <nav v-if="last > 1" class="mt-8 flex items-center justify-between gap-4 text-sm" :aria-label="$t('common.page_of', { page, last })">
    <NuxtLink v-if="page > 1" :to="href(page - 1)" class="rounded-lg border border-line px-4 py-2 hover:bg-surface">{{ $t('common.previous') }}</NuxtLink>
    <span v-else />
    <span class="text-muted">{{ $t('common.page_of', { page, last }) }}</span>
    <NuxtLink v-if="page < last" :to="href(page + 1)" class="rounded-lg border border-line px-4 py-2 hover:bg-surface">{{ $t('common.next') }}</NuxtLink>
    <span v-else />
  </nav>
</template>
