<script setup lang="ts">
const { t } = useI18n()
const localePath = useLocalePath()
useSeo(() => ({ title: t('list.all_events'), description: t('list.all_events_meta') }))
</script>

<template>
  <div class="container-page py-8">
    <Breadcrumbs :items="[{ label: t('list.all_events') }]" />
    <h1 class="mb-6 mt-3 font-display text-[28px] font-bold text-night sm:text-4xl">{{ t('list.all_events') }}</h1>
    <EventListing :base="localePath('/events')" show-filters />
    <p class="mt-8 text-sm"><NuxtLink :to="localePath('/events') + '?past=1'" class="text-brand-600 underline">{{ t('list.past') }}</NuxtLink></p>
  </div>
</template>
