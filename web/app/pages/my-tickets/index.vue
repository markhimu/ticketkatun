<script setup lang="ts">
const { t } = useI18n()
const localePath = useLocalePath()
const { tx } = useLocaleText()
useHead({ title: t('tickets.title') + ' | TicketKatun', meta: [{ name: 'robots', content: 'noindex, nofollow' }] })
const form = reactive({ order_code: '', phone_last4: '' })
const turnstile = ref<string | null>(null)
const busy = ref(false)
const err = ref('')
const { user, fetchUser } = useAuth()
const mine = ref<any[]>([])
// Signed-in buyers have everything in their dashboard.
onMounted(async () => {
  if (await fetchUser()) await navigateTo(localePath('/account/tickets'), { replace: true })
})
async function find() {
  busy.value = true
  err.value = ''
  try {
    const r = await api<{ data: { code: string; access_token: string } }>('/checkout/my-tickets/lookup', { method: 'POST', body: { ...form, turnstile_token: turnstile.value } })
    sessionStorage.setItem('tk-order-' + r.data.code, r.data.access_token)
    await navigateTo(localePath('/my-tickets/' + r.data.code))
  } catch (e) {
    err.value = errorMessage(e, t)
  } finally {
    busy.value = false
  }
}
function open(o: any) {
  sessionStorage.setItem('tk-order-' + o.code, o.access_token)
  navigateTo(localePath('/my-tickets/' + o.code))
}
</script>

<template>
  <div class="container-page max-w-xl py-8">
    <h1 class="font-display text-2xl font-bold text-night">{{ t('tickets.title') }}</h1>
    <section v-if="user && mine.length" class="mt-6">
      <h2 class="font-semibold">{{ t('tickets.my_orders') }}</h2>
      <ul class="mt-2 divide-y divide-line rounded-xl border border-line">
        <li v-for="o in mine" :key="o.code"><button type="button" class="flex w-full justify-between p-4 text-left hover:bg-surface" @click="open(o)"><span><strong>{{ tx(o.event, 'title') }}</strong><br /><span class="text-sm text-muted">{{ o.code }}</span></span><UiIcon name="chevron" class="size-5" /></button></li>
      </ul>
    </section>
    <form class="mt-6 space-y-4 rounded-xl border border-line p-5" @submit.prevent="find">
      <p class="text-sm text-muted">{{ t('tickets.lookup_text') }}</p>
      <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
      <UiField v-slot="{ id }" :label="t('tickets.order_code')"><input :id="id" v-model.trim="form.order_code" class="field-input uppercase" required maxlength="16" autocapitalize="characters" /></UiField>
      <UiField v-slot="{ id }" :label="t('tickets.phone_last4')"><input :id="id" v-model.trim="form.phone_last4" class="field-input" inputmode="numeric" pattern="\d{4}" maxlength="4" required /></UiField>
      <TurnstileWidget v-model="turnstile" />
      <UiButton type="submit" block :loading="busy">{{ t('tickets.find') }}</UiButton>
    </form>
  </div>
</template>
