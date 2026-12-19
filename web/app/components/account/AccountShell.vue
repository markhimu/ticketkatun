<script setup lang="ts">
/** Buyer dashboard frame: greeting + tab navigation. */
defineProps<{ title: string }>()
const { t } = useI18n()
const localePath = useLocalePath()
const route = useRoute()
const { user } = useAuth()
const tabs = [
  ['account.nav.overview', '/account', 'dashboard'], ['account.nav.tickets', '/account/tickets', 'ticket'], ['account.nav.orders', '/account/orders', 'receipt'],
  ['account.nav.profile', '/account/profile', 'user'], ['account.nav.security', '/account/security', 'lock'],
] as const
const active = (p: string) => (p === '/account' ? route.path === localePath(p) : route.path.startsWith(localePath(p)))
useHead({ meta: [{ name: 'robots', content: 'noindex, nofollow' }] })
</script>

<template>
  <div class="container-page py-8 sm:py-10">
    <p class="text-[15px] text-muted">{{ t('account.hello', { name: user?.name?.split(' ')[0] || '' }) }}</p>
    <h1 class="font-display mt-1 text-2xl font-bold text-night sm:text-3xl">{{ title }}</h1>
    <nav class="scroll-rail mt-6 border-b border-line" :aria-label="t('account.nav.label')">
      <NuxtLink v-for="[k, p, icon] in tabs" :key="p" :to="localePath(p)" class="-mb-px flex shrink-0 items-center gap-2 border-b-2 px-3 py-3 text-[15px] font-semibold"
        :class="active(p) ? 'border-brand-500 text-night' : 'border-transparent text-muted hover:text-ink'" :aria-current="active(p) ? 'page' : undefined">
        <UiIcon :name="icon" class="size-4" />{{ t(k) }}
      </NuxtLink>
    </nav>
    <div class="mt-8"><slot /></div>
  </div>
</template>
