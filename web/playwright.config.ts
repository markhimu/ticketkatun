import { defineConfig, devices } from '@playwright/test'

/**
 * E2E against running servers (see docs/DEPLOY.md "Local development"):
 *   API  : php artisan migrate:fresh --seed && php artisan serve --port=8000   (PAYMENT_FAKE=true)
 *   Queue: php artisan queue:work
 *   Web  : npm run dev -- --port 3001
 */
export default defineConfig({
  testDir: 'tests/e2e',
  timeout: 90_000,
  workers: 1,
  retries: 0,
  use: {
    baseURL: process.env.E2E_BASE_URL || 'http://localhost:3001',
    trace: 'retain-on-failure',
    ...(process.env.CI ? {} : { channel: 'msedge' }),
  },
  projects: [
    // Buyers and gate staff use phones; organizers mostly use a laptop.
    { name: 'mobile', testIgnore: /(organizer|admin)\.spec/, use: { ...devices['Pixel 7'], ...(process.env.CI ? {} : { channel: 'msedge' }) } },
    { name: 'desktop', testMatch: /(organizer|admin)\.spec/, use: { ...devices['Desktop Chrome'], ...(process.env.CI ? {} : { channel: 'msedge' }) } },
  ],
})
