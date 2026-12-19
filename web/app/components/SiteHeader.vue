<script setup lang="ts">
/** Public header. Over a photo hero (`overlay`) it is frosted glass; elsewhere solid white. */
const props = withDefaults(defineProps<{ overlay?: boolean }>(), { overlay: false })
const localePath = useLocalePath()
const switchLocalePath = useSwitchLocalePath()
const { locale, t } = useI18n()
const { user, fetchUser, logout, managedOrgs, homeFor } = useAuth()
const open = ref(false)
const menu = ref(false)
const searchOpen = ref(false)
const scrolled = ref(false)
const route = useRoute()
watch(() => route.fullPath, () => { open.value = false; menu.value = false; searchOpen.value = false })
onMounted(() => {
  fetchUser()
  const onScroll = () => (scrolled.value = window.scrollY > 40)
  onScroll()
  window.addEventListener('scroll', onScroll, { passive: true })
  onBeforeUnmount(() => window.removeEventListener('scroll', onScroll))
})
// Over the photo: white text on a transparent bar. Once scrolled past it: a solid light header.
const dark = computed(() => props.overlay && !scrolled.value)
const initials = computed(() => (user.value?.name || '?').split(/\s+/).map((p) => p[0]).slice(0, 2).join('').toUpperCase())
async function doLogout() {
  await logout()
  await navigateTo(localePath('/'))
}
const otherLocale = computed(() => (locale.value === 'bn' ? 'en' : 'bn'))
</script>

