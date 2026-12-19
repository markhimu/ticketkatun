import type { FetchOptions } from 'ofetch'

export interface ApiErrorBody {
  error: { code: string; message: string; details?: Record<string, unknown> & { fields?: Record<string, string[]> } }
}

export class ApiError extends Error {
  constructor(public status: number, public code: string, message: string, public details: Record<string, any> = {}) {
    super(message)
  }

  get fields(): Record<string, string[]> {
    return (this.details?.fields as Record<string, string[]>) || {}
  }
}

/** Address of the visitor during SSR, so rate limits and verify logs see the real client. */
function ssrForwardHeaders(): Record<string, string> {
  if (!import.meta.server) return {}
  const event = useRequestEvent()
  if (!event) return {}
  const h = event.node.req.headers
  const trusted = String(useRuntimeConfig().trustIpHeader || '').toLowerCase()
  const ip = (trusted && (h[trusted] as string)) || event.node.req.socket?.remoteAddress || ''
  return ip ? { 'x-forwarded-for': String(ip).split(',')[0]!.replace(/^::ffff:/, '') } : {}
}

/**
 * Single API client. Browser → same-origin /api/v1 (Nuxt BFF holds the session token in an
 * HttpOnly cookie); SSR → the same handler in-process. Gate/seller devices pass `bearer`.
 */
export async function api<T = any>(path: string, opts: FetchOptions<'json'> & { bearer?: string | null } = {}): Promise<T> {
  const method = (opts.method || 'GET').toUpperCase()
  const headers: Record<string, string> = { Accept: 'application/json', ...ssrForwardHeaders(), ...(opts.headers as Record<string, string> || {}) }
  if (method !== 'GET' && method !== 'HEAD') headers['X-Requested-With'] = 'TicketKatun'
  if (opts.bearer) headers.Authorization = 'Bearer ' + opts.bearer
  if (import.meta.client) {
    const org = useState<string | null>('tk-org').value
    if (org && path.startsWith('/organizer')) headers['X-Organization-Id'] = org
  }
  try {
    return await $fetch<T>('/api/v1' + path, { ...opts, method: method as any, headers, credentials: 'same-origin' } as any)
  } catch (e: any) {
    const status = e?.response?.status ?? 0
    const body = e?.data as ApiErrorBody | undefined
    if (import.meta.client && status === 401 && body?.error?.code === 'REAUTH_REQUIRED') {
      useState('tk-user-loaded').value = false
    }
    throw new ApiError(status, body?.error?.code || (status ? 'HTTP_' + status : 'NETWORK'), body?.error?.message || (status ? 'Request failed.' : 'No internet connection.'), (body?.error?.details as any) || {})
  }
}

/** Multipart upload (images are compressed to WebP in the browser first). */
export async function apiUpload<T = any>(path: string, file: Blob, filename: string, extra: Record<string, string> = {}): Promise<T> {
  const fd = new FormData()
  fd.append('file', file, filename)
  for (const [k, v] of Object.entries(extra)) fd.append(k, v)
  return api<T>(path, { method: 'POST', body: fd })
}

/** SSR-friendly GET for public pages (keyed, deduplicated, cached by Nuxt). */
export function usePublicApi<T = any>(key: string, path: string | (() => string), opts: { query?: any; watch?: any[]; lazy?: boolean } = {}) {
  return useAsyncData<T>(key, () => api<T>(typeof path === 'function' ? path() : path, { query: typeof opts.query === 'function' ? opts.query() : opts.query }), { watch: opts.watch, lazy: opts.lazy })
}

/** User-facing message for an error, never raw server text for 5xx. */
export function errorMessage(e: unknown, t: (k: string) => string): string {
  if (e instanceof ApiError) {
    if (e.status >= 500 || e.status === 0) return t(e.status === 0 ? 'errors.network' : 'errors.server')
    if (e.status === 429) return e.message || t('errors.rate_limited')
    return e.message
  }
  return t('errors.server')
}
