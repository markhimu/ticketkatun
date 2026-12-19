<script setup lang="ts">
const route = useRoute()
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const { data } = await usePublicApi<{ data: any[]; meta: { page: number; last_page: number } }>('posts', '/public/posts', { query: () => ({ page: route.query.page }), watch: [() => route.query.page] })
useSeo(() => ({ title: t('nav.blog'), description: t('home.meta') }))
</script>

<template>
  <div class="container-page py-8">
    <Breadcrumbs :items="[{ label: t('nav.blog') }]" />
    <h1 class="mt-3 text-3xl font-bold">{{ t('nav.blog') }}</h1>
    <div class="mt-6 grid gap-4 md:grid-cols-3">
      <article v-for="p in data?.data || []" :key="p.slug" class="relative rounded-xl border border-line p-5 hover:border-brand-500">
        <h2 class="font-semibold"><NuxtLink :to="localePath('/blog/' + p.slug)" class="after:absolute after:inset-0">{{ tx(p, 'title') }}</NuxtLink></h2>
        <p class="mt-1 text-sm text-muted">{{ tx(p, 'excerpt') }}</p>
        <p class="mt-2 text-xs text-muted">{{ formatEventDate(p.published_at, locale, false) }}</p>
      </article>
    </div>
    <UiPagination v-if="data" :page="data.meta.page" :last="data.meta.last_page" :base="localePath('/blog')" />
  </div>
</template>