<template>
  <header
    :data-surface="overlay && !scrolled ? 'dark' : 'light'"
    class="top-0 z-40 w-full transition-[background-color,box-shadow] duration-300"
    :class="overlay ? ['fixed', scrolled ? 'glass-light shadow-[0_8px_30px_-12px_rgb(20_20_20/0.35)]' : 'bg-gradient-to-b from-night/70 to-transparent'] : 'sticky border-b border-line bg-white/90 backdrop-blur'"
  >
    <!-- Same size in every state; it slides into view on focus instead of changing its box. -->
    <a href="#main" class="absolute left-2 top-2 z-50 -translate-y-[200%] rounded-lg bg-white px-3 py-2 font-semibold text-ink shadow-md transition-transform focus:translate-y-0">{{ t('common.skip') }}</a>
    <div class="container-page flex h-16 items-center gap-2 sm:gap-3 lg:gap-6">
      <NuxtLink :to="localePath('/')" class="shrink-0" :aria-label="t('common.home')"><AppLogo :dark="dark" /></NuxtLink>

      <div class="hidden max-w-md flex-1 md:block"><SearchBox :dark="dark" /></div>

      <nav class="ml-auto hidden items-center gap-1 text-[15px] font-medium lg:flex" aria-label="Main" :class="dark ? 'text-white' : 'text-ink'">
        <NuxtLink :to="localePath('/events')" class="rounded-lg px-3 py-2" :class="dark ? 'hover:bg-white/10' : 'hover:bg-night/5'">{{ t('nav.events') }}</NuxtLink>
        <NuxtLink :to="localePath('/verify-ticket-guide')" class="rounded-lg px-3 py-2" :class="dark ? 'hover:bg-white/10' : 'hover:bg-night/5'">{{ t('nav.verify') }}</NuxtLink>
        <NuxtLink :to="localePath('/sell-tickets')" class="rounded-lg px-3 py-2" :class="dark ? 'hover:bg-white/10' : 'hover:bg-night/5'">{{ t('nav.sell') }}</NuxtLink>
      </nav>

      <div class="ml-auto flex items-center gap-0.5 sm:gap-1 lg:ml-0">
        <button type="button" class="rounded-lg p-2 md:hidden" :class="dark ? 'text-white hover:bg-white/10' : 'hover:bg-night/5'" :aria-label="t('common.search')" @click="searchOpen = !searchOpen">
          <UiIcon name="search" class="size-5" />
        </button>
        <NuxtLink :to="switchLocalePath(otherLocale)" :lang="otherLocale" class="rounded-lg px-2.5 py-2 text-sm font-semibold" :class="dark ? 'text-white hover:bg-white/10' : 'text-night hover:bg-night/5'">
          <span class="sm:hidden">{{ locale === 'bn' ? 'EN' : 'বাং' }}</span><span class="hidden sm:inline">{{ locale === 'bn' ? 'English' : 'বাংলা' }}</span>
        </NuxtLink>

        <div v-if="user" class="relative">
          <button type="button" class="flex items-center gap-2 rounded-full p-1 pr-2" :class="dark ? 'text-white hover:bg-white/10' : 'hover:bg-night/5'" :aria-expanded="menu" aria-haspopup="menu" @click="menu = !menu">
            <img v-if="user.avatar_url" :src="user.avatar_url" alt="" width="32" height="32" class="size-8 rounded-full object-cover" referrerpolicy="no-referrer" />
            <span v-else class="grid size-8 place-items-center rounded-full bg-marigold text-sm font-bold text-night">{{ initials }}</span>
            <span class="hidden max-w-32 truncate text-sm font-semibold sm:inline">{{ user.name.split(' ')[0] }}</span>
          </button>
          <div v-if="menu" role="menu" class="absolute right-0 top-full z-50 mt-2 w-60 overflow-hidden rounded-2xl border border-line bg-white py-1.5 text-[15px] text-ink shadow-2xl">
            <p class="truncate px-4 pb-2 pt-1.5 text-xs text-muted">{{ user.email || user.phone_masked }}</p>
            <NuxtLink role="menuitem" :to="localePath('/account')" class="flex items-center gap-2.5 px-4 py-2 hover:bg-night/5"><UiIcon name="dashboard" class="size-4 text-muted" />{{ t('account.nav.overview') }}</NuxtLink>
            <NuxtLink role="menuitem" :to="localePath('/account/tickets')" class="flex items-center gap-2.5 px-4 py-2 hover:bg-night/5"><UiIcon name="ticket" class="size-4 text-muted" />{{ t('nav.my_tickets') }}</NuxtLink>
            <NuxtLink role="menuitem" :to="localePath('/account/orders')" class="flex items-center gap-2.5 px-4 py-2 hover:bg-night/5"><UiIcon name="receipt" class="size-4 text-muted" />{{ t('account.nav.orders') }}</NuxtLink>
            <NuxtLink role="menuitem" :to="localePath('/account/profile')" class="flex items-center gap-2.5 px-4 py-2 hover:bg-night/5"><UiIcon name="user" class="size-4 text-muted" />{{ t('account.nav.profile') }}</NuxtLink>
            <template v-if="managedOrgs.length || user.type === 'admin'">
              <div class="my-1.5 border-t border-line" />
              <NuxtLink v-if="managedOrgs.length" role="menuitem" :to="localePath('/organizer')" class="flex items-center gap-2.5 px-4 py-2 hover:bg-night/5"><UiIcon name="building" class="size-4 text-muted" />{{ t('nav.organizer') }}</NuxtLink>
              <NuxtLink v-if="user.type === 'admin'" role="menuitem" :to="localePath('/admin')" class="flex items-center gap-2.5 px-4 py-2 hover:bg-night/5"><UiIcon name="shield" class="size-4 text-muted" />{{ t('nav.admin') }}</NuxtLink>
            </template>
            <div class="my-1.5 border-t border-line" />
            <button role="menuitem" type="button" class="flex w-full items-center gap-2.5 px-4 py-2 text-left hover:bg-night/5" @click="doLogout"><UiIcon name="logout" class="size-4 text-muted" />{{ t('nav.logout') }}</button>
          </div>
        </div>
        <UiButton v-else :to="localePath('/login')" size="sm" :variant="dark ? 'light' : 'dark'" class="ml-1"><UiIcon name="login" class="size-4" />{{ t('nav.login') }}</UiButton>

        <button type="button" class="rounded-lg p-2 lg:hidden" :class="dark ? 'text-white hover:bg-white/10' : 'hover:bg-night/5'" :aria-expanded="open" aria-controls="mobile-nav" :aria-label="t('common.menu')" @click="open = !open">
          <UiIcon :name="open ? 'x' : 'menu'" class="size-6" />
        </button>
      </div>
    </div>
    <div v-if="searchOpen" class="container-page pb-3 md:hidden"><SearchBox :dark="dark" autofocus @done="searchOpen = false" /></div>
    <div v-if="open" id="mobile-nav" class="border-t border-line bg-white text-ink lg:hidden">
      <nav class="container-page flex flex-col py-2 text-[16px]">
        <NuxtLink :to="localePath('/events')" class="rounded-lg px-3 py-3 hover:bg-night/5">{{ t('nav.events') }}</NuxtLink>
        <NuxtLink :to="localePath(user ? '/account/tickets' : '/my-tickets')" class="rounded-lg px-3 py-3 hover:bg-night/5">{{ t('nav.my_tickets') }}</NuxtLink>
        <NuxtLink :to="localePath('/verify-ticket-guide')" class="rounded-lg px-3 py-3 hover:bg-night/5">{{ t('nav.verify') }}</NuxtLink>
        <NuxtLink :to="localePath('/sell-tickets')" class="rounded-lg px-3 py-3 hover:bg-night/5">{{ t('nav.sell') }}</NuxtLink>
        <NuxtLink v-if="user" :to="localePath(homeFor(user))" class="rounded-lg px-3 py-3 font-semibold hover:bg-night/5">{{ t('account.nav.dashboard') }}</NuxtLink>
      </nav>
    </div>
  </header>
</template>
