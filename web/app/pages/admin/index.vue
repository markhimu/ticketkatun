<script setup lang="ts">
definePageMeta({ layout: 'panel', middleware: 'admin' })
const { t } = useI18n()
const localePath = useLocalePath()
const { user } = useAuth()
const pendingOrgs = ref(0)
const pendingEvents = ref(0)
const review = ref(0)
const flags = ref(0)
const err = ref('')
onMounted(async () => {
  try {
    const all = await Promise.allSettled([
      api('/admin/organizations', { query: { status: 'pending' } }),
      api('/admin/events', { query: { status: 'pending_review' } }),
      api('/admin/orders', { query: { status: 'needs_review' } }),
      api('/admin/fraud'),
    ])
    if (all[0].status === 'fulfilled') pendingOrgs.value = all[0].value.data.length
    if (all[1].status === 'fulfilled') pendingEvents.value = all[1].value.data.length
    if (all[2].status === 'fulfilled') review.value = all[2].value.data.length
    if (all[3].status === 'fulfilled') flags.value = all[3].value.flags.length
  } catch (e) { err.value = errorMessage(e, t) }
})
const cards = computed(() => [
  ['admin.nav.organizations', pendingOrgs.value, '/admin/organizations', 'admin.pending_orgs'],
  ['admin.nav.events', pendingEvents.value, '/admin/events', 'admin.pending_events'],
  ['admin.nav.orders', review.value, '/admin/orders', 'admin.needs_review'],
  ['admin.nav.fraud', flags.value, '/admin/fraud', 'admin.open_flags'],
] as const)
</script>

<template>
  <div class="space-y-6">
    <h1 class="font-display text-2xl font-bold text-night">{{ t('admin.nav.overview') }}</h1>
    <UiAlert v-if="!user?.two_factor_enabled" tone="warning">{{ t('admin.twofa_required') }}</UiAlert>
    <TwoFactorSetup v-if="!user?.two_factor_enabled" />
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
      <NuxtLink v-for="[k, n, p, label] in cards" :key="p" :to="localePath(p)" class="rounded-xl border border-line bg-white p-4 hover:border-brand-500">
        <p class="text-sm text-muted">{{ t(label) }}</p>
        <p class="mt-1 text-3xl font-bold">{{ n }}</p>
        <p class="flex items-center gap-1 text-sm text-brand-600">{{ t(k) }}<UiIcon name="chevron" class="size-4" /></p>
      </NuxtLink>
    </div>
  </div>
</template>
