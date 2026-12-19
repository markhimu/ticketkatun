import tailwindcss from '@tailwindcss/vite'

const siteUrl = process.env.NUXT_PUBLIC_SITE_URL || 'http://localhost:3000'
const noIndex = { 'X-Robots-Tag': 'noindex, nofollow', 'Cache-Control': 'no-store, private' }
const panel = { ssr: false, headers: noIndex }
const listing = { swr: 300 }
const eventPage = { swr: 60 }
const noStore = { headers: noIndex }

/** Every rule for both the English (default) path and the /bn twin. */
function both(rules: Record<string, any>): Record<string, any> {
  const out: Record<string, any> = {}
  for (const [path, rule] of Object.entries(rules)) {
    out[path] = rule
    out['/bn' + (path === '/' ? '' : path)] = rule
  }
  return out
}

const routeRules = {
  ...both({
    '/': listing,
    '/events': listing,
    '/events/**': eventPage,
    '/category/**': listing,
    '/city/**': listing,
    '/venues/**': listing,
    '/organizers/**': listing,
    '/blog/**': listing,
    // Never cached, never indexed.
    '/t/**': noStore,
    '/v/**': noStore,
    '/checkout/**': noStore,
    '/my-tickets/**': noStore,
    '/my-tickets': noStore,
    '/login': noStore,
    '/register': noStore,
    // Client-side areas (§2): buyer account, organizer, admin, gate.
    '/account/**': panel,
    '/account': panel,
    '/organizer/**': panel,
    '/admin/**': panel,
    '/gate/**': panel,
    '/gate': panel,
    '/sales/**': panel,
    '/sales': panel,
  }),
  '/api/**': { headers: { 'X-Robots-Tag': 'noindex' } },
  '/fonts/**': { headers: { 'Cache-Control': 'public, max-age=31536000, immutable' } },
  '/images/**': { headers: { 'Cache-Control': 'public, max-age=2592000' } },
}

export default defineNuxtConfig({
  compatibilityDate: '2026-12-01',
  devtools: { enabled: false },
  modules: ['@nuxtjs/i18n'],
  css: ['~/assets/css/main.css'],
  vite: { plugins: [tailwindcss()] },

  runtimeConfig: {
    // Server-side base of the Laravel API (internal address in production). The browser never calls it directly.
    apiInternal: process.env.NUXT_API_INTERNAL || '',
    // Header holding the real visitor IP when behind a proxy/CDN (e.g. "cf-connecting-ip"). Empty = socket address.
    trustIpHeader: process.env.NUXT_TRUST_IP_HEADER || '',
    // Shared secret with the API (TK_BFF_SECRET there): lets Laravel trust X-TK-Client-IP from this server only.
    // Needed when Nuxt and Laravel are on different hosts (e.g. Nuxt on Cloudflare Workers).
    bffSecret: process.env.NUXT_BFF_SECRET || '',
    public: {
      apiBase: process.env.NUXT_PUBLIC_API_BASE || 'http://localhost:8000',
      siteUrl,
      turnstileSiteKey: process.env.NUXT_PUBLIC_TURNSTILE_SITE_KEY || '',
    },
  },

  app: {
    head: {
      htmlAttrs: { lang: 'en' },
      meta: [
        { name: 'viewport', content: 'width=device-width, initial-scale=1, viewport-fit=cover' },
        { name: 'theme-color', content: '#141414' },
        { name: 'format-detection', content: 'telephone=no' },
      ],
      link: [
        // Favicons from the logo pack (App_Icon).
        { rel: 'icon', type: 'image/svg+xml', href: '/icons/favicon.svg' },
        { rel: 'icon', type: 'image/png', sizes: '32x32', href: '/icons/icon-32.png' },
        { rel: 'apple-touch-icon', sizes: '180x180', href: '/icons/icon-180.png' },
        { rel: 'preload', as: 'font', type: 'font/woff2', href: '/fonts/unbounded-latin-var.woff2', crossorigin: '' },
        { rel: 'preload', as: 'font', type: 'font/woff2', href: '/fonts/hind-siliguri-latin-400.woff2', crossorigin: '' },
      ],
    },
  },

  i18n: {
    baseUrl: siteUrl,
    strategy: 'prefix_except_default',
    defaultLocale: 'en',
    detectBrowserLanguage: false,
    locales: [
      { code: 'en', language: 'en', name: 'English', file: 'en.json' },
      { code: 'bn', language: 'bn-BD', name: 'বাংলা', file: 'bn.json' },
    ],
  },

  routeRules,

  nitro: {
    compressPublicAssets: true,
    // Default: cPanel "Setup Node.js App" (Passenger) runs .output/server/index.mjs.
    // NITRO_PRESET=cloudflare_module builds for Cloudflare Workers into .output-cloudflare (see docs/DEPLOY.md).
    preset: process.env.NITRO_PRESET || 'node-server',
    // NUXT_OUTPUT_DIR lets deploy/build-release.ps1 build release copies without touching the local .output.
    output: { dir: process.env.NUXT_OUTPUT_DIR || ((process.env.NITRO_PRESET || '').startsWith('cloudflare') ? '.output-cloudflare' : '.output') },
    // Page cache in memory: a restart (every deploy) starts clean, so no stale HTML after a release.
    storage: { cache: { driver: 'memory' } },
  },

  experimental: { payloadExtraction: true },
  typescript: { strict: true },
})
