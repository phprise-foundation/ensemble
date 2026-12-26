import { expect, test } from '@playwright/test'

const smokeToken = process.env.ENSEMBLE_SMOKE_TOKEN ?? ''

test('health reports API and runner online', async ({ request }) => {
  await expect.poll(async () => {
    const response = await request.get('/api/health')
    if (response.status() !== 200) {
      return `HTTP ${response.status()}`
    }
    const health = await response.json()
    if (health.ok !== true) {
      return JSON.stringify(health)
    }
    return health.runner?.online === true ? 'ok' : JSON.stringify(health)
  }, { timeout: 25_000 }).toBe('ok')
})

test('login API rejects invalid credentials without a server error', async ({ request }) => {
  const response = await request.post('/api/auth/login', {
    data: { login: 'production-smoke-no-such-user', password: 'not-a-real-password' },
  })

  expect(response.status()).toBe(401)
  expect(await response.json()).toEqual({ error: 'invalid credentials' })
})

test('login screen renders without runtime errors', async ({ page }) => {
  const errors = []
  page.on('pageerror', (error) => errors.push(error.message))
  page.on('console', (message) => {
    if (message.type() === 'error') {
      errors.push(message.text())
    }
  })

  const response = await page.goto('/')
  expect(response?.ok()).toBe(true)
  await expect(page.getByRole('textbox', { name: 'Login' })).toBeVisible()
  await expect(page.getByRole('textbox', { name: 'Password' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Sign in' })).toBeVisible()
  expect(errors).toEqual([])
})

test.describe('authenticated production flow', () => {
  test.skip(!smokeToken, 'ENSEMBLE_SMOKE_TOKEN is not configured')

  test('snapshot loads and the sidebar shows the workspace', async ({ page, request }) => {
    const headers = { Authorization: `Bearer ${smokeToken}` }
    const workspacesResponse = await request.get('/api/workspaces', { headers })
    expect(workspacesResponse.status()).toBe(200)
    const { workspaces } = await workspacesResponse.json()
    expect(Array.isArray(workspaces) && workspaces.length > 0).toBe(true)
    const workspace = workspaces[0]

    const snapshotResponse = await request.get(`/api/workspaces/${workspace.id}/snapshot`, { headers })
    expect(snapshotResponse.status()).toBe(200)
    const snapshot = await snapshotResponse.json()
    expect(snapshot.workspaces.map((item) => item.id)).toContain(workspace.id)

    const errors = []
    page.on('pageerror', (error) => errors.push(error.message))
    page.on('console', (message) => {
      if (message.type() === 'error') {
        errors.push(message.text())
      }
    })
    await page.addInitScript((token) => {
      window.localStorage.setItem('ensemble.token', token)
      window.localStorage.setItem('ensemble.ui.panels', JSON.stringify({
        sidebarCollapsed: false,
        copilotOpen: false,
        consoleOpen: false,
        consoleHeight: 240,
      }))
    }, smokeToken)
    await page.goto('/')
    await expect(
      page.getByRole('complementary', { name: 'Menu' }).getByText(workspace.name, { exact: true }).first(),
    ).toBeVisible()
    expect(errors).toEqual([])
  })
})
