import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import { boardStore } from '../src/store/board.js'
import IssueHistory from '../src/components/IssueHistory.vue'
import IssuePanel from '../src/components/IssuePanel.vue'

const TYPES = [
  { id: 'epic', name: 'Epic', level: 0 },
  { id: 'task', name: 'Task', level: 1 },
  { id: 'feature', name: 'Feature', level: 2 },
]

function issue(overrides) {
  return {
    workspaceId: 'ws',
    statusId: 'todo',
    description: '',
    comments: [],
    history: [],
    runs: [],
    fields: {},
    archived: false,
    ...overrides,
  }
}

function stateIssues() {
  return [
    issue({ id: 'KANB-1', key: 'KANB-1', summary: 'Epic A', issueTypeId: 'epic', parentKey: null }),
    issue({ id: 'KANB-2', key: 'KANB-2', summary: 'Epic B', issueTypeId: 'epic', parentKey: null }),
    issue({ id: 'KANB-3', key: 'KANB-3', summary: 'Archived epic', issueTypeId: 'epic', parentKey: null, archived: true }),
    issue({ id: 'KANB-10', key: 'KANB-10', summary: 'Current task', issueTypeId: 'task', parentKey: 'KANB-1' }),
    issue({ id: 'KANB-11', key: 'KANB-11', summary: 'Current child', issueTypeId: 'feature', parentKey: 'KANB-10' }),
    issue({ id: 'KANB-12', key: 'KANB-12', summary: 'Sibling task', issueTypeId: 'task', parentKey: 'KANB-1' }),
    issue({ id: 'KANB-13', key: 'KANB-13', summary: 'Grandchild', issueTypeId: 'feature', parentKey: 'KANB-11' }),
    issue({ id: 'KANB-14', key: 'KANB-14', summary: 'Other workspace epic', issueTypeId: 'epic', parentKey: null, workspaceId: 'other' }),
    issue({ id: 'KANB-15', key: 'KANB-15', summary: 'Malformed descendant', issueTypeId: 'epic', parentKey: 'KANB-11' }),
  ]
}

function resetStore() {
  boardStore.state.issueTypes = TYPES
  boardStore.state.issues = stateIssues()
  boardStore.state.statuses = [{ id: 'todo', name: 'Todo', type: 'initial' }]
  boardStore.state.transitions = []
  boardStore.state.agents = []
  boardStore.state.selectedIssueId = 'KANB-10'
}

function mountPanel() {
  return mount(IssuePanel, { attachTo: document.body })
}

function optionValues(wrapper) {
  return wrapper.findAll('.hierarchy-parent option').map((option) => option.element.value)
}

function currentIssue() {
  return boardStore.state.issues.find((candidate) => candidate.id === 'KANB-10')
}

