/* Minimal service worker for the gate PWA: caches the app shell only (spec §4).
   Scans always go to the network; v1 is online-only (spec §2). */
const CACHE = 'tk-gate-shell-v1'
const SHELL = ['/gate', '/manifest.webmanifest', '/icons/favicon.svg']

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(SHELL)).then(() => self.skipWaiting()))
})
self.addEventListener('activate', (e) => {
  e.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k)))).then(() => self.clients.claim()))
})
self.addEventListener('fetch', (e) => {
  const url = new URL(e.request.url)
  if (e.request.method !== 'GET' || url.origin !== self.location.origin) return
  // Same-origin static assets: cache first. Navigations to /gate: network first, shell as fallback.
  if (url.pathname.startsWith('/_nuxt/') || url.pathname.startsWith('/fonts/')) {
    e.respondWith(caches.open(CACHE).then(async (c) => (await c.match(e.request)) || fetch(e.request).then((r) => { if (r.ok) c.put(e.request, r.clone()); return r })))
  } else if (e.request.mode === 'navigate' && url.pathname.startsWith('/gate')) {
    e.respondWith(fetch(e.request).catch(() => caches.match('/gate')))
  }
})
