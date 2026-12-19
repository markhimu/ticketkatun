import { describe, expect, it } from 'vitest'
import { extractToken, mapScanResult } from '~/utils/scanResult'

describe('scanner result mapping (§12.3)', () => {
  it.each([
    ['valid_pending', 'green', true],
    ['approved', 'green', false],
    ['already_used', 'red', true],
    ['inactive', 'orange', true],
    ['wrong_gate', 'yellow', true],
    ['invalid_signature', 'red', true],
    ['malformed', 'red', true],
    ['stale_token', 'red', true],
    ['void', 'red', true],
    ['something_new', 'red', true],
  ])('%s → %s', (result, tone, sticky) => {
    const c = mapScanResult(result)
    expect(c.tone).toBe(tone)
    expect(c.sticky).toBe(sticky)
  })

  it('never shows a fake ticket as green', () => {
    for (const r of ['invalid_signature', 'malformed', 'not_found', 'stale_token', 'wrong_event', 'void', 'suspended', 'already_used']) {
      expect(mapScanResult(r).tone).not.toBe('green')
    }
  })

  it('extracts the token from a scanned URL or raw value', () => {
    expect(extractToken('https://ticketkatun.com/t/AbC_-123')).toBe('AbC_-123')
    expect(extractToken('https://ticketkatun.com/v/xyz?utm=1')).toBe('xyz')
    expect(extractToken('  rawTokenValue ')).toBe('rawTokenValue')
  })
})
