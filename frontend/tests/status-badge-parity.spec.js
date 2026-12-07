import { describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import AgentMonitor from '../src/components/AgentMonitor.vue'
import IssueCard from '../src/components/IssueCard.vue'
import StatusBadge from '../src/components/StatusBadge.vue'
import BoardPage from '../src/views/BoardPage.vue'
import { boardStore } from '../src/store/board.js'

const seed = vi.hoisted(() => {
  const status = { id: 'todo', name: 'Todo', color: '#0052cc' }
  const issue = { id: 'i1', key: 'KANB-1', statusId: status.id, summary: 'Backlog item' }
  return { status, issue }
})

vi.mock('vue-router', () => ({
  useRoute: () => ({ params: { boardId: 'b1' } }),
}))

vi.mock('../src/store/board.js', async () => {
  const { ref } = await import('vue')
  return {
    boardStore: {
      board: ref({ id: 'b1', name: 'Board', backlogStatusIds: [seed.status.id] }),
      boardColumns: ref([]),
      boardStatuses: ref([seed.status]),
      boardIssueTypes: ref([]),
      state: {
        boards: [],
        boardId: 'b1',
        sources: [],
        agents: [],
        issues: [],
        loading: false,
        error: '',
      },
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

async function openBacklog(board) {
  await board.findAll('.board-tab')[1].trigger('click')
  await flushPromises()
}

async function search(board, query) {
  await board.find('input[type="search"]').setValue(query)
  await board.find('.board-search button').trigger('click')
  await flushPromises()
}

describe('StatusBadge parity on the board', () => {
  it('renders card, backlog and search statuses with the same badge markup', async () => {
    const card = mount(IssueCard, { props: { issue: seed.issue } })
    const cardBadge = card.find('.card-flags .status-badge')

    const board = mount(BoardPage, { global: { stubs: { BoardColumn: true, IssuePanel: true } } })
    await flushPromises()
    await openBacklog(board)
    const backlogBadge = board.find('.backlog-group h3 .status-badge')
    await search(board, 'Backlog')
    const searchBadge = board.find('.search-result .status-badge')

    expect(cardBadge.exists()).toBe(true)
    expect(backlogBadge.exists()).toBe(true)
    expect(searchBadge.exists()).toBe(true)
    expect(backlogBadge.html()).toBe(cardBadge.html())
    expect(searchBadge.html()).toBe(cardBadge.html())
    expect(cardBadge.find('.status-badge-name').text()).toBe(seed.status.name)

    board.unmount()
  })
})

describe('StatusBadge parity on the agent monitor', () => {
  it('renders the running status with the same badge markup as the board', () => {
    boardStore.state.activityAgents = [{ id: 'a1', name: 'Ken Kaneki', active: true, roleIds: [] }]
    boardStore.state.activityRuns = [
      { id: 'r1', agentId: 'a1', statusId: seed.status.id, issueKey: 'KANB-1', issueSummary: 'Work' },
    ]

    const monitor = mount(AgentMonitor)
    const badge = monitor.find('[data-agent-state="running"] .status-badge')
    const expected = mount(StatusBadge, { props: { status: seed.status } })

    expect(badge.exists()).toBe(true)
    expect(badge.find('.status-badge-dot').exists()).toBe(true)
    expect(badge.html()).toBe(expected.html())

    monitor.unmount()
  })
})
