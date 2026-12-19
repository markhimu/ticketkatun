<script setup lang="ts">
/** Event basics, venue, settings (§7.3) and SEO. Used by "new event" and the Details tab. */
const props = defineProps<{ event?: Record<string, any> | null }>()
const emit = defineEmits<{ saved: [id: string] }>()
const { t } = useI18n()
const { tx } = useLocaleText()

// datetime-local inputs are entered in Dhaka time (UTC+6, no DST).
function toLocal(iso?: string | null) {
  if (!iso) return ''
  return new Date(new Date(iso).getTime() + 6 * 3600 * 1000).toISOString().slice(0, 16)
}
const fromLocal = (v: string) => (v ? v + ':00+06:00' : null)

const e = props.event || {}
const form = reactive({
  title_bn: e.title_bn || '', title_en: e.title_en || '', category_id: e.category_id || '', city_id: e.city_id || '', venue_id: e.venue_id || '',
  starts_at: toLocal(e.starts_at), ends_at: toLocal(e.ends_at), doors_open_at: toLocal(e.doors_open_at), sales_start_at: toLocal(e.sales_start_at), sales_end_at: toLocal(e.sales_end_at), capacity: e.capacity || 500,
  summary_bn: e.summary_bn || '', summary_en: e.summary_en || '', description_bn: e.description_bn || '', description_en: e.description_en || '',
  lineup: (e.lineup || []).join(', '), terms_bn: e.terms_bn || '', terms_en: e.terms_en || '', age_limit: e.age_limit ?? '', visibility: e.visibility || 'public',
  seo_title: e.seo_title || '', seo_description: e.seo_description || '',
  settings: {
    require_approve_tap: true, show_buyer_phone_on_verify: true, show_seller_phone_on_verify: true, print_layout: '2_per_a4',
    allow_manager_pdf_download: true, qr_mode: 'single', send_activation_sms: false, allow_seller_discount: false, accent_color: '#E11D48', helpline: '',
    ...(e.settings || {}),
  } as Record<string, any>,
})
const toggles = ['require_approve_tap', 'show_buyer_phone_on_verify', 'show_seller_phone_on_verify', 'allow_manager_pdf_download', 'send_activation_sms', 'allow_seller_discount']

const cats = ref<any[]>([])
const cities = ref<any[]>([])
const venues = ref<any[]>([])
onMounted(async () => {
  const [a, b, c] = await Promise.all([api('/public/categories'), api('/public/cities'), api('/public/venues')])
  cats.value = a.data
  cities.value = b.data
  venues.value = c.data
})

