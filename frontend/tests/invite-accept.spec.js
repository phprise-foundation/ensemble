import { describe, it, expect, vi, beforeEach } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

const client = vi.hoisted(() => ({ request: vi.fn(), setToken: vi.fn() }))
const router = vi.hoisted(() => ({ replace: vi.fn() }))
const sessionStore = vi.hoisted(() => ({ acceptInvite: vi.fn() }))
const board = vi.hoisted(() => ({ load: vi.fn(), startActivityPolling: vi.fn() }))

vi.mock('../src/api/client.js', () => ({
  request: client.request,
  setToken: client.setToken,
}))
vi.mock('../src/store/board.js', () => ({ boardStore: board }))
vi.mock('../src/store/session.js', () => ({ session: sessionStore }))
vi.mock('../src/theme.js', () => ({ theme: { mode: 'light' } }))
vi.mock('vue-router', () => ({
  useRoute: () => ({ params: { token: 'invite-token' } }),
  useRouter: () => router,
}))

import InviteAcceptPage from '../src/views/InviteAcceptPage.vue'

function mountPage() {
  return mount(InviteAcceptPage, {
    global: {
      stubs: {
        RouterLink: { template: '<a><slot /></a>' },
        EnsembleLogo: true,
      },
    },
  })
}

async function fillForm(wrapper) {
  await wrapper.find('input[name="login"]').setValue('client')
  await wrapper.find('input[name="displayName"]').setValue('Client')
  await wrapper.find('input[name="password"]').setValue('client12345')
  await wrapper.find('input[name="workspaceName"]').setValue('Client Workspace')
  await wrapper.find('input[name="prefix"]').setValue('CLI')
}

describe('InviteAcceptPage', () => {
  beforeEach(() => {
    client.request.mockReset()
    router.replace.mockReset()
    sessionStore.acceptInvite.mockReset()
    board.load.mockReset()
    board.startActivityPolling.mockReset()
  })

  it('previews the invitation and registers the guest', async () => {
    client.request.mockResolvedValue({ invite: { creditMicros: 5_000_000 } })
    sessionStore.acceptInvite.mockResolvedValue({ token: 'session-token' })

    const wrapper = mountPage()
    await flushPromises()

    expect(client.request).toHaveBeenCalledWith('GET', '/api/invites/invite-token')
    expect(wrapper.text()).toContain('US$ 5.00')

    await fillForm(wrapper)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(sessionStore.acceptInvite).toHaveBeenCalledWith('invite-token', {
      login: 'client',
      password: 'client12345',
      displayName: 'Client',
      workspaceName: 'Client Workspace',
      prefix: 'CLI',
    })
    expect(board.load).toHaveBeenCalled()
    expect(board.startActivityPolling).toHaveBeenCalled()
    expect(router.replace).toHaveBeenCalledWith('/boards')
  })

  it('shows an unavailable state for a used or expired invitation', async () => {
    client.request.mockRejectedValue(Object.assign(new Error('invitation has already been used'), { status: 410 }))

    const wrapper = mountPage()
    await flushPromises()

    expect(wrapper.text()).toContain('Invitation unavailable')
    expect(wrapper.text()).toContain('already been used or has expired')
    expect(wrapper.find('form').exists()).toBe(false)
  })

  it('keeps the form and shows the field error when registration fails', async () => {
    client.request.mockResolvedValue({ invite: { creditMicros: 1_000_000 } })
    sessionStore.acceptInvite.mockRejectedValue(
      Object.assign(new Error('login already in use'), { status: 409, field: null }),
    )

    const wrapper = mountPage()
    await flushPromises()
    await fillForm(wrapper)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('form').exists()).toBe(true)
    expect(wrapper.text()).toContain('login already in use')
  })
})
