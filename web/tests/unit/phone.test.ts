import { describe, expect, it } from 'vitest'
import { isValidBdPhone, localPhone, maskPhone } from '~/utils/phone'

describe('phone', () => {
  it.each([
    ['01712345678', '017*****678'],
    ['+8801712345678', '017*****678'],
    ['8801812345678', '018*****678'],
    ['017-1234-5678', '017*****678'],
  ])('masks %s as first 3 + last 3 digits', (input, masked) => expect(maskPhone(input)).toBe(masked))

  it('rejects invalid numbers', () => {
    expect(isValidBdPhone('01212345678')).toBe(false)
    expect(isValidBdPhone('0171234567')).toBe(false)
    expect(maskPhone('')).toBeNull()
    expect(localPhone('+8801912345678')).toBe('01912345678')
  })
})
