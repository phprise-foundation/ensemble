import { describe, it, expect, vi, beforeEach } from 'vitest'

const mocks = vi.hoisted(() => ({
  request: vi.fn(),
}))

vi.mock('../src/api/client.js', () => ({
  token: () => 'stored',
  request: (...args) => mocks.request(...args),
}))

vi.mock('../src/store/session.js', () => ({
  session: { workspaceId: 'w1' },
}))

import { boardStore } from '../src/store/board.js'

const detailPath = (key) => `/api/workspaces/w1/issues/${key}`

const issue = (overrides = {}) => ({
  id: 'ONE-1',
  key: 'ONE-1',
  summary: 'Parent',
  statusId: 'todo',
  assigneeId: 'alice',
  comments: [],
  history: [],
  runs: [],
  ancestors: [],
  children: [],
  ...overrides,
})

const detail = (key, overrides = {}, hierarchy = {}) => ({
  issue: issue({ id: `uuid-${key}`, key, ...overrides }),
  ancestors: hierarchy.ancestors ?? [],
  children: hierarchy.children ?? [],
})

beforeEach(() => {
  mocks.request = vi.fn()
  boardStore.state.issues = []
  boardStore.state.selectedIssueId = null
})

describe('issue hierarchy hydration', () => {
  it('merges the fresh issue and hierarchy while preserving comments, history and runs', async () => {
    const existing = issue({
      summary: 'stale',
      statusId: 'todo',
      assigneeId: 'alice',
      comments: [{ id: 'old-comment' }],
      history: [{ type: 'created' }],
      runs: [{ id: 'old-run' }],
    })
    boardStore.state.issues = [existing]
    boardStore.state.selectedIssueId = existing.id

    mocks.request.mockImplementation(async (method, path) => {
      if (path === detailPath(existing.key)) {
        return detail(
          existing.key,
          { summary: 'fresh', statusId: 'doing', assigneeId: 'bob' },
          {
            ancestors: [{ id: 'EPIC-1', key: 'EPIC-1', summary: 'Epic' }],
            children: [{ id: 'ONE-2', key: 'ONE-2', summary: 'Child' }],
          },
        )
      }
      if (path.endsWith('/comments')) return { comments: [{ id: 'c1', createdAt: '2026-01-01T00:00:00Z' }] }
      if (path.endsWith('/events')) return { events: [{ type: 'status', createdAt: '2026-01-02T00:00:00Z' }] }
      if (path.endsWith('/runs')) return { runs: [{ id: 'r1' }] }
      throw new Error(`unexpected ${method} ${path}`)
    })

    await boardStore.refreshIssue(existing.id)

    const hydrated = boardStore.state.issues[0]
    expect(hydrated.id).toBe(existing.id)
    expect(hydrated.summary).toBe('fresh')
    expect(hydrated.statusId).toBe('doing')
    expect(hydrated.assigneeId).toBe('bob')
    expect(hydrated.comments).toEqual([{ id: 'c1', createdAt: '2026-01-01T00:00:00Z', at: '2026-01-01T00:00:00Z' }])
    expect(hydrated.history).toEqual([{
      type: 'status',
      actor: undefined,
      at: '2026-01-02T00:00:00Z',
      from: undefined,
      to: undefined,
      summary: null,
    }])
    expect(hydrated.runs).toEqual([{ id: 'r1' }])
    expect(hydrated.ancestors).toEqual([{ id: 'EPIC-1', key: 'EPIC-1', summary: 'Epic' }])
    expect(hydrated.children).toEqual([{ id: 'ONE-2', key: 'ONE-2', summary: 'Child' }])

    const detailCalls = mocks.request.mock.calls.filter(([, path]) => path === detailPath(existing.key))
    expect(detailCalls).toHaveLength(1)
  })

  it('opens an off-snapshot issue through its detail payload without a second detail fetch', async () => {
    const key = 'ONE-9'
    mocks.request.mockImplementation(async (method, path) => {
      if (path === detailPath(key)) {
        return detail(key, { summary: 'Archived child' }, {
          ancestors: [{ id: 'ONE-1', key: 'ONE-1', summary: 'Parent' }],
          children: [],
        })
      }
      if (path.endsWith('/comments')) return { comments: [] }
      if (path.endsWith('/events')) return { events: [] }
      if (path.endsWith('/runs')) return { runs: [] }
      throw new Error(`unexpected ${method} ${path}`)
    })

    const opened = await boardStore.openIssue(key)

    expect(opened.key).toBe(key)
    expect(boardStore.state.selectedIssueId).toBe(key)
    expect(boardStore.state.issues).toHaveLength(1)
    expect(boardStore.state.issues[0].ancestors).toEqual([{ id: 'ONE-1', key: 'ONE-1', summary: 'Parent' }])
    expect(boardStore.state.issues[0].children).toEqual([])

    const detailCalls = mocks.request.mock.calls.filter(([, path]) => path === detailPath(key))
    expect(detailCalls).toHaveLength(1)
  })

  it('defaults ancestors and children to empty lists from the snapshot', async () => {
    mocks.request.mockImplementation(async (method, path) => {
      if (path === '/api/workspaces/w1/snapshot') {
        return {
          workspaces: [{ id: 'w1' }],
          workflows: [],
          issueTypes: [],
          statuses: [],
          transitions: [],
          boards: [],
          columns: [],
          issues: [{ id: 'ONE-1', key: 'ONE-1' }],
          teams: [],
          roles: [],
          profiles: [],
          agents: [],
        }
      }
      throw new Error(`unexpected ${method} ${path}`)
    })

    await boardStore.load()

    expect(boardStore.state.issues[0].ancestors).toEqual([])
    expect(boardStore.state.issues[0].children).toEqual([])
  })
})
