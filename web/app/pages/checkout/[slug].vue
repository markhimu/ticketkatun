<script setup lang="ts">
import type { EventDetail, OrderSummary } from '~/types/api'
const slug = String(useRoute().params.slug)
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
useHead({ title: t('checkout.title') + ' | TicketKatun', meta: [{ name: 'robots', content: 'noindex, nofollow' }] })

const { data, error } = await usePublicApi<{ data: EventDetail }>('event-' + slug, '/public/events/' + slug)
if (error.value || !data.value?.data) throw createError({ statusCode: 404, statusMessage: 'Not found', fatal: true })
const ev = computed(() => data.value!.data)
const buyable = computed(() => ev.value.ticket_types.filter((x) => ['available', 'few_left'].includes(x.availability)))
const settings = await useSiteSettings()
const { user, fetchUser } = useAuth()
const route = useRoute()

const step = ref<1 | 2 | 3>(1)
const qty = reactive<Record<number, number>>({})
const buyer = reactive({ name: '', phone: '', email: '' })
const promo = ref('')
const gateway = ref<'bkash' | 'sslcommerz'>(settings.value.gateways[0] || 'bkash')
const accept = ref(false)
const turnstile = ref<string | null>(null)
const quote = ref<any>(null)
// Free order (total ৳0): no payment step, tickets are issued at once.
const isFree = computed(() => !!quote.value && Number(quote.value.total?.paisa ?? quote.value.total_paisa ?? -1) === 0)
const order = ref<(OrderSummary & { access_token: string }) | null>(null)
const busy = ref(false)
const err = ref('')
const fieldErrors = ref<Record<string, string[]>>({})
const queueToken = ref<string | null>(null)
const queuePos = ref<number | null>(null)

const items = computed(() => Object.entries(qty).filter(([, q]) => q > 0).map(([id, q]) => ({ ticket_type_id: Number(id), quantity: q })))
const phoneOk = computed(() => isValidBdPhone(buyer.phone))

// Tickets chosen on the event page arrive as ?sel=typeId:qty,typeId:qty.
for (const part of String(route.query.sel || '').split(',')) {
  const [id, n] = part.split(':').map(Number)
  const tt = buyable.value.find((x) => x.id === id)
  if (tt && n && n > 0) qty[tt.id] = Math.min(tt.max_per_order, Math.max(tt.min_per_order, n))
}
// Signed-in buyers never retype their details: they come from the account profile.
const savedDetails = computed(() => !!user.value && !!user.value.phone)
function fillFromAccount() {
  const u = user.value
  if (!u) return
  buyer.name ||= u.name
  buyer.phone ||= u.phone || ''
  buyer.email ||= u.email || ''
}
const editDetails = ref(false)
onMounted(async () => {
  await fetchUser()
  fillFromAccount()
  if (items.value.length) {
    refreshQuote()
    step.value = 2
  }
})

async function refreshQuote() {
  if (!items.value.length) { quote.value = null; return }
  try {
    quote.value = (await api('/checkout/quote', { method: 'POST', body: { event_id: ev.value.id, items: items.value, promo_code: promo.value || undefined } })).data
    err.value = ''
  } catch (e) {
    quote.value = null
    err.value = errorMessage(e, t)
  }
}
watch(qty, refreshQuote, { deep: true })

function next() {
  if (!items.value.length) { err.value = t('checkout.select_at_least_one'); return }
  err.value = ''
  step.value = 2
}

async function joinQueueIfNeeded() {
  if (!ev.value.queue_enabled || queueToken.value) return
  const r = await api<{ token: string; position: number }>('/checkout/queue/' + ev.value.id, { method: 'POST' })
  queueToken.value = r.token
  queuePos.value = r.position
  while (true) {
    const s = await api<{ admitted: boolean; position: number }>('/checkout/queue/' + ev.value.id, { headers: { 'X-Queue-Token': r.token } })
    queuePos.value = s.position
    if (s.admitted) break
    await new Promise((res) => setTimeout(res, 5000))
  }
  queuePos.value = null
}

