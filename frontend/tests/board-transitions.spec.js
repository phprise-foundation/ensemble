import { beforeEach, describe, expect, it } from 'vitest'
import { boardStore } from '../src/store/board.js'

function seed() {
  boardStore.state.boards = [{ id: 'b1', workspaceId: 'w1', workflowId: 'wf1' }]
  boardStore.state.boardId = 'b1'
  boardStore.state.issueTypes = [{ id: 't1', workflowId: 'wf1' }]
  boardStore.state.statuses = [
    { id: 's1', workflowId: 'wf1', type: 'initial', name: 'Inbox' },
    { id: 's2', workflowId: 'wf1', type: 'transitional', name: 'Doing' },
    { id: 'x1', workflowId: 'wf2', type: 'initial', name: 'Other' },
  ]
  boardStore.state.transitions = [
    { id: 'tr1', workflowId: 'wf1', fromStatusId: 's1', toStatusId: 's2', actor: 'user' },
    { id: 'tr2', workflowId: 'wf2', fromStatusId: 'x1', toStatusId: 'x1', actor: 'user' },
  ]
}

describe('workflow-scoped transitions', () => {
  beforeEach(seed)

  it('lists transitions for the issue type workflow', () => {
    expect(boardStore.userTransitions('s1', 't1').map((transition) => transition.id)).toEqual(['tr1'])
  })

  it('lists target statuses of the issue type workflow', () => {
    const ids = boardStore.userTargets('s1', 't1').map((status) => status.id)
    expect(ids).toContain('s1')
    expect(ids).toContain('s2')
    expect(ids).not.toContain('x1')
  })
})
