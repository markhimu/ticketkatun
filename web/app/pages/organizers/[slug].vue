<script setup lang="ts">
const slug = String(useRoute().params.slug)
const { t } = useI18n()
const { data, error } = await usePublicApi<{ data: any; events: any[] }>('org-' + slug, '/public/organizers/' + slug)
if (error.value) throw createError({ statusCode: 404, statusMessage: 'Not found', fatal: true })
const o = computed(() => data.value!.data)
useSeo(() => ({ title: o.value.name, description: (o.value.about || t('list.events_by', { name: o.value.name })).slice(0, 160), image: o.value.logo }))
useJsonLd(() => ({ '@context': 'https://schema.org', '@type': 'Organization', name: o.value.name, logo: o.value.logo || undefined, url: o.value.website || undefined, sameAs: [o.value.facebook_url].filter(Boolean) }))
</script>

<template>
  <div class="container-page py-8">
    <Breadcrumbs :items="[{ label: o.name }]" />
    <div class="mt-4 flex items-center gap-4">
      <img v-if="o.logo" :src="o.logo" alt="" width="72" height="72" class="size-18 rounded-full object-cover" />
      <h1 class="font-display text-3xl font-bold text-night">{{ o.name }}</h1>
    </div>
    <p v-if="o.about" class="mt-4 max-w-3xl">{{ o.about }}</p>
    <h2 class="mb-4 mt-8 text-2xl font-bold">{{ t('list.events_by', { name: o.name }) }}</h2>
    <div v-if="data?.events.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4"><EventCard v-for="e in data.events" :key="e.id" :event="e" /></div>
    <p v-else class="rounded-xl bg-surface p-6 text-muted">{{ t('home.no_events') }}</p>
  </div>
</template>
