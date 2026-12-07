import { beforeEach, describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import CrudPage from '../src/components/CrudPage.vue'
import StatusBadge from '../src/components/StatusBadge.vue'
import { boardStore } from '../src/store/board.js'

const statuses = [
  { id: 'todo', name: 'Todo', color: '#4c9aff' },
  { id: 'doing', name: 'Doing', color: '#2fbf71' },
]

beforeEach(() => {
  boardStore.state.statuses = statuses
})

const schema = {
  collection: 'roles',
  singular: 'role',
  title: 'Roles',
  items: () => [
    {
      id: '1',
      name: 'Tech Lead',
      description: '## Review\n\n**Approves** changes and merges [PRs](https://example.com).',
      unblock: true,
      review: true,
      implement: false,
    },
    {
      id: '2',
      name: 'Coder',
      description: 'Writes code.',
      unblock: false,
      review: false,
      implement: true,
    },
  ],
  columns: [
    { key: 'name', label: 'Name' },
    { key: 'description', label: 'Description' },
    { key: 'unblock', label: 'Unblock' },
    { key: 'review', label: 'Reviews' },
    { key: 'implement', label: 'Implements' },
  ],
  fields: [
    { key: 'name', label: 'Name', type: 'text', required: true },
    { key: 'description', label: 'Description', type: 'textarea' },
    { key: 'unblock', label: 'Unblock', type: 'checkbox' },
    { key: 'review', label: 'Reviews', type: 'checkbox' },
    { key: 'implement', label: 'Implements', type: 'checkbox' },
  ],
  defaults: () => ({ name: '', description: '', unblock: false, review: false, implement: false }),
}

describe('CrudPage cards', () => {
  it('renders one card per item with a plain, truncated description', () => {
    const wrapper = mount(CrudPage, { props: { schema } })
    const cards = wrapper.findAll('.crud-card')
    expect(cards).toHaveLength(2)
    expect(cards[0].find('.crud-card-desc').text()).toBe('Review Approves changes and merges PRs.')
    expect(cards[0].text()).not.toContain('**')
    expect(cards[0].text()).not.toContain('##')
  })

  it('shows only the enabled boolean flags as chips', () => {
    const wrapper = mount(CrudPage, { props: { schema } })
    const first = wrapper.findAll('.crud-card')[0]
    expect(first.findAll('.chip').map((chip) => chip.text())).toEqual(['Unblock', 'Reviews'])
    const second = wrapper.findAll('.crud-card')[1]
    expect(second.findAll('.chip').map((chip) => chip.text())).toEqual(['Implements'])
  })

  it('uses the switch component inside the editor', async () => {
    const wrapper = mount(CrudPage, { props: { schema } })
    await wrapper.findAll('.crud-card')[0].find('button[title="Edit"]').trigger('click')
    expect(wrapper.find('.modal-card .switch input').exists()).toBe(true)
    expect(wrapper.find('.modal-card input[type="checkbox"]').attributes('role')).toBe('switch')
  })

  it('keeps the drag hook for reorderable collections', () => {
    const reorderable = { ...schema, reorder: async () => {} }
    const wrapper = mount(CrudPage, { props: { schema: reorderable } })
    expect(wrapper.findAll('.crud-card')[0].attributes('draggable')).toBe('true')
  })
})

const statusSchema = {
  collection: 'transitions',
  singular: 'transition',
  title: 'Transitions',
  items: () => [
    { id: 't1', name: 'Open', from: 'todo', to: 'doing' },
    { id: 't2', name: 'Reopen', from: '*', to: 'ghost' },
  ],
  columns: [
    { key: 'name', label: 'Transition' },
    { key: 'from', label: 'From', type: 'status' },
    { key: 'to', label: 'To', type: 'status' },
  ],
  fields: [],
  defaults: () => ({}),
}

const statusListSchema = {
  collection: 'columns',
  singular: 'column',
  title: 'Columns',
  items: () => [
    { id: 'c1', name: 'Todo column', statusIds: ['todo', 'doing'] },
    { id: 'c2', name: 'Empty column', statusIds: [] },
  ],
  columns: [
    { key: 'name', label: 'Name' },
    { key: 'statusIds', label: 'Statuses', type: 'status-list' },
  ],
  fields: [],
  defaults: () => ({}),
}

const titleBadgeSchema = {
  collection: 'statuses',
  singular: 'status',
  title: 'Statuses',
  items: () => [{ id: 'todo', name: 'Todo', color: '#4c9aff', type: 'initial' }],
  titleBadge: (row) => row,
  columns: [{ key: 'type', label: 'Type' }],
  fields: [],
  defaults: () => ({}),
}

describe('CrudPage status surfaces', () => {
  it('renders status columns as StatusBadge and keeps Any status for *', () => {
    const wrapper = mount(CrudPage, { props: { schema: statusSchema } })
    const cards = wrapper.findAll('.crud-card')
    const first = cards[0].findAll('.crud-card-meta .status-badge')
    const second = cards[1].findAll('.crud-card-meta .status-badge')

    expect(first).toHaveLength(2)
    expect(first.map((badge) => badge.find('.status-badge-name').text())).toEqual(['Todo', 'Doing'])
    expect(first[0].attributes('style')).toContain('--status-color: #4c9aff')
    expect(first[1].attributes('style')).toContain('--status-color: #2fbf71')
    expect(first[0].html()).toBe(mount(StatusBadge, { props: { status: statuses[0] } }).html())
    expect(second.map((badge) => badge.find('.status-badge-name').text())).toEqual(['Any status', 'ghost'])
  })

  it('renders status-list columns as a list of StatusBadge', () => {
    const wrapper = mount(CrudPage, { props: { schema: statusListSchema } })
    const cards = wrapper.findAll('.crud-card')
    const badges = cards[0].findAll('.crud-card-meta .status-badge')

    expect(badges).toHaveLength(2)
    expect(badges.map((badge) => badge.find('.status-badge-name').text())).toEqual(['Todo', 'Doing'])
    expect(badges[0].html()).toBe(mount(StatusBadge, { props: { status: statuses[0] } }).html())
    expect(cards[1].find('.crud-card-meta .status-badge').exists()).toBe(false)
    expect(cards[1].find('.crud-card-meta dd').text()).toBe('—')
  })

  it('uses titleBadge for the card title color and name', () => {
    const wrapper = mount(CrudPage, { props: { schema: titleBadgeSchema } })
    const badge = wrapper.find('.crud-card-title .status-badge')

    expect(badge.exists()).toBe(true)
    expect(badge.find('.status-badge-name').text()).toBe('Todo')
    expect(badge.find('.status-badge-dot').exists()).toBe(true)
    expect(badge.attributes('style')).toContain('--status-color: #4c9aff')
    expect(badge.html()).toBe(mount(StatusBadge, { props: { status: { id: 'todo', name: 'Todo', color: '#4c9aff' } } }).html())
    expect(wrapper.find('.crud-card-title').text()).toBe('Todo')
  })
})
