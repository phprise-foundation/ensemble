import { defineConfig } from '@playwright/test'

export default defineConfig({
  testDir: './prod-smoke',
  testMatch: '**/*.pw.js',
  timeout: 30_000,
  expect: { timeout: 5_000 },
  fullyParallel: true,
  workers: process.env.CI ? 2 : undefined,
  retries: process.env.CI ? 1 : 0,
  reporter: process.env.CI ? [['list'], ['github']] : 'list',
  use: {
    baseURL: process.env.ENSEMBLE_BASE_URL || 'https://ensemble.phprise.org',
    channel: process.env.PLAYWRIGHT_CHANNEL || 'chrome',
    headless: true,
    actionTimeout: 10_000,
    navigationTimeout: 15_000,
    screenshot: 'only-on-failure',
    trace: 'retain-on-failure',
  },
})
