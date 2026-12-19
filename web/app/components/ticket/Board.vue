<script setup lang="ts">
/**
 * Ticket board: every ticket of one event, one by one. Online / offline tabs, 200 per page, one search
 * box (ticket no., order code, phone or name), status filter, and per-ticket actions. Shared by the
 * organizer panel and the admin panel (admins act through X-Organization-Id).
 */
const props = defineProps<{ eventId: string; initialQuery?: string }>()
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const { withConfirm } = usePasswordConfirm()

type Channel = 'online' | 'offline'
const channel = ref<Channel>('offline')
const q = ref(props.initialQuery || '')
const status = ref('')
const page = ref(1)
const data = ref<any>(null)
const loading = ref(false)
const err = ref('')
const ok = ref('')
const base = computed(() => `/organizer/events/${props.eventId}`)

async function load() {
  loading.value = true
  err.value = ''
  try {
    data.value = await api(base.value + '/board', { query: { channel: channel.value, q: q.value || undefined, status: status.value || undefined, page: page.value } })
  } catch (e) { err.value = errorMessage(e, t) } finally { loading.value = false }
}
onMounted(load)
watch([channel, status], () => { page.value = 1; selected.value = []; load() })
watch(() => props.eventId, () => { page.value = 1; selected.value = []; sel.value = null; load() })
let searchTimer: ReturnType<typeof setTimeout> | undefined
watch(q, () => { clearTimeout(searchTimer); searchTimer = setTimeout(() => { page.value = 1; load() }, 300) })

const statusFilters = computed(() => channel.value === 'online'
  ? ['', 'available', 'reserved', 'active', 'used', 'suspended', 'void', 'watched']
  : ['', 'inactive', 'active', 'used', 'suspended', 'void', 'watched'])
const count = (s: string) => (s ? data.value?.counts?.[s] ?? 0 : data.value?.tabs?.[channel.value] ?? 0)

const statusTone: Record<string, string> = {
  available: 'bg-paper text-muted ring-line', reserved: 'bg-marigold/15 text-warn ring-marigold/40',
  inactive: 'bg-warn-50 text-warn ring-warn/30', active: 'bg-verify-50 text-verify ring-verify/30',
  used: 'bg-night/5 text-night ring-night/15', void: 'bg-surface text-muted ring-line', suspended: 'bg-bad-50 text-bad ring-bad/30',
}
const statusLabel = (s: string) => t('board.status.' + s)

// ---- selection + PDF ------------------------------------------------------------------
const selected = ref<string[]>([])
const printable = (tk: any) => ['inactive', 'active'].includes(tk.status)
function toggle(id: string) {
  selected.value = selected.value.includes(id) ? selected.value.filter((x) => x !== id) : selected.value.length < 100 ? [...selected.value, id] : selected.value
}
async function downloadPdf(ids: string[]) {
  err.value = ''
  try {
    const r = await withConfirm(() => api<{ url: string }>(base.value + '/board-pdf', { method: 'POST', body: { ticket_ids: ids } }))
    window.open(r.url, '_blank', 'noopener')
  } catch (e) { err.value = errorMessage(e, t) }
}

