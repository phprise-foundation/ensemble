import { beforeEach, describe, expect, it, vi } from 'vitest'

const mocks = vi.hoisted(() => ({ request: vi.fn() }))

vi.mock('../src/api/client.js', () => ({
  token: () => 'token',
  setToken: vi.fn(),
  request: (...args) => mocks.request(...args),
}))

vi.mock('../src/store/session.js', () => ({ session: { workspaceId: 'w1' } }))

import { boardStore } from '../src/store/board.js'

beforeEach(() => {
  mocks.request.mockReset()
  boardStore.state.issues = []
  boardStore.state.statuses = []
  boardStore.state.boards = []
  boardStore.state.columns = []
  boardStore.state.issueTypes = []
  boardStore.state.fields = []
  boardStore.state.activityRuns = []
  boardStore.state.activityAgents = []
  boardStore.state.needsRefresh = false
  boardStore.state.selectedIssueId = null
})

describe('incremental board updates', () => {
  it('refreshes snapshot summaries in place without replacing issue detail or identity', async () => {
    boardStore.state.issues = [{
      id: 'ONE-1',
      key: 'ONE-1',
      summary: 'Old summary',
      statusId: 'todo',
      comments: [{ id: 'c1', body: 'keep me' }],
      history: [],
      runs: [],
      ancestors: [],
      children: [{ id: 'ONE-2', key: 'ONE-2', summary: 'Child' }],
      fields: { area: 'backend' },
    }]
    const issue = boardStore.state.issues[0]
    const comments = issue.comments
    const children = issue.children
    boardStore.state.selectedIssueId = 'ONE-1'
    mocks.request.mockResolvedValue({
      issues: [{
        id: 'uuid-1',
        key: 'ONE-1',
        summary: 'New summary',
        statusId: 'todo',
        comments: [],
        history: [],
        runs: [],
        ancestors: [],
        children: [],
        fields: { area: 'backend' },
      }],
      statuses: [],
      boards: [],
      columns: [],
      issueTypes: [],
    })

    await boardStore.refresh()

    expect(boardStore.state.issues[0]).toBe(issue)
    expect(boardStore.state.selectedIssueId).toBe('ONE-1')
    expect(issue.summary).toBe('New summary')
    expect(issue.comments).toBe(comments)
    expect(issue.children).toBe(children)
  })

  it('does not mark the board for refresh or mutate objects when activity is unchanged', async () => {
    boardStore.state.issues = [{
      id: 'ONE-1',
      key: 'ONE-1',
      statusId: 'todo',
      assigneeId: null,
      blocked: false,
      readyToMerge: false,
      rank: 1,
      enteredAt: '2026-01-01T00:00:00Z',
      updatedAt: '2026-01-01T00:00:00Z',
      comments: [{ id: 'c1' }],
    }]
    const issue = boardStore.state.issues[0]
    boardStore.state.activityRuns = [{ id: 'r1', issueKey: 'ONE-1', agentId: 'a1', state: 'running' }]
    boardStore.state.activityAgents = [{ id: 'a1', name: 'Alice', active: true }]
    const runs = boardStore.state.activityRuns
    const agents = boardStore.state.activityAgents
    mocks.request.mockResolvedValue({
      issues: [{
        key: 'ONE-1',
        statusId: 'todo',
        assigneeId: null,
        blocked: false,
        readyToMerge: false,
        rank: 1,
        enteredAt: '2026-01-01T00:00:00Z',
        updatedAt: '2026-01-01T00:00:00Z',
      }],
      runs: [{ id: 'r1', issueKey: 'ONE-1', agentId: 'a1', state: 'running' }],
      agents: [{ id: 'a1', name: 'Alice', active: true }],
    })

    await boardStore.refreshActivity()

    expect(boardStore.state.needsRefresh).toBe(false)
    expect(boardStore.state.issues[0]).toBe(issue)
    expect(boardStore.state.activityRuns).toBe(runs)
    expect(boardStore.state.activityAgents).toBe(agents)
    expect(issue.comments).toEqual([{ id: 'c1' }])
  })

  it('updates only the issue that changed status in activity', async () => {
    boardStore.state.issues = [{
      id: 'ONE-1',
      key: 'ONE-1',
      statusId: 'todo',
      assigneeId: null,
      blocked: false,
      readyToMerge: false,
      rank: 1,
      enteredAt: 'old',
      updatedAt: 'old',
      comments: [{ id: 'c1' }],
    }, {
      id: 'ONE-2',
      key: 'ONE-2',
      statusId: 'todo',
      assigneeId: null,
      blocked: false,
      readyToMerge: false,
      rank: 2,
      enteredAt: 'old',
      updatedAt: 'old',
      comments: [],
    }]
    const first = boardStore.state.issues[0]
    const second = boardStore.state.issues[1]
    boardStore.state.activityRuns = []
    boardStore.state.activityAgents = []
    mocks.request.mockResolvedValue({
      issues: [
        { key: 'ONE-1', statusId: 'doing', assigneeId: 'a1', blocked: false, readyToMerge: false, rank: 1, enteredAt: 'old', updatedAt: 'new' },
        { key: 'ONE-2', statusId: 'todo', assigneeId: null, blocked: false, readyToMerge: false, rank: 2, enteredAt: 'old', updatedAt: 'old' },
      ],
      runs: [],
      agents: [],
    })

    await boardStore.refreshActivity()

    expect(first.statusId).toBe('doing')
    expect(first.assigneeId).toBe('a1')
    expect(first.comments).toEqual([{ id: 'c1' }])
    expect(second.statusId).toBe('todo')
  })

  it('appends only new comments while keeping the existing array and comment nodes', () => {
    boardStore.state.issues = [{ id: 'ONE-1', key: 'ONE-1', comments: [{ id: 'c1', body: 'old' }] }]
    const issue = boardStore.state.issues[0]
    const comments = issue.comments
    const oldComment = comments[0]

    boardStore.addComments('ONE-1', [
      { id: 'c2', body: 'new' },
      { id: 'c1', body: 'old' },
    ])

    expect(issue.comments).toBe(comments)
    expect(comments.map((comment) => comment.id)).toEqual(['c2', 'c1'])
    expect(comments[1]).toBe(oldComment)
  })

  it('merges run updates in place without touching comments or reloading detail', async () => {
    boardStore.state.issues = [{
      id: 'ONE-1',
      key: 'ONE-1',
      comments: [{ id: 'c1' }],
      runs: [{ id: 'r1', issueId: 'i1', state: 'running', createdAt: '2026-01-01T00:00:00Z' }],
    }]
    const issue = boardStore.state.issues[0]
    const comments = issue.comments
    const run = issue.runs[0]
    mocks.request.mockResolvedValue({
      runs: [{ id: 'r1', issueId: 'i1', state: 'succeeded', createdAt: '2026-01-01T00:00:00Z' }],
    })

    await boardStore.refreshIssueRuns('ONE-1')

    const runs = issue.runs
    expect(issue.runs[0]).toBe(run)
    expect(run.state).toBe('succeeded')
    expect(issue.comments).toBe(comments)

    mocks.request.mockResolvedValue({
      runs: [{ id: 'r1', issueId: 'i1', state: 'succeeded', createdAt: '2026-01-01T00:00:00Z' }],
    })
    await boardStore.refreshIssueRuns('ONE-1')

    expect(issue.runs).toBe(runs)
    expect(issue.runs[0]).toBe(run)
  })

  it('keeps hydrated detail when part of the detail hydration fails', async () => {
    boardStore.state.issues = [{
      id: 'ONE-1',
      key: 'ONE-1',
      summary: 'Old',
      comments: [{ id: 'c1' }],
      history: [{ type: 'created' }],
      runs: [{ id: 'r1' }],
      ancestors: [],
      children: [],
    }]
    const issue = boardStore.state.issues[0]
    const comments = issue.comments
    const history = issue.history
    const runs = issue.runs
    mocks.request.mockImplementation(async (method, path) => {
      if (path === '/api/workspaces/w1/issues/ONE-1') {
        return { issue: { id: 'uuid-1', key: 'ONE-1', summary: 'Fresh', comments: [], history: [], runs: [] } }
      }
      throw new Error(`failed ${method} ${path}`)
    })

    await boardStore.refreshIssue('ONE-1')

    expect(issue.summary).toBe('Fresh')
    expect(issue.comments).toBe(comments)
    expect(issue.history).toBe(history)
    expect(issue.runs).toBe(runs)
  })
})
