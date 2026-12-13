import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'

const { openIssue, agents, statuses } = vi.hoisted(() => ({
  openIssue: vi.fn(),
  agents: [
    { id: 'alice', name: 'Alice', avatarColor: '#4c9aff', portrait: null },
    { id: 'bob', name: 'Bob', avatarColor: '#e5484d', portrait: null },
  ],
  statuses: [
    { id: 'todo', name: 'To do', color: '#8a7249' },
    { id: 'doing', name: 'Doing', color: '#0052cc' },
    { id: 'done', name: 'Done', color: '#2da44e' },
    { id: 'canceled', name: 'Canceled', color: '#57606a' },
  ],
}))

vi.mock('../src/store/board.js', () => ({
  boardStore: {
    agent: (id) => agents.find((agent) => agent.id === id) ?? null,
    status: (id) => statuses.find((status) => status.id === id) ?? null,
    openIssue: (...args) => openIssue(...args),
  },
}))

import IssueChildren from '../src/components/IssueChildren.vue'

const source = readFileSync(join(dirname(fileURLToPath(import.meta.url)), '..', 'src', 'components', 'IssueChildren.vue'), 'utf8')

const child = (key, overrides = {}) => ({
  id: `uuid-${key}`,
  key,
  summary: `Summary for ${key}`,
  statusId: 'todo',
  assigneeId: null,
  ...overrides,
})

const children = [
  child('EWS-1', { statusId: 'done', assigneeId: 'alice' }),
  child('EWS-2', { statusId: 'todo' }),
  child('EWS-3', { statusId: 'canceled', assigneeId: 'bob' }),
]

const mountChildren = (props = { children }) => mount(IssueChildren, { props })

beforeEach(() => {
  openIssue.mockReset()
})

describe('IssueChildren', () => {
  it('renders the visible id, summary, current status badge and assignee avatar per row', () => {
    const wrapper = mountChildren()
    const rows = wrapper.findAll('.child-issue')

    expect(wrapper.get('.panel-children h3').text()).toBe('Children')
    expect(rows).toHaveLength(3)
    expect(rows.map((row) => row.get('button').text())).toEqual(['EWS-1', 'EWS-2', 'EWS-3'])
    expect(rows.map((row) => row.get('.child-issue-summary').text())).toEqual([
      'Summary for EWS-1',
      'Summary for EWS-2',
      'Summary for EWS-3',
    ])
    expect(rows.map((row) => row.get('.status-badge-name').text())).toEqual(['Done', 'To do', 'Canceled'])
    expect(rows[0].get('.avatar').attributes('aria-label')).toBe('Avatar de Alice')
    expect(rows[2].get('.avatar').attributes('aria-label')).toBe('Avatar de Bob')
  })

  it('labels the unassigned placeholder exactly Unassigned', () => {
    const wrapper = mountChildren()
    const placeholder = wrapper.findAll('.child-issue')[1].get('.avatar')

    expect(placeholder.attributes('aria-label')).toBe('Unassigned')
    expect(placeholder.text()).toBe('?')
  })

  it('shows the exact empty state when there are no direct children', () => {
    const wrapper = mountChildren({ children: [] })

    expect(wrapper.find('.child-issues').exists()).toBe(false)
    expect(wrapper.get('p').text()).toBe('No child issues')
  })

  it('preserves the server order instead of sorting by status, position or id', () => {
    const unorderedByStatus = [
      child('EWS-1', { statusId: 'done' }),
      child('EWS-2', { statusId: 'todo' }),
      child('EWS-3', { statusId: 'done' }),
    ]
    const wrapper = mountChildren({ children: unorderedByStatus })

    expect(wrapper.findAll('.child-issue button').map((button) => button.text())).toEqual([
      'EWS-1',
      'EWS-2',
      'EWS-3',
    ])
  })

  it('keeps the order when a child status changes', async () => {
    const wrapper = mountChildren()
    await wrapper.setProps({
      children: children.map((entry) => ({ ...entry, statusId: 'doing' })),
    })

    expect(wrapper.findAll('.child-issue button').map((button) => button.text())).toEqual([
      'EWS-1',
      'EWS-2',
      'EWS-3',
    ])
    expect(wrapper.findAll('.status-badge-name').map((badge) => badge.text())).toEqual([
      'Doing',
      'Doing',
      'Doing',
    ])
  })

  it('never renders grandchildren', () => {
    const parent = child('EWS-1', { children: [child('EWS-9')] })
    const wrapper = mountChildren({ children: [parent] })

    expect(wrapper.findAll('.child-issue')).toHaveLength(1)
    expect(wrapper.text()).not.toContain('EWS-9')
  })

  it('opens a child with pointer click and Enter or Space', async () => {
    const wrapper = mountChildren()
    const buttons = wrapper.findAll('.child-issue button')

    await buttons[0].trigger('click')
    await buttons[1].trigger('keydown.enter')
    await buttons[2].trigger('keydown.space')

    expect(openIssue.mock.calls).toEqual([['EWS-1'], ['EWS-2'], ['EWS-3']])
  })

  it('makes the list the only bounded scroll region', () => {
    const wrapper = mountChildren()
    const list = wrapper.get('.child-issues')

    expect(list.attributes('tabindex')).toBe('0')
    expect(list.attributes('aria-label')).toBe('Child issues')
    expect(source).toMatch(/max-block-size:\s*16rem;/)
    expect(source).toMatch(/overflow-y:\s*auto;/)
    expect(source).toMatch(/overscroll-behavior:\s*contain;/)
    expect(source).toMatch(/scrollbar-gutter:\s*stable;/)
    expect(wrapper.get('.panel-children').classes()).not.toContain('child-issues')
  })
})
