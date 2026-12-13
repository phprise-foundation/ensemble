import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { nextTick } from 'vue'

const client = vi.hoisted(() => ({ tokenValue: 'token', request: vi.fn() }))
const route = vi.hoisted(() => ({ params: { workflowId: 'wf1' } }))

vi.mock('../src/api/client.js', () => ({
  token: () => client.tokenValue,
  setToken: (value) => {
    client.tokenValue = value
  },
  request: (...args) => client.request(...args),
}))

vi.mock('vue-router', () => ({
  useRoute: () => route,
  useRouter: () => ({ afterEach: () => {} }),
}))

import IssueTypesPage from '../src/views/IssueTypesPage.vue'
import { boardStore } from '../src/store/board.js'
import { session } from '../src/store/session.js'
import { toast } from '../src/store/toast.js'

const SAVED_COLOR = '#e5484d'
const PICKED_COLOR = '#00b8d9'
const FALLBACK_COLOR = 'rgb(107, 114, 128)'

let wrapper
let serverTypes
let rejectColor

const TYPE = {
  id: 'bug',
  workflowId: 'wf1',
  name: 'Bug',
  level: 1,
  color: SAVED_COLOR,
  fields: [],
}

function snapshot() {
  return {
    workspaces: [{ id: 'ws', name: 'Workspace' }],
    workflows: [],
    issueTypes: serverTypes,
    statuses: [],
    transitions: [],
    boards: [],
    columns: [],
    issues: [],
    teams: [],
    roles: [],
    profiles: [],
    agents: [],
  }
}

function wireServer({ admin, types }) {
  serverTypes = types.map((type) => ({ ...type }))
  client.request.mockImplementation(async (method, path, body) => {
    if (path === '/api/me') {
      return { user: { login: admin ? 'admin' : 'member', displayName: 'Person', isAdmin: admin } }
    }
    if (path === '/api/workspaces') {
      return { workspaces: [{ id: 'ws', name: 'Workspace' }] }
    }
    if (path === '/api/workspaces/ws/snapshot') {
      return snapshot()
    }
    if (method === 'PATCH' && path.includes('/issue-types/')) {
      if (rejectColor) {
        throw Object.assign(new Error('Color must be a hexadecimal color such as #4c9aff.'), {
          status: 422,
          field: 'color',
        })
      }
      const current = serverTypes.find((type) => path.endsWith(`/issue-types/${type.id}`))
      const updated = { ...current, ...body, id: current.id, workflowId: current.workflowId }
      serverTypes = serverTypes.map((type) => (type.id === current.id ? updated : type))
      return { issueType: updated }
    }
    if (method === 'POST' && path.endsWith('/issue-types')) {
      const created = { id: 'new-type', workflowId: 'wf1', ...body }
      serverTypes = [...serverTypes, created]
      return { issueType: created }
    }
    throw new Error(`unexpected ${method} ${path}`)
  })
}

async function mountPage(options = {}) {
  rejectColor = false
  wireServer({ admin: options.admin ?? true, types: options.types ?? [TYPE] })
  await session.load()
  boardStore.state.issueTypes = serverTypes
  wrapper = mount(IssueTypesPage, { attachTo: document.body })
  await flushPromises()
  await nextTick()
}

function editButton(index = 0) {
  return wrapper.findAll('button[title="Edit"]')[index]
}

async function openEdit(index = 0) {
  await editButton(index).trigger('click')
  await nextTick()
}

async function openCreate() {
  const button = wrapper.findAll('button').find((candidate) => candidate.text() === 'New type')
  await button.trigger('click')
  await nextTick()
}

function modalInput(selector) {
  return document.body.querySelector(`.modal-body ${selector}`)
}

function fieldInput(label) {
  return Array.from(document.body.querySelectorAll('.modal-body label')).find(
    (element) => element.querySelector('span')?.textContent === label,
  )?.querySelector('input, textarea, select')
}

async function fill(label, value) {
  const input = fieldInput(label)
  input.value = value
  input.dispatchEvent(new Event('input', { bubbles: true }))
  input.dispatchEvent(new Event('change', { bubbles: true }))
  await nextTick()
}

