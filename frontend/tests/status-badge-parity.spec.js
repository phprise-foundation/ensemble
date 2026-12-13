import { describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import AgentMonitor from '../src/components/AgentMonitor.vue'
import IssueCard from '../src/components/IssueCard.vue'
import StatusBadge from '../src/components/StatusBadge.vue'
import BoardPage from '../src/views/BoardPage.vue'
import ColumnsPage from '../src/views/ColumnsPage.vue'
import StatusesPage from '../src/views/StatusesPage.vue'
import TransitionsPage from '../src/views/TransitionsPage.vue'
import { boardStore } from '../src/store/board.js'

const seed = vi.hoisted(() => {
  const status = { id: 'todo', name: 'Todo', color: '#0052cc' }
  const doing = { id: 'doing', name: 'Doing', color: '#2fbf71' }
  const issue = { id: 'i1', key: 'KANB-1', statusId: status.id, summary: 'Backlog item' }
  return { status, doing, issue }
})

vi.mock('vue-router', () => ({
  useRoute: () => ({ params: { boardId: 'b1', workflowId: 'w1' } }),
}))

vi.mock('../src/store/board.js', async () => {
  const { ref } = await import('vue')
  return {
    boardStore: {
      board: ref({ id: 'b1', name: 'Board', backlogStatusIds: [seed.status.id] }),
      boardColumns: ref([]),
      boardStatuses: ref([seed.status, seed.doing]),
      boardIssueTypes: ref([]),
      state: {
        boards: [],
        boardId: 'b1',
        sources: [],
        agents: [],
        issues: [],
        roles: [],
        columns: [
          { id: 'c1', boardId: 'b1', workflowId: 'w1', name: 'Todo', position: 0, wip: null, statusIds: [seed.status.id, seed.doing.id] },
          { id: 'c2', boardId: 'b1', workflowId: 'w1', name: 'Empty', position: 1, wip: null, statusIds: [] },
        ],
        loading: false,
        error: '',
      },
      setBoard: vi.fn(),
      loadBacklog: vi.fn(async () => [seed.issue]),
      searchIssues: vi.fn(async () => [seed.issue]),
      status: (id) => [seed.status, seed.doing].find((status) => status.id === id),
      statusesOf: () => [seed.status, seed.doing],
      transitionsOf: () => [
        { id: 't1', name: 'Start', from: '*', to: seed.status.id, type: 'user' },
        { id: 't2', name: '', from: seed.status.id, to: 'ghost', type: 'user' },
      ],
      role: () => null,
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

    for (const badge of [cardBadge, backlogBadge, searchBadge]) {
      expect(badge.classes()).toContain('status-badge')
      expect(badge.attributes('style')).toContain(`--status-color: ${seed.status.color}`)
      expect(badge.find('.status-badge-dot').exists()).toBe(true)
    }

    expect(card.attributes('style') ?? '', 'the card only exposes the color variable for its border').not.toMatch(/(?:^|;)\s*color\s*:/)
    expect(card.find('.card-flags .flag').exists(), 'the legacy status flag is gone from the card').toBe(false)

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

describe('StatusBadge parity on the CRUD status surfaces', () => {
  it('renders the status page title as a badge and keeps the color field in the editor', async () => {
    const page = mount(StatusesPage)
    const badge = page.find('.crud-card-title .status-badge')

    expect(badge.exists()).toBe(true)
    expect(badge.html()).toBe(mount(StatusBadge, { props: { status: seed.status } }).html())
    expect(page.text()).not.toContain('Color')

    await page.find('button[title="Edit"]').trigger('click')
    const colorField = page.findAll('.modal-card .field').find((field) => field.text().includes('Color'))
    expect(colorField.find('input[type="color"]').exists()).toBe(true)

    page.unmount()
  })

  it('renders column status ids as badges and keeps the empty column fallback', () => {
    const page = mount(ColumnsPage)
    const cards = page.findAll('.crud-card')
    const badges = cards[0].findAll('.crud-card-meta .status-badge')

    expect(badges.map((badge) => badge.find('.status-badge-name').text())).toEqual(['Todo', 'Doing'])
    expect(badges[0].html()).toBe(mount(StatusBadge, { props: { status: seed.status } }).html())
    expect(badges[1].html()).toBe(mount(StatusBadge, { props: { status: seed.doing } }).html())
    expect(cards[1].find('.crud-card-meta .status-list').text()).toBe('—')

    page.unmount()
  })

  it('renders transition from/to as badges and keeps Any status for *', () => {
    const page = mount(TransitionsPage)
    const cards = page.findAll('.crud-card')
    const first = cards[0].findAll('.crud-card-meta .status-badge')
    const second = cards[1].findAll('.crud-card-meta .status-badge')
    const anyStatus = { id: '*', name: 'Any status' }

    expect(first.map((badge) => badge.find('.status-badge-name').text())).toEqual(['Any status', 'Todo'])
    expect(first[0].html()).toBe(mount(StatusBadge, { props: { status: anyStatus } }).html())
    expect(first[1].html()).toBe(mount(StatusBadge, { props: { status: seed.status } }).html())
    expect(second.map((badge) => badge.find('.status-badge-name').text())).toEqual(['Todo', 'ghost'])

    page.unmount()
  })
})
