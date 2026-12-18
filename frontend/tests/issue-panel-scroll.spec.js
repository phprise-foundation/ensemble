import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { nextTick } from 'vue'

const store = vi.hoisted(() => ({
  fetchNewComments: vi.fn(),
  addComments: vi.fn(),
}))

vi.mock('../src/store/board.js', async () => {
  const { ref } = await import('vue')
  const issue = ref({
    id: 'KANB-1',
    key: 'KANB-1',
    statusId: 'doing',
    issueTypeId: 'task',
    assigneeId: null,
    summary: 'Card',
    description: '',
    comments: [],
    history: [],
    runs: [],
    ancestors: [],
    children: [],
    fields: {},
  })
  return {
    boardStore: {
      state: {
        agents: [],
        issues: [issue.value],
        sources: [],
      },
      selectedIssue: issue,
      status: () => ({ id: 'doing', name: 'Doing', color: '#0052cc' }),
      issueType: () => ({ fields: [], level: 0 }),
      agent: () => null,
      role: () => null,
      userTargets: () => [],
      userTransitions: () => [],
      isOverdue: () => false,
      columnOf: () => null,
      mergeState: vi.fn(),
      fetchNewComments: store.fetchNewComments,
      addComments: store.addComments,
      refreshIssueRuns: vi.fn(),
      updateIssue: vi.fn(),
      addComment: vi.fn(),
      moveIssue: vi.fn(),
      clearSelection: vi.fn(),
    },
  }
})

import IssuePanel from '../src/components/IssuePanel.vue'

const NEW_COMMENT = { id: 'c2', author: 'agent', body: 'New comment', at: '2026-01-02T00:00:00Z' }

beforeEach(() => {
  vi.useFakeTimers()
  store.fetchNewComments.mockReset()
  store.addComments.mockReset()
})

afterEach(() => {
  vi.useRealTimers()
})

describe('IssuePanel comment polling scroll', () => {
  it('queues new comments when the panel is scrolled away from the top', async () => {
    store.fetchNewComments.mockResolvedValue([NEW_COMMENT])
    const wrapper = mount(IssuePanel, { attachTo: document.body })
    const panel = wrapper.find('.issue-panel')
    Object.defineProperty(panel.element, 'scrollHeight', { configurable: true, value: 1000 })
    panel.element.scrollTop = 240

    await vi.advanceTimersByTimeAsync(5000)
    await flushPromises()
    await nextTick()

    expect(store.fetchNewComments).toHaveBeenCalledWith('KANB-1')
    expect(store.addComments).not.toHaveBeenCalled()
    expect(wrapper.find('.new-comments').text()).toContain('1 new comment')
    expect(panel.element.scrollTop).toBe(240)

    await wrapper.find('.new-comments').trigger('click')
    await nextTick()

    expect(store.addComments).toHaveBeenCalledWith('KANB-1', [NEW_COMMENT])
    expect(wrapper.find('.new-comments').exists()).toBe(false)
    wrapper.unmount()
  })

  it('appends comments immediately when the panel is at the top', async () => {
    store.fetchNewComments.mockResolvedValue([NEW_COMMENT])
    const wrapper = mount(IssuePanel, { attachTo: document.body })
    const panel = wrapper.find('.issue-panel')
    panel.element.scrollTop = 0

    await vi.advanceTimersByTimeAsync(5000)
    await flushPromises()
    await nextTick()

    expect(store.addComments).toHaveBeenCalledWith('KANB-1', [NEW_COMMENT])
    expect(wrapper.find('.new-comments').exists()).toBe(false)
    wrapper.unmount()
  })
})
