import { expect, test } from '@playwright/test'
import { API, eventBySlug, gateLogin, loginOwner, manualEntry } from './helpers'

/**
 * Seller activates a printed ticket; gate admits it once, rejects the copy as ALREADY USED,
 * says NOT ACTIVATED for an unsold ticket and INVALID for a fake code; the owner reverts the check-in.
 */
test('seller activation, gate check-in, copies, fakes and owner override', async ({ page, request, browser }) => {
  const ev = await eventBySlug(request, 'artcell-live-dhaka-2026')
  // Two unsold VIP printed tickets (VIP has no seller ranges in the demo data).
  const codes = await (await request.get(`${API}/api/v1/dev/e2e-codes?event=${ev.id}&type=VIP&n=2`)).json()
  const [sell, unsold] = codes.data as Array<{ serial: number; code: string }>

  // Seller (PWA, manual entry because there is no camera in CI).
  await gateLogin(page, '01710000003', 'sell', 'Artcell Live Dhaka 2026')
  await manualEntry(page, sell!.serial, sell!.code)
  await expect(page.getByText('Ready to sell')).toBeVisible()
  await page.getByLabel('Customer phone').fill('01712345678')
  await page.getByRole('button', { name: 'Confirm sale & activate' }).click()
  await expect(page.getByText('Activated', { exact: true })).toBeVisible()

  // Gate staff.
  const gate = await browser.newPage()
  await gateLogin(gate, '01720000003', 'gate', 'Artcell Live Dhaka 2026', 'Gate 2 – VIP')
  await manualEntry(gate, sell!.serial, sell!.code)
  await expect(gate.getByText('VALID', { exact: true })).toBeVisible()
  await gate.getByRole('button', { name: 'VALID — Approve' }).click()
  await expect(gate.getByText('ENTERED', { exact: true })).toBeVisible()
  await gate.getByRole('button', { name: 'Tap to scan next' }).click()

  await manualEntry(gate, sell!.serial, sell!.code)
  await expect(gate.getByText('ALREADY USED')).toBeVisible()
  await gate.getByRole('button', { name: 'Tap to scan next' }).click()

  await manualEntry(gate, unsold!.serial, unsold!.code)
  await expect(gate.getByText(/NOT ACTIVATED/)).toBeVisible()
  await gate.getByRole('button', { name: 'Tap to scan next' }).click()

  await manualEntry(gate, sell!.serial, 'ZZZZ-ZZZZ')
  await expect(gate.getByText('INVALID / FAKE')).toBeVisible()

  // Owner override.
  await loginOwner(page)
  await page.goto(`/organizer/events/${ev.id}?tab=manage`)
  await page.getByLabel('Serial', { exact: true }).fill(String(sell!.serial))
  await page.getByRole('button', { name: 'Search' }).click()
  await page.getByRole('cell', { name: new RegExp(String(sell!.serial)) }).first().click()
  await page.getByLabel('Reason').fill('Guest stepped out to the car park')
  await page.getByRole('button', { name: 'Revert check-in' }).click()
  await expect(page.getByText(/Check-in reverted/)).toBeVisible()
})
