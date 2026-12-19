<script setup lang="ts">
import type { NuxtError } from '#app'
const props = defineProps<{ error: NuxtError }>()
const localePath = useLocalePath()
const { t } = useI18n()
const is404 = computed(() => props.error.statusCode === 404)
const is410 = computed(() => props.error.statusCode === 410)
useHead({ title: () => (is404.value ? t('errors.not_found_title') : t('errors.server')) + ' | TicketKatun', meta: [{ name: 'robots', content: 'noindex' }] })
const { data } = useAsyncData('err-upcoming', () => api<{ data: any[] }>('/public/events', { query: { per_page: 4 } }).catch(() => ({ data: [] })))
const q = ref('')
function search() {
  clearError({ redirect: localePath('/events') + (q.value ? '?q=' + encodeURIComponent(q.value) : '') })
}
</script>

<template>
  <NuxtLayout>
    <div class="container-page py-16">
      <h1 class="text-3xl font-bold">{{ is410 ? t('errors.gone_title') : is404 ? t('errors.not_found_title') : t('errors.server') }}</h1>
      <p class="mt-2 text-muted">{{ is404 || is410 ? t('errors.not_found_text') : t('errors.server') }}</p>
      <form class="mt-6 flex max-w-md gap-2" role="search" @submit.prevent="search">
        <label class="flex-1"><span class="sr-only">{{ t('nav.search_placeholder') }}</span><input v-model="q" type="search" class="field-input" :placeholder="t('nav.search_placeholder')" /></label>
        <UiButton type="submit">{{ t('common.search') }}</UiButton>
      </form>
      <h2 v-if="data?.data?.length" class="mt-10 text-xl font-semibold">{{ t('home.upcoming') }}</h2>
      <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <EventCard v-for="e in data?.data || []" :key="e.id" :event="e" />
      </div>
    </div>
  </NuxtLayout>
</template>
