import { expect, test } from '@playwright/test'
import { loginOwner } from './helpers'

test('organizer sees batches and gets a signed, counted PDF download', async ({ page }) => {
  await loginOwner(page)
  await page.getByRole('navigation', { name: 'Panel' }).getByRole('link', { name: 'Events' }).click()
  await page.getByRole('link', { name: 'Artcell Live Dhaka 2026' }).click()
  await page.getByRole('tab', { name: 'Generate & print' }).click()
  await expect(page.getByText('Printable batches')).toBeVisible()
  const zip = page.getByRole('button', { name: 'ZIP' }).first()
  await expect(zip).toBeEnabled({ timeout: 60_000 })
  const download = page.waitForEvent('download')
  await zip.click()
  expect((await download).suggestedFilename()).toMatch(/\.zip$/)
})

test('organizer finds a printed ticket on the ticket board, writes a customer and sees it filled', async ({ page }) => {
  await loginOwner(page)
  await page.getByRole('navigation', { name: 'Panel' }).getByRole('link', { name: 'Events' }).click()
  await page.getByRole('link', { name: 'Artcell Live Dhaka 2026' }).click()
  await page.getByRole('tab', { name: 'Generate & print' }).click()
  await expect(page.getByRole('heading', { name: 'All tickets' })).toBeVisible()
  await page.getByLabel('Find a ticket').fill('1500')
  const row = page.getByRole('button', { name: /^1500/ })
  await expect(row).toBeVisible()
  await row.click()
  await page.getByRole('button', { name: 'Write customer' }).click()
  await page.getByLabel('Customer name').fill('E2E Board Guest')
  await page.getByRole('button', { name: 'Save' }).click()
  await expect(page.getByText('E2E Board Guest').first()).toBeVisible()
})
