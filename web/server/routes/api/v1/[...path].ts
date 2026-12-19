/**
 * Same-origin proxy to the Laravel API (BFF). See server/utils/bff.ts.
 *
 * CSRF: the session cookie is SameSite=Lax, and every state-changing request must carry our
 * X-Requested-With header from our own origin (a cross-site form or fetch cannot do both).
 */
const AUTH_PATH = /^\/api\/v1\/(auth\/|admin\/users\/(customer|user)\/[^/]+\/impersonate$)/
const CACHEABLE = /^\/api\/v1\/public\/(?!verify)/

export default defineEventHandler(async (event) => {
  const method = event.method.toUpperCase()
  const path = event.path

  if (!['GET', 'HEAD', 'OPTIONS'].includes(method)) {
    const origin = getHeader(event, 'origin')
    const host = getHeader(event, 'x-forwarded-host') || getHeader(event, 'host')
    let sameOrigin = true
    if (origin) {
      try { sameOrigin = new URL(origin).host === host } catch { sameOrigin = false }
    }
    if (getHeader(event, 'x-requested-with') !== 'TicketKatun' || !sameOrigin) {
      setResponseStatus(event, 403)
      return { error: { code: 'CSRF_BLOCKED', message: 'Request blocked. Reload the page and try again.', details: {} } }
    }
  }

  const headers = upstreamHeaders(event)
  const url = apiOrigin() + path

  // Public, anonymous reads are served from a short shared cache.
  if (method === 'GET' && CACHEABLE.test(path) && !getHeader(event, 'authorization')) {
    const entry = await cachedPublicGet(url, { accept: 'application/json', 'x-forwarded-for': headers['x-forwarded-for']! })
    setResponseStatus(event, entry.status)
    setResponseHeader(event, 'content-type', entry.type)
    setResponseHeader(event, 'cache-control', 'public, max-age=15, stale-while-revalidate=60')
    return entry.body
  }

  const body = ['GET', 'HEAD'].includes(method) ? undefined : await readRawBody(event, false)
  let res: Response
  try {
    res = await fetch(url, { method, headers, body: body as any, redirect: 'manual' })
  } catch {
    setResponseStatus(event, 502)
    return { error: { code: 'UPSTREAM_DOWN', message: 'The service is not reachable. Try again in a moment.', details: {} } }
  }
  setResponseStatus(event, res.status)
  copyResponseHeaders(event, res)

  // An expired "log in as" session falls back to the admin's own session.
  if (res.status === 401 && getCookie(event, ADMIN_COOKIE) && !getHeader(event, 'authorization')) {
    setSession(event, SESSION_COOKIE, getCookie(event, ADMIN_COOKIE)!)
    dropSession(event, ADMIN_COOKIE)
  } else if (res.status === 401 && getCookie(event, SESSION_COOKIE) && !getHeader(event, 'authorization')) {
    // Expired or revoked session: forget it so the site shows the logged-out state.
    dropSession(event, SESSION_COOKIE)
  }

  const type = res.headers.get('content-type') || ''
  if (AUTH_PATH.test(path) && type.includes('application/json')) {
    const data: any = await res.json().catch(() => ({}))
    if (data?.auth?.token) {
      const current = getCookie(event, SESSION_COOKIE)
      if (data.auth.impersonating && current && !getCookie(event, ADMIN_COOKIE)) {
        setSession(event, ADMIN_COOKIE, current)
      }
      setSession(event, SESSION_COOKIE, data.auth.token, data.auth.expires_at)
      delete data.auth.token
    }
    if (data?.auth_clear) {
      dropSession(event, SESSION_COOKIE)
      dropSession(event, ADMIN_COOKIE)
    }
    if (data?.auth_restore) {
      const admin = getCookie(event, ADMIN_COOKIE)
      if (admin) setSession(event, SESSION_COOKIE, admin)
      else dropSession(event, SESSION_COOKIE)
      dropSession(event, ADMIN_COOKIE)
    }
    return data
  }

  if (!res.body) return null
  return sendStream(event, res.body as any)
})
