import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'

vi.mock('vue-router', () => ({
  useRoute: () => ({ params: { boardId: 'b1' } }),
}))

vi.mock('../src/store/board.js', async () => {
  const { computed, reactive, ref } = await import('vue')
  const status = { id: 's1', name: 'Todo', color: '#0052cc' }
  const column = { id: 'c1', name: 'Todo', statusIds: [status.id] }
  const state = reactive({
    boards: [{ id: 'b1' }],
    boardId: 'b1',
    sources: [],
    agents: [],
    issues: [],
    loading: false,
    error: '',
  })
  return {
    boardStore: {
      board: ref({ id: 'b1', name: 'Board', backlogStatusIds: [] }),
      boardColumns: ref([column]),
      boardStatuses: ref([status]),
      boardIssueTypes: ref([]),
      state,
      selectedIssue: computed(
        () => state.issues.find((issue) => issue.id === state.selectedIssueId) ?? null,
      ),
      status: (id) => (id === status.id ? status : undefined),
      agent: () => null,
      isOverdue: () => false,
      activityRunFor: () => null,
      activityAgent: () => null,
      issuesForColumn: (columnId) => (columnId === column.id ? state.issues : []),
      setBoard: vi.fn(),
      refresh: vi.fn(),
      loadBacklog: vi.fn(async () => []),
      searchIssues: vi.fn(async () => []),
      select: vi.fn(),
      selectFound: vi.fn(),
      createIssue: vi.fn(),
      reorderColumns: vi.fn(),
      canEnterColumn: () => true,
      canUserMove: () => true,
      moveIssue: vi.fn(),
    },
  }
})

const { boardStore } = await import('../src/store/board.js')
const BoardPage = (await import('../src/views/BoardPage.vue')).default

const ISSUES = [
  { id: 'i1', key: 'KANB-1', statusId: 's1', summary: 'First' },
  { id: 'i2', key: 'KANB-2', statusId: 's1', summary: 'Second' },
  { id: 'i3', key: 'KANB-3', statusId: 's1', summary: 'Third' },
]

const flush = async () => {
  await nextTick()
  await nextTick()
  await new Promise((resolve) => setTimeout(resolve, 0))
  await nextTick()
}

function mountBoard() {
  return mount(BoardPage, {
    attachTo: document.body,
    global: { stubs: { IssuePanel: true } },
  })
}

describe('BoardPage focus fallback', () => {
  beforeEach(() => {
    boardStore.state.issues = [...ISSUES]
  })

  afterEach(() => {
    boardStore.state.issues = []
  })

  it('focuses the next card in the column when the focused issue disappears', async () => {
    const wrapper = mountBoard()
    await flush()
    const cards = wrapper.findAll('[data-issue-id]')
    cards[1].element.focus()

    boardStore.state.issues = [ISSUES[0], ISSUES[2]]
    await flush()

    const remaining = wrapper.findAll('[data-issue-id]')
    expect(remaining).toHaveLength(2)
    expect(document.activeElement).toBe(remaining[1].element)
    wrapper.unmount()
  })

  it('focuses the column header when the last focused card disappears', async () => {
    const wrapper = mountBoard()
    await flush()
    wrapper.findAll('[data-issue-id]')[0].element.focus()

    boardStore.state.issues = []
    await flush()

    expect(document.activeElement).toBe(wrapper.find('[data-column-header]').element)
    wrapper.unmount()
  })
})
