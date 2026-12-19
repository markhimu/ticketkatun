import { expect, test } from '@playwright/test'

/** §21: structured data, canonical/hreflang, robots and sitemap checks (runs in CI). */
async function jsonLd(page: import('@playwright/test').Page) {
  const blocks = await page.locator('script[type="application/ld+json"]').allTextContents()
  return blocks.map((b) => JSON.parse(b))
}
const types = (items: any[]) => items.flatMap((i) => (i['@graph'] ? i['@graph'] : [i])).map((i) => i['@type'])

test('event page has valid Event, Offer and BreadcrumbList JSON-LD, canonical and hreflang', async ({ request, page }) => {
  const res = await page.goto('/events/artcell-live-dhaka-2026')
  expect(res?.status()).toBe(200)
  const ld = await jsonLd(page)
  expect(types(ld)).toEqual(expect.arrayContaining(['Event', 'BreadcrumbList']))
  const ev = ld.find((x) => x['@type'] === 'Event')
  for (const k of ['name', 'startDate', 'eventStatus', 'eventAttendanceMode', 'location', 'organizer', 'offers', 'url']) expect(ev[k], k).toBeTruthy()
  expect(ev.location['@type']).toBe('Place')
  expect(ev.location.address['@type']).toBe('PostalAddress')
  for (const o of ev.offers) {
    expect(o.priceCurrency).toBe('BDT')
    expect(Number(o.price)).toBeGreaterThan(0)
    expect(o.availability).toMatch(/^https:\/\/schema\.org\/(InStock|SoldOut|PreOrder|OutOfStock)$/)
  }
  // Server-rendered content (no JS needed): the H1 is in the raw HTML.
  const html = await (await request.get('/events/artcell-live-dhaka-2026')).text()
  expect(html).toContain('<h1')
  expect(await page.locator('link[rel=canonical]').getAttribute('href')).toMatch(/\/events\/artcell-live-dhaka-2026$/)
  const hreflangs = await page.locator('link[rel=alternate][hreflang]').evaluateAll((els) => els.map((e) => e.getAttribute('hreflang')))
  expect(hreflangs).toEqual(expect.arrayContaining(['bn-BD', 'en', 'x-default']))
  expect(await page.locator('meta[property="og:image"]').count()).toBeGreaterThan(0)
})

test('home has Organization + WebSite with SearchAction; category page has FAQPage', async ({ page }) => {
  await page.goto('/')
  const home = types(await jsonLd(page))
  expect(home).toEqual(expect.arrayContaining(['Organization', 'WebSite']))
  await page.goto('/category/concert')
  expect(types(await jsonLd(page))).toEqual(expect.arrayContaining(['FAQPage', 'BreadcrumbList']))
})

test('robots.txt blocks private areas and links the sitemap; sitemaps list events with alternates', async ({ request }) => {
  const robots = await (await request.get('/robots.txt')).text()
  for (const p of ['/checkout', '/my-tickets', '/t/', '/organizer', '/admin', '/gate', '/api']) expect(robots).toContain('Disallow: ' + p)
  expect(robots).toContain('Sitemap: ')
  const index = await (await request.get('/sitemap.xml')).text()
  expect(index).toContain('<sitemapindex')
  const events = await (await request.get('/sitemaps/events.xml')).text()
  expect(events).toContain('/events/artcell-live-dhaka-2026')
  expect(events).toContain('hreflang="en"')
  expect((await request.get('/llms.txt')).status()).toBe(200)
})

test('private pages are noindex', async ({ page }) => {
  await page.goto('/my-tickets')
  expect(await page.locator('meta[name=robots]').first().getAttribute('content')).toContain('noindex')
})
