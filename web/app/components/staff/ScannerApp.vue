<script setup lang="ts">
/**
 * Scanner PWA (spec §10.1, §12), used by /gate (check-in) and /sales (sell printed tickets).
 * Client-only. Online-only in v1: when the network drops, scanning is blocked with a full-screen
 * notice. Device-bound bearer token, one per mode.
 */
import type QrScannerType from 'qr-scanner'

type Mode = 'gate' | 'sell'
const props = defineProps<{ mode: Mode }>()
const { t, locale, setLocale } = useI18n()
const { tx } = useLocaleText()
useHead({
  title: props.mode === 'gate' ? 'TicketKatun Gate' : 'TicketKatun Sales',
  link: [{ rel: 'manifest', href: '/manifest.webmanifest' }],
  meta: [{ name: 'robots', content: 'noindex, nofollow' }, { name: 'theme-color', content: '#000000' }],
})
const SESSION_KEY = 'session-' + props.mode
const SELECTION_KEY = 'selection-' + props.mode
interface Session { token: string; mode: Mode; user: { name: string; role: string }; expires_at: string }
const session = ref<Session | null>(null)
const me = ref<any>(null)
const eventId = ref<string | null>(null)
const gateId = ref<number | null>(null)
const screen = ref<'loading' | 'login' | 'select' | 'scan'>('loading')
const online = ref(true)
const err = ref('')

function recheck() {
  online.value = navigator.onLine
}

// ---- boot -------------------------------------------------------------------------------
onMounted(async () => {
  online.value = navigator.onLine
  window.addEventListener('online', () => (online.value = true))
  window.addEventListener('offline', () => (online.value = false))
  if ('serviceWorker' in navigator) navigator.serviceWorker.register('/gate-sw.js', { scope: props.mode === 'gate' ? '/gate' : '/sales' }).catch(() => {})
  session.value = (await kvGet<Session>(SESSION_KEY)) || null
  const saved = await kvGet<{ eventId: string; gateId: number | null }>(SELECTION_KEY)
  if (session.value) {
    await loadMe()
    if (saved && me.value?.events.some((e: any) => e.id === saved.eventId)) {
      eventId.value = saved.eventId
      gateId.value = saved.gateId
      screen.value = 'scan'
    }
  } else {
    screen.value = 'login'
  }
})

async function call<T = any>(path: string, body?: any): Promise<T> {
  try {
    return await api<T>(path, { method: body ? 'POST' : 'GET', body, bearer: session.value?.token })
  } catch (e) {
    if (e instanceof ApiError && (e.status === 401)) {
      err.value = e.code === 'DEVICE_REVOKED' ? t('gate.device_revoked') : e.message
      await kvDel(SESSION_KEY)
      session.value = null
      screen.value = 'login'
    }
    throw e
  }
}

async function loadMe() {
  try {
    me.value = await call(session.value!.mode === 'gate' ? '/gate/me' : '/seller/me')
    if (screen.value !== 'scan') screen.value = 'select'
  } catch { /* handled in call() */ }
}

// ---- login ------------------------------------------------------------------------------
const login = reactive({ phone: '', password: '', device_name: '', mode: props.mode })
const busy = ref(false)
async function doLogin() {
  busy.value = true
  err.value = ''
  try {
    const r = await api<Session & { device_id: string }>('/auth/device/register', {
      method: 'POST',
      body: { ...login, device_name: login.device_name || navigator.userAgent.slice(0, 60), device_secret: await deviceSecret(), platform: 'pwa' },
    })
    session.value = { token: r.token, mode: r.mode, user: r.user, expires_at: r.expires_at }
    await kvSet(SESSION_KEY, session.value)
    login.password = ''
    await loadMe()
  } catch (e) { err.value = errorMessage(e, t) } finally { busy.value = false }
}
async function logout() {
  try { await call('/auth/device/logout', {}) } catch { /* ignore */ }
  await kvDel(SESSION_KEY)
  await kvDel(SELECTION_KEY)
  session.value = null
  stopCamera()
  screen.value = 'login'
}

// ---- select event / gate ----------------------------------------------------------------
const currentEvent = computed(() => me.value?.events.find((e: any) => e.id === eventId.value))
const currentGate = computed(() => currentEvent.value?.gates.find((g: any) => g.id === gateId.value))
async function start() {
  await kvSet(SELECTION_KEY, { eventId: eventId.value, gateId: gateId.value })
  screen.value = 'scan'
}
function changeSelection() {
  stopCamera()
  screen.value = 'select'
}

