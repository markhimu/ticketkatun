import { describe, expect, it } from 'vitest'
import { feeLines, formatPaisa, takaToPaisa, toBanglaDigits } from '~/utils/money'

describe('money', () => {
  it('formats paisa as taka', () => {
    expect(formatPaisa(150000)).toBe('৳1,500')
    expect(formatPaisa(150050)).toBe('৳1,500.50')
    expect(formatPaisa(0)).toBe('৳0')
    expect(formatPaisa(-2500)).toBe('-৳25')
  })
  it('supports Bangla digits', () => {
    expect(formatPaisa(150000, { bnDigits: true })).toBe('৳১,৫০০')
    expect(toBanglaDigits('2026')).toBe('২০২৬')
  })
  it('parses taka input', () => {
    expect(takaToPaisa('1,500')).toBe(150000)
    expect(takaToPaisa('12.5')).toBe(1250)
    expect(Number.isNaN(takaToPaisa('abc'))).toBe(true)
  })
  it('builds the checkout fee breakdown', () => {
    expect(feeLines({ subtotal_paisa: 300000, discount_paisa: 0, buyer_fee_paisa: 15000, total_paisa: 315000 }).map((l) => l.key)).toEqual(['subtotal', 'service_fee', 'total'])
    const withDiscount = feeLines({ subtotal_paisa: 300000, discount_paisa: 30000, buyer_fee_paisa: 0, total_paisa: 270000 })
    expect(withDiscount).toEqual([{ key: 'subtotal', paisa: 300000 }, { key: 'discount', paisa: -30000 }, { key: 'total', paisa: 270000 }])
  })
})