// ---- detail drawer ---------------------------------------------------------------------
const sel = ref<any>(null)
const pane = ref<'' | 'issue' | 'holder' | 'suspend' | 'watch'>('')
const busy = ref(false)
async function open(tk: any) {
  ok.value = ''
  err.value = ''
  pane.value = ''
  try { sel.value = (await api(base.value + '/board/' + tk.id)).data } catch (e) { err.value = errorMessage(e, t) }
}
async function act(path: string, body: Record<string, any>, done: string, confirm = false) {
  busy.value = true
  err.value = ''
  try {
    const call = () => api(base.value + '/board/' + sel.value.id + '/' + path, { method: 'POST', body })
    sel.value = (confirm ? await withConfirm(call) : await call()).data
    ok.value = done
    pane.value = ''
    load()
  } catch (e) { err.value = errorMessage(e, t) } finally { busy.value = false }
}
const issue = reactive({ payment_status: 'paid', note: '', customer_name: '', customer_phone: '', customer_email: '', seller_phone: '', sale_method: 'cash', amount: '' })
const issueReady = computed(() => issue.note.trim().length >= 5 && (issue.customer_phone || issue.seller_phone))
function startIssue() {
  Object.assign(issue, { payment_status: 'paid', note: '', customer_name: sel.value.holder_name || '', customer_phone: '', customer_email: '', seller_phone: '', sale_method: 'cash', amount: '' })
  pane.value = 'issue'
}
const doIssue = () => act('issue', {
  payment_status: issue.payment_status, note: issue.note, customer_name: issue.customer_name || null, customer_phone: issue.customer_phone || null,
  customer_email: issue.customer_email || null, seller_phone: issue.seller_phone || null, sale_method: issue.sale_method,
  amount_paisa: issue.amount === '' ? null : Math.round(Number(issue.amount) * 100),
}, t('board.issued'), true)
const holder = reactive({ name: '', phone: '', email: '' })
function startHolder() { Object.assign(holder, { name: sel.value.holder_name || '', phone: '', email: '' }); pane.value = 'holder' }
const doHolder = () => act('holder', { name: holder.name || null, phone: holder.phone || null, email: holder.email || null }, t('org.saved'))
const reason = ref('')
const doSuspend = () => act('suspend', { reason: reason.value }, t('board.suspended_ok'), true)
const doUnsuspend = () => act('unsuspend', {}, t('board.restored_ok'), true)
const watchNote = ref('')
const doWatch = (clear = false) => act('watch', { note: clear ? null : watchNote.value }, clear ? t('board.unwatched') : t('board.watched_ok'))
</script>

