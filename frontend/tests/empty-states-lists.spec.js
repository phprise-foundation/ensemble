import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import CrudPage from '../src/components/CrudPage.vue'
import AgentsPage from '../src/views/AgentsPage.vue'
import SecretsPage from '../src/views/SecretsPage.vue'

const route = vi.hoisted(() => ({
  current: { params: { teamId: 't1' }, query: {} },
}))

vi.mock('vue-router', () => ({
  useRoute: () => route.current,
}))

vi.mock('../src/store/board.js', async () => {
  const { reactive } = await import('vue')
  return {
    boardStore: {
      state: reactive({ secrets: [], agents: [], roles: [], profiles: [], models: [] }),
      agentsOf: vi.fn(() => []),
      rolesOf: vi.fn(() => []),
      profilesOf: vi.fn(() => []),
      role: vi.fn(),
      profile: vi.fn(),
      loadSecrets: vi.fn(),
      createSecret: vi.fn(),
      rotateSecret: vi.fn(),
      deleteSecret: vi.fn(),
      saveEntity: vi.fn(),
      removeEntity: vi.fn(),
    },
  }
})

vi.mock('../src/store/dialog.js', () => ({
  dialog: { confirm: vi.fn() },
}))

vi.mock('../src/store/toast.js', () => ({
  toast: { success: vi.fn(), error: vi.fn() },
}))

const { boardStore } = await import('../src/store/board.js')

const routerLink = { template: '<a><slot /></a>' }
const global = { stubs: { RouterLink: routerLink } }

function deferred() {
  let resolve
  const promise = new Promise((done) => {
    resolve = done
  })
  return { promise, resolve }
}

function crudSchema(overrides = {}) {
  return {
    collection: 'issueTypes',
    singular: 'issue type',
    title: 'Issue types',
    items: () => [],
    columns: [],
    fields: [],
    defaults: () => ({}),
    ...overrides,
  }
}

function emptyStateOf(wrapper) {
  return wrapper.find('.empty-state')
}

beforeEach(() => {
  route.current = { params: { teamId: 't1' }, query: {} }
  boardStore.state.secrets = []
  boardStore.agentsOf.mockReturnValue([])
  boardStore.rolesOf.mockReturnValue([])
  boardStore.profilesOf.mockReturnValue([])
  boardStore.loadSecrets.mockReset()
  boardStore.loadSecrets.mockResolvedValue(undefined)
  boardStore.createSecret.mockReset()
  boardStore.saveEntity.mockReset()
  boardStore.removeEntity.mockReset()
})

describe('CrudPage empty state', () => {
  it('shows the default message and a single action that opens the create modal', async () => {
    const wrapper = mount(CrudPage, { props: { schema: crudSchema() }, global })

    expect(emptyStateOf(wrapper).find('.empty-state-message').text()).toBe('No issue types yet.')
    expect(emptyStateOf(wrapper).findAll('button, a')).toHaveLength(1)
    const action = emptyStateOf(wrapper).find('button')
    expect(action.text()).toBe('New issue type')

    await action.trigger('click')

    expect(wrapper.find('.modal-card').exists()).toBe(true)
    expect(wrapper.find('.modal-header h3').text()).toBe('New issue type')
    expect(boardStore.saveEntity).not.toHaveBeenCalled()
  })

  it('accepts an optional message and action override from the schema', () => {
    const schema = crudSchema({
      empty: { message: 'No custom records yet.', actionLabel: 'Create custom' },
    })
    const wrapper = mount(CrudPage, { props: { schema }, global })

    expect(emptyStateOf(wrapper).find('.empty-state-message').text()).toBe('No custom records yet.')
    expect(emptyStateOf(wrapper).find('button').text()).toBe('Create custom')
  })

  it('renders the existing cards instead of the empty state when items exist', () => {
    const schema = crudSchema({ items: () => [{ id: '1', name: 'Bug' }] })
    const wrapper = mount(CrudPage, { props: { schema }, global })

    expect(emptyStateOf(wrapper).exists()).toBe(false)
    expect(wrapper.findAll('.crud-card')).toHaveLength(1)
  })
})

describe('AgentsPage empty state', () => {
  it('shows the orientation line and opens the agent form from the single action', async () => {
    const wrapper = mount(AgentsPage, { global })

    expect(emptyStateOf(wrapper).find('.empty-state-message').text()).toBe('No agents yet.')
    expect(emptyStateOf(wrapper).findAll('button, a')).toHaveLength(1)

    await emptyStateOf(wrapper).find('button').trigger('click')

    expect(wrapper.find('.modal-header h3').text()).toBe('New agent')
    expect(boardStore.saveEntity).not.toHaveBeenCalled()
  })
})

describe('SecretsPage empty state', () => {
  it('waits for loading to finish and only then shows the empty state', async () => {
    const pending = deferred()
    boardStore.loadSecrets.mockImplementation(() => pending.promise)
    const wrapper = mount(SecretsPage, { global })
    await flushPromises()

    expect(wrapper.find('.visually-hidden[role="status"]').exists()).toBe(true)
    expect(emptyStateOf(wrapper).exists()).toBe(false)

    pending.resolve()
    await flushPromises()

    expect(wrapper.find('.visually-hidden[role="status"]').exists()).toBe(false)
    expect(emptyStateOf(wrapper).find('.empty-state-message').text()).toBe('No secrets yet.')
    expect(emptyStateOf(wrapper).findAll('button, a')).toHaveLength(1)
    expect(emptyStateOf(wrapper).find('button').text()).toBe('New secret')
  })

  it('opens the create modal without saving when the empty action is used', async () => {
    const wrapper = mount(SecretsPage, { global })
    await flushPromises()

    await emptyStateOf(wrapper).find('button').trigger('click')

    expect(wrapper.find('.modal-header h3').text()).toBe('New secret')
    expect(boardStore.createSecret).not.toHaveBeenCalled()
    expect(boardStore.deleteSecret).not.toHaveBeenCalled()
  })

  it('keeps the error branch and hides the empty state when loading fails', async () => {
    boardStore.loadSecrets.mockRejectedValue(new Error('Could not load the secrets.'))
    const wrapper = mount(SecretsPage, { global })
    await flushPromises()

    expect(wrapper.find('.error').text()).toBe('Could not load the secrets.')
    expect(emptyStateOf(wrapper).exists()).toBe(false)
  })
})
