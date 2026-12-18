import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

const { state, boardStore, session, dialog, toast } = await vi.hoisted(async () => {
  const { reactive } = await import('vue')
  const state = reactive({ secrets: [] })
  const boardStore = {
    state,
    loadSecrets: vi.fn(async () => {}),
    createSecret: vi.fn(async () => ({})),
    rotateSecret: vi.fn(async () => ({})),
    deleteSecret: vi.fn(async () => {}),
  }
  const session = {
    isAdmin: false,
    workspaceId: 'ws',
    workspaces: [{ id: 'ws', name: 'Workspace', role: 'owner' }],
  }
  const dialog = { confirm: vi.fn(async () => true) }
  const toast = { success: vi.fn(), error: vi.fn() }
  return { state, boardStore, session, dialog, toast }
})

vi.mock('../src/store/board.js', () => ({ boardStore }))
vi.mock('../src/store/session.js', () => ({ session }))
vi.mock('../src/store/dialog.js', () => ({ dialog }))
vi.mock('../src/store/toast.js', () => ({ toast }))

import SecretsPage from '../src/views/SecretsPage.vue'

const workspaceCredential = {
  id: 'ws-cred',
  name: 'Workspace token',
  scopeType: 'workspace',
  scopeId: 'ws',
  scope: { type: 'workspace', ownerId: 'ws' },
  updatedAt: '2026-12-18T10:00:00+00:00',
}
const sourceCredential = {
  id: 'source-cred',
  name: 'Source token',
  scopeType: 'source',
  scopeId: 'repo-1',
  scope: { type: 'source', ownerId: 'repo-1' },
  updatedAt: '2026-12-18T10:00:00+00:00',
}
const issueCredential = {
  id: 'issue-cred',
  name: 'Issue token',
  scopeType: 'issue',
  scopeId: 'KAN-1',
  scope: { type: 'issue', ownerId: 'KAN-1' },
  updatedAt: '2026-12-18T10:00:00+00:00',
}

function mountPage() {
  return mount(SecretsPage, {
    global: { stubs: { RouterLink: { template: '<a><slot /></a>' }, AppIcon: true } },
  })
}

beforeEach(() => {
  state.secrets = [{ ...workspaceCredential }, { ...sourceCredential }, { ...issueCredential }]
  session.isAdmin = false
  session.workspaceId = 'ws'
  session.workspaces = [{ id: 'ws', name: 'Workspace', role: 'owner' }]
  boardStore.loadSecrets.mockReset()
  boardStore.loadSecrets.mockResolvedValue(undefined)
  boardStore.createSecret.mockReset()
  boardStore.createSecret.mockResolvedValue({ ...workspaceCredential })
  boardStore.rotateSecret.mockReset()
  boardStore.rotateSecret.mockResolvedValue({ ...workspaceCredential })
  boardStore.deleteSecret.mockReset()
  boardStore.deleteSecret.mockResolvedValue(undefined)
  dialog.confirm.mockReset()
  dialog.confirm.mockResolvedValue(true)
  toast.success.mockReset()
  toast.error.mockReset()
})

afterEach(() => {
  document.body.innerHTML = ''
})

describe('SecretsPage scoped credentials view', () => {
  it('lists only workspace-scoped credentials and exposes manager actions without reveal', async () => {
    const wrapper = mountPage()
    await flushPromises()

    const rows = wrapper.findAll('.table-row:not(.head)')
    expect(rows).toHaveLength(1)
    expect(rows[0].text()).toContain('Workspace token')
    expect(wrapper.text()).not.toContain('Source token')
    expect(wrapper.text()).not.toContain('Issue token')
    expect(wrapper.find('button[aria-label="Rotate"]').exists()).toBe(true)
    expect(wrapper.find('button[aria-label="Delete"]').exists()).toBe(true)
    expect(wrapper.text().toLowerCase()).not.toContain('reveal')

    wrapper.unmount()
  })

  it('creates, rotates and deletes workspace credentials with password-only inputs', async () => {
    const wrapper = mountPage()
    await flushPromises()

    await wrapper.findAll('button').find((button) => button.text().includes('New secret')).trigger('click')
    const createCard = wrapper.find('.modal-card')
    expect(createCard.find('input[type="text"]').exists()).toBe(true)
    expect(createCard.find('input[type="password"]').exists()).toBe(true)
    await createCard.find('input[type="text"]').setValue('New workspace token')
    await createCard.find('input[type="password"]').setValue('workspace-secret-value')
    await createCard.find('.modal-footer').findAll('button').find((button) => button.text().includes('Save')).trigger('click')
    await flushPromises()

    expect(boardStore.createSecret).toHaveBeenCalledWith('New workspace token', 'workspace-secret-value')
    expect(wrapper.text()).not.toContain('workspace-secret-value')
    expect(wrapper.find('.modal-card').exists()).toBe(false)

    await wrapper.find('.table-row:not(.head) button[aria-label="Rotate"]').trigger('click')
    const rotateCard = wrapper.find('.modal-card')
    await rotateCard.find('input[type="password"]').setValue('rotated-workspace-value')
    await rotateCard.find('.modal-footer').findAll('button').find((button) => button.text().includes('Save')).trigger('click')
    await flushPromises()

    expect(boardStore.rotateSecret).toHaveBeenCalledWith('ws-cred', 'rotated-workspace-value')
    expect(wrapper.text()).not.toContain('rotated-workspace-value')

    await wrapper.find('.table-row:not(.head) button[aria-label="Delete"]').trigger('click')
    await flushPromises()

    expect(dialog.confirm).toHaveBeenCalled()
    expect(boardStore.deleteSecret).toHaveBeenCalledWith('ws-cred')
    expect(wrapper.text().toLowerCase()).not.toContain('reveal')

    wrapper.unmount()
  })

  it('hides metadata and actions when the active membership is not a manager', async () => {
    session.workspaces = [{ id: 'ws', name: 'Workspace', role: 'member' }]
    const wrapper = mountPage()
    await flushPromises()

    expect(wrapper.text()).not.toContain('Workspace token')
    expect(wrapper.text()).not.toContain('Source token')
    expect(wrapper.text()).not.toContain('Issue token')
    expect(wrapper.find('button').exists()).toBe(false)
    expect(boardStore.loadSecrets).not.toHaveBeenCalled()

    wrapper.unmount()
  })
})
