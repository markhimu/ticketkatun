<script setup lang="ts">
/** Generate tickets + printable PDF batches with signed, expiring downloads (§9). */
const props = defineProps<{ event: any }>()
const emit = defineEmits<{ changed: [] }>()
const { t, locale } = useI18n()
const { withConfirm } = usePasswordConfirm()
const route = useRoute()
const plan = ref<any>(null)
const batches = ref<any[]>([])
const err = ref('')
const ok = ref('')
const busy = ref(false)
const serialOrder = ref(props.event.settings?.serial_order || 'online_first')
let poll: ReturnType<typeof setTimeout> | undefined

async function load() {
  try {
    const [p, b] = await Promise.all([api(`/organizer/events/${props.event.id}/generation-plan`), api(`/organizer/events/${props.event.id}/batches`)])
    plan.value = p
    batches.value = b.data
    clearTimeout(poll)
    if (batches.value.some((x) => x.status === 'queued' || x.status === 'generating')) poll = setTimeout(load, 4000)
  } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
onUnmounted(() => clearTimeout(poll))
const toCreate = computed(() => (plan.value?.plan || []).reduce((s: number, p: any) => s + p.count, 0))

async function generate() {
  busy.value = true
  err.value = ''
  ok.value = ''
  try {
    const r = await api(`/organizer/events/${props.event.id}/generate`, { method: 'POST', body: { serial_order: serialOrder.value } })
    ok.value = t('org.generated', { n: r.data.created })
    emit('changed')
    load()
  } catch (e) { err.value = errorMessage(e, t) } finally { busy.value = false }
}
async function download(b: any) {
  err.value = ''
  try {
    const r = await withConfirm(() => api(`/organizer/events/${props.event.id}/batches/${b.id}/download-url`, { method: 'POST' }))
    window.location.href = r.url
    setTimeout(load, 3000)
  } catch (e) { err.value = errorMessage(e, t) }
}
async function rerender(b: any) {
  try { await api(`/organizer/events/${props.event.id}/batches/${b.id}/rerender`, { method: 'POST' }); load() } catch (e) { err.value = errorMessage(e, t) }
}
const tone = (s: string) => (({ ready: 'green', failed: 'red', generating: 'blue', queued: 'gray' } as Record<string, any>)[s])
</script>

<template>
  <div class="space-y-6">
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <UiAlert v-if="ok" tone="success">{{ ok }}</UiAlert>
    <section class="rounded-xl border border-line bg-white p-5">
      <h2 class="text-lg font-semibold">{{ t('org.gen.title') }}</h2>
      <p class="mt-1 text-sm text-muted">{{ t('org.gen.text') }}</p>
      <UiAlert v-if="plan?.errors?.length" tone="warning" class="mt-3">{{ plan.errors[0] }}</UiAlert>
      <table v-if="plan" class="tbl mt-3">
        <thead><tr><th>{{ t('verify.type') }}</th><th>{{ t('org.channel') }}</th><th>{{ t('org.gen.to_create') }}</th></tr></thead>
        <tbody><tr v-for="(p, i) in plan.plan" :key="i"><td>{{ p.name_en }}</td><td>{{ t('org.' + p.channel) }}</td><td>{{ p.count }}</td></tr></tbody>
      </table>
      <fieldset v-if="!event.tickets_generated_at" class="mt-4">
        <legend class="field-label">{{ t('org.gen.serial_order') }}</legend>
        <label class="mr-4 text-sm"><input v-model="serialOrder" type="radio" value="online_first" /> {{ t('org.gen.online_first') }}</label>
        <label class="text-sm"><input v-model="serialOrder" type="radio" value="offline_first" /> {{ t('org.gen.offline_first') }}</label>
      </fieldset>
      <UiButton class="mt-4" :loading="busy" :disabled="!toCreate || plan?.errors?.length > 0" @click="generate">{{ t('org.gen.generate', { n: toCreate }) }}</UiButton>
    </section>

    <section class="rounded-xl border border-line bg-white p-5">
      <h2 class="text-lg font-semibold">{{ t('org.gen.batches') }}</h2>
      <p class="mt-1 text-sm text-muted">{{ t('org.gen.batches_text') }}</p>
      <div class="mt-3 overflow-x-auto">
        <table class="tbl">
          <thead><tr><th>#</th><th>{{ t('verify.serial') }}</th><th>{{ t('org.count') }}</th><th>{{ t('org.s.print_layout') }}</th><th>{{ t('common.status') }}</th><th>{{ t('org.gen.downloads') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
          <tbody>
            <tr v-for="b in batches" :key="b.id">
              <td>{{ b.id }}</td>
              <td>{{ b.serial_from }}–{{ b.serial_to }}</td>
              <td>{{ b.count }}</td>
              <td>{{ t('org.s.layout_' + b.layout) }}</td>
              <td><UiBadge :tone="tone(b.status)">{{ t('org.gen.status.' + b.status) }}</UiBadge><p v-if="b.error" class="text-xs text-bad">{{ b.error }}</p></td>
              <td>{{ b.downloaded_count }}<span v-if="b.last_downloaded_at" class="block text-xs text-muted">{{ formatEventDate(b.last_downloaded_at, locale) }}</span></td>
              <td class="whitespace-nowrap">
                <UiButton size="sm" :disabled="b.status !== 'ready'" @click="download(b)"><UiIcon name="download" class="size-4" />ZIP</UiButton>
                <UiButton size="sm" variant="ghost" @click="rerender(b)">{{ t('org.gen.rerender') }}</UiButton>
              </td>
            </tr>
            <tr v-if="!batches.length"><td colspan="7" class="text-muted">{{ t('common.empty') }}</td></tr>
          </tbody>
        </table>
      </div>
    </section>

    <section v-if="event.tickets_generated_at || batches.length" class="rounded-xl border border-line bg-white p-5">
      <h2 class="text-lg font-semibold">{{ t('board.title') }}</h2>
      <p class="mt-1 mb-4 text-sm text-muted">{{ t('board.text') }}</p>
      <TicketBoard :event-id="event.id" :initial-query="route.query.tq ? String(route.query.tq) : ''" />
    </section>
  </div>
</template>