async function reserve() {
  fieldErrors.value = {}
  if (!phoneOk.value) { fieldErrors.value = { 'buyer.phone': [t('checkout.phone_invalid')] }; return }
  busy.value = true
  err.value = ''
  try {
    await joinQueueIfNeeded()
    const r = await api<{ data: OrderSummary & { access_token: string } }>('/checkout/reserve', {
      method: 'POST',
      headers: queueToken.value ? { 'X-Queue-Token': queueToken.value } : {},
      body: { event_id: ev.value.id, items: items.value, buyer, promo_code: promo.value || undefined, gateway: isFree.value ? undefined : gateway.value, accept_terms: accept.value, locale: locale.value, turnstile_token: turnstile.value },
    })
    order.value = r.data
    sessionStorage.setItem('tk-order-' + r.data.code, r.data.access_token)
    if (r.data.status === 'paid') {
      await navigateTo(localePath('/checkout/result') + '?order=' + r.data.code + '&t=' + encodeURIComponent(r.data.access_token))
      return
    }
    step.value = 3
  } catch (e) {
    if (e instanceof ApiError) fieldErrors.value = e.fields
    err.value = errorMessage(e, t)
  } finally {
    busy.value = false
  }
}

// Countdown for the 10-minute hold (§14.4).
const now = ref(Date.now())
let timer: ReturnType<typeof setInterval> | undefined
onMounted(() => { timer = setInterval(() => (now.value = Date.now()), 1000) })
onUnmounted(() => clearInterval(timer))
const remaining = computed(() => (order.value?.reserved_until ? Math.max(0, new Date(order.value.reserved_until).getTime() - now.value) : 0))
const mmss = computed(() => `${Math.floor(remaining.value / 60000)}:${String(Math.floor((remaining.value % 60000) / 1000)).padStart(2, '0')}`)

async function pay() {
  if (!order.value) return
  busy.value = true
  err.value = ''
  try {
    const r = await api<{ redirect_url: string }>(`/checkout/orders/${order.value.code}/pay`, { method: 'POST', headers: { 'X-Order-Token': order.value.access_token }, body: { gateway: gateway.value } })
    window.location.href = r.redirect_url
  } catch (e) {
    err.value = errorMessage(e, t)
    busy.value = false
  }
}
</script>

