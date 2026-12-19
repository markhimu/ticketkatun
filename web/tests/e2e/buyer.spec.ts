import { expect, test } from '@playwright/test'
import { hydrated, lastSmsCode } from './helpers'

test('guest picks tickets on the event page, pays with the demo gateway and opens the tickets', async ({ page }) => {
  await page.goto('/events/dhaka-derby-final-2026')
  await expect(page.getByRole('heading', { level: 1 })).toContainText('Dhaka Derby')
  await expect(page.getByRole('timer').first()).toBeVisible()
  await hydrated(page)
  const more = page.getByRole('button', { name: 'One more' })
  await more.first().click()
  await more.first().click()
  await page.getByRole('link', { name: 'Continue to checkout' }).first().click()

  await expect(page).toHaveURL(/sel=/)
  await expect(page.getByText('Service fee')).toBeVisible()
  await page.getByLabel('Full name').fill('E2E Buyer')
  await page.getByLabel('Mobile number').fill('01999' + String(Date.now()).slice(-6))
  await page.getByText('I agree to the terms').click()
  await page.getByRole('button', { name: 'Continue to payment' }).click()
  await expect(page.getByText(/Your tickets are held for/)).toBeVisible()
  const code = (await page.getByText(/Order code/).innerText()).match(/[A-Z2-9]{6}/)?.[0]
  expect(code, 'order code is 6 mixed characters').toMatch(/^(?=.*[A-Z])(?=.*\d)[A-Z2-9]{6}$/)
  await page.getByRole('button', { name: /^Pay / }).click()

  // Local demo gateway page on the API.
  await page.getByRole('link', { name: /^Pay / }).click()
  await expect(page.getByRole('heading', { name: "You're going!" })).toBeVisible({ timeout: 30_000 })
  await page.getByRole('link', { name: 'Open my tickets' }).click()
  await expect(page.getByText(/Valid for entry/).first()).toBeVisible({ timeout: 20_000 })
  await expect(page.locator('img[alt="QR"]').first()).toBeVisible()
})

test('a buyer logs in with a phone code and sees tickets, QR and PDF in the dashboard', async ({ page }) => {
  await page.goto('/login')
  await hydrated(page)
  await page.getByLabel('Phone or e-mail').fill('01912000001')
  const before = lastSmsCode('+8801912000001')
  await page.getByRole('button', { name: 'Send code' }).click()
  await expect(page.getByText(/We sent a code by SMS/)).toBeVisible()
  await expect.poll(() => lastSmsCode('+8801912000001')).not.toBe(before)
  await page.getByLabel('6-digit code').fill(lastSmsCode('+8801912000001'))
  await page.waitForURL('**/account')
  await expect(page.getByText('Upcoming tickets')).toBeVisible()
  await page.getByRole('link', { name: 'My tickets' }).first().click()
  await expect(page.getByText('Valid').first()).toBeVisible()
  await expect(page.locator('img[alt^="QR code for ticket"]').first()).toBeVisible()
  const pdf = page.getByRole('link', { name: 'Download PDF' }).first()
  expect(await pdf.getAttribute('href')).toContain('signature=')
  // The session lives in an HttpOnly cookie the page cannot read.
  expect(await page.evaluate(() => document.cookie)).not.toContain('tk_session')
})

test('a forged ticket link shows the generic invalid page with 404', async ({ page }) => {
  const res = await page.goto('/t/' + 'A'.repeat(123))
  expect(res?.status()).toBe(404)
  await expect(page.getByRole('heading', { name: 'This ticket is not valid' })).toBeVisible()
  expect(await page.locator('meta[name=robots]').first().getAttribute('content')).toContain('noindex')
})