// ---- camera -----------------------------------------------------------------------------
const video = ref<HTMLVideoElement | null>(null)
let scanner: QrScannerType | null = null
const hasFlash = ref(false)
const flashOn = ref(false)
const cameraError = ref('')
let lastValue = ''
let lastAt = 0
const paused = ref(false)

watch(screen, async (s) => {
  if (s === 'scan') { await nextTick(); startCamera(); refreshStats() }
})

async function startCamera() {
  cameraError.value = ''
  if (!video.value) return
  try {
    const QrScanner = (await import('qr-scanner')).default
    scanner = new QrScanner(video.value, (r) => onScan(r.data), { preferredCamera: 'environment', highlightScanRegion: true, maxScansPerSecond: 8, returnDetailedScanResult: true })
    await scanner.start()
    hasFlash.value = await scanner.hasFlash()
  } catch {
    cameraError.value = t('gate.camera_denied')
  }
}
function stopCamera() {
  scanner?.stop()
  scanner?.destroy()
  scanner = null
}
onUnmounted(stopCamera)
async function toggleFlash() {
  await scanner?.toggleFlash()
  flashOn.value = !!scanner?.isFlashOn()
}
let facing: 'environment' | 'user' = 'environment'
async function switchCamera() {
  facing = facing === 'environment' ? 'user' : 'environment'
  await scanner?.setCamera(facing)
}

// ---- results ----------------------------------------------------------------------------
const result = ref<any>(null)
const card = computed(() => (result.value ? mapScanResult(result.value.result) : null))
// Suspicious guest: they say the 5 hidden digits of their phone, the server checks them.
const hidden = ref('')
const hiddenResult = ref<null | boolean>(null)
const hiddenBusy = ref(false)
async function checkHidden() {
  if (!result.value?.phone_check || hidden.value.length !== 5) return
  hiddenBusy.value = true
  try {
    hiddenResult.value = (await call<{ match: boolean }>('/gate/phone-check', { phone_check: result.value.phone_check, digits: hidden.value })).match
  } catch (e) { err.value = errorMessage(e, t) } finally { hiddenBusy.value = false }
}
watch(hidden, (v) => { hiddenResult.value = null; if (v.length === 5) checkHidden() })
let autoHide: ReturnType<typeof setTimeout> | undefined

function show(r: any) {
  result.value = r
  hidden.value = ''
  hiddenResult.value = null
  const c = mapScanResult(r.result)
  beep(c.sound)
  navigator.vibrate?.(c.vibrate)
  paused.value = true
  clearTimeout(autoHide)
  if (!c.sticky) autoHide = setTimeout(dismiss, 1800)
}
function dismiss() {
  result.value = null
  paused.value = false
  sell.ticket = null
}

async function onScan(raw: string) {
  if (paused.value || !online.value) return
  // Ignore the same code held in front of the camera.
  if (raw === lastValue && Date.now() - lastAt < 3000) return
  lastValue = raw
  lastAt = Date.now()
  paused.value = true
  await submit({ token: extractToken(raw) })
}

const lastWasManual = ref(false)
async function submit(payload: Record<string, any>) {
  err.value = ''
  lastWasManual.value = !payload.token
  try {
    if (session.value!.mode === 'gate') {
      show(await call('/gate/' + (payload.token ? 'scan' : 'manual'), { ...payload, gate_id: gateId.value }))
    } else {
      const r = await call('/seller/scan', payload.token ? payload : { ...payload, event_id: eventId.value })
      if (r.result === 'can_activate') {
        sell.ticket = r.ticket
        sell.amount = r.price / 100
        sell.allowDiscount = r.allow_discount
      }
      show(r)
    }
  } catch (e) {
    if (e instanceof ApiError && e.status === 429) show({ result: 'rate_limited' })
    else { err.value = errorMessage(e, t); paused.value = false }
  }
}

const approving = ref(false)
async function approve() {
  if (!result.value?.scan_session_id) return
  approving.value = true
  try {
    show(await call('/gate/approve', { scan_session_id: result.value.scan_session_id }))
    refreshStats()
  } catch (e) { err.value = errorMessage(e, t) } finally { approving.value = false }
}

