<script setup lang="ts">
definePageMeta({ layout: 'panel', middleware: 'admin' })
const { t, locale } = useI18n()
const { user } = useAuth()
const { withConfirm } = usePasswordConfirm()
const route = useRoute()
const router = useRouter()
type Tab = 'brand' | 'integrations' | 'platform'
const tab = ref<Tab>((route.query.tab as Tab) || 'brand')
watch(tab, (v) => router.replace({ query: { ...route.query, tab: v } }))
const isSuper = computed(() => user.value?.platform_role === 'super_admin')

const form = reactive<Record<string, any>>({})
const failed = ref<any[]>([])
const err = ref('')
const ok = ref('')
async function load() {
  try {
    Object.assign(form, (await api('/admin/settings')).data)
    form.featured = (form.featured_event_ids || []).join(', ')
    failed.value = (await api('/admin/notifications')).data
  } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
const brandKeys = ['brand_name', 'contact_phone', 'contact_whatsapp', 'contact_email', 'contact_address', 'contact_hours', 'facebook_url', 'instagram_url', 'linkedin_url', 'x_url', 'youtube_url', 'trade_license'] as const
async function save(keys: readonly string[]) {
  err.value = ''; ok.value = ''
  const body: Record<string, any> = {}
  for (const k of keys) body[k] = form[k] === '' ? null : form[k]
  if (keys.includes('featured')) {
    delete body.featured
    body.featured_event_ids = String(form.featured || '').split(',').map((s) => s.trim()).filter(Boolean)
  }
  try {
    Object.assign(form, (await api('/admin/settings', { method: 'PUT', body })).data)
    clearNuxtData('site-settings')
    ok.value = t('org.saved')
  } catch (e) { err.value = errorMessage(e, t) }
}
async function retry(id: number) {
  try { await api(`/admin/notifications/${id}/retry`, { method: 'POST' }); load() } catch (e) { err.value = errorMessage(e, t) }
}

// ---- Integrations -------------------------------------------------------------------------
interface Field { key: string; group: string; type: string; label: string; value: any }
const fields = ref<Field[]>([])
const values = reactive<Record<string, any>>({})
const secrets = reactive<Record<string, string>>({})
const paymentFake = ref(false)
const groups = ['mail', 'sslcommerz', 'bkash', 'sms', 'auth'] as const
async function loadIntegrations() {
  if (!isSuper.value) return
  try {
    const r = await api<{ data: Field[]; payment_fake: boolean }>('/admin/integrations')
    fields.value = r.data
    paymentFake.value = r.payment_fake
    for (const f of r.data) if (f.type !== 'secret') values[f.key] = f.value
  } catch (e) { err.value = errorMessage(e, t) }
}
watch(tab, (v) => { if (v === 'integrations' && !fields.value.length) loadIntegrations() }, { immediate: true })
const busy = ref(false)
async function saveGroup(group: string) {
  err.value = ''; ok.value = ''; busy.value = true
  const body: Record<string, any> = {}
  for (const f of fields.value.filter((x) => x.group === group)) {
    if (f.type === 'secret') { if (secrets[f.key]) body[f.key] = secrets[f.key] }
    else body[f.key] = f.type === 'int' ? (values[f.key] === '' || values[f.key] == null ? null : Number(values[f.key])) : values[f.key]
  }
  try {
    await withConfirm(() => api('/admin/integrations', { method: 'PUT', body }))
    for (const k of Object.keys(secrets)) secrets[k] = ''
    await loadIntegrations()
    clearNuxtData('site-settings')
    ok.value = t('admin.int.saved', { group: t('admin.int.group.' + group) })
  } catch (e) { err.value = errorMessage(e, t) } finally { busy.value = false }
}
const testTo = reactive({ email: '', sms: '' })
const testMsg = ref('')
async function test(channel: 'email' | 'sms') {
  testMsg.value = ''; err.value = ''
  try { testMsg.value = (await api('/admin/integrations/test', { method: 'POST', body: { channel, to: testTo[channel] } })).info } catch (e) { err.value = errorMessage(e, t) }
}
</script>

<template>
  <div class="max-w-4xl space-y-6">
    <h1 class="font-display text-2xl font-bold text-night">{{ t('admin.nav.settings') }}</h1>
    <div class="inline-flex rounded-xl bg-white p-1 ring-1 ring-line" role="tablist">
      <button v-for="k in (['brand', 'integrations', 'platform'] as Tab[])" :key="k" type="button" role="tab" :aria-selected="tab === k" class="rounded-lg px-4 py-1.5 text-[15px] font-semibold" :class="tab === k ? 'bg-night text-white' : 'text-muted hover:text-ink'" @click="tab = k; ok = ''; err = ''">{{ t('admin.settings_tab.' + k) }}</button>
    </div>
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <UiAlert v-if="ok" tone="success">{{ ok }}</UiAlert>

    <!-- Brand & contact -->
    <template v-if="tab === 'brand'">
      <section class="rounded-2xl bg-white p-6 ring-1 ring-line">
        <h2 class="font-semibold text-night">{{ t('admin.brand.logo_title') }}</h2>
        <p class="mt-1 text-sm text-muted">{{ t('admin.brand.logo_text') }}</p>
        <ImageUpload class="mt-4" endpoint="/admin/branding/logo" :label="t('admin.brand.logo')" :current="form.logo" :max-size="800" @uploaded="(r) => { form.logo = r.logo; clearNuxtData('site-settings') }" />
      </section>
      <form class="grid gap-4 rounded-2xl bg-white p-6 ring-1 ring-line md:grid-cols-2" @submit.prevent="save(brandKeys)">
        <div class="md:col-span-2"><h2 class="font-semibold text-night">{{ t('admin.brand.contact_title') }}</h2><p class="mt-1 text-sm text-muted">{{ t('admin.brand.contact_text') }}</p></div>
        <UiField v-for="k in brandKeys" :key="k" v-slot="{ id }" :label="t('admin.brand.' + k)" :class="k === 'contact_address' ? 'md:col-span-2' : ''">
          <input :id="id" v-model.trim="form[k]" class="field-input" :type="k.endsWith('_url') ? 'url' : k === 'contact_email' ? 'email' : 'text'" />
        </UiField>
        <div class="md:col-span-2"><UiButton type="submit">{{ t('common.save') }}</UiButton></div>
      </form>
    </template>

    <!-- Integrations -->
    <template v-if="tab === 'integrations'">
      <UiAlert v-if="!isSuper" tone="warning">{{ t('admin.int.super_only') }}</UiAlert>
      <UiAlert v-else-if="paymentFake" tone="info">{{ t('admin.int.fake_payments') }}</UiAlert>
      <form v-for="g in isSuper ? groups : []" :key="g" class="rounded-2xl bg-white p-6 ring-1 ring-line" @submit.prevent="saveGroup(g)">
        <h2 class="font-semibold text-night">{{ t('admin.int.group.' + g) }}</h2>
        <p class="mt-1 text-sm text-muted">{{ t('admin.int.help.' + g) }}</p>
        <div class="mt-4 grid gap-4 md:grid-cols-2">
          <template v-for="f in fields.filter((x) => x.group === g)" :key="f.key">
            <label v-if="f.type === 'bool'" class="flex items-center gap-3 text-[15px] md:col-span-2"><input v-model="values[f.key]" type="checkbox" class="size-4" />{{ f.label }}</label>
            <UiField v-else-if="f.type.startsWith('select:')" v-slot="{ id }" :label="f.label">
              <select :id="id" v-model="values[f.key]" class="field-input"><option :value="null">—</option><option v-for="o in f.type.slice(7).split(',')" :key="o" :value="o">{{ o }}</option></select>
            </UiField>
            <UiField v-else-if="f.type === 'secret'" v-slot="{ id }" :label="f.label" :hint="f.value.set ? t('admin.int.secret_set', { last4: f.value.last4 || '••••' }) : t('admin.int.secret_empty')">
              <input :id="id" v-model="secrets[f.key]" type="password" autocomplete="new-password" class="field-input" :placeholder="f.value.set ? t('admin.int.replace') : ''" />
            </UiField>
            <UiField v-else v-slot="{ id }" :label="f.label">
              <input :id="id" v-model="values[f.key]" :type="f.type === 'int' ? 'number' : 'text'" class="field-input" autocomplete="off" />
            </UiField>
          </template>
        </div>
        <div class="mt-5 flex flex-wrap items-end gap-3 border-t border-line pt-4">
          <UiButton type="submit" :loading="busy">{{ t('common.save') }}</UiButton>
          <template v-if="g === 'mail' || g === 'sms'">
            <UiField v-slot="{ id }" :label="t(g === 'mail' ? 'admin.int.test_email' : 'admin.int.test_sms')" class="ml-auto">
              <input :id="id" v-model.trim="testTo[g === 'mail' ? 'email' : 'sms']" class="field-input" :placeholder="g === 'mail' ? 'you@example.com' : '01XXXXXXXXX'" />
            </UiField>
            <UiButton variant="secondary" @click="test(g === 'mail' ? 'email' : 'sms')"><UiIcon name="send" class="size-4" />{{ t('admin.int.send_test') }}</UiButton>
          </template>
        </div>
        <p v-if="testMsg && (g === 'mail' || g === 'sms')" class="mt-2 text-sm text-verify">{{ testMsg }}</p>
      </form>
    </template>

    <!-- Platform -->
    <template v-if="tab === 'platform'">
      <form class="grid gap-4 rounded-2xl bg-white p-6 ring-1 ring-line md:grid-cols-2" @submit.prevent="save(['refund_guarantee_bn', 'refund_guarantee_en', 'sms_enabled', 'maintenance_mode', 'block_ai_crawlers', 'featured'])">
        <UiField v-slot="{ id }" :label="t('admin.refund_text_bn')"><input :id="id" v-model="form.refund_guarantee_bn" class="field-input" /></UiField>
        <UiField v-slot="{ id }" :label="t('admin.refund_text_en')"><input :id="id" v-model="form.refund_guarantee_en" class="field-input" /></UiField>
        <UiField v-slot="{ id, describedby }" :label="t('admin.featured')" :hint="t('admin.featured_hint')" class="md:col-span-2"><input :id="id" v-model="form.featured" class="field-input" :aria-describedby="describedby" /></UiField>
        <label class="flex items-center gap-2 text-sm"><input v-model="form.sms_enabled" type="checkbox" /> {{ t('admin.sms_enabled') }}</label>
        <label class="flex items-center gap-2 text-sm"><input v-model="form.maintenance_mode" type="checkbox" /> {{ t('admin.maintenance') }}</label>
        <label class="flex items-center gap-2 text-sm"><input v-model="form.block_ai_crawlers" type="checkbox" /> {{ t('admin.block_ai') }}</label>
        <div class="md:col-span-2"><UiButton type="submit">{{ t('common.save') }}</UiButton></div>
      </form>
      <section class="rounded-2xl bg-white p-6 ring-1 ring-line">
        <h2 class="font-semibold">{{ t('admin.failed_notifications') }}</h2>
        <table class="tbl mt-2"><tbody>
          <tr v-for="n in failed" :key="n.id"><td>{{ n.channel }}</td><td>{{ n.template }}</td><td class="text-xs text-bad">{{ n.last_error }}</td><td>{{ formatEventDate(n.created_at, locale) }}</td><td><UiButton size="sm" variant="ghost" @click="retry(n.id)">{{ t('common.retry') }}</UiButton></td></tr>
          <tr v-if="!failed.length"><td class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody></table>
      </section>
    </template>
  </div>
</template>
