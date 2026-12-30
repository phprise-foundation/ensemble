import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { nextTick } from 'vue'

const client = vi.hoisted(() => ({ request: vi.fn() }))
const dialog = vi.hoisted(() => ({ confirm: vi.fn(async () => true) }))
const toast = vi.hoisted(() => ({ success: vi.fn(), error: vi.fn() }))
const sessionState = vi.hoisted(() => ({
  isAdmin: false,
  workspaceId: 'ws',
  workspaces: [{ id: 'ws', name: 'Workspace', role: 'owner' }],
}))

vi.mock('../src/api/client.js', () => ({
  token: () => 'token',
  setToken: vi.fn(),
  request: (...args) => client.request(...args),
}))

vi.mock('../src/store/session.js', () => ({ session: sessionState }))
vi.mock('../src/store/dialog.js', () => ({ dialog }))
vi.mock('../src/store/toast.js', () => ({ toast }))

vi.mock('vue-router', () => ({
  useRoute: () => ({ params: {}, name: 'board' }),
  useRouter: () => ({ afterEach: () => {} }),
}))

import { boardStore } from '../src/store/board.js'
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

function fieldInput(label) {
  return Array.from(document.body.querySelectorAll('.modal-body label')).find(
    (element) => element.querySelector('span')?.textContent.trim() === label,
  )?.querySelector('input, textarea, select')
}

async function setValue(element, value) {
  element.value = value
  element.dispatchEvent(new Event('input', { bubbles: true }))
  element.dispatchEvent(new Event('change', { bubbles: true }))
  await nextTick()
}

async function saveModal() {
  const button = Array.from(document.body.querySelectorAll('.modal-footer button')).find(
    (candidate) => candidate.textContent.trim() === 'Save',
  )
  button.click()
  await flushPromises()
  await nextTick()
}

const workspaceCredential = {
  id: 'ws-cred',
  name: 'Workspace token',
  scopeType: 'workspace',
  scopeId: 'ws',
  scope: { type: 'workspace', ownerId: 'ws' },
  updatedAt: '2026-12-18T10:00:00+00:00',
}

const sourceCredential = {
  id: 'cred-a',
  name: 'Source token',
  scopeType: 'source',
  scopeId: 'repo-a',
  scope: { type: 'source', ownerId: 'repo-a' },
  updatedAt: '2026-12-18T11:00:00+00:00',
}

beforeEach(() => {
  boardStore.state.workspaces = [{ id: 'ws', name: 'Workspace' }]
  boardStore.state.sources = []
  boardStore.state.secrets = []
  boardStore.state.sourceCredentials = {}
  boardStore.state.issueCredentials = {}
  client.request.mockReset()
  dialog.confirm.mockReset()
  dialog.confirm.mockResolvedValue(true)
  toast.success.mockReset()
  toast.error.mockReset()
})

afterEach(() => {
  wrapper?.unmount()
  wrapper = null
  document.body.innerHTML = ''
})

