/** robots.txt (§21.1). Reputable AI crawlers are allowed unless the admin blocks them. */
export default defineCachedEventHandler(async (event) => {
  const site = useRuntimeConfig().public.siteUrl
  let blockAi = false
  try { blockAi = !!(await backend<any>('/public/settings')).data.block_ai_crawlers } catch { /* default allow */ }
  const disallow = ['/checkout', '/my-tickets', '/t/', '/v/', '/organizer', '/admin', '/gate', '/api', '/account', '/bn/checkout', '/bn/my-tickets', '/bn/t/', '/bn/v/', '/bn/organizer', '/bn/admin', '/bn/gate', '/bn/account']
  const lines = ['User-agent: *', 'Allow: /', ...disallow.map((p) => 'Disallow: ' + p), '']
  if (blockAi) for (const bot of ['GPTBot', 'ClaudeBot', 'PerplexityBot', 'Google-Extended', 'CCBot']) lines.push('User-agent: ' + bot, 'Disallow: /', '')
  lines.push('Sitemap: ' + site + '/sitemap.xml')
  setHeader(event, 'Content-Type', 'text/plain; charset=utf-8')
  return lines.join('\n') + '\n'
}, { maxAge: 600, name: 'robots' })
