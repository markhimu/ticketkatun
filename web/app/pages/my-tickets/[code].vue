<script setup lang="ts">
/** HTML ticket page (§9.4): large QR for scanning from the phone screen. */
const code = String(useRoute().params.code).toUpperCase()
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
useHead({ title: t('tickets.title') + ' | TicketKatun', meta: [{ name: 'robots', content: 'noindex, nofollow' }, { name: 'referrer', content: 'no-referrer' }] })
const data = ref<any>(null)
const err = ref('')
const qrs = ref<Record<string, string>>({})
const full = ref<string | null>(null)
onMounted(async () => {
  const token = sessionStorage.getItem('tk-order-' + code)
  try {
    data.value = await api('/checkout/orders/' + code + '/tickets', { headers: token ? { 'X-Order-Token': token } : {} })
    for (const tk of data.value.tickets) {
      if (tk.qr_url) {
        const svg = await $fetch<Blob>('/api/v1/checkout/orders/' + code + '/tickets/' + tk.id + '/qr', { headers: token ? { 'X-Order-Token': token } : {}, responseType: 'blob' })
        qrs.value[tk.id] = URL.createObjectURL(svg)
      }
    }
  } catch (e) {
    err.value = errorMessage(e, t)
  }
})
onUnmounted(() => Object.values(qrs.value).forEach((u) => URL.revokeObjectURL(u)))
</script>

<template>
  <div class="container-page max-w-xl py-8">
    <h1 class="font-display text-2xl font-bold text-night">{{ t('tickets.title') }}</h1>
    <UiAlert v-if="err" tone="error" class="mt-4">{{ err }} <NuxtLink :to="localePath('/my-tickets')" class="underline">{{ t('tickets.find') }}</NuxtLink></UiAlert>
    <div v-else-if="!data" class="mt-6 flex items-center gap-2" role="status"><UiSpinner class="size-5" />{{ t('common.loading') }}</div>
    <template v-else>
      <p class="mt-1 font-semibold">{{ tx(data.data.event, 'title') }}</p>
      <p class="text-sm text-muted">{{ formatEventDate(data.data.event.starts_at, locale) }} • {{ t('checkout.order_code') }} {{ data.data.code }}</p>
      <a v-if="data.pdf_url" :href="data.pdf_url" class="mt-3 inline-flex items-center gap-2 font-semibold text-brand-600 underline"><UiIcon name="download" class="size-4" />{{ t('checkout.download_pdf') }}</a>
      <UiAlert tone="warning" class="mt-4">{{ t('tickets.keep_private') }}</UiAlert>
      <p v-if="!data.tickets.length" class="mt-4">{{ t('tickets.none') }}</p>
      <article v-for="tk in data.tickets" :key="tk.id" class="mt-4 rounded-2xl border border-line p-5 text-center">
        <p class="font-semibold">{{ tx(tk.ticket_type, 'name') }} • No. {{ tk.serial_label }}</p>
        <UiBadge :tone="tk.status === 'active' ? 'green' : tk.status === 'used' ? 'red' : 'gray'" class="mt-1">
          {{ tk.status === 'active' ? t('tickets.status_active') : tk.status === 'used' ? t('tickets.status_used', { when: formatEventDate(tk.used_at, locale) }) : t('tickets.status_void') }}
        </UiBadge>
        <button v-if="qrs[tk.id]" type="button" class="mx-auto mt-3 block w-full max-w-[300px]" :aria-label="t('tickets.show_full')" @click="full = tk.id"><img :src="qrs[tk.id]" alt="QR" width="300" height="300" class="w-full" /></button>
        <p v-if="tk.manual_code" class="mt-2 font-mono text-lg font-bold tracking-widest">{{ tk.manual_code }}</p>
      </article>
      <p class="mt-6 text-sm text-muted">{{ t('tickets.add_home') }}</p>
    </template>
    <div v-if="full && qrs[full]" class="fixed inset-0 z-50 flex items-center justify-center bg-white p-4" role="dialog" aria-modal="true" @click="full = null">
      <img :src="qrs[full]" alt="QR" class="max-h-full w-full max-w-md" />
    </div>
  </div>
</template>
