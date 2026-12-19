<script setup lang="ts">
const slug = String(useRoute().params.slug)
const { t } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const { data, error } = await usePublicApi<{ data: any; events: any[] }>('venue-' + slug, '/public/venues/' + slug)
if (error.value) throw createError({ statusCode: 404, statusMessage: 'Not found', fatal: true })
const v = computed(() => data.value!.data)
useSeo(() => ({ title: v.value.name, description: [v.value.name, v.value.address, v.value.about].filter(Boolean).join(' — ').slice(0, 160) }))
useJsonLd(() => ({
  '@context': 'https://schema.org', '@type': 'Place', name: v.value.name,
  address: { '@type': 'PostalAddress', streetAddress: v.value.address, addressLocality: v.value.city?.name_en, addressCountry: 'BD' },
  ...(v.value.lat ? { geo: { '@type': 'GeoCoordinates', latitude: v.value.lat, longitude: v.value.lng } } : {}),
  maximumAttendeeCapacity: v.value.capacity || undefined,
}))
</script>

<template>
  <div class="container-page py-8">
    <Breadcrumbs :items="[...(v.city ? [{ label: tx(v.city, 'name'), to: localePath('/city/' + v.city.slug) }] : []), { label: v.name }]" />
    <h1 class="mt-3 text-3xl font-bold">{{ v.name }}</h1>
    <p class="mt-1 text-muted">{{ v.address }}</p>
    <a v-if="v.map_url" :href="v.map_url" target="_blank" rel="noopener" class="mt-2 inline-block font-semibold text-brand-600 underline">{{ t('event.map') }}</a>
    <p v-if="v.about" class="mt-4 max-w-3xl">{{ v.about }}</p>
    <h2 class="mb-4 mt-8 text-2xl font-bold">{{ t('list.upcoming_at') }}</h2>
    <div v-if="data?.events.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><EventCard v-for="e in data.events" :key="e.id" :event="e" /></div>
    <p v-else class="rounded-xl bg-surface p-6 text-muted">{{ t('home.no_events') }}</p>
  </div>
</template>
