<script setup lang="ts">
const route = useRoute()
const citySlug = String(route.params.city)
const catSlug = String(route.params.category)
const { t } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const [{ data: city, error: e1 }, { data: cat, error: e2 }] = await Promise.all([
  usePublicApi<{ data: any }>('city-' + citySlug, '/public/cities/' + citySlug),
  usePublicApi<{ data: any }>('cat-' + catSlug, '/public/categories/' + catSlug),
])
if (e1.value || e2.value) throw createError({ statusCode: 404, statusMessage: 'Not found', fatal: true })
const title = computed(() => t('list.city_category_title', { category: tx(cat.value!.data, 'name'), city: tx(city.value!.data, 'name') }))
useSeo(() => ({ title: title.value, description: tx(cat.value!.data, 'intro') }))
</script>

<template>
  <div class="container-page py-8">
    <Breadcrumbs :items="[{ label: tx(city!.data, 'name'), to: localePath('/city/' + citySlug) }, { label: tx(cat!.data, 'name') }]" />
    <h1 class="mt-3 font-display text-[28px] font-bold text-night sm:text-4xl">{{ title }}</h1>
    <p class="mt-2 max-w-3xl text-muted">{{ tx(cat!.data, 'intro') }}</p>
    <div class="mt-6"><EventListing :base="localePath(`/city/${citySlug}/${catSlug}`)" :fixed="{ city: citySlug, category: catSlug }" /></div>
    <FaqList class="mt-10" :items="cat!.data.faq || []" :title="t('list.faq')" />
  </div>
</template>
