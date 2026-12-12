import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import SecretsSkeleton from '../src/components/skeletons/SecretsSkeleton.vue'
import ModelsSkeleton from '../src/components/skeletons/ModelsSkeleton.vue'
import SecretsPage from '../src/views/SecretsPage.vue'
import ModelsPage from '../src/views/ModelsPage.vue'

const client = vi.hoisted(() => ({ request: vi.fn() }))

vi.mock('../src/api/client.js', () => ({
  request: (...args) => client.request(...args),
}))

vi.mock('../src/store/board.js', async () => {
  const { reactive } = await import('vue')
  return {
    boardStore: {
      state: reactive({ secrets: [] }),
      loadSecrets: vi.fn(),
      createSecret: vi.fn(),
      rotateSecret: vi.fn(),
      deleteSecret: vi.fn(),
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

function deferred() {
  let resolve
  const promise = new Promise((done) => {
    resolve = done
  })
  return { promise, resolve }
}

const routerLink = { template: '<a><slot /></a>' }

function mountSecrets() {
  return mount(SecretsPage, { global: { stubs: { RouterLink: routerLink } } })
}

function mountModels() {
  return mount(ModelsPage)
}

beforeEach(() => {
  boardStore.state.secrets = []
  boardStore.loadSecrets.mockReset()
  client.request.mockReset()
})

describe('SecretsSkeleton', () => {
  it('renders four table rows with name, updated and actions placeholders', () => {
    const wrapper = mount(SecretsSkeleton)

    expect(wrapper.find('.visually-hidden[role="status"]').text()).toBe('Loading secrets…')
    const rows = wrapper.findAll('.table-row')
    expect(rows).toHaveLength(4)
    for (const row of rows) {
      expect(row.attributes('aria-hidden')).toBe('true')
      expect(row.findAll('.skeleton-block')).toHaveLength(4)
      expect(row.findAll('.actions .skeleton-block')).toHaveLength(2)
    }
  })
})

describe('ModelsSkeleton', () => {
  it('renders six cards with title, id and metadata placeholders', () => {
    const wrapper = mount(ModelsSkeleton)

    expect(wrapper.find('.visually-hidden[role="status"]').text()).toBe('Loading models…')
    const cards = wrapper.findAll('.crud-card')
    expect(cards).toHaveLength(6)
    for (const card of cards) {
      expect(card.attributes('aria-hidden')).toBe('true')
      expect(card.find('.crud-card-title .skeleton-block').exists()).toBe(true)
      expect(card.find('.crud-card-head').exists()).toBe(true)
      expect(card.findAll('.crud-card-meta .skeleton-block')).toHaveLength(6)
    }
  })
})

describe('SecretsPage loading states', () => {
  it('shows the table skeleton while loading, then swaps it for data rows', async () => {
    const pending = deferred()
    boardStore.loadSecrets.mockImplementation(() => pending.promise)
    const wrapper = mountSecrets()
    await flushPromises()

    const table = wrapper.find('.table')
    expect(table.attributes('aria-busy')).toBe('true')
    expect(wrapper.find('.table-row.head').exists()).toBe(true)
    expect(wrapper.findAll('.table .table-row')).toHaveLength(5)
    expect(wrapper.find('.visually-hidden[role="status"]').text()).toBe('Loading secrets…')
    expect(wrapper.find('.table .empty-state').exists()).toBe(false)

    boardStore.state.secrets = [{ id: 's1', name: 'GitHub', updatedAt: '2026-01-01T00:00:00Z' }]
    pending.resolve()
    await flushPromises()

    expect(wrapper.find('.table').attributes('aria-busy')).toBe('false')
    expect(wrapper.find('.visually-hidden[role="status"]').exists()).toBe(false)
    expect(wrapper.findAll('.table .table-row')).toHaveLength(2)
    expect(wrapper.find('.table .table-row:not(.head)').text()).toContain('GitHub')
    expect(wrapper.find('.table .empty-state').exists()).toBe(false)
  })

  it('shows the empty state only for a resolved and empty result', async () => {
    const pending = deferred()
    boardStore.loadSecrets.mockImplementation(() => pending.promise)
    const wrapper = mountSecrets()
    await flushPromises()

    expect(wrapper.find('.table .empty-state').exists()).toBe(false)

    pending.resolve()
    await flushPromises()

    expect(wrapper.find('.visually-hidden[role="status"]').exists()).toBe(false)
    expect(wrapper.findAll('.table .table-row')).toHaveLength(1)
    expect(wrapper.find('.table .empty-state-message').text()).toBe('No secrets yet.')
  })
})

describe('ModelsPage loading states', () => {
  it('shows the cards skeleton while loading, then swaps it for model cards', async () => {
    const pending = deferred()
    client.request.mockImplementation(() => pending.promise)
    const wrapper = mountModels()
    await flushPromises()

    const grid = wrapper.find('.crud-cards')
    expect(grid.attributes('aria-busy')).toBe('true')
    expect(grid.findAll('.crud-card')).toHaveLength(6)
    expect(wrapper.find('.visually-hidden[role="status"]').text()).toBe('Loading models…')

    pending.resolve({
      models: [
        {
          id: 'fast',
          name: 'Fast',
          pricePerMillion: { cachedInputTokens: 1, inputTokens: 2, outputTokens: 3 },
        },
      ],
      default: 'fast',
    })
    await flushPromises()

    expect(wrapper.find('.crud-cards').attributes('aria-busy')).toBe('false')
    expect(wrapper.find('.visually-hidden[role="status"]').exists()).toBe(false)
    expect(wrapper.findAll('.crud-card')).toHaveLength(1)
    expect(wrapper.find('.crud-card').text()).toContain('Fast')
    expect(wrapper.find('.chip').text()).toBe('Default')
    expect(wrapper.text()).toContain('Price')
    expect(wrapper.text()).toContain('Capabilities')
    expect(wrapper.text()).toContain('Cache hit')
    expect(wrapper.text()).toContain('Cache miss')
    expect(wrapper.text()).toContain('$1.000')
  })

  it('keeps the error branch without the content grid', async () => {
    client.request.mockRejectedValue(new Error('Catalog unavailable'))
    const wrapper = mountModels()
    await flushPromises()

    expect(wrapper.find('.error').text()).toBe('Catalog unavailable')
    expect(wrapper.find('.crud-cards').exists()).toBe(false)
    expect(wrapper.find('.visually-hidden[role="status"]').exists()).toBe(false)
  })
})
