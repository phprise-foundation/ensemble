import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'

const ctx = await vi.hoisted(async () => {
  const { computed, reactive } = await import('vue')
  const state = reactive({ boards: [{ id: 'board-1', name: 'Kanban' }], boardId: 'board-1' })
  const issueTypes = [{ id: 'type-story', name: 'Story' }]
  const statuses = [
    { id: 'status-todo', name: 'To do', color: '#0052cc' },
    { id: 'status-done', name: 'Done', color: '#36b37e' },
  ]
  return {
    state,
    issueTypes,
    statuses,
    boardStore: {
      board: computed(() => state.boards.find((board) => board.id === state.boardId) ?? null),
      issueType: (id) => issueTypes.find((type) => type.id === id) ?? null,
      status: (id) => statuses.find((status) => status.id === id) ?? null,
    },
  }
})

vi.mock('../src/store/board.js', () => ({ boardStore: ctx.boardStore }))

import IssueHierarchy from '../src/components/IssueHierarchy.vue'

const ISSUE = {
  id: 'KANB-2',
  key: 'KANB-2',
  summary: 'Current issue',
  issueTypeId: 'type-story',
  statusId: 'status-todo',
}
const PARENT = {
  id: 'KANB-1',
  key: 'KANB-1',
  summary: 'Parent issue',
  issueTypeId: 'type-story',
  statusId: 'status-todo',
}
const CHILD = {
  id: 'KANB-3',
  key: 'KANB-3',
  summary: 'First child',
  statusId: 'status-todo',
}
const ARCHIVED_CHILD = {
  id: 'KANB-4',
  key: 'KANB-4',
  summary: 'Second child',
  statusId: 'status-done',
  archived: true,
}

const routerLinkStub = {
  props: ['to'],
  template: '<a :href="to"><slot /></a>',
}

function mountHierarchy(props = {}) {
  return mount(IssueHierarchy, {
    props: { issue: ISSUE, parent: null, children: [], ...props },
    global: { stubs: { RouterLink: routerLinkStub } },
  })
}

beforeEach(() => {
  ctx.state.boardId = 'board-1'
  ctx.state.boards = [{ id: 'board-1', name: 'Kanban' }]
})

describe('IssueHierarchy type', () => {
  it('shows the configured issue type name', () => {
    const wrapper = mountHierarchy()

    expect(wrapper.get('[data-issue-type]').text()).toBe('Story')
  })

  it('falls back to the type id when the type cannot be resolved', () => {
    const wrapper = mountHierarchy({ issue: { ...ISSUE, issueTypeId: 'type-missing' } })

    expect(wrapper.get('[data-issue-type]').text()).toBe('type-missing')
  })
})

describe('IssueHierarchy parent', () => {
  it('renders board, parent and current keys as a breadcrumb when a parent exists', () => {
    const wrapper = mountHierarchy({ parent: PARENT })

    expect(wrapper.get('nav').attributes('aria-label')).toBe('Issue breadcrumb')
    expect(wrapper.get('.issue-breadcrumb-board').text()).toBe('Kanban')
    expect(wrapper.get('.issue-breadcrumb-board').attributes('href')).toBe('/boards/board-1')
    expect(wrapper.findAll('.issue-breadcrumb .issue-key-link').map((link) => link.text())).toEqual([
      'KANB-1',
      'KANB-2',
    ])
    expect(wrapper.get('.issue-breadcrumb .issue-key-link').attributes('href')).toBe('/issues/KANB-1')
    expect(wrapper.get('.issue-breadcrumb .current').attributes('aria-current')).toBe('page')
  })

  it('does not render an empty breadcrumb for a root issue', () => {
    const wrapper = mountHierarchy()

    expect(wrapper.find('nav').exists()).toBe(false)
    expect(wrapper.get('.issue-hierarchy-head .current').text()).toBe('KANB-2')
  })
})

describe('IssueHierarchy children', () => {
  it('lists every child with key, summary and status, including archived ones', () => {
    const wrapper = mountHierarchy({ children: [CHILD, ARCHIVED_CHILD] })
    const rows = wrapper.findAll('.issue-child')

    expect(rows).toHaveLength(2)
    expect(rows.map((row) => row.get('[data-issue-key]').text())).toEqual(['KANB-3', 'KANB-4'])
    expect(rows.map((row) => row.get('.issue-child-summary').text())).toEqual([
      'First child',
      'Second child',
    ])
    expect(rows.map((row) => row.get('.status-badge-name').text())).toEqual(['To do', 'Done'])
    expect(rows[0].find('[data-archived]').exists()).toBe(false)
    expect(rows[1].classes()).toContain('archived')
    expect(rows[1].get('[data-archived]').text()).toBe('Archived')
  })

  it('links each child to its dedicated issue page', () => {
    const wrapper = mountHierarchy({ children: [CHILD, ARCHIVED_CHILD] })
    const links = wrapper.findAll('.issue-child [data-issue-key]')

    expect(links.map((link) => link.attributes('href'))).toEqual([
      '/issues/KANB-3',
      '/issues/KANB-4',
    ])
  })

  it('shows the empty state when there are no child issues', () => {
    const wrapper = mountHierarchy()

    expect(wrapper.get('.issue-children-empty').text()).toBe('No child issues')
    expect(wrapper.find('.issue-child').exists()).toBe(false)
  })
})
