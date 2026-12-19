<script setup lang="ts">
definePageMeta({ layout: 'panel', middleware: 'organizer' })
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const rows = ref<any[] | null>(null)
const err = ref('')
onMounted(async () => {
  try { rows.value = (await api('/organizer/events')).data } catch (e) { err.value = errorMessage(e, t) }
})
const tone = (s: string) => (({ published: 'green', pending_review: 'orange', draft: 'gray', cancelled: 'red' } as Record<string, any>)[s] || 'blue')
</script>

<template>
  <div>
    <div class="flex items-center justify-between gap-3">
      <h1 class="font-display text-2xl font-bold text-night">{{ t('org.events') }}</h1>
      <UiButton :to="localePath('/organizer/events/new')">{{ t('org.new_event') }}</UiButton>
    </div>
    <UiAlert v-if="err" tone="error" class="mt-4">{{ err }}</UiAlert>
    <div class="mt-4 overflow-x-auto rounded-xl border border-line bg-white">
      <table class="tbl">
        <thead><tr><th>{{ t('org.f.title') }}</th><th>{{ t('event.when') }}</th><th>{{ t('common.status') }}</th><th>{{ t('org.sold') }}</th><th>{{ t('org.checked_in') }}</th></tr></thead>
        <tbody>
          <tr v-if="!rows && !err"><td colspan="5"><UiSpinner class="size-5" /></td></tr>
          <tr v-for="e in rows || []" :key="e.id">
            <td><NuxtLink :to="localePath('/organizer/events/' + e.id)" class="font-semibold text-brand-700 hover:underline">{{ tx(e, 'title') }}</NuxtLink><br /><span class="text-xs text-muted">{{ e.city }} • {{ e.category }}</span></td>
            <td class="whitespace-nowrap">{{ formatEventDate(e.starts_at, locale) }}</td>
            <td><UiBadge :tone="tone(e.status)">{{ t('org.status.' + e.status) }}</UiBadge></td>
            <td>{{ e.tickets_sold }} / {{ e.tickets_total }}</td>
            <td>{{ e.tickets_used }}</td>
          </tr>
          <tr v-if="rows && !rows.length"><td colspan="5" class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</template>
