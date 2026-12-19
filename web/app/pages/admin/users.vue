<script setup lang="ts">
definePageMeta({ layout: 'panel', middleware: 'admin' })
const { t, locale } = useI18n()
const { user: me } = useAuth()
const { withConfirm } = usePasswordConfirm()
const localePath = useLocalePath()
const route = useRoute()
const q = ref(String(route.query.q || ''))
// Three separate account tables: customers, organizer-side accounts (users) and admins.
type AccountTab = 'customer' | 'user' | 'admin'
const type = ref<AccountTab>((['customer', 'user', 'admin'].includes(String(route.query.type)) ? route.query.type : 'customer') as AccountTab)
const data = ref<any>(null)
const err = ref('')
const ok = ref('')
const page = ref(1)
async function load() {
  try { data.value = await api('/admin/users', { query: { q: q.value || undefined, type: type.value, page: page.value } }) } catch (e) { err.value = errorMessage(e, t) }
}
onMounted(load)
watch(type, () => { page.value = 1; sel.value = null; load() })
const isSuper = computed(() => me.value?.platform_role === 'super_admin')
const tabs = computed<AccountTab[]>(() => (isSuper.value ? ['customer', 'user', 'admin'] : ['customer', 'user']))
const base = () => `/admin/users/${type.value}/${sel.value.id}`

// Detail / edit
const sel = ref<any>(null)
const edit = reactive<Record<string, any>>({})
async function open(u: any) {
  err.value = ''; ok.value = ''
  try {
    sel.value = (await api(`/admin/users/${type.value}/${u.id}`)).data
    Object.assign(edit, { name: sel.value.name, email: sel.value.email || '', phone: sel.value.phone || '', platform_role: sel.value.platform_role, is_active: sel.value.is_active })
  } catch (e) { err.value = errorMessage(e, t) }
}
async function act(fn: () => Promise<any>, msg: string) {
  err.value = ''; ok.value = ''
  try { await withConfirm(fn); ok.value = msg; await load(); if (sel.value) await open(sel.value) } catch (e) { err.value = errorMessage(e, t) }
}
const saveUser = () => act(() => api(base(), { method: 'PUT', body: { ...edit, email: edit.email || null, phone: edit.phone || null, platform_role: type.value === 'admin' ? edit.platform_role : undefined } }), t('org.saved'))
const newPassword = ref('')
const resetLink = () => act(() => api(base() + '/password', { method: 'POST', body: { mode: 'link' } }), t('admin.users.link_sent'))
const setPassword = () => act(() => api(base() + '/password', { method: 'POST', body: { mode: 'set', password: newPassword.value } }), t('admin.users.password_set'))
const revoke = () => act(() => api(base() + '/revoke-sessions', { method: 'POST' }), t('admin.users.signed_out'))
const reset2fa = () => act(() => api(base() + '/reset-2fa', { method: 'POST' }), t('admin.users.twofa_reset'))

// Log in as
const reason = ref('')
const asOpen = ref(false)
async function loginAs() {
  err.value = ''
  try {
    await withConfirm(() => api(base() + '/impersonate', { method: 'POST', body: { reason: reason.value } }))
    const target = type.value === 'user' ? '/organizer' : '/account'
    useState('tk-org').value = null
    reloadNuxtApp({ path: localePath(target), force: true })
  } catch (e) { err.value = errorMessage(e, t) }
}

// Create
const createOpen = ref(false)
const nu = reactive({ name: '', email: '', phone: '', password: '', platform_role: 'manager' })
async function create() {
  err.value = ''
  try {
    await api('/admin/users/' + type.value, { method: 'POST', body: { ...nu, email: nu.email || null, phone: nu.phone || null, password: nu.password || null, platform_role: type.value === 'admin' ? nu.platform_role : undefined } })
    createOpen.value = false
    Object.assign(nu, { name: '', email: '', phone: '', password: '', platform_role: 'manager' })
    ok.value = t('admin.users.created')
    load()
  } catch (e) { err.value = errorMessage(e, t) }
}
const roleLabel = (r: string | null) => (r ? t('admin.role.' + r) : '')
</script>