describe('seletor de pai e hierarquia viva', () => {
  beforeEach(() => {
    resetStore()
  })

  afterEach(() => {
    vi.restoreAllMocks()
    boardStore.state.selectedIssueId = null
    document.body.innerHTML = ''
  })

  it('oferece apenas pais do nível imediatamente acima, na mesma workspace, sem si mesmo, descendentes ou arquivados', async () => {
    const wrapper = mountPanel()
    await nextTick()

    expect(optionValues(wrapper)).toEqual(['', 'KANB-1', 'KANB-2'])
    expect(wrapper.find('.hierarchy-parent').attributes('disabled')).toBeUndefined()
    wrapper.unmount()
  })

  it('desabilita o controle para uma issue arquivada', async () => {
    currentIssue().archived = true
    const wrapper = mountPanel()
    await nextTick()

    expect(wrapper.find('.hierarchy-parent').attributes('disabled')).toBeDefined()
    wrapper.unmount()
  })

  it('não chama o backend quando o pai escolhido é o atual', async () => {
    const update = vi.spyOn(boardStore, 'updateIssue').mockResolvedValue(currentIssue())
    const wrapper = mountPanel()
    await nextTick()
    const select = wrapper.find('.hierarchy-parent')
    select.element.value = 'KANB-1'
    await select.trigger('change')
    await flushPromises()

    expect(update).not.toHaveBeenCalled()
    wrapper.unmount()
  })

  it('remove o pai com parentKey nulo e atualiza breadcrumb e filhos pela store', async () => {
    vi.spyOn(boardStore, 'updateIssue').mockImplementation(async (id, patch) => {
      const target = boardStore.state.issues.find((candidate) => candidate.id === id)
      Object.assign(target, patch)
      return target
    })
    const wrapper = mountPanel()
    await nextTick()

    const select = wrapper.find('.hierarchy-parent')
    select.element.value = ''
    await select.trigger('change')
    await flushPromises()

    expect(boardStore.updateIssue).toHaveBeenCalledWith('KANB-10', { parentKey: null })
    expect(currentIssue().parentKey).toBeNull()
    expect(wrapper.find('.hierarchy-breadcrumb').text()).not.toContain('Epic A')

    const child = boardStore.state.issues.find((candidate) => candidate.id === 'KANB-11')
    child.parentKey = null
    await nextTick()
    expect(wrapper.find('.hierarchy-child-list').exists()).toBe(false)
    wrapper.unmount()
  })

  it('troca o pai e reflete imediatamente o novo caminho raiz até a issue', async () => {
    vi.spyOn(boardStore, 'updateIssue').mockImplementation(async (id, patch) => {
      const target = boardStore.state.issues.find((candidate) => candidate.id === id)
      Object.assign(target, patch)
      return target
    })
    const wrapper = mountPanel()
    await nextTick()

    const select = wrapper.find('.hierarchy-parent')
    select.element.value = 'KANB-2'
    await select.trigger('change')
    await flushPromises()

    expect(boardStore.updateIssue).toHaveBeenCalledWith('KANB-10', { parentKey: 'KANB-2' })
    const breadcrumb = wrapper.find('.hierarchy-breadcrumb').text()
    expect(breadcrumb).toContain('Epic B')
    expect(breadcrumb).toContain('Current task')
    expect(breadcrumb.indexOf('Epic B')).toBeLessThan(breadcrumb.indexOf('Current task'))
    expect(wrapper.find('.hierarchy-child-list').text()).toContain('Current child')
    wrapper.unmount()
  })

  it.each([
    'An archived issue cannot change its parent.',
    'A top-level issue cannot have a parent.',
    'The parent issue does not exist in this workspace.',
    'An archived issue cannot be used as a parent.',
    'The parent issue type must be exactly one level above the issue.',
    'An issue cannot be its own parent.',
    'The parent cannot be a descendant of the issue.',
  ])('mostra a mensagem 422 do backend sem alterar a issue local: %s', async (message) => {
    vi.spyOn(boardStore, 'updateIssue').mockRejectedValue(
      Object.assign(new Error(message), { status: 422, field: 'parentKey' }),
    )
    const wrapper = mountPanel()
    await nextTick()

    const select = wrapper.find('.hierarchy-parent')
    select.element.value = 'KANB-2'
    await select.trigger('change')
    await flushPromises()

    expect(wrapper.find('.panel-hierarchy .error').text()).toBe(message)
    expect(currentIssue().parentKey).toBe('KANB-1')
    expect(select.element.value).toBe('KANB-1')
    wrapper.unmount()
  })

  it('exibe o evento de pai no histórico com destino e com raiz', () => {
    const events = [
      { type: 'parent', actor: 'user', at: '2024-01-02T10:00:00.000Z', summary: 'KANB-1 -> KANB-2' },
      { type: 'parent', actor: 'user', at: '2024-01-01T10:00:00.000Z', summary: 'KANB-1 -> Root' },
    ]
    const wrapper = mount(IssueHistory, { props: { events } })

    expect(wrapper.text()).toContain('Parent KANB-1 -> KANB-2')
    expect(wrapper.text()).toContain('Parent KANB-1 -> Root')
    expect(wrapper.findAll('[data-history-type="parent"]')).toHaveLength(2)
    wrapper.unmount()
  })
})
