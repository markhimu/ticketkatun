export default defineCachedEventHandler(async (event) => {
  const part = String(getRouterParam(event, 'part') || '').replace(/\.xml$/, '')
  const site = useRuntimeConfig().public.siteUrl
  const d = await backend<any>('/public/sitemap')
  let body = ''
  switch (part) {
    case 'events': body = d.events.map((e: any) => urlEntry(site, '/events/' + e.slug, e.lastmod)).join(''); break
    case 'categories': body = d.categories.map((c: any) => urlEntry(site, '/category/' + c.slug, c.updated_at)).join(''); break
    case 'cities': body = d.cities.map((c: any) => urlEntry(site, '/city/' + c.slug, c.updated_at)).join(''); break
    case 'city-categories': body = d.city_categories.map((c: any) => urlEntry(site, `/city/${c.city}/${c.category}`, c.lastmod)).join(''); break
    case 'venues': body = d.venues.map((v: any) => urlEntry(site, '/venues/' + v.slug, v.updated_at)).join(''); break
    case 'organizers': body = d.organizers.map((o: any) => urlEntry(site, '/organizers/' + o.slug, o.updated_at)).join(''); break
    case 'posts': body = urlEntry(site, '/blog') + d.posts.map((p: any) => urlEntry(site, '/blog/' + p.slug, p.updated_at)).join(''); break
    case 'pages':
      body = [urlEntry(site, '/'), urlEntry(site, '/events'), urlEntry(site, '/sell-tickets'), urlEntry(site, '/faq'), ...d.pages.map((p: any) => urlEntry(site, '/' + p.slug, p.updated_at))].join('')
      break
    default:
      throw createError({ statusCode: 404 })
  }
  setHeader(event, 'Content-Type', 'application/xml; charset=utf-8')
  return urlset(body)
}, { maxAge: 600, name: 'sitemap-part', getKey: (e) => String(getRouterParam(e, 'part')) })
