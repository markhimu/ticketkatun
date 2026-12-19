/** Sitemap index (§21.1). Children are generated from the API's sitemap data. */
export default defineCachedEventHandler(async (event) => {
  const site = useRuntimeConfig().public.siteUrl
  const parts = ['events', 'categories', 'cities', 'city-categories', 'venues', 'organizers', 'posts', 'pages']
  setHeader(event, 'Content-Type', 'application/xml; charset=utf-8')
  const now = new Date().toISOString()
  return `<?xml version="1.0" encoding="UTF-8"?>\n<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">${parts.map((p) => `<sitemap><loc>${site}/sitemaps/${p}.xml</loc><lastmod>${now}</lastmod></sitemap>`).join('')}</sitemapindex>`
}, { maxAge: 600, name: 'sitemap-index' })
