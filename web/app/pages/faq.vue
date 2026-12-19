<script setup lang="ts">
const { t } = useI18n()
const { data } = await usePublicApi<{ data: any[] }>('faqs', '/public/faqs')
useSeo(() => ({ title: t('footer.faq'), description: t('home.meta') }))
</script>

<template>
  <div class="container-page max-w-3xl py-8">
    <Breadcrumbs :items="[{ label: t('footer.faq') }]" />
    <h1 class="mb-6 mt-3 text-3xl font-bold">{{ t('footer.faq') }}</h1>
    <FaqList :items="data?.data || []" />
  </div>
</template>
