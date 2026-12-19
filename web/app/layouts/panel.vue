<script setup lang="ts">
const route = useRoute()
const { t, locale } = useI18n()
const localePath = useLocalePath()
const switchLocalePath = useSwitchLocalePath()
const { user, org, managedOrgs, logout, isAdminActing, isSuperAdmin } = useAuth()
const actingName = ref('')
onMounted(() => { actingName.value = sessionStorage.getItem('tk-admin-org-name') || '' })
function leaveOrg() {
  sessionStorage.removeItem('tk-admin-org')
  sessionStorage.removeItem('tk-admin-org-name')
  org.value = null
  navigateTo(localePath('/admin/organizations'))
}
const isAdmin = computed(() => route.path.includes('/admin'))
const navOpen = ref(false)
watch(() => route.fullPath, () => (navOpen.value = false))
const nav = computed<[string, string][]>(() => isAdmin.value
  ? [
      ['admin.nav.overview', '/admin'], ['admin.nav.users', '/admin/users'], ['admin.nav.organizations', '/admin/organizations'], ['admin.nav.events', '/admin/events'],
      ['admin.nav.tickets', '/admin/tickets'], ['admin.nav.orders', '/admin/orders'], ['admin.nav.finance', '/admin/finance'],
      ['admin.nav.rules', '/admin/rules'], ['admin.nav.fraud', '/admin/fraud'], ['admin.nav.cms', '/admin/cms'],
      // Managers do not see platform settings (the API refuses them too).
      ...(isSuperAdmin.value ? [['admin.nav.settings', '/admin/settings'] as [string, string]] : []), ['admin.nav.audit', '/admin/audit'],
    ]
  : [
      ['org.dashboard', '/organizer'], ['org.events', '/organizer/events'], ['org.team', '/organizer/team'],
      ['org.devices', '/organizer/devices'], ['org.settlements', '/organizer/settlements'], ['org.settings', '/organizer/settings'],
    ])
function active(p: string) {
  const full = localePath(p)
  return p === '/organizer' || p === '/admin' ? route.path === full : route.path.startsWith(full)
}
async function doLogout() {
  const wasAdmin = user.value?.type === 'admin'
  await logout()
  await navigateTo(localePath(wasAdmin ? '/admin/login' : '/organizer/login'))
}
function switchOrg(id: string) {
  org.value = id
  reloadNuxtApp({ path: localePath('/organizer') })
}
useHead({ meta: [{ name: 'robots', content: 'noindex, nofollow' }] })
</script>

<template>
  <div class="min-h-screen bg-surface">
    <ImpersonationBanner />
    <div v-if="!isAdmin && isAdminActing" class="bg-night text-white">
      <div class="flex flex-wrap items-center gap-3 px-4 py-2 text-sm">
        <UiIcon name="shield" class="size-4 text-marigold" />
        <span class="font-semibold">{{ t('admin.acting_as', { org: actingName }) }}</span>
        <button type="button" class="ml-auto rounded-lg bg-white/10 px-3 py-1 font-semibold hover:bg-white/20" @click="leaveOrg">{{ t('admin.back_to_admin') }}</button>
      </div>
    </div>
    <header class="sticky top-0 z-30 flex h-14 items-center gap-3 border-b border-line bg-white px-4">
      <button type="button" class="rounded p-1.5 hover:bg-surface lg:hidden" :aria-expanded="navOpen" :aria-label="t('common.menu')" @click="navOpen = !navOpen"><UiIcon name="menu" class="size-5" /></button>
      <NuxtLink :to="localePath('/')" :aria-label="t('common.home')"><AppLogo size="sm" /></NuxtLink>
      <span class="hidden text-sm text-muted sm:inline">{{ isAdmin ? t('nav.admin') : t('nav.organizer') }}</span>
      <div class="ml-auto flex items-center gap-2 text-sm">
        <label v-if="!isAdmin && managedOrgs.length > 1" class="hidden sm:block"><span class="sr-only">{{ t('org.settings') }}</span>
          <select :value="org" class="field-input py-1.5" @change="switchOrg(($event.target as HTMLSelectElement).value)"><option v-for="m in managedOrgs" :key="m.organization_id" :value="m.organization_id">{{ m.organization }}</option></select>
        </label>
        <NuxtLink :to="switchLocalePath(locale === 'bn' ? 'en' : 'bn')" class="rounded px-2 py-1 font-semibold text-brand-600 hover:bg-brand-50">{{ locale === 'bn' ? 'EN' : 'বাং' }}</NuxtLink>
        <span class="hidden text-muted md:inline">{{ user?.name }}</span>
        <button type="button" class="flex min-h-10 items-center gap-1.5 whitespace-nowrap rounded-lg px-2.5 hover:bg-surface" :aria-label="t('nav.logout')" @click="doLogout"><UiIcon name="logout" class="size-4" /><span class="hidden sm:inline">{{ t('nav.logout') }}</span></button>
      </div>
    </header>
    <div class="flex">
      <nav class="fixed inset-y-14 left-0 z-20 w-56 overflow-y-auto border-r border-line bg-white p-3 transition-transform lg:sticky lg:top-14 lg:h-[calc(100vh-3.5rem)] lg:translate-x-0" :class="navOpen ? 'translate-x-0' : '-translate-x-full'" aria-label="Panel">
        <NuxtLink v-for="[k, p] in nav" :key="p" :to="localePath(p)" class="block rounded-lg px-3 py-2 text-[15px]" :class="active(p) ? 'bg-brand-50 font-semibold text-brand-700' : 'hover:bg-surface'">{{ t(k) }}</NuxtLink>
      </nav>
      <main id="main" class="min-w-0 flex-1 p-4 sm:p-6">
        <slot />
      </main>
    </div>
    <PasswordConfirmModal />
  </div>
</template>
