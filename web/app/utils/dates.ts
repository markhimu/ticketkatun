/** Event times are shown in Asia/Dhaka regardless of the visitor's device. */
export function formatEventDate(iso: string | null | undefined, locale: string, withTime = true): string {
  if (!iso) return ''
  const d = new Date(iso)
  return new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD-u-nu-latn' : 'en-GB', {
    timeZone: 'Asia/Dhaka', weekday: 'short', day: 'numeric', month: 'short', year: 'numeric',
    ...(withTime ? { hour: 'numeric', minute: '2-digit', hour12: true } : {}),
  }).format(d)
}

export function formatTime(iso: string | null | undefined, locale: string): string {
  if (!iso) return ''
  return new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD-u-nu-latn' : 'en-GB', { timeZone: 'Asia/Dhaka', hour: 'numeric', minute: '2-digit', hour12: true }).format(new Date(iso))
}

export function dayMonth(iso: string, locale: string): { day: string; month: string } {
  const d = new Date(iso)
  const loc = locale === 'bn' ? 'bn-BD-u-nu-latn' : 'en-GB'
  return {
    day: new Intl.DateTimeFormat(loc, { timeZone: 'Asia/Dhaka', day: 'numeric' }).format(d),
    month: new Intl.DateTimeFormat(loc, { timeZone: 'Asia/Dhaka', month: 'short' }).format(d),
  }
}
