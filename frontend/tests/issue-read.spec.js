import { beforeEach, describe, expect, it, vi } from 'vitest'

const mocks = vi.hoisted(() => ({ request: vi.fn() }))

vi.mock('../src/api/client.js', () => ({
  token: () => 'token',
  setToken: vi.fn(),
  request: (...args) => mocks.request(...args),
}))

vi.mock('../src/store/session.js', () => ({ session: { workspaceId: 'w1' } }))

import { boardStore } from '../src/store/board.js'

const ISSUE = { id: 'uuid-2', key: 'KANB-2', summary: 'Stable page', archivedAt: null }
const PARENT = { id: 'uuid-1', key: 'KANB-1', summary: 'Parent' }
const CHILD = { id: 'uuid-3', key: 'KANB-3', summary: 'Child' }

function emptyDetails(path) {
  if (path.endsWith('/comments')) {
    return { comments: [] }
  }
  if (path.endsWith('/events')) {
    return { events: [] }
  }
  return { runs: [] }
}

function mockDetailIssue(detail) {
  mocks.request.mockImplementation(async (method, path) => {
    if (path === '/api/workspaces/w1/issues/KANB-2') {
      return detail
    }
    return emptyDetails(path)
  })
}

beforeEach(() => {
  mocks.request.mockReset()
  boardStore.state.issues.splice(0, boardStore.state.issues.length)
  boardStore.state.selectedIssueId = null
})

describe('boardStore.readIssue', () => {
  it('reads the issue by key and returns its parent and children', async () => {
    mockDetailIssue({
      issue: ISSUE,
      parent: PARENT,
      children: [CHILD],
      comments: [],
      history: [],
    })

    const result = await boardStore.readIssue('KANB-2')

    expect(mocks.request).toHaveBeenCalledWith('GET', '/api/workspaces/w1/issues/KANB-2')
    expect(result.issue).toMatchObject({ id: 'KANB-2', summary: 'Stable page' })
    expect(result.parent.id).toBe('KANB-1')
    expect(result.children.map((child) => child.id)).toEqual(['KANB-3'])
    expect(boardStore.state.selectedIssueId).toBe('KANB-2')
    expect(boardStore.state.issues).toHaveLength(1)
  })

  it('keeps an archived issue available for the stable page', async () => {
    mockDetailIssue({ issue: { ...ISSUE, archivedAt: '2026-12-08T10:00:00+00:00' } })

    const result = await boardStore.readIssue('KANB-2')

    expect(result.issue.archived).toBe(true)
    expect(result.issue.archivedAt).toBe('2026-12-08T10:00:00+00:00')
  })

  it.each([404, 403])('returns an empty result for a %i response', async (status) => {
    const failure = Object.assign(new Error('Not available'), { status })
    mocks.request.mockRejectedValue(failure)

    const result = await boardStore.readIssue('NOPE-1')

    expect(result).toEqual({ issue: null, parent: null, children: [] })
    expect(boardStore.state.selectedIssueId).toBe(null)
    expect(boardStore.state.issues).toHaveLength(0)
  })

  it('rethrows unexpected failures', async () => {
    const failure = Object.assign(new Error('Boom'), { status: 500 })
    mocks.request.mockRejectedValue(failure)

    await expect(boardStore.readIssue('KANB-2')).rejects.toThrow('Boom')
  })

  it('keeps the latest selection when an older read resolves late', async () => {
    let resolveOlder
    const older = new Promise((resolve) => {
      resolveOlder = resolve
    })
    mocks.request.mockImplementation(async (method, path) => {
      if (path === '/api/workspaces/w1/issues/KANB-2') {
        return older
      }
      if (path === '/api/workspaces/w1/issues/KANB-3') {
        return { issue: { id: 'uuid-3', key: 'KANB-3', summary: 'Latest' } }
      }
      return emptyDetails(path)
    })

    const olderRead = boardStore.readIssue('KANB-2')
    await boardStore.readIssue('KANB-3')
    expect(boardStore.state.selectedIssueId).toBe('KANB-3')

    resolveOlder({ issue: { ...ISSUE, summary: 'Older' } })
    await olderRead

    expect(boardStore.state.selectedIssueId).toBe('KANB-3')
  })
})
