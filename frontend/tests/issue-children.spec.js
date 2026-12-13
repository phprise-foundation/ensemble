import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'

const { agents, statuses } = vi.hoisted(() => ({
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

const Blank = { template: '<div />' }

let router

async function mountChildren(props = { children }) {
  router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: Blank },
      { path: '/issues/:issueId', name: 'issue', component: Blank },
    ],
  })
  await router.push('/')
  await router.isReady()
  return mount(IssueChildren, { props, global: { plugins: [router] } })
}

describe('IssueChildren', () => {
  it('renders the visible id, summary, current status badge and assignee avatar per row', async () => {
    const wrapper = await mountChildren()
    const rows = wrapper.findAll('.child-issue')

    expect(wrapper.get('.panel-children h3').text()).toBe('Children')
    expect(rows).toHaveLength(3)
    expect(rows.map((row) => row.get('a').text())).toEqual(['EWS-1', 'EWS-2', 'EWS-3'])
    expect(rows.map((row) => row.get('.child-issue-summary').text())).toEqual([
      'Summary for EWS-1',
      'Summary for EWS-2',
      'Summary for EWS-3',
    ])
    expect(rows.map((row) => row.get('.status-badge-name').text())).toEqual(['Done', 'To do', 'Canceled'])
    expect(rows[0].get('.avatar').attributes('aria-label')).toBe('Avatar de Alice')
    expect(rows[2].get('.avatar').attributes('aria-label')).toBe('Avatar de Bob')
  })

  it('labels the unassigned placeholder exactly Unassigned', async () => {
    const wrapper = await mountChildren()
    const placeholder = wrapper.findAll('.child-issue')[1].get('.avatar')

    expect(placeholder.attributes('aria-label')).toBe('Unassigned')
    expect(placeholder.text()).toBe('?')
  })

  it('shows the exact empty state when there are no direct children', async () => {
    const wrapper = await mountChildren({ children: [] })

    expect(wrapper.find('.child-issues').exists()).toBe(false)
    expect(wrapper.get('p').text()).toBe('No child issues')
  })

  it('preserves the server order instead of sorting by status, position or id', async () => {
    const unorderedByStatus = [
      child('EWS-1', { statusId: 'done' }),
      child('EWS-2', { statusId: 'todo' }),
      child('EWS-3', { statusId: 'done' }),
    ]
    const wrapper = await mountChildren({ children: unorderedByStatus })

    expect(wrapper.findAll('.child-issue a').map((link) => link.text())).toEqual([
      'EWS-1',
      'EWS-2',
      'EWS-3',
    ])
  })

  it('keeps the order when a child status changes', async () => {
    const wrapper = await mountChildren()
    await wrapper.setProps({
      children: children.map((entry) => ({ ...entry, statusId: 'doing' })),
    })

    expect(wrapper.findAll('.child-issue a').map((link) => link.text())).toEqual([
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

  it('never renders grandchildren', async () => {
    const parent = child('EWS-1', { children: [child('EWS-9')] })
    const wrapper = await mountChildren({ children: [parent] })

    expect(wrapper.findAll('.child-issue')).toHaveLength(1)
    expect(wrapper.text()).not.toContain('EWS-9')
  })

  it('opens a child with pointer click and Enter or Space', async () => {
    const wrapper = await mountChildren()
    const links = wrapper.findAll('.child-issue a')

    await links[0].trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.params.issueId).toBe('EWS-1')

    await router.push('/')
    await links[1].trigger('keydown', { key: 'Enter' })
    await flushPromises()
    expect(router.currentRoute.value.params.issueId).toBe('EWS-2')

    await router.push('/')
    await links[2].trigger('keydown', { key: ' ' })
    await flushPromises()
    expect(router.currentRoute.value.params.issueId).toBe('EWS-3')
  })

  it('makes the list the only bounded scroll region', async () => {
    const wrapper = await mountChildren()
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
