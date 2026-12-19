<script setup lang="ts">
const { t } = useI18n()
useHead({ title: t('auth.admin_login_title') + ' | TicketKatun', meta: [{ name: 'robots', content: 'noindex, nofollow' }] })
</script>

<template>
  <AuthStaffLogin portal="admin" :title="t('auth.admin_login_title')" :subtitle="t('auth.admin_login_sub')" />
</template>
