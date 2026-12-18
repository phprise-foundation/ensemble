import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { nextTick } from 'vue'

const { state, boardStore, session, dialog, toast } = await vi.hoisted(async () => {
  const { computed, reactive } = await import('vue')
  const state = reactive({
    issues: [],
    selectedIssueId: null,
    agents: [],
    sources: [],
    issueCredentials: {},
    boardId: null,
  })
  const boardStore = {
    state,
    selectedIssue: computed(
      () => state.issues.find((issue) => issue.id === state.selectedIssueId) ?? null,
    ),
    issueType: () => ({ fields: [], level: 1 }),
    status: (id) => ({ id, name: 'Coding', type: 'active', color: '#0052cc' }),
    agent: () => null,
    role: () => null,
    userTargets: () => [],
    userTransitions: () => [],
    isOverdue: () => false,
    columnOf: () => null,
    clearSelection: () => {
      state.selectedIssueId = null
    },
    updateIssue: vi.fn(),
    addComment: vi.fn(),
    moveIssue: vi.fn(),
    fetchNewComments: vi.fn(async () => []),
    addComments: vi.fn(),
    loadIssueCredentials: vi.fn(async () => {}),
    createIssueCredential: vi.fn(async () => {}),
    rotateIssueCredential: vi.fn(async () => {}),
    deleteIssueCredential: vi.fn(async () => {}),
  }
  const session = {
    login: 'ana',
    displayName: 'Ana',
    avatar: '',
    avatarColor: '#333333',
    isAdmin: false,
    workspaceId: 'w1',
    workspaces: [{ id: 'w1', role: 'member' }],
  }
  const dialog = { confirm: vi.fn(async () => true) }
  const toast = { success: vi.fn(), error: vi.fn() }
  return { state, boardStore, session, dialog, toast }
})

vi.mock('../src/store/board.js', () => ({ boardStore }))
vi.mock('../src/store/session.js', () => ({ session }))
vi.mock('../src/store/dialog.js', () => ({ dialog }))
vi.mock('../src/store/toast.js', () => ({ toast }))
vi.mock('../src/api/index.js', () => ({ api: {} }))

import IssuePanel from '../src/components/IssuePanel.vue'

const issue = {
  id: 'KAN-1',
  key: 'KAN-1',
  summary: 'Credential issue',
  statusId: 's1',
  issueTypeId: 'task',
  assigneeId: null,
  description: 'Panel credentials',
  comments: [],
  history: [],
  runs: [],
  fields: {},
  ancestors: [],
  children: [],
  repositoryId: null,
  archived: false,
  readyToMerge: false,
  blocked: false,
}

const credential = {
  id: 'cred-1',
  name: 'Deploy key',
  scopeType: 'issue',
  scopeId: 'KAN-1',
  scope: { type: 'issue', ownerId: 'KAN-1' },
  updatedAt: '2026-12-18T11:00:00+00:00',
}

function mountPanel(props = {}) {
  return mount(IssuePanel, { props, attachTo: document.body })
}

beforeEach(() => {
  state.issues = [{ ...issue }]
  state.selectedIssueId = 'KAN-1'
  state.issueCredentials = { 'KAN-1': [{ ...credential }] }
  session.workspaceId = 'w1'
  session.workspaces = [{ id: 'w1', role: 'member' }]
  session.isAdmin = false
  boardStore.loadIssueCredentials.mockReset()
  boardStore.loadIssueCredentials.mockResolvedValue(undefined)
  boardStore.createIssueCredential.mockReset()
  boardStore.createIssueCredential.mockResolvedValue({ ...credential, id: 'cred-2' })
  boardStore.rotateIssueCredential.mockReset()
  boardStore.rotateIssueCredential.mockResolvedValue({ ...credential })
  boardStore.deleteIssueCredential.mockReset()
  boardStore.deleteIssueCredential.mockResolvedValue(undefined)
  dialog.confirm.mockReset()
  dialog.confirm.mockResolvedValue(true)
  toast.success.mockReset()
  toast.error.mockReset()
})

afterEach(() => {
  document.body.innerHTML = ''
})

describe('IssuePanel credentials section', () => {
  it.each([false, true])('renders metadata only and never reveals values (standalone=%s)', async (standalone) => {
    const wrapper = mountPanel({ standalone })
    await flushPromises()
    await nextTick()

    const section = wrapper.find('[data-issue-credentials]')
    expect(section.exists()).toBe(true)
    expect(wrapper.find('.issue-panel').classes().includes('standalone')).toBe(standalone)
    expect(section.text()).toContain('Deploy key')
    expect(section.text()).toContain('Issue · KAN-1')
    expect(section.find('.credential-updated').text()).not.toBe('—')
    expect(section.findAll('button').map((button) => button.text().toLowerCase()).join(' ')).not.toContain('reveal')
    expect(section.find('input[type="password"]').exists()).toBe(true)
    expect(boardStore.loadIssueCredentials).toHaveBeenCalledWith('KAN-1')

    wrapper.unmount()
  })

  it('creates a credential inline without keeping or echoing the value', async () => {
    const wrapper = mountPanel()
    await flushPromises()
    await nextTick()

    const form = wrapper.find('.credential-create')
    await form.find('input[type="text"]').setValue('API token')
    await form.find('input[type="password"]').setValue('super-secret-value')
    await form.trigger('submit')
    await flushPromises()

    expect(boardStore.createIssueCredential).toHaveBeenCalledWith('KAN-1', {
      name: 'API token',
      value: 'super-secret-value',
    })
    expect(wrapper.text()).not.toContain('super-secret-value')
    expect(form.find('input[type="password"]').element.value).toBe('')
    expect(wrapper.find('.credential-create input[type="text"]').element.value).toBe('')

    wrapper.unmount()
  })

  it('rotates and deletes a credential inline', async () => {
    const wrapper = mountPanel()
    await flushPromises()
    await nextTick()

    await wrapper.find('[data-credential-id="cred-1"] button[aria-label="Rotate"]').trigger('click')
    const rotateForm = wrapper.find('.credential-rotate')
    expect(rotateForm.exists()).toBe(true)
    await rotateForm.find('input[type="password"]').setValue('rotated-value')
    await rotateForm.trigger('submit')
    await flushPromises()

    expect(boardStore.rotateIssueCredential).toHaveBeenCalledWith('KAN-1', {
      id: 'cred-1',
      value: 'rotated-value',
    })
    expect(wrapper.text()).not.toContain('rotated-value')

    await wrapper.find('[data-credential-id="cred-1"] button[aria-label="Delete"]').trigger('click')
    await flushPromises()

    expect(dialog.confirm).toHaveBeenCalled()
    expect(boardStore.deleteIssueCredential).toHaveBeenCalledWith('KAN-1', 'cred-1')

    wrapper.unmount()
  })

  it('hides metadata and actions from unauthorized users', async () => {
    session.workspaces = []
    const wrapper = mountPanel()
    await flushPromises()
    await nextTick()

    expect(wrapper.find('[data-issue-credentials]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain('Deploy key')
    expect(wrapper.find('button[aria-label="Rotate"]').exists()).toBe(false)
    expect(boardStore.loadIssueCredentials).not.toHaveBeenCalled()

    wrapper.unmount()
  })
})