// ---- manual entry ------------------------------------------------------------------------
const manualOpen = ref(false)
const manual = reactive({ serial: '', manual_code: '' })
/** Whatever is typed becomes XXXX-XXXX: upper case, dash added after 4 characters. */
function formatCode(e: Event) {
  const raw = (e.target as HTMLInputElement).value.toUpperCase().replace(/[^0-9A-Z]/g, '').slice(0, 8)
  manual.manual_code = raw.length > 4 ? raw.slice(0, 4) + '-' + raw.slice(4) : raw
}
async function submitManual() {
  manualOpen.value = false
  await submit({ serial: Number(manual.serial), manual_code: manual.manual_code })
  manual.serial = ''
  manual.manual_code = ''
}

// ---- seller -----------------------------------------------------------------------------
const sell = reactive<{ ticket: any; phone: string; name: string; method: string; amount: number; allowDiscount: boolean }>({ ticket: null, phone: '', name: '', method: 'cash', amount: 0, allowDiscount: false })
const phoneError = computed(() => (sell.phone && !isValidBdPhone(sell.phone) ? t('checkout.phone_invalid') : ''))
async function activate() {
  if (phoneError.value || !sell.phone) return
  busy.value = true
  try {
    const r = await call('/seller/activate', { ticket_id: sell.ticket.id, buyer_phone: sell.phone || null, buyer_name: sell.name || null, sale_method: sell.method, amount_paisa: Math.round(sell.amount * 100) })
    sell.phone = ''
    sell.name = ''
    sell.ticket = null
    show(r)
    refreshStats()
  } catch (e) { err.value = errorMessage(e, t) } finally { busy.value = false }
}

// ---- counters ----------------------------------------------------------------------------
const stats = ref<any>(null)
async function refreshStats() {
  try {
    stats.value = session.value?.mode === 'gate' ? await call('/gate/stats/' + eventId.value) : await call('/seller/my-sales' + (eventId.value ? '?event_id=' + eventId.value : ''))
  } catch { /* non-critical */ }
}
let statsTimer: ReturnType<typeof setInterval> | undefined
onMounted(() => { statsTimer = setInterval(() => { if (screen.value === 'scan' && online.value) refreshStats() }, 15000) })
onUnmounted(() => clearInterval(statsTimer))

const usedLine = computed(() => {
  const tk = result.value?.ticket
  return tk?.used_at ? t('gate.used_at', { time: formatTime(tk.used_at, locale.value), gate: tk.used_gate || '' }) : ''
})
const soldLine = computed(() => {
  const s = result.value?.ticket?.sold_via
  if (!s) return ''
  return s.type === 'online' ? t('gate.sold_online') : s.type === 'seller' ? t('gate.sold_by', { name: s.name }) : t('verify.sold_organizer')
})
</script>

