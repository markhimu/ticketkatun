/** Title, description, canonical, hreflang and OG/Twitter tags for public pages (§21.1). */
export function useSeo(input: () => { title: string; description?: string; image?: string | null; noindex?: boolean; type?: string }) {
  const config = useRuntimeConfig()
  const route = useRoute()
  const i18nHead = useLocaleHead({ seo: true } as any)
  const v = computed(input)
  const fullTitle = computed(() => (v.value.title ? `${v.value.title} | TicketKatun` : 'TicketKatun'))
  useHead(() => ({
    htmlAttrs: { lang: i18nHead.value.htmlAttrs?.lang },
    link: [...(i18nHead.value.link || []).filter((l: any) => l.rel !== 'canonical'), { rel: 'canonical', href: config.public.siteUrl + route.path }],
    meta: [...(i18nHead.value.meta || [])],
  }))
  useSeoMeta({
    title: () => fullTitle.value,
    description: () => v.value.description || '',
    ogTitle: () => fullTitle.value,
    ogDescription: () => v.value.description || '',
    ogImage: () => v.value.image || config.public.siteUrl + '/og-default.png',
    ogUrl: () => config.public.siteUrl + route.path,
    ogType: () => (v.value.type || 'website') as any,
    ogSiteName: 'TicketKatun',
    twitterCard: 'summary_large_image',
    robots: () => (v.value.noindex ? 'noindex, nofollow' : 'index, follow'),
  })
}

/** Adds a JSON-LD <script>. Values are JSON-encoded with "<" escaped. */
export function useJsonLd(data: () => Record<string, any> | null) {
  useHead(() => {
    const d = data()
    if (!d) return {}
    const kind = String(d['@type'] || (d['@graph'] ? 'graph' : 'data'))
    return { script: [{ key: 'ld-' + kind, type: 'application/ld+json', innerHTML: JSON.stringify(d).replace(/</g, '\\u003c') }] }
  })
}
