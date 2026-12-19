<script setup lang="ts">
definePageMeta({ layout: 'panel', middleware: 'organizer' })
const route = useRoute()
const router = useRouter()
const id = String(route.params.id)
const { t } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const event = ref<any>(null)
const err = ref('')
const tabs = ['details', 'tickets', 'generate', 'manage', 'staff', 'live', 'orders', 'reports', 'promos'] as const
type Tab = (typeof tabs)[number]
const tab = computed<Tab>({
  get: () => (tabs.includes(route.query.tab as Tab) ? (route.query.tab as Tab) : 'details'),
  set: (v) => router.replace({ query: { ...route.query, tab: v } }),
})

async function load() {
  try { event.value = (await api('/organizer/events/' + id)).data } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)

const submitting = ref(false)
const msg = ref('')
async function submit() {
  submitting.value = true
  msg.value = ''
  err.value = ''
  try {
    const r = await api('/organizer/events/' + id + '/submit', { method: 'POST' })
    msg.value = t('org.status.' + r.data.status)
    load()
  } catch (e) { err.value = errorMessage(e, t) } finally { submitting.value = false }
}
async function setStatus(status: string) {
  err.value = ''
  try { await api('/organizer/events/' + id + '/status', { method: 'POST', body: { status } }); load() } catch (e) { err.value = errorMessage(e, t) }
}
async function uploadImage(kind: 'cover' | 'og' | 'gallery', ev: Event) {
  const f = (ev.target as HTMLInputElement).files?.[0]
  if (!f) return
  if (f.size > 5 * 1024 * 1024) { err.value = t('org.file_too_big'); return }
  const fd = new FormData()
  fd.append('file', f)
  fd.append('kind', kind)
  try { await api('/organizer/events/' + id + '/image', { method: 'POST', body: fd }); load() } catch (e) { err.value = errorMessage(e, t) }
}
</script>

<template>
  <div>
    <NuxtLink :to="localePath('/organizer/events')" class="text-sm text-brand-600 hover:underline">← {{ t('org.events') }}</NuxtLink>
    <UiAlert v-if="err" tone="error" class="mt-3">{{ err }}</UiAlert>
    <UiAlert v-if="msg" tone="success" class="mt-3">{{ msg }}</UiAlert>
    <div v-if="!event && !err" class="mt-6"><UiSpinner class="size-6" /></div>
    <template v-if="event">
      <div class="mt-2 flex flex-wrap items-start justify-between gap-3">
        <div>
          <h1 class="font-display text-2xl font-bold text-night">{{ tx(event, 'title') }}</h1>
          <p class="text-sm text-muted"><UiBadge>{{ t('org.status.' + event.status) }}</UiBadge> • {{ formatEventDate(event.starts_at, $i18n.locale) }} • {{ t('org.f.capacity') }} {{ event.capacity }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
          <UiButton v-if="['published', 'sales_paused', 'completed', 'postponed', 'cancelled'].includes(event.status)" variant="secondary" :to="localePath('/events/' + event.slug)">{{ t('org.view_public') }}</UiButton>
          <UiButton v-if="['draft', 'pending_review'].includes(event.status)" :loading="submitting" @click="submit">{{ t('org.submit') }}</UiButton>
          <UiButton v-if="event.status === 'published'" variant="secondary" @click="setStatus('sales_paused')">{{ t('org.pause_sales') }}</UiButton>
          <UiButton v-if="event.status === 'sales_paused'" variant="secondary" @click="setStatus('published')">{{ t('org.resume_sales') }}</UiButton>
        </div>
      </div>
      <UiAlert v-if="event.allocation_errors?.length" tone="warning" class="mt-3">{{ event.allocation_errors[0] }}</UiAlert>

      <div class="mt-5 overflow-x-auto border-b border-line" role="tablist">
        <div class="flex min-w-max gap-1">
          <button v-for="k in tabs" :key="k" type="button" role="tab" :aria-selected="tab === k" class="border-b-2 px-3 py-2 text-sm font-semibold" :class="tab === k ? 'border-brand-600 text-brand-700' : 'border-transparent text-muted hover:text-ink'" @click="tab = k">{{ t('org.tab.' + k) }}</button>
        </div>
      </div>

      <div class="mt-5" role="tabpanel">
        <div v-if="tab === 'details'" class="max-w-4xl space-y-6">
          <section class="grid gap-4 rounded-xl border border-line bg-white p-5 sm:grid-cols-2">
            <h2 class="text-lg font-semibold sm:col-span-2">{{ t('org.images') }}</h2>
            <div class="text-sm">
              <img v-if="event.cover_image" :src="event.cover_image" alt="" class="mb-2 aspect-video w-full rounded-lg object-cover" />
              <ImageUpload :endpoint="'/organizer/events/' + id + '/image'" :extra="{ kind: 'cover' }" :label="t('org.cover')" :max-size="1920" @uploaded="load" /></div>
            <div class="text-sm">
              <img v-if="event.og_image" :src="event.og_image" alt="" class="mb-2 aspect-[1200/630] w-full rounded-lg object-cover" />
              <ImageUpload :endpoint="'/organizer/events/' + id + '/image'" :extra="{ kind: 'og' }" :label="t('org.og_image')" :max-size="1200" @uploaded="load" /></div>
          </section>
          <OrgEventForm :event="event" @saved="load" />
        </div>
        <OrgTicketTypes v-else-if="tab === 'tickets'" :event="event" @changed="load" />
        <OrgGenerate v-else-if="tab === 'generate'" :event="event" @changed="load" />
        <OrgManage v-else-if="tab === 'manage'" :event="event" @changed="load" />
        <OrgStaff v-else-if="tab === 'staff'" :event="event" @changed="load" />
        <OrgLive v-else-if="tab === 'live'" :event="event" />
        <OrgOrders v-else-if="tab === 'orders'" :event="event" />
        <OrgReports v-else-if="tab === 'reports'" :event="event" />
        <OrgPromos v-else-if="tab === 'promos'" :event="event" />
      </div>
    </template>
  </div>
</template>
