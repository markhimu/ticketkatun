<script setup lang="ts">
definePageMeta({ middleware: 'account' })
const { t } = useI18n()
useHead({ title: t('account.nav.orders') + ' | TicketKatun' })
const data = ref<any>(null)
const err = ref('')
const route = useRoute()
const localePath = useLocalePath()
async function load() {
  try { data.value = await api('/account/orders', { query: { page: Number(route.query.page) || 1 } }) } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
watch(() => route.query.page, load)
</script>

<template>
  <AccountShell :title="t('account.nav.orders')">
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <div v-if="!data && !err" class="h-48 animate-pulse rounded-2xl bg-white ring-1 ring-line" />
    <p v-else-if="data && !data.data.length" class="rounded-2xl bg-white p-8 text-center text-muted ring-1 ring-line">{{ t('account.no_orders') }}</p>
    <template v-else-if="data">
      <AccountOrderList :orders="data.data" />
      <UiPagination :page="data.meta.page" :last="data.meta.last_page" :base="localePath('/account/orders')" />
    </template>
  </AccountShell>
</template>
