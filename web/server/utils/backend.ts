/** Server-side fetch to the Laravel API (used by sitemap, robots, llms routes). */
export async function backend<T = any>(path: string): Promise<T> {
  const c = useRuntimeConfig()
  const base = (c.apiInternal || c.public.apiBase).replace(/\/$/, '')
  return await $fetch<T>(base + '/api/v1' + path, { headers: { Accept: 'application/json' }, timeout: 15000 })
}

export function xmlEscape(s: string): string {
  return s.replace(/[<>&'"]/g, (c) => ({ '<': '&lt;', '>': '&gt;', '&': '&amp;', "'": '&apos;', '"': '&quot;' })[c]!)
}

/** One <url> with en (default) + bn alternates (hreflang) for a path. */
export function urlEntry(site: string, path: string, lastmod?: string | null): string {
  const en = site + path
  const bn = site + '/bn' + (path === '/' ? '' : path)
  const alt = `<xhtml:link rel="alternate" hreflang="en" href="${xmlEscape(en)}"/><xhtml:link rel="alternate" hreflang="bn-BD" href="${xmlEscape(bn)}"/><xhtml:link rel="alternate" hreflang="x-default" href="${xmlEscape(en)}"/>`
  const lm = lastmod ? `<lastmod>${new Date(lastmod).toISOString()}</lastmod>` : ''
  return `<url><loc>${xmlEscape(bn)}</loc>${lm}${alt}</url><url><loc>${xmlEscape(en)}</loc>${lm}${alt}</url>`
}

export function urlset(body: string): string {
  return `<?xml version="1.0" encoding="UTF-8"?>\n<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">${body}</urlset>`
}
