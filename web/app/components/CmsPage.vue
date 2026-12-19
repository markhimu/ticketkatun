<script setup lang="ts">
/** Renders an admin-editable CMS page (HTML sanitized server-side). */
const props = defineProps<{ slug: string }>()
const { tx } = useLocaleText()
const { data, error } = await usePublicApi<{ data: Record<string, any> }>('page-' + props.slug, '/public/pages/' + props.slug)
if (error.value) throw createError({ statusCode: 404, statusMessage: 'Not found', fatal: true })
const page = computed(() => data.value?.data)
useSeo(() => ({ title: tx(page.value, 'title'), description: page.value?.seo_description || '' }))
</script>

<template>
  <div class="container-page max-w-3xl py-8">
    <Breadcrumbs :items="[{ label: tx(page, 'title') }]" />
    <h1 class="font-display mt-4 text-3xl font-bold text-night">{{ tx(page, 'title') }}</h1>
    <!-- eslint-disable-next-line vue/no-v-html -- sanitized by App\Support\HtmlSanitizer -->
    <div class="prose-tk mt-4" v-html="tx(page, 'body')" />
    <slot />
  </div>
</template>
