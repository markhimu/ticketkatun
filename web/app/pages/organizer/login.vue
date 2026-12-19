<script setup lang="ts">
const { t } = useI18n()
const localePath = useLocalePath()
useHead({ title: t('auth.organizer_login_title') + ' | TicketKatun', meta: [{ name: 'robots', content: 'noindex' }] })
</script>

<template>
  <AuthStaffLogin portal="organizer" :title="t('auth.organizer_login_title')" :subtitle="t('auth.organizer_login_sub')">
    <p class="mt-6 border-t border-line pt-5 text-center text-sm text-muted">
      {{ t('auth.organizer_new_q') }} <NuxtLink :to="localePath('/register-organizer')" class="font-semibold text-brand-600 hover:underline">{{ t('auth.organizer_cta') }}</NuxtLink>
    </p>
    <p class="mt-2 text-center text-sm text-muted">{{ t('auth.staff_device_hint') }} <NuxtLink :to="localePath('/gate')" class="font-semibold text-brand-600 hover:underline">/gate</NuxtLink> {{ t('auth.or') }} <NuxtLink :to="localePath('/sales')" class="font-semibold text-brand-600 hover:underline">/sales</NuxtLink></p>
  </AuthStaffLogin>
</template>