async function pickColor(value) {
  const input = modalInput('input[type="color"]')
  input.value = value
  input.dispatchEvent(new Event('input', { bubbles: true }))
  input.dispatchEvent(new Event('change', { bubbles: true }))
  await nextTick()
}

async function save() {
  const button = Array.from(document.body.querySelectorAll('.modal-footer button')).find(
    (candidate) => candidate.textContent.trim() === 'Save',
  )
  await button.click()
  await flushPromises()
  await nextTick()
}

function requestCall(method, suffix) {
  return client.request.mock.calls.find(([verb, path]) => verb === method && path.endsWith(suffix))
}

beforeEach(() => {
  client.tokenValue = 'token'
})

afterEach(() => {
  wrapper?.unmount()
  document.body.innerHTML = ''
  vi.restoreAllMocks()
  vi.clearAllMocks()
  boardStore.state.issueTypes = []
})

describe('IssueTypesPage color editing', () => {
  it('lets an admin edit the saved color and sends it in the PATCH body', async () => {
    await mountPage()

    await openEdit()

    expect(modalInput('input[type="color"]').value).toBe(SAVED_COLOR)
    expect(modalInput('[data-color-hex]').value).toBe(SAVED_COLOR)
    expect(modalInput('.issue-id-label').textContent).toBe('Bug')
    expect(modalInput('.issue-id-label').style.backgroundColor).toBe('rgb(229, 72, 77)')

    await pickColor(PICKED_COLOR)
    await save()

    expect(requestCall('PATCH', '/issue-types/bug')[2]).toEqual(
      expect.objectContaining({ color: PICKED_COLOR }),
    )
  })

  it('reopens an edited type with the saved color', async () => {
    await mountPage()
    await openEdit()
    await pickColor(PICKED_COLOR)
    await save()

    await openEdit()

    expect(modalInput('input[type="color"]').value).toBe(PICKED_COLOR)
    expect(modalInput('[data-color-hex]').value).toBe(PICKED_COLOR)
  })

  it('hides the color field from a non-admin and omits color from the PATCH body', async () => {
    await mountPage({ admin: false })

    await openEdit()

    expect(document.body.querySelector('[data-color-field]')).toBeNull()
    expect(modalInput('input[type="color"]')).toBeNull()
    expect(modalInput('[data-color-hex]')).toBeNull()

    await fill('Name', 'Bug triage')
    await save()

    expect(requestCall('PATCH', '/issue-types/bug')[2]).not.toHaveProperty('color')
  })

  it('previews the fallback palette color and typed name for a new type', async () => {
    await mountPage()

    await openCreate()

    expect(modalInput('input[type="color"]').value).toBe('#6b7280')
    expect(modalInput('[data-color-hex]').value).toBe('#6b7280')

    await fill('Name', 'Incident')

    const preview = modalInput('.issue-id-label')
    expect(preview.textContent).toBe('Incident')
    expect(preview.style.backgroundColor).toBe(FALLBACK_COLOR)
  })

  it('omits color when a new type has no chosen color', async () => {
    await mountPage()

    await openCreate()
    await fill('Name', 'Incident')
    await save()

    expect(requestCall('POST', '/issue-types')[2]).not.toHaveProperty('color')
  })

  it('shows a color validation error inline and keeps the modal open', async () => {
    const error = vi.spyOn(toast, 'error')
    await mountPage()
    await openEdit()
    await pickColor(PICKED_COLOR)
    rejectColor = true

    await save()

    expect(document.body.querySelector('.modal')).not.toBeNull()
    expect(document.body.querySelector('.error').textContent).toBe(
      'Color must be a hexadecimal color such as #4c9aff.',
    )
    expect(error).not.toHaveBeenCalled()
  })

  it('shows the saved color beside the type name on the card', async () => {
    await mountPage()

    const swatch = wrapper.find('.crud-card-title .swatch')
    expect(swatch.exists()).toBe(true)
    expect(swatch.element.style.backgroundColor).toBe('rgb(229, 72, 77)')
  })
})
