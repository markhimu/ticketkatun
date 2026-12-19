<script setup lang="ts">
definePageMeta({ layout: 'panel', middleware: 'admin' })
const { t, locale } = useI18n()
const localePath = useLocalePath()
const status = ref('')
const q = ref('')
const rows = ref<any[]>([])
const err = ref('')
const ok = ref('')
async function load() {
  try { rows.value = (await api('/admin/organizations', { query: { status: status.value || undefined, q: q.value || undefined } })).data } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
watch(status, load)
async function set(o: any, s: string, trusted?: boolean) {
  err.value = ''
  try { await api(`/admin/organizations/${o.id}/status`, { method: 'POST', body: { status: s, is_trusted: trusted ?? o.is_trusted } }); load() } catch (e) { err.value = errorMessage(e, t) }
}

/** Open this organizer's panel as an admin (owner rights, every action audited under the admin). */
function managePanel(o: { id: string; name: string }, path = '/organizer') {
  useState('tk-org').value = o.id
  sessionStorage.setItem('tk-admin-org', o.id)
  sessionStorage.setItem('tk-admin-org-name', o.name)
  navigateTo(localePath(path))
}

// Onboard
const createOpen = ref(false)
const nu = reactive({ name: '', phone: '', email: '', address: '', status: 'approved', owner: { name: '', phone: '', email: '', password: '' } })
async function create() {
  err.value = ''
  try {
    await api('/admin/organizations', { method: 'POST', body: { ...nu, email: nu.email || null, owner: { ...nu.owner, email: nu.owner.email || null, password: nu.owner.password || null } } })
    createOpen.value = false
    ok.value = t('admin.orgs.created')
    load()
  } catch (e) { err.value = errorMessage(e, t) }
}

// Edit
const sel = ref<any>(null)
const edit = reactive<Record<string, any>>({})
const editable = ['name', 'slug', 'legal_name', 'trade_license_no', 'phone', 'email', 'address', 'website', 'facebook_url', 'about'] as const
async function open(o: any) {
  err.value = ''
  try {
    sel.value = (await api('/admin/organizations/' + o.id)).data
    for (const k of editable) edit[k] = sel.value[k] ?? ''
  } catch (e) { err.value = errorMessage(e, t) }
}
async function save() {
  err.value = ''
  const body: Record<string, any> = {}
  for (const k of editable) body[k] = edit[k] === '' ? null : edit[k]
  try { sel.value = (await api('/admin/organizations/' + sel.value.id, { method: 'PUT', body })).data; ok.value = t('org.saved'); load() } catch (e) { err.value = errorMessage(e, t) }
}
const owner = computed(() => sel.value?.members?.find((m: any) => m.role === 'owner' && m.is_active)?.user)
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="font-display text-2xl font-bold text-night">{{ t('admin.nav.organizations') }}</h1>
      <UiButton @click="createOpen = true"><UiIcon name="plus" class="size-4" />{{ t('admin.orgs.new') }}</UiButton>
    </div>
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <UiAlert v-if="ok" tone="success">{{ ok }}</UiAlert>
    <form class="flex flex-wrap items-end gap-3" @submit.prevent="load">
      <UiField v-slot="{ id }" :label="t('common.status')"><select :id="id" v-model="status" class="field-input"><option value="">{{ t('common.all') }}</option><option value="pending">pending</option><option value="approved">approved</option><option value="suspended">suspended</option></select></UiField>
      <UiField v-slot="{ id }" :label="t('common.search')"><input :id="id" v-model="q" class="field-input" /></UiField>
      <UiButton type="submit" variant="secondary">{{ t('common.search') }}</UiButton>
    </form>
    <div class="overflow-x-auto rounded-2xl bg-white ring-1 ring-line">
      <table class="tbl">
        <thead><tr><th>{{ t('auth.organization_name') }}</th><th>{{ t('org.trade_license_no') }}</th><th>{{ t('checkout.phone') }}</th><th>{{ t('org.events') }}</th><th>{{ t('common.status') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
        <tbody>
          <tr v-for="o in rows" :key="o.id">
            <td class="font-semibold">{{ o.name }}<br /><span class="text-xs font-normal text-muted">{{ formatEventDate(o.created_at, locale, false) }}</span></td>
            <td>{{ o.trade_license_no || '—' }} <a v-if="o.trade_license_url" :href="o.trade_license_url" class="text-brand-600 underline" target="_blank" rel="noopener">{{ t('common.download') }}</a></td>
            <td class="tabular">{{ o.phone }}</td>
            <td>{{ o.events_count }}</td>
            <td><UiBadge :tone="o.status === 'approved' ? 'green' : o.status === 'pending' ? 'orange' : 'red'">{{ o.status }}</UiBadge> <UiBadge v-if="o.is_trusted" tone="blue">{{ t('admin.trusted') }}</UiBadge></td>
            <td>
              <div class="flex flex-wrap gap-1.5">
                <UiButton size="sm" variant="dark" @click="managePanel(o)">{{ t('admin.orgs.open_panel') }}</UiButton>
                <UiButton size="sm" variant="secondary" @click="open(o)">{{ t('common.edit') }}</UiButton>
                <UiButton v-if="o.status !== 'approved'" size="sm" @click="set(o, 'approved')">{{ t('admin.approve') }}</UiButton>
                <UiButton v-if="o.status === 'approved'" size="sm" variant="ghost" @click="set(o, 'suspended')">{{ t('admin.suspend') }}</UiButton>
                <UiButton size="sm" variant="ghost" @click="set(o, o.status, !o.is_trusted)">{{ o.is_trusted ? t('admin.untrust') : t('admin.trust') }}</UiButton>
              </div>
            </td>
          </tr>
          <tr v-if="!rows.length"><td colspan="6" class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody>
      </table>
    </div>

    <!-- Onboard -->
    <UiModal :open="createOpen" :title="t('admin.orgs.new')" @close="createOpen = false">
      <form class="grid gap-3" @submit.prevent="create">
        <UiField v-slot="{ id }" :label="t('auth.organization_name')"><input :id="id" v-model.trim="nu.name" class="field-input" required /></UiField>
        <div class="grid gap-3 sm:grid-cols-2">
          <UiField v-slot="{ id }" :label="t('admin.orgs.business_phone')"><input :id="id" v-model.trim="nu.phone" class="field-input" placeholder="01XXXXXXXXX" required /></UiField>
          <UiField v-slot="{ id }" :label="t('checkout.email')" optional><input :id="id" v-model.trim="nu.email" type="email" class="field-input" /></UiField>
        </div>
        <UiField v-slot="{ id }" :label="t('admin.brand.contact_address')" optional><input :id="id" v-model.trim="nu.address" class="field-input" /></UiField>
        <fieldset class="rounded-xl bg-paper p-3">
          <legend class="px-1 text-sm font-semibold text-night">{{ t('admin.orgs.owner') }}</legend>
          <p class="text-xs text-muted">{{ t('admin.orgs.owner_hint') }}</p>
          <div class="mt-2 grid gap-3 sm:grid-cols-2">
            <UiField v-slot="{ id }" :label="t('checkout.name')"><input :id="id" v-model.trim="nu.owner.name" class="field-input" required /></UiField>
            <UiField v-slot="{ id }" :label="t('checkout.phone')"><input :id="id" v-model.trim="nu.owner.phone" class="field-input" placeholder="01XXXXXXXXX" required /></UiField>
            <UiField v-slot="{ id }" :label="t('checkout.email')" optional><input :id="id" v-model.trim="nu.owner.email" type="email" class="field-input" /></UiField>
            <UiField v-slot="{ id }" :label="t('auth.password')" optional><input :id="id" v-model="nu.owner.password" type="text" autocomplete="off" class="field-input" minlength="10" /></UiField>
          </div>
        </fieldset>
        <label class="flex items-center gap-2 text-[15px]"><input v-model="nu.status" type="checkbox" true-value="approved" false-value="pending" />{{ t('admin.orgs.approve_now') }}</label>
        <UiButton type="submit">{{ t('admin.orgs.create') }}</UiButton>
      </form>
    </UiModal>

    <!-- Edit -->
    <UiModal :open="!!sel" :title="sel?.name || ''" @close="sel = null">
      <div v-if="sel" class="space-y-5">
        <ImageUpload :endpoint="'/admin/organizations/' + sel.id + '/logo'" :label="t('org.logo')" :current="sel.logo" :max-size="600" round @uploaded="(r) => (sel.logo = r.logo)" />
        <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="save">
          <UiField v-for="k in editable" :key="k" v-slot="{ id }" :label="t('admin.orgs.f.' + k)" :class="k === 'about' || k === 'address' ? 'sm:col-span-2' : ''">
            <textarea v-if="k === 'about'" :id="id" v-model="edit[k]" rows="3" class="field-input" />
            <input v-else :id="id" v-model.trim="edit[k]" class="field-input" />
          </UiField>
          <div class="sm:col-span-2"><UiButton type="submit" size="sm">{{ t('common.save') }}</UiButton></div>
        </form>
        <div class="flex flex-wrap gap-2 border-t border-line pt-4">
          <UiButton size="sm" variant="dark" @click="managePanel(sel)">{{ t('admin.orgs.open_panel') }}</UiButton>
          <UiButton size="sm" variant="secondary" @click="managePanel(sel, '/organizer/events/new')"><UiIcon name="plus" class="size-4" />{{ t('admin.orgs.new_event') }}</UiButton>
          <UiButton v-if="owner" size="sm" variant="secondary" :to="localePath('/admin/users') + '?q=' + encodeURIComponent(owner.email || owner.name)"><UiIcon name="user" class="size-4" />{{ t('admin.orgs.owner_account') }}</UiButton>
        </div>
        <div class="rounded-xl bg-paper p-3 text-sm">
          <p class="font-semibold">{{ t('admin.orgs.members') }}</p>
          <ul class="mt-1 space-y-0.5"><li v-for="m in sel.members" :key="m.id">{{ m.user?.name }} <span class="text-muted">({{ t('org.roles.' + m.role) }}<template v-if="m.user?.phone_masked">, {{ m.user.phone_masked }}</template>)</span></li></ul>
        </div>
      </div>
    </UiModal>
  </div>
</template>
