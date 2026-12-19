import { createHmac } from 'node:crypto'
import { existsSync, readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import type { APIRequestContext, Page } from '@playwright/test'

export const API = process.env.E2E_API_URL || 'http://localhost:8000'
export const PASSWORD = 'Demo@12345!'
export const DEMO_2FA = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'

/** RFC 6238 TOTP for the demo secret (base32). */
export function totp(secret = DEMO_2FA, step = 30): string {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'
  let bits = ''
  for (const c of secret.replace(/=+$/, '')) bits += alphabet.indexOf(c).toString(2).padStart(5, '0')
  const key = Buffer.from(bits.match(/.{8}/g)!.map((b) => parseInt(b, 2)))
  const counter = Buffer.alloc(8)
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 1000 / step)))
  const h = createHmac('sha1', key).update(counter).digest()
  const o = h[h.length - 1]! & 0xf
  return String(((h.readUInt32BE(o) & 0x7fffffff) % 1_000_000)).padStart(6, '0')
}

export async function hydrated(page: Page) {
  await page.waitForFunction(() => (window as any).useNuxtApp?.()?.isHydrating === false || !!document.querySelector('#__nuxt')?.__vue_app__)
}

/** Password + TOTP login on the organizer or admin portal (each reads only its own account table). */
export async function loginWithPassword(page: Page, portalPath: string, login: string, landing: string) {
  await page.goto(portalPath)
  await hydrated(page)
  await page.getByLabel('Phone or e-mail').fill(login)
  await page.getByLabel('Password', { exact: true }).fill(PASSWORD)
  await page.getByRole('button', { name: 'Log in', exact: true }).click()
  // The portal submits on its own once 6 digits are typed.
  await page.getByLabel('Code from your authenticator app').fill(totp())
  await page.waitForURL('**' + landing)
}

export const loginOwner = (page: Page) => loginWithPassword(page, '/organizer/login', 'owner@dhakalive.test', '/organizer')
export const loginAdmin = (page: Page) => loginWithPassword(page, '/admin/login', 'admin@ticketkatun.test', '/admin')

/** Local-only: the log SMS driver writes texts to api/storage/logs/dev-sms.log (APP_ENV=local). */
export function lastSmsCode(phoneE164: string): string {
  const file = resolve(process.cwd(), '../api/storage/logs/dev-sms.log')
  const lines = existsSync(file) ? readFileSync(file, 'utf8').trim().split('\n').filter((l) => l.includes(phoneE164)) : []
  return lines.at(-1)?.match(/\b(\d{6})\b/)?.[1] || ''
}

/** Device token straight from the API, for setting up states quickly. */
export async function deviceToken(request: APIRequestContext, phone: string, mode: 'gate' | 'sell'): Promise<string> {
  const r = await request.post(API + '/api/v1/auth/device/register', {
    data: { phone, password: PASSWORD, device_secret: 'e2e-' + phone + '-' + mode + '-'.padEnd(40, 'x'), device_name: 'e2e ' + mode, mode },
    headers: { Accept: 'application/json' },
  })
  return (await r.json()).token
}

export async function eventBySlug(request: APIRequestContext, slug: string) {
  return (await (await request.get(API + '/api/v1/public/events/' + slug)).json()).data
}

export async function gateLogin(page: Page, phone: string, mode: 'gate' | 'sell', event: string, gate?: string) {
  // Gate staff and sales people have separate apps.
  await page.goto(mode === 'gate' ? '/gate' : '/sales')
  await page.getByLabel('Phone number').fill(phone)
  await page.getByLabel('PIN or password').fill(PASSWORD)
  await page.getByRole('button', { name: 'Log in' }).click()
  await page.getByText(event).click()
  if (gate) await page.getByText(gate).click()
  await page.getByRole('button', { name: 'Start scanning' }).click()
}

export async function manualEntry(page: Page, serial: number | string, code: string) {
  await page.getByRole('button', { name: 'Enter manually' }).click()
  await page.getByLabel('Serial number').fill(String(serial))
  await page.getByLabel(/Code under the QR/).fill(code)
  await page.getByRole('button', { name: 'Check' }).click()
}
