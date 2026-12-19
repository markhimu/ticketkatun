/**
 * Shared clock. SSR and the first client render use the same server timestamp (no hydration
 * mismatch); after mount it ticks every second.
 */
export function useNow() {
  const now = useState<number>('tk-now', () => Date.now())
  if (import.meta.client) {
    const ticking = useState<boolean>('tk-now-ticking', () => false)
    onMounted(() => {
      if (ticking.value) return
      ticking.value = true
      now.value = Date.now()
      setInterval(() => (now.value = Date.now()), 1000)
    })
  }
  return now
}

export function splitDuration(ms: number) {
  const s = Math.max(0, Math.floor(ms / 1000))
  return { days: Math.floor(s / 86400), hours: Math.floor((s % 86400) / 3600), minutes: Math.floor((s % 3600) / 60), seconds: s % 60 }
}

/** "2d 4h", "3h 12m", "8m" — compact, for badges. */
export function shortDuration(ms: number, t: (k: string, p?: any) => string): string {
  const d = splitDuration(ms)
  if (d.days > 0) return t('time.dh', { d: d.days, h: d.hours })
  if (d.hours > 0) return t('time.hm', { h: d.hours, m: d.minutes })
  return t('time.m', { m: Math.max(1, d.minutes) })
}
