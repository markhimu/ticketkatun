<script setup lang="ts">
/** Visible breadcrumbs + BreadcrumbList JSON-LD (§21.1). */
const props = withDefaults(defineProps<{ items: Array<{ label: string; to?: string }>; dark?: boolean }>(), { dark: false })
const localePath = useLocalePath()
const config = useRuntimeConfig()
const { t } = useI18n()
const all = computed(() => [{ label: t('common.home'), to: localePath('/') }, ...props.items])
useJsonLd(() => ({
  '@context': 'https://schema.org',
  '@type': 'BreadcrumbList',
  itemListElement: all.value.map((c, i) => ({ '@type': 'ListItem', position: i + 1, name: c.label, ...(c.to ? { item: config.public.siteUrl + c.to } : {}) })),
}))
</script>

<template>
  <nav aria-label="Breadcrumb" class="text-sm" :class="dark ? 'text-white/70' : 'text-muted'">
    <ol class="flex flex-wrap items-center gap-1">
      <li v-for="(c, i) in all" :key="i" class="flex items-center gap-1">
        <NuxtLink v-if="c.to && i < all.length - 1" :to="c.to" class="hover:underline" :class="dark ? 'hover:text-white' : 'hover:text-ink'">{{ c.label }}</NuxtLink>
        <span v-else aria-current="page" class="line-clamp-1" :class="dark ? 'text-white' : 'text-ink'">{{ c.label }}</span>
        <UiIcon v-if="i < all.length - 1" name="chevron" class="size-3.5" />
      </li>
    </ol>
  </nav>
</template>