<template>
  <div class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h1 class="font-display text-2xl font-bold text-night">{{ t('admin.nav.users') }}</h1>
      <UiButton @click="createOpen = true"><UiIcon name="plus" class="size-4" />{{ t('admin.users.new_' + type) }}</UiButton>
    </div>
    <UiAlert v-if="err" tone="error">{{ err }}</UiAlert>
    <UiAlert v-if="ok" tone="success">{{ ok }}</UiAlert>
    <div class="inline-flex rounded-xl bg-white p-1 ring-1 ring-line" role="tablist">
      <button v-for="k in tabs" :key="k" type="button" role="tab" :aria-selected="type === k" class="rounded-lg px-4 py-2 text-[15px] font-semibold transition" :class="type === k ? 'bg-night text-white' : 'text-muted hover:text-ink'" @click="type = k">{{ t('admin.users.tabs.' + k) }}</button>
    </div>
    <form class="flex flex-wrap items-end gap-3" @submit.prevent="page = 1; load()">
      <UiField v-slot="{ id }" :label="t('common.search')" class="min-w-64 flex-1"><input :id="id" v-model="q" class="field-input" :placeholder="t('admin.users.search_ph')" /></UiField>
      <UiButton type="submit" variant="secondary">{{ t('common.search') }}</UiButton>
    </form>

    <div class="overflow-x-auto rounded-2xl bg-white ring-1 ring-line">
      <table class="tbl">
        <thead><tr><th>{{ t('checkout.name') }}</th><th>{{ t('checkout.email') }}</th><th>{{ t('checkout.phone') }}</th><th>{{ t('admin.users.role') }}</th><th>{{ t('admin.users.last_login') }}</th><th><span class="sr-only">{{ t('common.actions') }}</span></th></tr></thead>
        <tbody>
          <tr v-for="u in data?.data || []" :key="u.id">
            <td class="font-semibold">{{ u.name }} <UiBadge v-if="!u.is_active" tone="red">{{ t('admin.users.disabled') }}</UiBadge></td>
            <td>{{ u.email || '—' }} <UiIcon v-if="u.email_verified" name="check" class="inline size-3.5 text-verify" /></td>
            <td class="tabular">{{ u.phone_masked || '—' }} <UiIcon v-if="u.phone_verified" name="check" class="inline size-3.5 text-verify" /></td>
            <td><UiBadge v-if="u.platform_role" tone="blue">{{ roleLabel(u.platform_role) }}</UiBadge><span v-else-if="u.type === 'user'" class="text-sm">{{ t('admin.users.member_of', { n: u.memberships_count }) }}</span><span v-else class="text-sm text-muted">{{ t('admin.users.tabs.customer') }}</span></td>
            <td class="text-sm text-muted">{{ u.last_login_at ? formatEventDate(u.last_login_at, locale) : '—' }}</td>
            <td><UiButton size="sm" variant="secondary" @click="open(u)">{{ t('admin.users.manage') }}</UiButton></td>
          </tr>
          <tr v-if="data && !data.data.length"><td colspan="6" class="text-muted">{{ t('common.empty') }}</td></tr>
        </tbody>
      </table>
    </div>
    <div v-if="data && data.meta.last_page > 1" class="flex items-center justify-between text-sm">
      <UiButton size="sm" variant="secondary" :disabled="page <= 1" @click="page--; load()">{{ t('common.previous') }}</UiButton>
      <span class="text-muted">{{ t('common.page_of', { page: data.meta.page, last: data.meta.last_page }) }}</span>
      <UiButton size="sm" variant="secondary" :disabled="page >= data.meta.last_page" @click="page++; load()">{{ t('common.next') }}</UiButton>
    </div>

    <!-- Manage user -->
    <UiModal :open="!!sel" :title="sel?.name || ''" @close="sel = null; asOpen = false">
      <div v-if="sel" class="space-y-5">
        <form class="grid gap-3 sm:grid-cols-2" @submit.prevent="saveUser">
          <UiField v-slot="{ id }" :label="t('checkout.name')"><input :id="id" v-model="edit.name" class="field-input" /></UiField>
          <UiField v-slot="{ id }" :label="t('checkout.email')" optional><input :id="id" v-model="edit.email" type="email" class="field-input" /></UiField>
          <UiField v-slot="{ id }" :label="t('checkout.phone')" optional><input :id="id" v-model="edit.phone" class="field-input" placeholder="01XXXXXXXXX" /></UiField>
          <UiField v-if="type === 'admin'" v-slot="{ id }" :label="t('admin.users.role')">
            <select :id="id" v-model="edit.platform_role" class="field-input" :disabled="sel.id === me?.id"><option v-for="r in ['super_admin', 'manager']" :key="r" :value="r">{{ roleLabel(r) }}</option></select>
          </UiField>
          <label class="flex items-center gap-2 text-[15px] sm:col-span-2"><input v-model="edit.is_active" type="checkbox" :disabled="sel.id === me?.id" />{{ t('admin.users.active') }}</label>
          <div class="sm:col-span-2"><UiButton type="submit" size="sm">{{ t('common.save') }}</UiButton></div>
        </form>

        <div v-if="sel.memberships?.length" class="rounded-xl bg-paper p-3 text-sm">
          <p class="font-semibold">{{ t('admin.users.memberships') }}</p>
          <ul class="mt-1"><li v-for="m in sel.memberships" :key="m.id">{{ m.organization }}, {{ t('org.roles.' + m.role) }}<span v-if="!m.is_active" class="text-muted"> ({{ t('admin.users.disabled') }})</span></li></ul>
        </div>

        <div class="space-y-3 border-t border-line pt-4">
          <p class="font-semibold text-night">{{ t('admin.users.password_title') }}</p>
          <div class="flex flex-wrap items-end gap-2">
            <UiButton size="sm" variant="secondary" :disabled="!sel.email" @click="resetLink"><UiIcon name="mail" class="size-4" />{{ t('admin.users.send_link') }}</UiButton>
            <UiField v-slot="{ id }" :label="t('admin.users.set_new')" class="flex-1"><input :id="id" v-model="newPassword" type="text" autocomplete="off" class="field-input" minlength="10" /></UiField>
            <UiButton size="sm" variant="secondary" :disabled="newPassword.length < 10" @click="setPassword">{{ t('admin.users.set') }}</UiButton>
          </div>
          <div class="flex flex-wrap gap-2">
            <UiButton size="sm" variant="secondary" @click="revoke"><UiIcon name="logout" class="size-4" />{{ t('admin.users.sign_out_all', { n: sel.sessions }) }}</UiButton>
            <UiButton v-if="sel.two_factor_enabled" size="sm" variant="secondary" @click="reset2fa"><UiIcon name="lock" class="size-4" />{{ t('admin.users.reset_2fa') }}</UiButton>
          </div>
        </div>

        <div v-if="type !== 'admin' && sel.is_active" class="space-y-3 border-t border-line pt-4">
          <p class="font-semibold text-night">{{ t('admin.users.login_as_title') }}</p>
          <p class="text-sm text-muted">{{ t('admin.users.login_as_text') }}</p>
          <template v-if="asOpen">
            <UiField v-slot="{ id }" :label="t('admin.users.reason')"><input :id="id" v-model="reason" class="field-input" minlength="5" maxlength="300" :placeholder="t('admin.users.reason_ph')" /></UiField>
            <UiButton variant="dark" :disabled="reason.trim().length < 5" @click="loginAs"><UiIcon name="eye" class="size-4" />{{ t('admin.users.login_as_go', { name: sel.name }) }}</UiButton>
          </template>
          <UiButton v-else variant="dark" size="sm" @click="asOpen = true"><UiIcon name="eye" class="size-4" />{{ t('admin.users.login_as') }}</UiButton>
        </div>

        <div v-if="sel.orders?.length" class="border-t border-line pt-4 text-sm">
          <p class="font-semibold text-night">{{ t('account.recent_orders') }}</p>
          <ul class="mt-2 space-y-1"><li v-for="o in sel.orders" :key="o.id" class="flex justify-between gap-2"><NuxtLink :to="localePath('/admin/orders') + '?code=' + o.code" class="font-display tabular font-semibold text-brand-600">{{ o.code }}</NuxtLink><span class="truncate">{{ o.event }}</span><span>{{ formatPaisa(o.total.paisa) }}</span></li></ul>
        </div>
      </div>
    </UiModal>

    <!-- Create -->
    <UiModal :open="createOpen" :title="t('admin.users.new_' + type)" @close="createOpen = false">
      <form class="grid gap-3" @submit.prevent="create">
        <UiField v-slot="{ id }" :label="t('checkout.name')"><input :id="id" v-model.trim="nu.name" class="field-input" required /></UiField>
        <UiField v-slot="{ id }" :label="t('checkout.email')" optional><input :id="id" v-model.trim="nu.email" type="email" class="field-input" /></UiField>
        <UiField v-slot="{ id }" :label="t('checkout.phone')" optional><input :id="id" v-model.trim="nu.phone" class="field-input" placeholder="01XXXXXXXXX" /></UiField>
        <UiField v-slot="{ id }" :label="t('auth.password')" :hint="t('admin.users.password_optional')" optional><input :id="id" v-model="nu.password" type="text" autocomplete="off" class="field-input" /></UiField>
        <UiField v-if="type === 'admin'" v-slot="{ id }" :label="t('admin.users.role')">
          <select :id="id" v-model="nu.platform_role" class="field-input"><option v-for="r in ['super_admin', 'manager']" :key="r" :value="r">{{ roleLabel(r) }}</option></select>
        </UiField>
        <UiButton type="submit">{{ t('admin.users.create') }}</UiButton>
      </form>
    </UiModal>
  </div>
</template>
