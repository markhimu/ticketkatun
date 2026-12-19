/** Maps API scan results to the gate result card (spec §12.3). */
export type ScanResultCode =
  | 'valid_pending' | 'approved' | 'already_used' | 'inactive' | 'void' | 'suspended' | 'wrong_event' | 'wrong_gate'
  | 'invalid_signature' | 'stale_token' | 'not_found' | 'malformed' | 'rate_limited'
  | 'activated' | 'not_allowed' | 'not_inactive' | 'can_activate'

export type Tone = 'green' | 'red' | 'orange' | 'yellow'

export interface ScanCard {
  tone: Tone
  titleKey: string
  /** stays on screen until tapped */
  sticky: boolean
  sound: 'ok' | 'warn' | 'error'
  vibrate: number[]
}

export function mapScanResult(result: string): ScanCard {
  switch (result) {
    case 'valid_pending':
      return { tone: 'green', titleKey: 'gate.result.valid', sticky: true, sound: 'ok', vibrate: [80] }
    case 'approved':
      return { tone: 'green', titleKey: 'gate.result.entered', sticky: false, sound: 'ok', vibrate: [80] }
    case 'activated':
      return { tone: 'green', titleKey: 'gate.result.activated', sticky: false, sound: 'ok', vibrate: [80] }
    case 'can_activate':
      return { tone: 'green', titleKey: 'gate.result.can_activate', sticky: true, sound: 'ok', vibrate: [60] }
    case 'already_used':
      return { tone: 'red', titleKey: 'gate.result.already_used', sticky: true, sound: 'error', vibrate: [300, 100, 300] }
    case 'inactive':
      return { tone: 'orange', titleKey: 'gate.result.inactive', sticky: true, sound: 'warn', vibrate: [200, 100, 200] }
    case 'wrong_gate':
      return { tone: 'yellow', titleKey: 'gate.result.wrong_gate', sticky: true, sound: 'warn', vibrate: [200, 100, 200] }
    case 'wrong_event':
      return { tone: 'red', titleKey: 'gate.result.wrong_event', sticky: true, sound: 'error', vibrate: [300, 100, 300] }
    case 'void':
      return { tone: 'red', titleKey: 'gate.result.void', sticky: true, sound: 'error', vibrate: [300, 100, 300] }
    case 'suspended':
      return { tone: 'red', titleKey: 'gate.result.suspended', sticky: true, sound: 'error', vibrate: [300, 100, 300] }
    case 'stale_token':
      return { tone: 'red', titleKey: 'gate.result.stale', sticky: true, sound: 'error', vibrate: [300, 100, 300] }
    case 'rate_limited':
      return { tone: 'yellow', titleKey: 'gate.result.slow_down', sticky: false, sound: 'warn', vibrate: [100] }
    case 'not_allowed':
      return { tone: 'red', titleKey: 'gate.result.not_allowed', sticky: true, sound: 'error', vibrate: [300] }
    case 'not_inactive':
      return { tone: 'red', titleKey: 'gate.result.not_inactive', sticky: true, sound: 'error', vibrate: [300] }
    default:
      // invalid_signature, malformed, not_found and anything unknown
      return { tone: 'red', titleKey: 'gate.result.invalid', sticky: true, sound: 'error', vibrate: [300, 100, 300, 100, 300] }
  }
}

export const toneClasses: Record<Tone, string> = {
  green: 'bg-verify text-white',
  red: 'bg-bad text-white',
  orange: 'bg-warn text-white',
  yellow: 'bg-marigold text-black',
}

/** Pull the token out of a scanned QR: raw TK1 token or …/t/{token} URL. */
export function extractToken(scanned: string): string {
  const s = scanned.trim()
  const m = s.match(/\/(?:t|v)\/([A-Za-z0-9_-]+)\/?(?:[?#].*)?$/)
  return m ? m[1]! : s
}