<template>
  <div class="relative min-h-[100dvh]">
    <!-- Offline: block everything (v1 is online-only). -->
    <div v-if="!online" class="fixed inset-0 z-[60] flex flex-col items-center justify-center gap-4 bg-bad-700 p-6 text-center" role="alert">
      <UiIcon name="wifi" class="size-16" />
      <h1 class="font-display text-2xl font-bold">{{ t('gate.offline_title') }}</h1>
      <p class="max-w-sm">{{ t('gate.offline_text') }}</p>
      <button type="button" class="rounded-xl bg-white px-6 py-3 font-bold text-bad-700" @click="recheck">{{ t('common.retry') }}</button>
    </div>

    <div v-if="screen === 'loading'" class="flex min-h-[100dvh] items-center justify-center"><UiSpinner class="size-8" /></div>

    <!-- Login -->
    <div v-else-if="screen === 'login'" class="mx-auto flex min-h-[100dvh] max-w-sm flex-col justify-center gap-4 bg-white p-6 text-ink">
      <AppLogo />
      <h1 class="font-display text-2xl font-bold">{{ t(mode === 'gate' ? 'gate.title_gate' : 'gate.title_sales') }}</h1>
      <p class="text-sm text-muted">{{ t(mode === 'gate' ? 'gate.login_sub_gate' : 'gate.login_sub_sales') }}</p>
      <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
      <form class="space-y-4" @submit.prevent="doLogin">
        <UiField v-slot="{ id }" :label="t('gate.phone')"><input :id="id" v-model="login.phone" type="tel" inputmode="numeric" class="field-input text-lg" autocomplete="username" required /></UiField>
        <UiField v-slot="{ id }" :label="t('gate.pin')"><input :id="id" v-model="login.password" type="password" class="field-input text-lg" autocomplete="current-password" required /></UiField>
        <UiField v-slot="{ id }" :label="t('gate.device_name')" optional><input :id="id" v-model="login.device_name" class="field-input" maxlength="80" /></UiField>
        <UiButton type="submit" size="lg" block :loading="busy">{{ t('auth.login') }}</UiButton>
      </form>
      <button type="button" class="text-sm font-semibold text-brand-600" @click="setLocale(locale === 'bn' ? 'en' : 'bn')">{{ locale === 'bn' ? 'English' : 'বাংলা' }}</button>
    </div>

    <!-- Select event & gate -->
    <div v-else-if="screen === 'select'" class="mx-auto min-h-[100dvh] max-w-md space-y-4 bg-white p-6 text-ink">
      <div class="flex items-center justify-between"><h1 class="text-xl font-bold">{{ t('gate.choose_event') }}</h1><button type="button" class="text-sm text-muted underline" @click="logout">{{ t('gate.logout') }}</button></div>
      <p class="text-sm text-muted">{{ session?.user.name }}</p>
      <p v-if="!me?.events.length" class="rounded-xl bg-surface p-4">{{ t('gate.no_events') }}</p>
      <div class="space-y-2">
        <label v-for="e in me?.events || []" :key="e.id" class="block cursor-pointer rounded-xl border-2 p-4" :class="eventId === e.id ? 'border-brand-600 bg-brand-50' : 'border-line'">
          <input v-model="eventId" type="radio" :value="e.id" class="sr-only" @change="gateId = e.gates[0]?.id ?? null" />
          <span class="block font-semibold">{{ tx(e, 'title') }}</span><span class="text-sm text-muted">{{ formatEventDate(e.starts_at, locale) }}</span>
        </label>
      </div>
      <div v-if="session?.mode === 'gate' && currentEvent">
        <h2 class="mb-2 font-semibold">{{ t('gate.choose_gate') }}</h2>
        <div class="grid grid-cols-2 gap-2">
          <label v-for="g in currentEvent.gates" :key="g.id" class="cursor-pointer rounded-xl border-2 p-3 text-center font-semibold" :class="gateId === g.id ? 'border-brand-600 bg-brand-50' : 'border-line'"><input v-model="gateId" type="radio" :value="g.id" class="sr-only" />{{ g.name }}</label>
        </div>
      </div>
      <UiButton size="lg" block :disabled="!eventId || (session?.mode === 'gate' && !gateId)" @click="start">{{ t('gate.start') }}</UiButton>
    </div>

    <!-- Scanner -->
    <div v-else class="relative flex min-h-[100dvh] flex-col">
      <header class="z-10 flex items-center gap-2 bg-black/80 px-3 py-2 text-sm">
        <span class="size-2.5 shrink-0 rounded-full" :class="online ? 'bg-verify' : 'bg-bad'" :aria-label="online ? 'online' : 'offline'" />
        <div class="min-w-0 flex-1">
          <p class="truncate font-semibold">{{ tx(currentEvent, 'title') }}</p>
          <p class="truncate text-white/70">{{ session?.mode === 'gate' ? currentGate?.name : t('gate.mode_sell') }}</p>
        </div>
        <p v-if="stats && session?.mode === 'gate'" class="shrink-0 font-bold">{{ t('gate.count', { entered: stats.entered, total: stats.total }) }}</p>
        <p v-else-if="stats" class="shrink-0 font-bold">{{ t('gate.sales_count', { n: stats.count, amount: stats.amount.formatted }) }}</p>
        <button type="button" class="ml-1 rounded px-2 py-1 font-semibold" @click="setLocale(locale === 'bn' ? 'en' : 'bn')">{{ locale === 'bn' ? 'EN' : 'বাং' }}</button>
      </header>

      <div class="relative flex-1 overflow-hidden">
        <video ref="video" class="absolute inset-0 h-full w-full object-cover" muted playsinline />
        <p v-if="cameraError" class="absolute inset-x-4 top-4 rounded-xl bg-white p-4 text-ink">{{ cameraError }}</p>
        <p v-else-if="session?.mode === 'sell' && !result" class="absolute inset-x-4 top-4 rounded-xl bg-black/60 p-3 text-center">{{ t('gate.sell_scan') }}</p>
        <p v-if="err" class="absolute inset-x-4 bottom-4 rounded-xl bg-bad p-3" role="alert">{{ err }}</p>
      </div>

      <nav class="z-10 grid grid-cols-4 gap-1 bg-black/90 p-2 pb-[max(0.5rem,env(safe-area-inset-bottom))] text-xs">
        <button type="button" class="flex flex-col items-center gap-1 rounded-lg p-2 hover:bg-white/10" @click="manualOpen = true"><UiIcon name="keyboard" class="size-6" />{{ t('gate.manual') }}</button>
        <button type="button" class="flex flex-col items-center gap-1 rounded-lg p-2 hover:bg-white/10 disabled:opacity-40" :disabled="!hasFlash" :aria-pressed="flashOn" @click="toggleFlash"><UiIcon name="flash" class="size-6" />{{ t('gate.torch') }}</button>
        <button type="button" class="flex flex-col items-center gap-1 rounded-lg p-2 hover:bg-white/10" @click="switchCamera"><UiIcon name="camera" class="size-6" />{{ t('gate.switch_camera') }}</button>
        <button type="button" class="flex flex-col items-center gap-1 rounded-lg p-2 hover:bg-white/10" @click="changeSelection"><UiIcon name="menu" class="size-6" />{{ t('gate.switch_event') }}</button>
      </nav>

      <!-- Result card -->
      <div v-if="result && card" class="fixed inset-0 z-40 flex flex-col p-5" :class="toneClasses[card.tone]" role="alertdialog" aria-live="assertive" @click.self="card.sticky && !result.scan_session_id && !sell.ticket ? dismiss() : null">
        <p class="flex items-start gap-3 text-4xl font-extrabold leading-tight"><UiIcon :name="card.tone === 'green' ? 'check' : card.tone === 'red' ? 'x' : 'alert'" class="mt-1 size-9 shrink-0" />{{ t(card.titleKey) }}</p>
        <p v-if="result.result === 'already_used' && usedLine" class="mt-2 text-2xl font-bold">{{ usedLine }}</p>
        <p v-if="result.result === 'wrong_event' && result.ticket_event" class="mt-2 text-2xl font-bold">{{ t('gate.ticket_for', { event: locale === 'bn' && result.ticket_event_bn ? result.ticket_event_bn : result.ticket_event }) }}</p>
        <p v-if="lastWasManual && card.titleKey === 'gate.result.invalid'" class="mt-3 text-lg">{{ t('gate.manual_invalid_hint', { event: tx(currentEvent, 'title') }) }}</p>
        <p v-if="result.result === 'suspended' && result.suspend_reason" class="mt-2 text-xl font-bold">{{ result.suspend_reason }}</p>
        <div v-if="result.watch" class="mt-3 rounded-2xl bg-marigold p-3 text-lg font-bold text-night" role="alert"><UiIcon name="alert" class="mr-1.5 inline size-5 align-[-3px]" />{{ t('gate.watch_title') }}: {{ result.watch }}</div>
        <p v-if="result.result === 'wrong_gate' && result.right_gates?.length" class="mt-2 flex items-center gap-2 text-2xl font-bold"><UiIcon name="chevron" class="size-6" />{{ t('gate.go_to', { gates: result.right_gates.map((g: any) => g.name).join(', ') }) }}</p>
        <div v-if="result.ticket" class="mt-4 rounded-2xl bg-black/15 p-4 text-lg">
          <p class="text-3xl font-bold">No. {{ result.ticket.serial_label }}</p>
          <p class="font-semibold">{{ tx(result.ticket.ticket_type, 'name') }}</p>
          <p v-if="soldLine">{{ soldLine }}</p>
          <p v-if="result.ticket.holder_name" class="font-semibold">{{ result.ticket.holder_name }}</p>
          <p v-if="result.ticket.holder_phone_masked" class="font-display text-2xl font-bold tracking-wider">{{ result.ticket.holder_phone_masked }}</p>
        </div>

        <!-- Suspicious guest: check the 5 hidden digits of their phone on the server (§12.3). -->
        <div v-if="result.phone_check && ['valid_pending', 'approved'].includes(result.result)" class="mt-3 text-base">
          <p>{{ t('gate.hidden_tip', { masked: result.ticket?.holder_phone_masked || '' }) }}</p>
          <label class="mt-1 flex flex-wrap items-center gap-2"><span class="sr-only">{{ t('gate.hidden_label') }}</span>
            <input v-model="hidden" inputmode="numeric" maxlength="5" pattern="[0-9]{5}" class="w-44 rounded-lg px-3 py-2 text-center font-display text-xl tracking-[0.2em] text-ink tabular" :placeholder="t('gate.hidden_label')" @input="hidden = hidden.replace(/\D/g, '').slice(0, 5)" />
            <UiSpinner v-if="hiddenBusy" class="size-5" />
            <span v-else-if="hiddenResult === true" class="rounded-lg bg-white px-3 py-1 font-bold text-verify"><UiIcon name="check" class="mr-1 inline size-4 align-[-2px]" />{{ t('gate.hidden_match') }}</span>
            <span v-else-if="hiddenResult === false" class="rounded-lg bg-white px-3 py-1 font-bold text-bad"><UiIcon name="x" class="mr-1 inline size-4 align-[-2px]" />{{ t('gate.hidden_nomatch') }}</span>
          </label>
        </div>

        <!-- Seller sale form -->
        <form v-if="sell.ticket && result.result === 'can_activate'" class="mt-4 space-y-3 rounded-2xl bg-white p-4 text-ink" @submit.prevent="activate">
          <UiField v-slot="{ id, describedby }" :label="t('gate.customer_phone')" :hint="t('gate.customer_phone_hint')" :error="phoneError"><input :id="id" v-model="sell.phone" type="tel" inputmode="numeric" class="field-input" required :aria-describedby="describedby" /></UiField>
          <UiField v-slot="{ id }" :label="t('gate.customer_name')" optional><input :id="id" v-model="sell.name" class="field-input" /></UiField>
          <UiField v-slot="{ id }" :label="t('gate.sale_method')"><select :id="id" v-model="sell.method" class="field-input"><option v-for="m in ['cash', 'bkash', 'nagad', 'card', 'other']" :key="m" :value="m">{{ t('gate.method.' + m) }}</option></select></UiField>
          <UiField v-slot="{ id }" :label="t('gate.amount')"><input :id="id" v-model.number="sell.amount" type="number" min="0" class="field-input" :readonly="!sell.allowDiscount" /></UiField>
          <UiButton type="submit" size="lg" block :loading="busy" :disabled="!sell.phone || !!phoneError">{{ t('gate.activate') }}</UiButton>
        </form>

        <div class="mt-auto space-y-2 pt-4">
          <p v-if="result.ticket?.sold_via?.type === 'seller'" class="rounded-xl bg-black/15 px-3 py-2 text-base">{{ t('gate.sold_by_phone', { name: result.ticket.sold_via.name || '', phone: result.ticket.sold_via.phone || '—' }) }}</p>
          <button v-if="result.result === 'valid_pending'" type="button" class="w-full rounded-2xl bg-white py-6 text-3xl font-extrabold text-verify shadow-lg disabled:opacity-60" :disabled="approving" @click="approve">{{ t('gate.approve') }}</button>
          <button type="button" class="w-full rounded-2xl border-2 border-current py-4 text-lg font-bold" @click="dismiss">{{ result.result === 'valid_pending' || sell.ticket ? t('common.cancel') : t('gate.tap_to_continue') }}</button>
        </div>
      </div>

      <UiModal :open="manualOpen" :title="t('gate.manual')" @close="manualOpen = false">
        <form class="space-y-3 text-ink" @submit.prevent="submitManual">
          <p class="rounded-xl bg-surface px-3 py-2 text-sm"><span class="font-semibold">{{ tx(currentEvent, 'title') }}</span><span v-if="session?.mode === 'gate' && currentGate" class="text-muted"> • {{ currentGate.name }}</span></p>
          <UiField v-slot="{ id }" :label="t('gate.serial')"><input :id="id" v-model="manual.serial" type="number" inputmode="numeric" min="1" class="field-input text-lg" required /></UiField>
          <UiField v-slot="{ id }" :label="t('gate.manual_code')"><input :id="id" :value="manual.manual_code" class="field-input text-lg uppercase tracking-widest" maxlength="9" autocapitalize="characters" autocomplete="off" spellcheck="false" placeholder="XXXX-XXXX" required @input="formatCode" /></UiField>
          <UiButton type="submit" size="lg" block>{{ t('gate.check') }}</UiButton>
        </form>
      </UiModal>
    </div>
  </div>
</template>