<template>
  <section class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="inline-flex rounded-xl bg-white p-1 ring-1 ring-line" role="tablist">
        <button v-for="c in (['offline', 'online'] as Channel[])" :key="c" type="button" role="tab" :aria-selected="channel === c" class="rounded-lg px-4 py-2 text-[15px] font-semibold transition" :class="channel === c ? 'bg-night text-white' : 'text-muted hover:text-ink'" @click="channel = c">
          {{ t('board.tab.' + c) }} <span class="tabular ml-1 text-xs opacity-70">{{ data?.tabs?.[c] ?? '' }}</span>
        </button>
      </div>
      <div class="flex flex-wrap items-center gap-2">
        <UiButton v-if="selected.length" size="sm" variant="dark" @click="downloadPdf(selected)"><UiIcon name="download" class="size-4" />{{ t('board.pdf_selected', { n: selected.length }) }}</UiButton>
        <UiButton v-if="selected.length" size="sm" variant="ghost" @click="selected = []">{{ t('board.clear') }}</UiButton>
      </div>
    </div>

    <div class="flex flex-wrap items-end gap-3">
      <UiField v-slot="{ id }" :label="t('board.search')" class="min-w-64 flex-1">
        <input :id="id" v-model.trim="q" type="search" class="field-input" :placeholder="t('board.search_ph')" autocomplete="off" />
      </UiField>
    </div>
    <div class="flex flex-wrap gap-1.5" role="group" :aria-label="t('common.status')">
      <button v-for="s in statusFilters" :key="s" type="button" class="rounded-full px-3 py-1 text-sm font-semibold ring-1 transition" :class="status === s ? 'bg-night text-white ring-night' : 'bg-white text-ink ring-line hover:ring-night/40'" :aria-pressed="status === s" @click="status = s">
        {{ s ? statusLabel(s) : t('board.all') }} <span class="tabular text-xs opacity-70">{{ count(s) }}</span>
      </button>
    </div>

    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <UiAlert v-if="ok" tone="success">{{ ok }}</UiAlert>

    <div class="relative">
      <div v-if="loading && !data" class="grid place-items-center py-16"><UiSpinner class="size-7" /></div>
      <p v-else-if="data && !data.data.length" class="rounded-2xl bg-white p-8 text-center text-muted ring-1 ring-line">{{ q ? t('board.no_match') : t('board.empty') }}</p>
      <ul v-else class="space-y-2" :class="loading && 'opacity-60'">
        <li v-for="tk in data?.data || []" :key="tk.id" class="group flex items-stretch overflow-hidden rounded-2xl bg-white ring-1 ring-line transition hover:ring-night/30">
          <label v-if="printable(tk)" class="flex shrink-0 cursor-pointer items-center pl-4 pr-3" :title="t('board.select')">
            <input type="checkbox" class="size-4" :checked="selected.includes(tk.id)" :aria-label="t('board.select_n', { n: tk.serial })" @change="toggle(tk.id)" />
          </label>
          <span v-else class="w-[44px] shrink-0" />
          <button type="button" class="flex min-w-0 flex-1 flex-wrap items-center gap-x-5 gap-y-1 py-3 pr-4 text-left" @click="open(tk)">
            <span class="font-display tabular w-16 shrink-0 text-xl font-bold text-night">{{ tk.serial }}</span>
            <span class="flex min-w-28 items-center gap-2 text-sm font-semibold text-ink"><span class="size-2.5 shrink-0 rounded-full" :style="{ background: tk.ticket_type.color || 'var(--color-night)' }" aria-hidden="true" />{{ tx(tk.ticket_type, 'name') }}</span>
            <span class="shrink-0 rounded-full px-2.5 py-0.5 text-xs font-bold ring-1" :class="statusTone[tk.status]">{{ statusLabel(tk.status) }}</span>
            <span class="min-w-0 basis-full text-sm sm:basis-auto sm:flex-1">
              <span v-if="tk.holder_name || tk.holder_phone_masked" class="block truncate font-semibold text-night">{{ tk.holder_name || '—' }}</span>
              <span v-else class="block text-muted">{{ t('board.blank') }}</span>
              <span class="tabular block truncate text-xs text-muted">{{ [tk.holder_phone_masked, tk.holder_email_masked].filter(Boolean).join('  ') }}</span>
            </span>
            <span class="hidden w-28 shrink-0 text-xs text-muted sm:block">
              <span v-if="tk.order_code" class="font-display tabular block font-bold text-night">{{ tk.order_code }}</span>
              <span v-if="tk.seller" class="block truncate">{{ tk.seller }}</span>
            </span>
            <UiIcon v-if="tk.watch_note" name="eye" class="size-4 shrink-0 text-warn" :aria-label="t('board.watched')" />
          </button>
        </li>
      </ul>
    </div>

    <div v-if="data && data.meta.last_page > 1" class="flex items-center justify-between text-sm">
      <UiButton size="sm" variant="secondary" :disabled="page <= 1" @click="page--; load()">{{ t('common.previous') }}</UiButton>
      <span class="text-muted">{{ t('common.page_of', { page: data.meta.page, last: data.meta.last_page }) }}</span>
      <UiButton size="sm" variant="secondary" :disabled="page >= data.meta.last_page" @click="page++; load()">{{ t('common.next') }}</UiButton>
    </div>

    <!-- Ticket detail -->
    <UiModal :open="!!sel" :title="sel ? t('board.ticket_no', { n: sel.serial }) : ''" @close="sel = null">
      <div v-if="sel" class="space-y-5">
        <div class="flex flex-wrap items-center gap-2">
          <span class="rounded-full px-2.5 py-0.5 text-xs font-bold ring-1" :class="statusTone[sel.status]">{{ statusLabel(sel.status) }}</span>
          <span class="text-sm font-semibold">{{ tx(sel.ticket_type, 'name') }}</span>
          <span class="text-sm text-muted">{{ t('board.' + sel.channel) }} · {{ sel.price.formatted }}</span>
        </div>
        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm">
          <div><dt class="text-xs text-muted">{{ t('board.customer') }}</dt><dd class="font-semibold">{{ sel.holder_name || '—' }}<span class="tabular block font-normal">{{ sel.holder_phone_masked }}</span><span class="block break-all text-xs font-normal text-muted">{{ sel.holder_email_masked }}</span></dd></div>
          <div v-if="sel.manual_code"><dt class="text-xs text-muted">{{ t('ticket.manual_code') }}</dt><dd class="font-display tabular text-base font-bold tracking-wider">{{ sel.manual_code }}</dd></div>
          <div v-if="sel.order_code"><dt class="text-xs text-muted">{{ t('ticket.order') }}</dt><dd class="font-display tabular font-bold">{{ sel.order_code }}</dd></div>
          <div v-if="sel.seller"><dt class="text-xs text-muted">{{ t('board.seller') }}</dt><dd>{{ sel.seller }}</dd></div>
          <div v-if="sel.payment_status"><dt class="text-xs text-muted">{{ t('board.payment') }}</dt><dd>{{ t('board.pay.' + sel.payment_status) }}<span v-if="sel.amount"> · {{ sel.amount.formatted }}</span></dd></div>
          <div v-if="sel.activated_at"><dt class="text-xs text-muted">{{ t('board.issued_at') }}</dt><dd>{{ formatEventDate(sel.activated_at, locale) }}<span v-if="sel.activated_by" class="block text-xs text-muted">{{ sel.activated_by }}</span></dd></div>
          <div v-if="sel.used_at"><dt class="text-xs text-muted">{{ t('board.used') }}</dt><dd>{{ formatEventDate(sel.used_at, locale) }}<span class="block text-xs text-muted">{{ sel.used_gate }}</span></dd></div>
        </dl>
        <p v-if="sel.issue_note" class="rounded-xl bg-paper px-3 py-2 text-sm"><span class="font-semibold">{{ t('board.note') }}:</span> {{ sel.issue_note }}</p>
        <p v-if="sel.suspend_reason" class="rounded-xl bg-bad-50 px-3 py-2 text-sm text-bad-700"><span class="font-semibold">{{ t('board.suspended_because') }}:</span> {{ sel.suspend_reason }}<span v-if="sel.suspended_by" class="block text-xs">{{ sel.suspended_by }}, {{ formatEventDate(sel.suspended_at, locale) }}</span></p>
        <p v-if="sel.watch_note" class="rounded-xl bg-marigold/15 px-3 py-2 text-sm text-warn"><span class="font-semibold">{{ t('board.watched') }}:</span> {{ sel.watch_note }}</p>

        <div v-if="!pane" class="flex flex-wrap gap-2 border-t border-line pt-4">
          <UiButton v-if="sel.channel === 'offline' && sel.status === 'inactive'" size="sm" @click="startIssue"><UiIcon name="check" class="size-4" />{{ t('board.issue') }}</UiButton>
          <UiButton v-if="sel.channel === 'offline' && ['inactive', 'active'].includes(sel.status) && !sel.used_at" size="sm" variant="secondary" @click="startHolder">{{ t('board.edit_holder') }}</UiButton>
          <UiButton v-if="['inactive', 'active'].includes(sel.status)" size="sm" variant="secondary" @click="downloadPdf([sel.id])"><UiIcon name="download" class="size-4" />PDF</UiButton>
          <UiButton v-if="['inactive', 'active'].includes(sel.status)" size="sm" variant="secondary" @click="reason = ''; pane = 'suspend'"><UiIcon name="ban" class="size-4" />{{ t('board.suspend') }}</UiButton>
          <UiButton v-if="sel.status === 'suspended'" size="sm" :loading="busy" @click="doUnsuspend">{{ t('board.restore') }}</UiButton>
          <UiButton size="sm" variant="ghost" @click="watchNote = sel.watch_note || ''; pane = 'watch'"><UiIcon name="eye" class="size-4" />{{ sel.watch_note ? t('board.edit_watch') : t('board.watch') }}</UiButton>
        </div>

        <!-- Issue -->
        <form v-if="pane === 'issue'" class="grid gap-3 border-t border-line pt-4 sm:grid-cols-2" @submit.prevent="doIssue">
          <p class="text-sm text-muted sm:col-span-2">{{ t('board.issue_help') }}</p>
          <UiField v-slot="{ id }" :label="t('board.payment')">
            <select :id="id" v-model="issue.payment_status" class="field-input"><option v-for="p in ['paid', 'complimentary', 'unpaid']" :key="p" :value="p">{{ t('board.pay.' + p) }}</option></select>
          </UiField>
          <UiField v-if="issue.payment_status !== 'complimentary'" v-slot="{ id }" :label="t('gate.sale_method')">
            <select :id="id" v-model="issue.sale_method" class="field-input"><option v-for="m in ['cash', 'bkash', 'nagad', 'card', 'other']" :key="m" :value="m">{{ t('gate.method.' + m) }}</option></select>
          </UiField>
          <UiField v-slot="{ id, describedby }" :label="t('board.note')" :hint="t('board.note_hint')" class="sm:col-span-2"><input :id="id" v-model="issue.note" class="field-input" minlength="5" maxlength="500" required :aria-describedby="describedby" /></UiField>
          <UiField v-slot="{ id }" :label="t('gate.customer_name')" optional><input :id="id" v-model="issue.customer_name" class="field-input" maxlength="120" /></UiField>
          <UiField v-slot="{ id }" :label="t('gate.customer_phone')" optional><input :id="id" v-model="issue.customer_phone" type="tel" inputmode="numeric" class="field-input" placeholder="01XXXXXXXXX" /></UiField>
          <UiField v-slot="{ id }" :label="t('board.seller_phone')" optional><input :id="id" v-model="issue.seller_phone" type="tel" inputmode="numeric" class="field-input" placeholder="01XXXXXXXXX" /></UiField>
          <UiField v-slot="{ id }" :label="t('checkout.email')" optional><input :id="id" v-model="issue.customer_email" type="email" class="field-input" /></UiField>
          <UiField v-if="issue.payment_status !== 'complimentary'" v-slot="{ id }" :label="t('board.amount')" :hint="t('board.amount_hint', { price: sel.price.formatted })" optional><input :id="id" v-model="issue.amount" type="number" min="0" class="field-input" /></UiField>
          <p v-if="!issue.customer_phone && !issue.seller_phone" class="text-sm text-bad sm:col-span-2">{{ t('board.phone_required') }}</p>
          <div class="flex gap-2 sm:col-span-2">
            <UiButton type="submit" :loading="busy" :disabled="!issueReady">{{ t('board.issue_confirm') }}</UiButton>
            <UiButton variant="ghost" @click="pane = ''">{{ t('common.cancel') }}</UiButton>
          </div>
        </form>

        <!-- Holder -->
        <form v-if="pane === 'holder'" class="grid gap-3 border-t border-line pt-4 sm:grid-cols-2" @submit.prevent="doHolder">
          <p class="text-sm text-muted sm:col-span-2">{{ t('board.holder_help') }}</p>
          <UiField v-slot="{ id }" :label="t('gate.customer_name')" optional><input :id="id" v-model="holder.name" class="field-input" maxlength="120" /></UiField>
          <UiField v-slot="{ id }" :label="t('gate.customer_phone')" optional><input :id="id" v-model="holder.phone" type="tel" inputmode="numeric" class="field-input" placeholder="01XXXXXXXXX" /></UiField>
          <UiField v-slot="{ id }" :label="t('checkout.email')" optional class="sm:col-span-2"><input :id="id" v-model="holder.email" type="email" class="field-input" /></UiField>
          <div class="flex gap-2 sm:col-span-2"><UiButton type="submit" :loading="busy">{{ t('common.save') }}</UiButton><UiButton variant="ghost" @click="pane = ''">{{ t('common.cancel') }}</UiButton></div>
        </form>

        <!-- Suspend -->
        <form v-if="pane === 'suspend'" class="space-y-3 border-t border-line pt-4" @submit.prevent="doSuspend">
          <p class="text-sm text-muted">{{ t('board.suspend_help') }}</p>
          <UiField v-slot="{ id }" :label="t('board.reason')"><input :id="id" v-model="reason" class="field-input" minlength="5" maxlength="255" required :placeholder="t('board.reason_ph')" /></UiField>
          <div class="flex gap-2"><UiButton type="submit" variant="danger" :loading="busy" :disabled="reason.trim().length < 5">{{ t('board.suspend') }}</UiButton><UiButton variant="ghost" @click="pane = ''">{{ t('common.cancel') }}</UiButton></div>
        </form>

        <!-- Watch -->
        <form v-if="pane === 'watch'" class="space-y-3 border-t border-line pt-4" @submit.prevent="doWatch(false)">
          <p class="text-sm text-muted">{{ t('board.watch_help') }}</p>
          <UiField v-slot="{ id }" :label="t('board.watch_note')"><input :id="id" v-model="watchNote" class="field-input" minlength="3" maxlength="255" required :placeholder="t('board.watch_ph')" /></UiField>
          <div class="flex flex-wrap gap-2">
            <UiButton type="submit" :loading="busy" :disabled="watchNote.trim().length < 3">{{ t('common.save') }}</UiButton>
            <UiButton v-if="sel.watch_note" variant="secondary" :loading="busy" @click="doWatch(true)">{{ t('board.unwatch') }}</UiButton>
            <UiButton variant="ghost" @click="pane = ''">{{ t('common.cancel') }}</UiButton>
          </div>
        </form>
      </div>
    </UiModal>
  </section>
</template>
