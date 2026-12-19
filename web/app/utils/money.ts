/** Money is integer paisa everywhere (spec §7). */
export interface MoneyValue {
  paisa: number
  formatted?: string
}

export function formatPaisa(paisa: number, opts: { bnDigits?: boolean } = {}): string {
  const negative = paisa < 0
  const abs = Math.abs(Math.round(paisa))
  const taka = Math.floor(abs / 100)
  const rest = abs % 100
  let s = taka.toLocaleString('en-US') + (rest ? '.' + String(rest).padStart(2, '0') : '')
  if (opts.bnDigits) s = toBanglaDigits(s)
  return (negative ? '-' : '') + '৳' + s
}

const BN = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯']
export function toBanglaDigits(s: string | number): string {
  return String(s).replace(/\d/g, (d) => BN[Number(d)]!)
}

export function takaToPaisa(taka: string | number): number {
  const n = Number(String(taka).replace(/,/g, ''))
  return Number.isFinite(n) ? Math.round(n * 100) : NaN
}

/** Fee breakdown lines for checkout display. */
export function feeLines(q: { subtotal_paisa: number; discount_paisa: number; buyer_fee_paisa: number; total_paisa: number }) {
  const lines: Array<{ key: 'subtotal' | 'discount' | 'service_fee' | 'total'; paisa: number }> = [{ key: 'subtotal', paisa: q.subtotal_paisa }]
  if (q.discount_paisa > 0) lines.push({ key: 'discount', paisa: -q.discount_paisa })
  if (q.buyer_fee_paisa > 0) lines.push({ key: 'service_fee', paisa: q.buyer_fee_paisa })
  lines.push({ key: 'total', paisa: q.total_paisa })
  return lines
}
