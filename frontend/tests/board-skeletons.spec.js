import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import BoardSkeleton from '../src/components/skeletons/BoardSkeleton.vue'
import BacklogSkeleton from '../src/components/skeletons/BacklogSkeleton.vue'
import SearchSkeleton from '../src/components/skeletons/SearchSkeleton.vue'
import BoardPage from '../src/views/BoardPage.vue'

const seed = vi.hoisted(() => {
  const status = { id: 'todo', name: 'Todo', color: '#0052cc' }
  const issue = { id: 'KANB-1', key: 'a0000000-0000-4000-8000-000000000000', statusId: 'todo', summary: 'Backlog item' }
  return { status, issue }
})

vi.mock('vue-router', () => ({
  useRoute: () => ({ params: { boardId: 'b1' } }),
}))

vi.mock('../src/store/board.js', async () => {
  const { reactive, ref } = await import('vue')
  return {
    boardStore: {
      board: ref({ id: 'b1', name: 'Board', backlogStatusIds: [seed.status.id] }),
      boardColumns: ref([{ id: 'c1', name: 'Todo', statusIds: [seed.status.id] }]),
      boardStatuses: ref([seed.status]),
      boardIssueTypes: ref([]),
      state: reactive({
        boards: [],
        boardId: 'b1',
        sources: [],
        agents: [],
        issues: [],
        loading: false,
        error: '',
      }),
      setBoard: vi.fn(),
      loadBacklog: vi.fn(async () => [seed.issue]),
      searchIssues: vi.fn(async () => [seed.issue]),
      status: (id) => (id === seed.status.id ? seed.status : undefined),
      agent: () => null,
      isOverdue: () => false,
      activityRunFor: () => null,
      activityAgent: () => null,
      select: vi.fn(),
      selectFound: vi.fn(),
      createIssue: vi.fn(),
      reorderColumns: vi.fn(),
      canEnterColumn: () => true,
      canUserMove: () => true,
      issuesForColumn: () => [],
      moveIssue: vi.fn(),
    },
  }
})

const { boardStore } = await import('../src/store/board.js')

function deferred() {
  let resolve
  const promise = new Promise((done) => {
    resolve = done
  })
  return { promise, resolve }
}

function mountBoard() {
  return mount(BoardPage, {
    global: { stubs: { BoardColumn: { template: '<div class="board-column-stub" />' }, IssuePanel: true } },
  })
}

beforeEach(() => {
  boardStore.state.loading = false
  boardStore.state.error = ''
  boardStore.loadBacklog.mockImplementation(async () => [seed.issue])
  boardStore.searchIssues.mockImplementation(async () => [seed.issue])
})

describe('BoardSkeleton', () => {
  it('renders four columns of card placeholders with a hidden status label', () => {
    const wrapper = mount(BoardSkeleton)

    expect(wrapper.classes()).toContain('columns')
    expect(wrapper.attributes('aria-busy')).toBe('true')
    expect(wrapper.find('.visually-hidden[role="status"]').text()).toBe('Loading board…')

    const columns = wrapper.findAll('.column')
    expect(columns).toHaveLength(4)
    for (const column of columns) {
      expect(column.attributes('aria-hidden')).toBe('true')
      expect(column.find('.column-header').exists()).toBe(true)
      expect(column.findAll('.column-header .skeleton-block')).toHaveLength(2)
      const cards = column.findAll('.column-body .card')
      expect(cards).toHaveLength(3)
      for (const card of cards) {
        expect(card.find('.card-top').exists()).toBe(true)
        expect(card.findAll('.card-summary .skeleton-block')).toHaveLength(2)
        expect(card.findAll('.card-flags .skeleton-block')).toHaveLength(1)
      }
    }
  })
})

describe('BacklogSkeleton', () => {
  it('renders three groups of three rows with a hidden status label', () => {
    const wrapper = mount(BacklogSkeleton)

    expect(wrapper.classes()).toContain('backlog')
    expect(wrapper.attributes('aria-busy')).toBe('true')
    expect(wrapper.find('.visually-hidden[role="status"]').text()).toBe('Loading backlog…')

    const groups = wrapper.findAll('.backlog-group')
    expect(groups).toHaveLength(3)
    for (const group of groups) {
      expect(group.attributes('aria-hidden')).toBe('true')
      expect(group.find('h3 .skeleton-block').exists()).toBe(true)
      expect(group.findAll('.backlog-card')).toHaveLength(3)
    }
  })
})

describe('SearchSkeleton', () => {
  it('renders three result rows with key, summary and status placeholders', () => {
    const wrapper = mount(SearchSkeleton)

    expect(wrapper.classes()).toContain('board-search-results')
    expect(wrapper.attributes('aria-busy')).toBe('true')
    expect(wrapper.find('.visually-hidden[role="status"]').text()).toBe('Searching…')

    const results = wrapper.findAll('.search-result')
    expect(results).toHaveLength(3)
    for (const result of results) {
      expect(result.attributes('aria-hidden')).toBe('true')
      expect(result.findAll('.skeleton-block')).toHaveLength(3)
    }
  })
})

describe('BoardPage loading states', () => {
  it('shows skeleton columns while loading and real columns after loading', async () => {
    boardStore.state.loading = true
    const wrapper = mountBoard()
    await flushPromises()

    expect(wrapper.find('.skeleton-block').exists()).toBe(true)
    expect(wrapper.findAll('.columns .column')).toHaveLength(4)
    expect(wrapper.find('.muted.pad').exists()).toBe(false)
    expect(wrapper.find('.board-column-stub').exists()).toBe(false)

    boardStore.state.loading = false
    await flushPromises()

    expect(wrapper.find('.skeleton-block').exists()).toBe(false)
    expect(wrapper.find('.board-column-stub').exists()).toBe(true)

    wrapper.unmount()
  })

  it('swaps the backlog skeleton for the real backlog when the request resolves', async () => {
    const pending = deferred()
    boardStore.loadBacklog.mockImplementation(() => pending.promise)
    const wrapper = mountBoard()
    await flushPromises()

    await wrapper.findAll('.board-tab')[1].trigger('click')
    await flushPromises()

    expect(wrapper.find('.backlog[aria-busy="true"]').exists()).toBe(true)
    expect(wrapper.findAll('.backlog-group')).toHaveLength(3)
    expect(wrapper.find('.muted.pad').exists()).toBe(false)

    pending.resolve([seed.issue])
    await flushPromises()

    expect(wrapper.find('.backlog[aria-busy="true"]').exists()).toBe(false)
    expect(wrapper.findAll('.backlog-group')).toHaveLength(1)
    expect(wrapper.find('.backlog-card').text()).toContain('KANB-1')

    wrapper.unmount()
  })

  it('swaps the search skeleton for the real results when the request resolves', async () => {
    const pending = deferred()
    boardStore.searchIssues.mockImplementation(() => pending.promise)
    const wrapper = mountBoard()
    await flushPromises()

    await wrapper.find('input[type="search"]').setValue('Backlog')
    await wrapper.find('.board-search button').trigger('click')
    await flushPromises()

    expect(wrapper.find('.board-search-results[aria-busy="true"]').exists()).toBe(true)
    expect(wrapper.findAll('.search-result')).toHaveLength(3)
    expect(wrapper.find('.muted.small').exists()).toBe(false)

    pending.resolve([seed.issue])
    await flushPromises()

    expect(wrapper.find('.board-search-results[aria-busy="true"]').exists()).toBe(false)
    expect(wrapper.findAll('.search-result')).toHaveLength(1)
    expect(wrapper.find('.search-result').text()).toContain('KANB-1')

    wrapper.unmount()
  })
})
