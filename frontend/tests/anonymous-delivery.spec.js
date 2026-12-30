import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { readFileSync } from 'node:fs'
import { flushPromises, mount } from '@vue/test-utils'
import { nextTick } from 'vue'

const client = vi.hoisted(() => ({ tokenValue: 't', request: vi.fn() }))

vi.mock('../src/api/client.js', () => ({
  token: () => client.tokenValue,
  setToken: (value) => {
    client.tokenValue = value
  },
  request: (...args) => client.request(...args),
}))

vi.mock('vue-router', () => ({
  useRoute: () => ({}),
  useRouter: () => ({ afterEach: () => {} }),
}))

import { boardStore } from '../src/store/board.js'
import { session } from '../src/store/session.js'
import AppSidebar from '../src/components/AppSidebar.vue'

let wrapper

function mountSidebar() {
  wrapper = mount(AppSidebar, {
    attachTo: document.body,
    global: { stubs: { RouterLink: 'a', AppIcon: 'span' } },
  })
  return wrapper
}

function navButton(title) {
  return wrapper.findAll('button').find((button) => button.attributes('title') === title)
}

function fieldLabel(label) {
  return Array.from(document.body.querySelectorAll('.modal-body label')).find(
    (element) => element.querySelector('span')?.textContent === label,
  )
}

function fieldInput(label) {
  return fieldLabel(label)?.querySelector('input, textarea, select')
}

async function fill(label, value) {
  const input = fieldInput(label)
  input.value = value
  input.dispatchEvent(new Event('input', { bubbles: true }))
  input.dispatchEvent(new Event('change', { bubbles: true }))
  await nextTick()
}

async function save() {
  await Array.from(document.body.querySelectorAll('.modal-footer button'))
    .find((button) => button.textContent.trim() === 'Save')
    .click()
  await flushPromises()
  await nextTick()
}

function calls(method, suffix) {
  return client.request.mock.calls.filter(([verb, path]) => verb === method && path.includes(suffix))
}

beforeEach(async () => {
  client.request.mockImplementation(async (method, path, body) => {
    if (path === '/api/me') {
      return { user: { login: 'admin', displayName: 'Admin' } }
    }
    if (path === '/api/workspaces') {
      return { workspaces: [{ id: 'ws', name: 'Workspace' }] }
    }
    if (path === '/api/workspaces/ws/secrets') {
      return { secrets: [] }
    }
    if (path === '/api/workspaces/ws/snapshot') {
      return {
        workspaces: [{ id: 'ws', name: 'Workspace' }],
        workflows: boardStore.state.workflows,
        issueTypes: [],
        statuses: [],
        transitions: [],
        boards: boardStore.state.boards,
        columns: [],
        issues: [],
        teams: boardStore.state.teams,
        roles: [],
        profiles: [],
        agents: [],
        sources: boardStore.state.sources,
      }
    }
    if (method === 'POST' && path === '/api/workspaces/ws/repositories') {
      return { repository: { id: 'repo-new', ...body } }
    }
    if (method === 'PATCH' && path.includes('/repositories/')) {
      return { repository: { id: path.split('/').pop(), ...body } }
    }
    if (method === 'POST') {
      return { ok: true }
    }
    throw new Error(`unexpected ${method} ${path}`)
  })
  await session.load()
  boardStore.state.workspaces = [{ id: 'ws', name: 'Workspace' }]
  boardStore.state.teams = []
  boardStore.state.workflows = []
  boardStore.state.sources = []
})

afterEach(() => {
  wrapper?.unmount()
  document.body.innerHTML = ''
  vi.clearAllMocks()
})

describe('source editor privacyMode contract', () => {
  it('offers default and anonymous modes with the new-work and automation-token hint', async () => {
    mountSidebar()

    await navButton('New source').trigger('click')
    await nextTick()

    const select = fieldInput('Privacy mode')
    expect(select.value).toBe('default')
    expect(Array.from(select.options).map((option) => option.value)).toEqual(['default', 'anonymous'])

    const hint = fieldLabel('Privacy mode').querySelector('small').textContent
    expect(hint).toContain('Applies to new work only')
    expect(hint).toContain('existing artifacts are not rewritten')
    expect(hint).toContain('automation/bot token')
    expect(hint).toContain('provider token owner still authors PRs and comments')
  })

  it('sends privacyMode in the create payload', async () => {
    mountSidebar()

    await navButton('New source').trigger('click')
    await nextTick()
    await fill('Name', 'App')
    await fill('HTTPS URL', 'https://github.com/acme/app.git')
    await fill('Privacy mode', 'anonymous')
    await save()

    const created = calls('POST', '/api/workspaces/ws/repositories')
    expect(created).toHaveLength(1)
    expect(created[0][2].privacyMode).toBe('anonymous')
    expect(created[0][2].__existing).toBeUndefined()
  })

  it('edits an existing source preserving its privacyMode in the PATCH payload', async () => {
    boardStore.state.sources = [{
      id: 'src-a',
      name: 'Projeto A',
      provider: 'github',
      url: 'https://github.com/a/a',
      baseBranch: 'main',
      workspaceId: 'ws',
      privacyMode: 'anonymous',
    }]
    mountSidebar()

    await navButton('Edit source').trigger('click')
    await nextTick()
    expect(fieldInput('Privacy mode').value).toBe('anonymous')
    await fill('Name', 'Projeto A Renomeado')
    await save()

    const updated = calls('PATCH', '/api/workspaces/ws/repositories/src-a')
    expect(updated).toHaveLength(1)
    expect(updated[0][2].privacyMode).toBe('anonymous')
    expect(updated[0][2].__existing).toBeUndefined()
  })

  it('falls back to default for a legacy source without privacyMode', async () => {
    boardStore.state.sources = [{
      id: 'src-old',
      name: 'Legado',
      provider: 'github',
      url: 'https://github.com/a/old',
      baseBranch: 'main',
      workspaceId: 'ws',
    }]
    mountSidebar()

    await navButton('Edit source').trigger('click')
    await nextTick()
    expect(fieldInput('Privacy mode').value).toBe('default')
  })

  it('shows the automation credential notice on IntegrationsPage', () => {
    const page = readFileSync('src/views/IntegrationsPage.vue', 'utf8')
    expect(page).toContain('Anonymous delivery still acts as the token owner')
    expect(page).toContain('dedicated automation/bot account token')
    expect(page).toContain('does not spoof the provider identity')
  })
})
