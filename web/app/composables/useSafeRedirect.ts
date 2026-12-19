/** Only same-site relative paths are accepted as post-login redirects (no open redirect). */
export function safeRedirect(target: unknown, fallback: string): string {
  const s = typeof target === 'string' ? target : ''
  return s.startsWith('/') && !s.startsWith('//') && !s.startsWith('/\\') ? s : fallback
}
