import { afterEach, describe, it, expect, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'

const { state, boardStore } = await vi.hoisted(async () => {
  const { reactive, computed } = await import('vue')
  const state = reactive({
    issues: [],
    selectedIssueId: null,
    agents: [],
    sources: [],
    boardId: null,
  })
  const boardStore = {
    state,
    selectedIssue: computed(
      () => state.issues.find((issue) => issue.id === state.selectedIssueId) ?? null,
    ),
    issueType: () => ({ fields: [] }),
    status: (id) => ({ id, name: 'Coding', type: 'active', color: '#0052cc' }),
    agent: () => null,
    role: () => null,
    userTargets: () => [],
    userTransitions: () => [],
    isOverdue: () => false,
    clearSelection: () => {
      state.selectedIssueId = null
    },
    updateIssue: vi.fn(),
    addComment: vi.fn(),
    moveIssue: vi.fn(),
    columnOf: (statusId) => (statusId === 's1' ? 'c1' : null),
  }
  return { state, boardStore }
})

vi.mock('../src/store/board.js', () => ({ boardStore }))
vi.mock('../src/api/index.js', () => ({ api: {} }))

import IssuePanel from '../src/components/IssuePanel.vue'

const issue = {
  id: 'EWS-25',
  summary: 'Focus lands on the panel',
  statusId: 's1',
  assigneeId: null,
  description: 'Panel focus',
  comments: [],
}

const flush = async () => {
  await nextTick()
  await nextTick()
}

function mountPanel(props = {}) {
  return mount(IssuePanel, {
    props,
    global: { stubs: { AppIcon: true } },
    attachTo: document.body,
  })
}

describe('IssuePanel focus', () => {
  it('focuses the panel container the moment it opens', async () => {
    state.issues = []
    state.selectedIssueId = null
    const wrapper = mountPanel()

    state.issues = [issue]
    state.selectedIssueId = issue.id
    await flush()

    expect(document.activeElement).toBe(wrapper.find('.issue-panel').element)
    wrapper.unmount()
  })

  it('focuses the panel on mount when an issue is already selected', async () => {
    state.issues = [issue]
    state.selectedIssueId = issue.id
    const wrapper = mountPanel()
    await flush()

    expect(document.activeElement).toBe(wrapper.find('.issue-panel').element)
    wrapper.unmount()
    state.issues = []
    state.selectedIssueId = null
  })

  it('keeps the archived banner and restore action for an archived issue', async () => {
    state.issues = [{ ...issue, archived: true, archivedAt: '2026-12-08T10:00:00+00:00' }]
    state.selectedIssueId = issue.id
    const wrapper = mountPanel()
    await flush()

    expect(wrapper.find('.panel-archived').exists()).toBe(true)
    expect(wrapper.find('.panel-archived').text()).toContain('Archived')
    expect(wrapper.find('.panel-archive').text()).toContain('Restore issue')

    wrapper.unmount()
    state.issues = []
    state.selectedIssueId = null
  })

  it('hides the close control only in standalone mode', async () => {
    state.issues = [issue]
    state.selectedIssueId = issue.id
    const boardPanel = mountPanel()
    await flush()
    expect(boardPanel.find('[aria-label="Close"]').exists()).toBe(true)
    boardPanel.unmount()

    const standalonePanel = mountPanel({ standalone: true })
    await flush()
    expect(standalonePanel.find('.issue-panel').classes()).toContain('standalone')
    expect(standalonePanel.find('[aria-label="Close"]').exists()).toBe(false)
    standalonePanel.unmount()

    state.issues = []
    state.selectedIssueId = null
  })

  it('moves focus to the active tab when the previous tab becomes -1', async () => {
    state.issues = [issue]
    state.selectedIssueId = issue.id
    const wrapper = mountPanel()
    await flush()

    const comments = wrapper.find('#issue-tab-comments')
    const history = wrapper.find('#issue-tab-history')
    comments.element.focus()

    await comments.trigger('keydown', { key: 'ArrowRight' })
    await flush()

    expect(history.attributes('tabindex')).toBe('0')
    expect(comments.attributes('tabindex')).toBe('-1')
    expect(document.activeElement).toBe(history.element)
    wrapper.unmount()
  })

  it('returns focus to the current board card when the panel closes', async () => {
    const card = document.createElement('button')
    card.type = 'button'
    card.dataset.issueId = issue.id
    document.body.appendChild(card)

    state.issues = [issue]
    state.selectedIssueId = issue.id
    const wrapper = mountPanel()
    await flush()

    await wrapper.find('[aria-label="Close"]').trigger('click')
    await flush()

    expect(document.activeElement).toBe(card)
    wrapper.unmount()
    card.remove()
  })

  it('falls back to the column header when the closed card is gone', async () => {
    const column = document.createElement('section')
    column.dataset.columnId = 'c1'
    const header = document.createElement('header')
    header.dataset.columnHeader = ''
    header.tabIndex = -1
    column.appendChild(header)
    document.body.appendChild(column)

    state.issues = [issue]
    state.selectedIssueId = issue.id
    const wrapper = mountPanel()
    await flush()

    await wrapper.find('[aria-label="Close"]').trigger('click')
    await flush()

    expect(document.activeElement).toBe(header)
    wrapper.unmount()
    column.remove()
  })

  it('falls back to the view container when no board target remains', async () => {
    const main = document.createElement('main')
    main.dataset.viewFocus = ''
    main.tabIndex = -1
    document.body.appendChild(main)

    state.issues = [issue]
    state.selectedIssueId = issue.id
    const wrapper = mountPanel()
    await flush()

    await wrapper.find('[aria-label="Close"]').trigger('click')
    await flush()

    expect(document.activeElement).toBe(main)
    wrapper.unmount()
    main.remove()
  })
})
