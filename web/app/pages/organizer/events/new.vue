<script setup lang="ts">
definePageMeta({ layout: 'panel', middleware: 'organizer' })
const { t } = useI18n()
const localePath = useLocalePath()
</script>

<template>
  <div class="max-w-4xl">
    <h1 class="mb-4 text-2xl font-bold">{{ t('org.new_event') }}</h1>
    <OrgEventForm @saved="(id: string) => navigateTo(localePath('/organizer/events/' + id) + '?tab=tickets')" />
  </div>
</template>
