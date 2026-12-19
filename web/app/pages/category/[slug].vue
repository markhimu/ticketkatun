<script setup lang="ts">
const route = useRoute()
const slug = String(route.params.slug)
const { t } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const { data, error } = await usePublicApi<{ data: any }>('cat-' + slug, '/public/categories/' + slug)
if (error.value) throw createError({ statusCode: 404, statusMessage: 'Not found', fatal: true })
const c = computed(() => data.value!.data)
const title = computed(() => t('list.category_title', { name: tx(c.value, 'name') }))
useSeo(() => ({ title: title.value, description: tx(c.value, 'intro') }))
</script>

<template>
  <div class="container-page py-8">
    <Breadcrumbs :items="[{ label: t('nav.events'), to: localePath('/events') }, { label: tx(c, 'name') }]" />
    <h1 class="mt-3 font-display text-[28px] font-bold text-night sm:text-4xl">{{ title }}</h1>
    <p class="mt-2 max-w-3xl text-muted">{{ tx(c, 'intro') }}</p>
    <ul v-if="c.cities?.length" class="mt-4 flex flex-wrap gap-2" :aria-label="t('list.in_cities')">
      <li v-for="city in c.cities" :key="city.slug"><NuxtLink :to="localePath(`/city/${city.slug}/${c.slug}`)" class="inline-block rounded-full border border-line px-3 py-1 text-sm hover:border-brand-500">{{ t('list.city_category_title', { category: tx(c, 'name'), city: tx(city, 'name') }) }}</NuxtLink></li>
    </ul>
    <div class="mt-6"><EventListing :base="localePath('/category/' + slug)" :fixed="{ category: slug }" /></div>
    <FaqList class="mt-10" :items="c.faq || []" :title="t('list.faq')" />
  </div>
</template>
