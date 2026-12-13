import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import IssueCard from '../src/components/IssueCard.vue'
import IssuePanel from '../src/components/IssuePanel.vue'
import AgentMonitor from '../src/components/AgentMonitor.vue'
import BoardPage from '../src/views/BoardPage.vue'
import { boardStore } from '../src/store/board.js'

vi.mock('vue-router', () => ({
  useRoute: () => ({ params: { boardId: 'b1' } }),
  useRouter: () => ({ push: () => {} }),
}))

const TYPE = { id: 'task', workflowId: 'wf1', name: 'Task', color: '#4c9aff' }
const STATUS = { id: 'todo', workflowId: 'wf1', name: 'Todo', type: 'initial', color: '#0052cc' }
const ISSUE = {
  id: 'issue-uuid-1',
  key: 'KANB-1',
  issueTypeId: TYPE.id,
  statusId: STATUS.id,
  summary: 'Colored issue id',
  description: 'Every surface carries the type color.',
  assigneeId: null,
  comments: [],
  history: [],
  runs: [],
  fields: {},
}

function rgb(hex) {
  const value = hex.replace('#', '')
  const [red, green, blue] = [0, 2, 4].map((offset) => Number.parseInt(value.slice(offset, offset + 2), 16))
  return `rgb(${red}, ${green}, ${blue})`
}

function assertLabel(label) {
  expect(label.exists()).toBe(true)
  expect(label.text()).toBe('KANB-1')
  expect(label.attributes('aria-label')).toBe('KANB-1, Task')
  expect(label.element.style.backgroundColor).toBe(rgb(TYPE.color))
}

beforeEach(() => {
  boardStore.state.issueTypes = [TYPE]
  boardStore.state.statuses = [STATUS]
  boardStore.state.transitions = []
  boardStore.state.boards = [{ id: 'b1', name: 'Board', workflowId: 'wf1', backlogStatusIds: [STATUS.id] }]
  boardStore.state.boardId = 'b1'
  boardStore.state.columns = [{ id: 'c1', boardId: 'b1', name: 'Todo', position: 0, wip: null, statusIds: [STATUS.id] }]
  boardStore.state.issues = []
  boardStore.state.selectedIssueId = null
  boardStore.state.agents = []
  boardStore.state.sources = []
  boardStore.state.activityAgents = []
  boardStore.state.activityRuns = []
  boardStore.state.loading = false
  boardStore.state.error = ''
})

afterEach(() => {
  vi.restoreAllMocks()
})

describe('IssueIdLabel on every label surface', () => {
  it('paints the board card header with the issue type color', () => {
    const wrapper = mount(IssueCard, { props: { issue: ISSUE } })

    assertLabel(wrapper.find('.card-top .issue-id-label'))
    wrapper.unmount()
  })

  it('paints the issue panel header with the issue type color', () => {
    boardStore.state.issues = [ISSUE]
    boardStore.state.selectedIssueId = ISSUE.id
    const wrapper = mount(IssuePanel, { global: { stubs: { AppIcon: true } } })

    assertLabel(wrapper.find('.panel-header .issue-id-label'))
    wrapper.unmount()
  })

  it('paints the search result with the issue type color', async () => {
    vi.spyOn(boardStore, 'searchIssues').mockResolvedValue([ISSUE])
    const wrapper = mount(BoardPage, { global: { stubs: { BoardColumn: true, IssuePanel: true } } })

    await wrapper.find('input[type="search"]').setValue('KANB')
    await wrapper.find('.board-search button').trigger('click')
    await flushPromises()

    assertLabel(wrapper.find('.search-result .issue-id-label'))
    wrapper.unmount()
  })

  it('paints the backlog card with the issue type color', async () => {
    vi.spyOn(boardStore, 'loadBacklog').mockResolvedValue([ISSUE])
    const wrapper = mount(BoardPage, { global: { stubs: { BoardColumn: true, IssuePanel: true } } })

    await wrapper.findAll('.board-tab')[1].trigger('click')
    await flushPromises()

    assertLabel(wrapper.find('.backlog-card .issue-id-label'))
    wrapper.unmount()
  })

  it('paints the running agent entry with the issue type color', () => {
    boardStore.state.activityAgents = [{ id: 'a1', name: 'Ken Kaneki', active: true, roleIds: [] }]
    boardStore.state.activityRuns = [
      {
        id: 'r1',
        agentId: 'a1',
        statusId: STATUS.id,
        issueKey: 'KANB-1',
        issueTypeId: TYPE.id,
        issueSummary: 'Work',
      },
    ]
    const wrapper = mount(AgentMonitor)

    assertLabel(wrapper.find('[data-agent-state="running"] .issue-id-label'))
    wrapper.unmount()
  })
})