describe('source form credentials', () => {
  it('creates a source together with one or more credentials in one atomic submit', async () => {
    client.request.mockImplementation(async (method, path, body) => {
      if (method === 'GET' && path === '/api/workspaces/ws/secrets') {
        return { secrets: [workspaceCredential] }
      }
      if (method === 'POST' && path === '/api/workspaces/ws/repositories') {
        return {
          repository: {
            id: 'repo-new',
            workspaceId: 'ws',
            name: body.name,
            provider: 'github',
            url: body.url,
            baseBranch: 'main',
            secretId: body.secretId || null,
          },
          credentials: [
            {
              id: 'cred-new',
              name: 'Deploy key',
              scopeType: 'source',
              scopeId: 'repo-new',
              scope: { type: 'source', ownerId: 'repo-new' },
              updatedAt: '2026-12-18T11:00:00+00:00',
              value: 'first-super-secret',
            },
          ],
        }
      }
      throw new Error(`unexpected ${method} ${path}`)
    })

    mountSidebar()
    await navButton('New source').trigger('click')
    await flushPromises()
    await nextTick()

    await setValue(fieldInput('Name'), 'Private repo')
    await setValue(fieldInput('HTTPS URL'), 'https://github.com/acme/private.git')
    const credentialRow = document.body.querySelector('[data-credential-draft]')
    const credentialInputs = credentialRow.querySelectorAll('input')
    await setValue(credentialInputs[0], 'Deploy key')
    await setValue(credentialInputs[1], 'first-super-secret')

    const select = fieldInput('Credential (optional)')
    expect(Array.from(select.options).map((option) => option.value)).toContain('ws-cred')

    await saveModal()

    const post = client.request.mock.calls.find(
      ([method, path]) => method === 'POST' && path === '/api/workspaces/ws/repositories',
    )
    expect(post).toBeTruthy()
    expect(post[2]).toMatchObject({
      name: 'Private repo',
      credentials: [{ name: 'Deploy key', value: 'first-super-secret' }],
    })
    expect(boardStore.state.sources).toHaveLength(1)
    expect(boardStore.state.sources[0].id).toBe('repo-new')
    expect(boardStore.state.sourceCredentials['repo-new']).toHaveLength(1)
    expect(JSON.stringify(boardStore.state.sourceCredentials)).not.toContain('first-super-secret')
    expect(document.body.textContent).not.toContain('first-super-secret')
  })

  it('allows adding more than one credential before the atomic submit', async () => {
    client.request.mockImplementation(async (method, path) => {
      if (method === 'GET' && path === '/api/workspaces/ws/secrets') {
        return { secrets: [] }
      }
      if (method === 'POST' && path === '/api/workspaces/ws/repositories') {
        return {
          repository: { id: 'repo-many', workspaceId: 'ws', name: 'Many', provider: 'github', url: 'https://github.com/acme/many.git', baseBranch: 'main', secretId: null },
          credentials: [
            { ...sourceCredential, id: 'cred-1', scopeId: 'repo-many' },
            { ...sourceCredential, id: 'cred-2', name: 'Second token', scopeId: 'repo-many' },
          ],
        }
      }
      throw new Error(`unexpected ${method} ${path}`)
    })

    mountSidebar()
    await navButton('New source').trigger('click')
    await nextTick()
    await setValue(fieldInput('Name'), 'Many')
    await setValue(fieldInput('HTTPS URL'), 'https://github.com/acme/many.git')

    const firstRow = document.body.querySelector('[data-credential-draft]')
    await setValue(firstRow.querySelectorAll('input')[0], 'First token')
    await setValue(firstRow.querySelectorAll('input')[1], 'one-secret')
    const addButton = Array.from(document.body.querySelectorAll('.source-credentials button')).find(
      (button) => button.textContent.trim() === 'Add credential',
    )
    addButton.click()
    await nextTick()
    const rows = document.body.querySelectorAll('[data-credential-draft]')
    expect(rows).toHaveLength(2)
    await setValue(rows[1].querySelectorAll('input')[0], 'Second token')
    await setValue(rows[1].querySelectorAll('input')[1], 'two-secret')

    await saveModal()

    const post = client.request.mock.calls.find(
      ([method, path]) => method === 'POST' && path === '/api/workspaces/ws/repositories',
    )
    expect(post[2].credentials).toEqual([
      { name: 'First token', value: 'one-secret' },
      { name: 'Second token', value: 'two-secret' },
    ])
  })

  it('leaves no source or credential in UI state when atomic creation fails', async () => {
    client.request.mockImplementation(async (method, path) => {
      if (method === 'GET' && path === '/api/workspaces/ws/secrets') {
        return { secrets: [] }
      }
      if (method === 'POST' && path === '/api/workspaces/ws/repositories') {
        throw new Error('rejected first-super-secret')
      }
      throw new Error(`unexpected ${method} ${path}`)
    })

    mountSidebar()
    await navButton('New source').trigger('click')
    await nextTick()
    await setValue(fieldInput('Name'), 'Broken repo')
    await setValue(fieldInput('HTTPS URL'), 'https://github.com/acme/broken.git')
    const row = document.body.querySelector('[data-credential-draft]')
    await setValue(row.querySelectorAll('input')[0], 'Deploy key')
    await setValue(row.querySelectorAll('input')[1], 'first-super-secret')

    await saveModal()

    expect(boardStore.state.sources).toHaveLength(0)
    expect(boardStore.state.sourceCredentials).toEqual({})
    expect(document.body.querySelector('.modal-card')).toBeTruthy()
    expect(document.body.textContent).not.toContain('first-super-secret')
    expect(document.body.querySelector('[data-credential-draft] input[type="password"]').value).toBe('')
    expect(toast.error).toHaveBeenCalledWith('rejected ••••••')
    expect(toast.error.mock.calls.flat().join(' ')).not.toContain('first-super-secret')
  })

  it('creates, rotates and deletes source credentials inline after the source exists', async () => {
    boardStore.state.sources = [
      {
        id: 'repo-a',
        workspaceId: 'ws',
        name: 'Projeto A',
        provider: 'github',
        url: 'https://github.com/acme/a.git',
        baseBranch: 'main',
        secretId: null,
      },
    ]
    client.request.mockImplementation(async (method, path, body) => {
      if (method === 'GET' && path === '/api/workspaces/ws/secrets') {
        return { secrets: [] }
      }
      if (method === 'GET' && path === '/api/workspaces/ws/repositories/repo-a/credentials') {
        return { credentials: [{ ...sourceCredential }] }
      }
      if (method === 'POST' && path === '/api/workspaces/ws/repositories/repo-a/credentials') {
        return {
          credential: {
            ...sourceCredential,
            id: 'cred-b',
            name: body.name,
          },
        }
      }
      if (method === 'PATCH' && path === '/api/workspaces/ws/repositories/repo-a/credentials/cred-a') {
        return { credential: { ...sourceCredential } }
      }
      if (method === 'DELETE' && path === '/api/workspaces/ws/repositories/repo-a/credentials/cred-a') {
        return { deleted: true }
      }
      throw new Error(`unexpected ${method} ${path}`)
    })

    mountSidebar()
    await navButton('Edit source').trigger('click')
    await flushPromises()
    await nextTick()

    const row = document.body.querySelector('[data-credential-id="cred-a"]')
    expect(row).toBeTruthy()
    expect(row.textContent).toContain('Source token')
    expect(row.textContent).toContain('Source · repo-a')

    const createForm = document.body.querySelector('.source-credentials .credential-create')
    await setValue(createForm.querySelector('input[type="text"]'), 'Inline token')
    await setValue(createForm.querySelector('input[type="password"]'), 'inline-secret')
    createForm.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await flushPromises()

    const post = client.request.mock.calls.find(
      ([method, path]) => method === 'POST' && path === '/api/workspaces/ws/repositories/repo-a/credentials',
    )
    expect(post[2]).toEqual({ name: 'Inline token', value: 'inline-secret' })
    expect(boardStore.state.sourceCredentials['repo-a']).toHaveLength(2)
    expect(document.body.textContent).not.toContain('inline-secret')

    const rotateButton = document.body.querySelector('[data-credential-id="cred-a"] button[aria-label="Rotate"]')
    rotateButton.click()
    await nextTick()
    const rotateForm = document.body.querySelector('.credential-rotate')
    await setValue(rotateForm.querySelector('input[type="password"]'), 'rotated-secret')
    rotateForm.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }))
    await flushPromises()

    const patch = client.request.mock.calls.find(
      ([method, path]) => method === 'PATCH' && path === '/api/workspaces/ws/repositories/repo-a/credentials/cred-a',
    )
    expect(patch[2]).toEqual({ value: 'rotated-secret' })
    expect(document.body.textContent).not.toContain('rotated-secret')

    const deleteButton = document.body.querySelector('[data-credential-id="cred-a"] button[aria-label="Delete"]')
    deleteButton.click()
    await flushPromises()

    expect(dialog.confirm).toHaveBeenCalled()
    expect(client.request).toHaveBeenCalledWith(
      'DELETE',
      '/api/workspaces/ws/repositories/repo-a/credentials/cred-a',
    )
    expect(boardStore.state.sourceCredentials['repo-a'].map((entry) => entry.id)).toEqual(['cred-b'])
  })
})
