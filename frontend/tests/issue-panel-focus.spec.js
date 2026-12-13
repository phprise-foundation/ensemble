import { afterEach, describe, it, expect, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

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
    columnOf: () => null,
  }
  return { state, boardStore }
})

vi.mock('../src/store/board.js', () => ({ boardStore }))
vi.mock('../src/api/index.js', () => ({ api: {} }))

import IssuePanel from '../src/components/IssuePanel.vue'

const Blank = { template: '<div />' }
const router = createRouter({
  history: createMemoryHistory(),
  routes: [
    { path: '/', name: 'home', component: Blank },
    { path: '/issues/:issueId', name: 'issue', component: Blank },
  ],
})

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
    global: { stubs: { AppIcon: true }, plugins: [router] },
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

  it('links the header id to the dedicated issue page', async () => {
    state.issues = [issue]
    state.selectedIssueId = issue.id
    const wrapper = mountPanel()
    await flush()

    const link = wrapper.get('.panel-header .card-id')
    expect(link.element.tagName).toBe('A')
    expect(link.attributes('href')).toBe(`/issues/${issue.id}`)

    await link.trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.params.issueId).toBe(issue.id)

    wrapper.unmount()
    await router.push('/')
    state.issues = []
    state.selectedIssueId = null
  })
})
