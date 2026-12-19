<script setup lang="ts">
definePageMeta({ middleware: 'account' })
const { t } = useI18n()
const localePath = useLocalePath()
useHead({ title: t('account.nav.tickets') + ' | TicketKatun' })
const scope = ref<'upcoming' | 'past'>('upcoming')
const tickets = ref<any[] | null>(null)
const err = ref('')
async function load() {
  tickets.value = null
  try { tickets.value = (await api<{ data: any[] }>('/account/tickets', { query: { scope: scope.value } })).data } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
watch(scope, load)
</script>

<template>
  <AccountShell :title="t('account.nav.tickets')">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="inline-flex rounded-xl bg-white p-1 ring-1 ring-line" role="tablist">
        <button v-for="s in (['upcoming', 'past'] as const)" :key="s" type="button" role="tab" :aria-selected="scope === s" class="rounded-lg px-4 py-1.5 text-[15px] font-semibold" :class="scope === s ? 'bg-night text-white' : 'text-muted hover:text-ink'" @click="scope = s">{{ t('account.scope.' + s) }}</button>
      </div>
      <p class="text-sm text-muted">{{ t('account.tickets_note') }}</p>
    </div>
    <UiAlert v-if="err" tone="error" class="mt-4">{{ err }}</UiAlert>
    <div v-if="tickets === null && !err" class="mt-6 space-y-6"><div v-for="i in 2" :key="i" class="h-72 animate-pulse rounded-[var(--radius-ticket)] bg-white ring-1 ring-line" /></div>
    <div v-else-if="tickets && !tickets.length" class="mt-6 rounded-2xl bg-white p-10 text-center ring-1 ring-line">
      <UiIcon name="ticket" class="mx-auto size-10 text-muted" />
      <p class="mt-3 font-semibold text-night">{{ t(scope === 'upcoming' ? 'account.no_upcoming' : 'account.no_past') }}</p>
      <p class="mt-1 text-sm text-muted">{{ t('account.missing_hint') }}</p>
      <UiButton :to="localePath('/events')" class="mt-5">{{ t('home.browse_all') }}</UiButton>
    </div>
    <div v-else class="mt-6 space-y-6">
      <AccountTicketView v-for="tk in tickets" :key="tk.id" :ticket="tk" />
    </div>
  </AccountShell>
</template>
