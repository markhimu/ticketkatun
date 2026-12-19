import { expect, test } from '@playwright/test'
import { loginAdmin } from './helpers'

test('admin logs in as an organizer (banner shown) and returns to their own account', async ({ page }) => {
  await loginAdmin(page)
  await page.goto('/admin/users?type=user&q=owner')
  await page.getByRole('row', { name: /Rahim Chowdhury/ }).getByRole('button', { name: 'Manage' }).click()
  await page.getByRole('button', { name: 'Log in as…' }).click()
  await page.getByLabel('Reason').fill('E2E support check')
  await page.getByRole('button', { name: /Log in as Rahim/ }).click()
  await page.waitForURL('**/organizer')
  await expect(page.getByText(/You are acting as Rahim Chowdhury/)).toBeVisible()
  await page.getByRole('button', { name: 'Return to my account' }).click()
  await page.waitForURL('**/admin/users')
  await expect(page.getByText(/You are acting as/)).toHaveCount(0)
})

test('admin sees integrations with secrets masked', async ({ page }) => {
  await loginAdmin(page)
  await page.goto('/admin/settings?tab=integrations')
  await expect(page.getByRole('heading', { name: 'SMS (BulkSMSBD)' })).toBeVisible()
  await expect(page.getByLabel('BulkSMSBD API key')).toHaveValue('')
})