const busy = ref(false)
const err = ref('')
const ok = ref(false)
const fields = ref<Record<string, string[]>>({})
async function save() {
  busy.value = true
  err.value = ''
  ok.value = false
  fields.value = {}
  const body = {
    ...form,
    starts_at: fromLocal(form.starts_at), ends_at: fromLocal(form.ends_at), doors_open_at: fromLocal(form.doors_open_at), sales_start_at: fromLocal(form.sales_start_at), sales_end_at: fromLocal(form.sales_end_at),
    venue_id: form.venue_id || null, age_limit: form.age_limit === '' ? null : Number(form.age_limit), capacity: Number(form.capacity),
    lineup: String(form.lineup).split(',').map((s) => s.trim()).filter(Boolean),
    settings: { ...form.settings, helpline: form.settings.helpline || null },
  }
  try {
    const r = props.event?.id
      ? await api('/organizer/events/' + props.event.id, { method: 'PUT', body })
      : await api('/organizer/events', { method: 'POST', body })
    ok.value = true
    emit('saved', r.data.id)
  } catch (x) {
    if (x instanceof ApiError) fields.value = x.fields
    err.value = errorMessage(x, t)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <form class="space-y-6" @submit.prevent="save">
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <UiAlert v-if="ok" tone="success">{{ t('org.saved') }}</UiAlert>

    <section class="grid gap-4 rounded-xl border border-line bg-white p-5 md:grid-cols-2">
      <h2 class="text-lg font-semibold md:col-span-2">{{ t('org.f.basics') }}</h2>
      <UiField v-slot="{ id }" :label="t('org.f.title_bn')" :error="fields.title_bn"><input :id="id" v-model="form.title_bn" class="field-input" required lang="bn" /></UiField>
      <UiField v-slot="{ id }" :label="t('org.f.title_en')" :error="fields.title_en"><input :id="id" v-model="form.title_en" class="field-input" required lang="en" /></UiField>
      <UiField v-slot="{ id }" :label="t('list.filter_category')" :error="fields.category_id">
        <select :id="id" v-model="form.category_id" class="field-input" required><option v-for="c in cats" :key="c.id" :value="c.id">{{ tx(c, 'name') }}</option></select>
      </UiField>
      <UiField v-slot="{ id }" :label="t('list.filter_city')" :error="fields.city_id">
        <select :id="id" v-model="form.city_id" class="field-input" required><option v-for="c in cities" :key="c.id" :value="c.id">{{ tx(c, 'name') }}</option></select>
      </UiField>
      <UiField v-slot="{ id }" :label="t('event.where')" :error="fields.venue_id" optional>
        <select :id="id" v-model="form.venue_id" class="field-input"><option value="">—</option><option v-for="v in venues" :key="v.id" :value="v.id">{{ v.name }}</option></select>
      </UiField>
      <UiField v-slot="{ id }" :label="t('org.f.capacity')" :error="fields.capacity"><input :id="id" v-model.number="form.capacity" type="number" min="1" class="field-input" required /></UiField>
      <UiField v-slot="{ id, describedby }" :label="t('org.f.starts_at')" :error="fields.starts_at" :hint="t('org.f.dhaka_time')"><input :id="id" v-model="form.starts_at" type="datetime-local" class="field-input" required :aria-describedby="describedby" /></UiField>
      <UiField v-slot="{ id }" :label="t('org.f.ends_at')" :error="fields.ends_at" optional><input :id="id" v-model="form.ends_at" type="datetime-local" class="field-input" /></UiField>
      <UiField v-slot="{ id }" :label="t('org.f.doors_open_at')" :error="fields.doors_open_at" optional><input :id="id" v-model="form.doors_open_at" type="datetime-local" class="field-input" /></UiField>
      <fieldset class="rounded-2xl border border-line bg-paper p-4 md:col-span-2">
        <legend class="px-1 text-sm font-semibold text-night">{{ t('org.f.sales_window') }}</legend>
        <p class="text-sm text-muted">{{ t('org.f.sales_window_hint') }}</p>
        <div class="mt-3 grid gap-4 sm:grid-cols-2">
          <UiField v-slot="{ id }" :label="t('org.f.sales_start_at')" :error="fields.sales_start_at" optional><input :id="id" v-model="form.sales_start_at" type="datetime-local" class="field-input" /></UiField>
          <UiField v-slot="{ id }" :label="t('org.f.sales_end_at')" :error="fields.sales_end_at" :hint="t('org.f.sales_end_hint')" optional><input :id="id" v-model="form.sales_end_at" type="datetime-local" class="field-input" /></UiField>
        </div>
      </fieldset>
      <UiField v-slot="{ id }" :label="t('org.f.age_limit')" optional><input :id="id" v-model="form.age_limit" type="number" min="0" max="99" class="field-input" /></UiField>
      <UiField v-slot="{ id }" :label="t('org.f.summary_bn')" optional><textarea :id="id" v-model="form.summary_bn" rows="2" maxlength="500" class="field-input" /></UiField>
      <UiField v-slot="{ id }" :label="t('org.f.summary_en')" optional><textarea :id="id" v-model="form.summary_en" rows="2" maxlength="500" class="field-input" /></UiField>
      <UiField v-slot="{ id, describedby }" :label="t('org.f.description_bn')" :hint="t('org.f.html_hint')" optional><textarea :id="id" v-model="form.description_bn" rows="6" class="field-input font-mono text-sm" :aria-describedby="describedby" /></UiField>
      <UiField v-slot="{ id, describedby }" :label="t('org.f.description_en')" :hint="t('org.f.html_hint')" optional><textarea :id="id" v-model="form.description_en" rows="6" class="field-input font-mono text-sm" :aria-describedby="describedby" /></UiField>
      <UiField v-slot="{ id, describedby }" :label="t('event.lineup')" :hint="t('org.f.comma_hint')" optional class="md:col-span-2"><input :id="id" v-model="form.lineup" class="field-input" :aria-describedby="describedby" /></UiField>
      <UiField v-slot="{ id }" :label="t('org.f.terms_bn')" optional><textarea :id="id" v-model="form.terms_bn" rows="3" class="field-input" /></UiField>
      <UiField v-slot="{ id }" :label="t('org.f.terms_en')" optional><textarea :id="id" v-model="form.terms_en" rows="3" class="field-input" /></UiField>
      <UiField v-slot="{ id }" :label="t('org.f.visibility')">
        <select :id="id" v-model="form.visibility" class="field-input"><option value="public">{{ t('org.f.public') }}</option><option value="unlisted">{{ t('org.f.unlisted') }}</option></select>
      </UiField>
    </section>

    <section class="grid gap-4 rounded-xl border border-line bg-white p-5 md:grid-cols-2">
      <h2 class="text-lg font-semibold md:col-span-2">{{ t('org.f.settings') }}</h2>
      <label v-for="k in toggles" :key="k" class="flex items-start gap-2 text-sm">
        <input v-model="form.settings[k]" type="checkbox" class="mt-1" /><span>{{ t('org.s.' + k) }}</span>
      </label>
      <UiField v-slot="{ id }" :label="t('org.s.print_layout')">
        <select :id="id" v-model="form.settings.print_layout" class="field-input"><option v-for="l in ['1_per_a4', '2_per_a4', '3_per_a4', '4_per_a4']" :key="l" :value="l">{{ t('org.s.layout_' + l) }}</option></select>
      </UiField>
      <UiField v-slot="{ id, describedby }" :label="t('org.s.qr_mode')" :hint="t('org.s.qr_mode_hint')">
        <select :id="id" v-model="form.settings.qr_mode" class="field-input" :aria-describedby="describedby"><option value="single">{{ t('org.s.qr_single') }}</option><option value="dual">{{ t('org.s.qr_dual') }}</option></select>
      </UiField>
      <UiField v-slot="{ id }" :label="t('org.s.accent_color')"><input :id="id" v-model="form.settings.accent_color" type="color" class="h-10 w-20 rounded border border-line" /></UiField>
      <UiField v-slot="{ id }" :label="t('event.helpline')" optional><input :id="id" v-model="form.settings.helpline" type="tel" class="field-input" /></UiField>
      <p class="text-sm text-muted md:col-span-2">{{ t('org.s.activation_note') }}</p>
    </section>

    <section class="grid gap-4 rounded-xl border border-line bg-white p-5">
      <h2 class="text-lg font-semibold">SEO</h2>
      <UiField v-slot="{ id, describedby }" :label="t('org.f.seo_title')" :hint="t('org.f.seo_title_hint', { n: form.seo_title.length })" optional><input :id="id" v-model="form.seo_title" maxlength="70" class="field-input" :aria-describedby="describedby" /></UiField>
      <UiField v-slot="{ id, describedby }" :label="t('org.f.seo_description')" :hint="t('org.f.seo_desc_hint', { n: form.seo_description.length })" optional><textarea :id="id" v-model="form.seo_description" maxlength="300" rows="2" class="field-input" :aria-describedby="describedby" /></UiField>
      <div class="rounded-lg bg-surface p-3 text-sm" aria-hidden="true">
        <p class="text-[#1a0dab]">{{ form.seo_title || form.title_en || '—' }} | TicketKatun</p>
        <p class="text-green-800">ticketkatun.com › events</p>
        <p class="text-muted">{{ form.seo_description || form.summary_en }}</p>
      </div>
    </section>

    <UiButton type="submit" size="lg" :loading="busy">{{ t('common.save') }}</UiButton>
  </form>
</template>
