import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import BoardPage from '../src/views/BoardPage.vue'

const seed = vi.hoisted(() => ({
  board: { id: 'b1', name: 'Board', workflowId: 'wf1', backlogStatusIds: ['s3'] },
  statuses: [
    { id: 's1', workflowId: 'wf1', type: 'initial', name: 'Inbox', color: '#0052cc' },
    { id: 's2', workflowId: 'wf1', type: 'initial', name: 'Ready', color: '#0e8a16' },
    { id: 's3', workflowId: 'wf1', type: 'transitional', name: 'Doing', color: '#fbca04' },
  ],
  columns: [
    { id: 'c1', boardId: 'b1', name: 'Inbox', statusIds: ['s1'], position: 0 },
    { id: 'c2', boardId: 'b1', name: 'Doing', statusIds: ['s3'], position: 1 },
    { id: 'c3', boardId: 'b1', name: 'Ready', statusIds: ['s2'], position: 2 },
  ],
}))

vi.mock('vue-router', () => ({
  useRoute: () => ({ params: { boardId: 'b1' } }),
}))

vi.mock('../src/store/board.js', async () => {
  const { reactive, ref } = await import('vue')
  const boardStore = {
    board: ref(seed.board),
    boardColumns: ref([]),
    boardStatuses: ref(seed.statuses),
    boardIssueTypes: ref([{ id: 't1', workflowId: 'wf1', name: 'Task', fields: [] }]),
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
    loadBacklog: vi.fn(async () => []),
    searchIssues: vi.fn(async () => []),
    status: (id) => seed.statuses.find((status) => status.id === id),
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
    issuesForColumn(columnId) {
      const column = boardStore.boardColumns.value.find((candidate) => candidate.id === columnId)
      if (!column) return []
      return boardStore.state.issues.filter(
        (issue) => !issue.archived && column.statusIds.includes(issue.statusId),
      )
    },
    moveIssue: vi.fn(),
  }
  return { boardStore }
})

const { boardStore } = await import('../src/store/board.js')

const RouterLinkStub = {
  props: { to: { type: [String, Object], default: null } },
  template: '<a class="button router-link-stub" :data-to="JSON.stringify(to)"><slot /></a>',
}

const mountBoard = () => mount(BoardPage, {
  global: {
    stubs: {
      IssuePanel: true,
      RouterLink: RouterLinkStub,
    },
  },
})

beforeEach(() => {
  boardStore.boardColumns.value = seed.columns.map((column) => ({ ...column, statusIds: [...column.statusIds] }))
  boardStore.state.issues = []
  boardStore.state.loading = false
  boardStore.state.error = ''
  boardStore.loadBacklog.mockImplementation(async () => [])
  boardStore.createIssue.mockReset()
})

describe('board empty state', () => {
  it('shows the columns orientation and link without the New task button', () => {
    boardStore.boardColumns.value = []
    const wrapper = mountBoard()

    expect(wrapper.find('.empty-state-message').text()).toBe('This board has no columns yet.')
    const link = wrapper.find('a.router-link-stub')
    expect(link.text()).toBe('Configure columns')
    expect(JSON.parse(link.attributes('data-to'))).toEqual({ name: 'columns', params: { boardId: 'b1' } })
    expect(wrapper.text()).not.toContain('New task')

    wrapper.unmount()
  })

  it('shows a single board-level state and suppresses the column states', () => {
    const wrapper = mountBoard()

    expect(wrapper.findAll('.empty-state')).toHaveLength(1)
    expect(wrapper.find('.empty-state-message').text()).toBe('No tasks on this board yet.')
    expect(wrapper.find('.empty-state button').text()).toBe('Create first task')
    expect(wrapper.findAll('.column-empty')).toHaveLength(0)

    wrapper.unmount()
  })

  it('opens the create modal from the single board-level action', async () => {
    const wrapper = mountBoard()

    await wrapper.find('.empty-state button').trigger('click')
    await flushPromises()

    expect(wrapper.find('.new-task-modal').exists()).toBe(true)
    expect(wrapper.find('#create-status').element.value).toBe('s1')
    expect(boardStore.createIssue).not.toHaveBeenCalled()

    wrapper.unmount()
  })
})

describe('column empty states', () => {
  it('offers create on a column with an initial status and opens it preselected', async () => {
    boardStore.state.issues = [{ id: 'i1', statusId: 's1', summary: 'Existing task' }]
    const wrapper = mountBoard()
    const column = wrapper.find('[data-column-id="c3"]')

    expect(column.find('.empty-state-message').text()).toBe('No tasks in this column.')
    expect(column.find('.empty-state button').text()).toBe('Create task here')

    await column.find('.empty-state button').trigger('click')
    await flushPromises()

    expect(wrapper.find('.new-task-modal').exists()).toBe(true)
    expect(wrapper.find('#create-status').element.value).toBe('s2')
    expect(boardStore.createIssue).not.toHaveBeenCalled()

    wrapper.unmount()
  })

  it('shows only the drag orientation on a column without an initial status', () => {
    boardStore.state.issues = [{ id: 'i1', statusId: 's1', summary: 'Existing task' }]
    const wrapper = mountBoard()
    const column = wrapper.find('[data-column-id="c2"]')

    expect(column.find('.empty-state-message').text()).toBe('No tasks here. Drag one from another column.')
    expect(column.find('.empty-state button').exists()).toBe(false)

    wrapper.unmount()
  })
})

describe('backlog empty state', () => {
  it('shows the backlog orientation and opens the create modal', async () => {
    const wrapper = mountBoard()

    await wrapper.findAll('.board-tab')[1].trigger('click')
    await flushPromises()

    expect(wrapper.find('.backlog .empty-state-message').text()).toBe('No tasks in the backlog.')
    const action = wrapper.find('.backlog .empty-state button')
    expect(action.text()).toBe('Create task')

    await action.trigger('click')
    await flushPromises()

    expect(wrapper.find('.new-task-modal').exists()).toBe(true)
    expect(boardStore.createIssue).not.toHaveBeenCalled()

    wrapper.unmount()
  })
})

describe('loading and error precedence', () => {
  it('keeps the skeleton instead of the empty state while loading', () => {
    boardStore.boardColumns.value = []
    boardStore.state.loading = true
    const wrapper = mountBoard()

    expect(wrapper.find('.skeleton-block').exists()).toBe(true)
    expect(wrapper.find('.empty-state').exists()).toBe(false)

    wrapper.unmount()
  })

  it('keeps the error message instead of the empty state', () => {
    boardStore.boardColumns.value = []
    boardStore.state.error = 'Falha ao carregar o board.'
    const wrapper = mountBoard()

    expect(wrapper.text()).toContain('Falha ao carregar o board.')
    expect(wrapper.find('.empty-state').exists()).toBe(false)

    wrapper.unmount()
  })
})
