/**
 * §20.5: HSTS, nonce-based CSP, Referrer-Policy, Permissions-Policy (camera only on /gate),
 * X-Content-Type-Options, frame-ancestors 'none'. The nonce is added to every <script> tag Nuxt renders.
 */
export default defineNitroPlugin((nitro) => {
  nitro.hooks.hook('render:html', (html, { event }) => {
    // Web Crypto (works on Node and on Cloudflare Workers).
    const bytes = new Uint8Array(16)
    crypto.getRandomValues(bytes)
    const nonce = btoa(String.fromCharCode(...bytes))
    event.context.cspNonce = nonce
    const add = (s: string) => s.replace(/<script(?![^>]*\bnonce=)/g, `<script nonce="${nonce}"`)
    html.head = html.head.map(add)
    html.bodyPrepend = html.bodyPrepend.map(add)
    html.body = html.body.map(add)
    html.bodyAppend = html.bodyAppend.map(add)
  })

  nitro.hooks.hook('render:response', (response, { event }) => {
    const c = useRuntimeConfig()
    const api = new URL(c.public.apiBase).origin
    const nonce = event.context.cspNonce as string | undefined
    const path = event.path || '/'
    const isGate = /^\/(bn\/)?gate(\/|$|\?)/.test(path)
    const csp = [
      "default-src 'self'",
      `script-src 'self'${nonce ? ` 'nonce-${nonce}'` : ''} 'strict-dynamic' https://challenges.cloudflare.com`,
      "style-src 'self' 'unsafe-inline' https://accounts.google.com",
      `img-src 'self' data: blob: https: ${api}`,
      "font-src 'self'",
      `connect-src 'self' ${api} https://accounts.google.com`,
      'frame-src https://challenges.cloudflare.com https://accounts.google.com',
      "worker-src 'self' blob:",
      "manifest-src 'self'",
      "object-src 'none'",
      "base-uri 'self'",
      `form-action 'self' ${api}`,
      "frame-ancestors 'none'",
    ].join('; ')
    response.headers = {
      ...response.headers,
      'Content-Security-Policy': csp,
      'X-Content-Type-Options': 'nosniff',
      'Referrer-Policy': 'strict-origin-when-cross-origin',
      'X-Frame-Options': 'DENY',
      'Permissions-Policy': isGate ? 'camera=(self), microphone=(), geolocation=()' : 'camera=(), microphone=(), geolocation=()',
      ...(c.public.siteUrl.startsWith('https') ? { 'Strict-Transport-Security': 'max-age=63072000; includeSubDomains; preload' } : {}),
    }
  })
})
