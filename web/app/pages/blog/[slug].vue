<script setup lang="ts">
const slug = String(useRoute().params.slug)
const { t, locale } = useI18n()
const { tx } = useLocaleText()
const localePath = useLocalePath()
const config = useRuntimeConfig()
const { data, error } = await usePublicApi<{ data: any }>('post-' + slug, '/public/posts/' + slug)
if (error.value) throw createError({ statusCode: 404, statusMessage: 'Not found', fatal: true })
const p = computed(() => data.value!.data)
useSeo(() => ({ title: p.value.seo_title || tx(p.value, 'title'), description: p.value.seo_description || tx(p.value, 'excerpt'), image: p.value.cover, type: 'article' }))
useJsonLd(() => ({
  '@context': 'https://schema.org', '@type': 'Article', headline: tx(p.value, 'title'), datePublished: p.value.published_at, dateModified: p.value.updated_at,
  image: p.value.cover || undefined, author: { '@type': 'Organization', name: 'TicketKatun' }, publisher: { '@type': 'Organization', name: 'TicketKatun', logo: { '@type': 'ImageObject', url: config.public.siteUrl + '/icons/favicon.svg' } },
  mainEntityOfPage: config.public.siteUrl + localePath('/blog/' + slug), inLanguage: locale.value === 'bn' ? 'bn-BD' : 'en',
}))
</script>

<template>
  <article class="container-page max-w-3xl py-8">
    <Breadcrumbs :items="[{ label: t('nav.blog'), to: localePath('/blog') }, { label: tx(p, 'title') }]" />
    <h1 class="mt-3 text-3xl font-bold">{{ tx(p, 'title') }}</h1>
    <p class="mt-1 text-sm text-muted"><time :datetime="p.published_at">{{ formatEventDate(p.published_at, locale, false) }}</time></p>
    <!-- eslint-disable-next-line vue/no-v-html -- sanitized server-side -->
    <div class="prose-tk mt-6" v-html="tx(p, 'body')" />
  </article>
</template>