<template>
  <div class="container-page max-w-3xl py-8">
    <NuxtLink :to="localePath('/events/' + ev.slug)" class="inline-flex items-center gap-1 text-sm font-semibold text-brand-600 hover:underline"><UiIcon name="back" class="size-4" />{{ t('checkout.back_to_event') }}</NuxtLink>
    <h1 class="font-display mt-2 text-2xl font-bold text-night">{{ t('checkout.title') }}</h1>
    <p class="text-[15px] text-muted">{{ tx(ev, 'title') }}, {{ formatEventDate(ev.starts_at, locale) }}<template v-if="ev.venue">, {{ ev.venue.name }}</template></p>

    <ol class="mt-5 flex gap-2 text-sm" aria-label="Steps">
      <li v-for="(k, i) in ['checkout.step_tickets', 'checkout.step_details', 'checkout.step_pay']" :key="k" class="flex-1 rounded-xl px-3 py-2 text-center font-semibold" :class="step === i + 1 ? 'bg-night text-white' : step > i + 1 ? 'bg-verify-50 text-verify' : 'bg-white text-muted ring-1 ring-line'" :aria-current="step === i + 1 ? 'step' : undefined">{{ i + 1 }}. {{ t(k) }}</li>
    </ol>

    <UiAlert v-if="err" tone="error" class="mt-4">{{ err }}</UiAlert>
    <UiAlert v-if="queuePos" tone="info" class="mt-4">{{ t('checkout.queue_wait') }} {{ t('checkout.queue_position', { n: queuePos }) }}</UiAlert>

    <!-- Step 1: tickets -->
    <section v-if="step === 1" class="mt-6">
      <p v-if="!ev.on_sale || !buyable.length" class="rounded-xl bg-surface p-6">{{ t('checkout.not_on_sale') }}</p>
      <ul v-else class="divide-y divide-line rounded-xl border border-line">
        <li v-for="tt in buyable" :key="tt.id" class="flex items-center justify-between gap-4 p-4">
          <div><p class="font-semibold">{{ tx(tt, 'name') }}</p><p class="text-sm text-muted">{{ tt.price.paisa ? formatPaisa(tt.price.paisa) : t('event.free') }}<template v-if="tt.availability === 'few_left'"> • {{ t('event.few_left') }}</template></p></div>
          <label class="flex items-center gap-2"><span class="sr-only">{{ t('checkout.qty') }} — {{ tx(tt, 'name') }}</span>
            <select v-model.number="qty[tt.id]" class="field-input w-20"><option :value="0">0</option><option v-for="n in tt.max_per_order" :key="n" :value="n" :disabled="n < tt.min_per_order">{{ n }}</option></select>
          </label>
        </li>
      </ul>
      <div v-if="quote" class="mt-4 rounded-xl bg-surface p-4"><div v-for="l in feeLines(quote)" :key="l.key" class="flex justify-between py-0.5" :class="l.key === 'total' ? 'mt-1 border-t border-line pt-2 text-lg font-bold' : ''"><span>{{ t('checkout.' + l.key) }}</span><span>{{ l.key === 'total' && l.paisa === 0 ? t('event.free') : formatPaisa(l.paisa) }}</span></div></div>
      <UiButton v-if="buyable.length" class="mt-4" size="lg" block @click="next">{{ t('checkout.continue') }}</UiButton>
    </section>

    <!-- Step 2: details -->
    <form v-if="step === 2" class="mt-6 space-y-4" novalidate @submit.prevent="reserve">
      <div v-if="savedDetails && !editDetails" class="flex items-start gap-4 rounded-2xl bg-white p-4 ring-1 ring-line">
        <span class="grid size-10 shrink-0 place-items-center rounded-full bg-verify-50 text-verify"><UiIcon name="user" class="size-5" /></span>
        <div class="min-w-0 flex-1">
          <p class="text-sm text-muted">{{ t('checkout.saved_details') }}</p>
          <p class="font-semibold text-night">{{ buyer.name }}</p>
          <p class="text-[15px] text-muted">{{ buyer.phone }}<template v-if="buyer.email">, {{ buyer.email }}</template></p>
        </div>
        <button type="button" class="text-sm font-semibold text-brand-600 hover:underline" @click="editDetails = true">{{ t('common.edit') }}</button>
      </div>
      <p v-else-if="!user" class="rounded-2xl bg-white p-4 text-[15px] ring-1 ring-line">{{ t('checkout.login_hint') }} <NuxtLink :to="localePath('/login') + '?redirect=' + encodeURIComponent(route.fullPath)" class="font-semibold text-brand-600 underline">{{ t('nav.login') }}</NuxtLink></p>
      <template v-if="!savedDetails || editDetails">
      <UiField v-slot="{ id, describedby, invalid }" :label="t('checkout.name')" :error="fieldErrors['buyer.name']">
        <input :id="id" v-model.trim="buyer.name" class="field-input" autocomplete="name" required maxlength="120" :aria-describedby="describedby" :aria-invalid="invalid" />
      </UiField>
      <UiField v-slot="{ id, describedby, invalid }" :label="t('checkout.phone')" :hint="t('checkout.phone_hint')" :error="fieldErrors['buyer.phone']">
        <input :id="id" v-model.trim="buyer.phone" type="tel" inputmode="numeric" class="field-input" autocomplete="tel" required maxlength="20" :aria-describedby="describedby" :aria-invalid="invalid" />
      </UiField>
      <UiField v-slot="{ id, describedby }" :label="t('checkout.email')" :hint="t('checkout.email_hint')" :error="fieldErrors['buyer.email']" optional>
        <input :id="id" v-model.trim="buyer.email" type="email" class="field-input" autocomplete="email" maxlength="191" :aria-describedby="describedby" />
      </UiField>
      </template>
      <div class="flex items-end gap-2">
        <UiField v-slot="{ id }" :label="t('checkout.promo')" class="flex-1" optional><input :id="id" v-model.trim="promo" class="field-input uppercase" maxlength="40" /></UiField>
        <UiButton variant="secondary" @click="refreshQuote">{{ t('checkout.apply') }}</UiButton>
      </div>
      <p v-if="isFree" class="rounded-xl bg-verify-50 px-4 py-3 text-[15px] font-semibold text-verify">{{ t('checkout.free_note') }}</p>
      <fieldset v-else>
        <legend class="field-label">{{ t('checkout.pay_with') }}</legend>
        <div class="grid gap-2 sm:grid-cols-2">
          <label v-for="g in settings.gateways" :key="g" class="flex cursor-pointer items-center gap-3 rounded-xl border bg-white p-4" :class="gateway === g ? 'border-night ring-2 ring-night/15' : 'border-line'"><input v-model="gateway" type="radio" :value="g" /> <span class="font-semibold">{{ t('checkout.' + g) }}</span></label>
        </div>
        <p v-if="!settings.gateways.length" class="text-sm text-bad">{{ t('checkout.no_gateway') }}</p>
      </fieldset>
      <div v-if="quote" class="rounded-xl bg-surface p-4"><div v-for="l in feeLines(quote)" :key="l.key" class="flex justify-between py-0.5" :class="l.key === 'total' ? 'mt-1 border-t border-line pt-2 text-lg font-bold' : ''"><span>{{ t('checkout.' + l.key) }}</span><span>{{ l.key === 'total' && l.paisa === 0 ? t('event.free') : formatPaisa(l.paisa) }}</span></div></div>
      <p class="text-sm text-muted">{{ t('event.refund_default') }}</p>
      <label class="flex items-start gap-2 text-sm"><input v-model="accept" type="checkbox" class="mt-1" required /> <span>{{ t('checkout.terms_accept') }} <NuxtLink :to="localePath('/terms')" class="underline" target="_blank">{{ t('footer.terms') }}</NuxtLink>, <NuxtLink :to="localePath('/refund-policy')" class="underline" target="_blank">{{ t('footer.refund') }}</NuxtLink></span></label>
      <TurnstileWidget v-model="turnstile" />
      <div class="flex gap-2"><UiButton variant="secondary" @click="step = 1">{{ t('common.back') }}</UiButton><UiButton type="submit" size="lg" class="flex-1" :loading="busy" :disabled="!accept || !buyer.name || !buyer.phone">{{ isFree ? t('checkout.get_free') : t('checkout.reserve') }}</UiButton></div>
    </form>

    <!-- Step 3: pay -->
    <section v-if="step === 3 && order" class="mt-6">
      <UiAlert v-if="remaining > 0" tone="info">{{ t('checkout.reserved_for', { time: mmss }) }}</UiAlert>
      <UiAlert v-else tone="error">{{ t('checkout.expired') }}</UiAlert>
      <div class="mt-4 rounded-xl border border-line p-4">
        <p class="text-sm text-muted">{{ t('checkout.order_code') }}: <strong class="text-ink">{{ order.code }}</strong></p>
        <ul class="mt-2"><li v-for="i in order.items" :key="i.ticket_type_id" class="flex justify-between"><span>{{ tx(i, 'name') }} × {{ i.quantity }}</span><span>{{ formatPaisa(i.unit_price.paisa * i.quantity) }}</span></li></ul>
        <div v-if="order.service_fee.paisa" class="flex justify-between text-sm text-muted"><span>{{ t('checkout.service_fee') }}</span><span>{{ formatPaisa(order.service_fee.paisa) }}</span></div>
        <div v-if="order.discount.paisa" class="flex justify-between text-sm text-muted"><span>{{ t('checkout.discount') }}</span><span>-{{ formatPaisa(order.discount.paisa) }}</span></div>
        <div class="mt-2 flex justify-between border-t border-line pt-2 text-lg font-bold"><span>{{ t('checkout.total') }}</span><span>{{ formatPaisa(order.total.paisa) }}</span></div>
      </div>
      <UiButton v-if="remaining > 0" class="mt-4" size="lg" block :loading="busy" @click="pay">{{ t('checkout.pay_now', { amount: formatPaisa(order.total.paisa) }) }}</UiButton>
      <UiButton v-else class="mt-4" variant="secondary" block @click="() => { order = null; step = 1 }">{{ t('common.retry') }}</UiButton>
    </section>
  </div>
</template>
