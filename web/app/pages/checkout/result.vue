<script setup lang="ts">
import type { OrderSummary } from '~/types/api'
const route = useRoute()
const { t } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const { user, fetchUser } = useAuth()
onMounted(() => fetchUser())
useHead({ title: t('checkout.title') + ' | TicketKatun', meta: [{ name: 'robots', content: 'noindex, nofollow' }] })
const code = String(route.query.order || '')
let token = String(route.query.t || '')
const order = ref<OrderSummary | null>(null)
const tries = ref(0)
const failed = ref(!code)

async function poll() {
  try {
    order.value = (await api<{ data: OrderSummary }>('/checkout/orders/' + code, { headers: { 'X-Order-Token': token } })).data
    if (order.value.status === 'pending' && tries.value++ < 20) setTimeout(poll, 3000)
  } catch {
    failed.value = true
  }
}
onMounted(() => {
  if (code && token) {
    sessionStorage.setItem('tk-order-' + code, token)
    // Drop the token from the address bar.
    history.replaceState(null, '', localePath('/checkout/result') + '?order=' + code)
    poll()
  } else if (code) {
    const saved = sessionStorage.getItem('tk-order-' + code)
    if (saved) { token = saved; poll() } else failed.value = true
  }
})
const status = computed(() => (failed.value ? 'failed' : order.value?.status || 'pending'))
const shareText = computed(() => order.value ? `${tx(order.value.event, 'title')} — TicketKatun` : '')
</script>

<template>
  <div class="container-page max-w-xl py-10">
    <div v-if="status === 'pending'" class="flex items-center gap-3 rounded-xl bg-surface p-6" role="status"><UiSpinner class="size-6" />{{ t('checkout.processing') }}</div>
    <template v-else-if="status === 'paid' && order">
      <div class="rounded-[var(--radius-ticket)] bg-verify p-6 text-white"><UiIcon name="check" class="size-10" /><h1 class="font-display mt-2 text-2xl font-bold">{{ t('checkout.success_title') }}</h1><p class="mt-1">{{ order.total?.paisa === 0 ? t('checkout.success_text_free') : t('checkout.success_text') }}</p></div>
      <p class="mt-4">{{ t('checkout.order_code') }}: <strong>{{ order.code }}</strong></p>
      <div class="mt-4 flex flex-col gap-2 sm:flex-row">
        <UiButton :to="localePath((user ? '/account/orders/' : '/my-tickets/') + order.code)" size="lg">{{ t('checkout.view_tickets') }}</UiButton>
        <a :href="'https://wa.me/?text=' + encodeURIComponent(shareText)" target="_blank" rel="noopener" class="inline-flex items-center justify-center rounded-lg border border-line px-4 py-2.5 font-semibold hover:bg-surface">{{ t('checkout.share_whatsapp') }}</a>
      </div>
    </template>
    <UiAlert v-else-if="status === 'needs_review'" tone="warning">{{ t('checkout.review_text') }}</UiAlert>
    <UiAlert v-else-if="status === 'refunded'" tone="warning">{{ t('checkout.refunded_text') }}</UiAlert>
    <template v-else>
      <div class="rounded-[var(--radius-ticket)] bg-night p-6 text-white"><h1 class="font-display text-2xl font-bold">{{ t('checkout.failed_title') }}</h1><p class="mt-1">{{ t('checkout.failed_text') }}</p></div>
      <UiButton v-if="order" :to="localePath('/checkout/' + order.event.slug)" class="mt-4">{{ t('common.retry') }}</UiButton>
      <UiButton v-else :to="localePath('/events')" class="mt-4">{{ t('nav.events') }}</UiButton>
    </template>
  </div>
</template>
