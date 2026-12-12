import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'

const { openIssue } = vi.hoisted(() => ({ openIssue: vi.fn() }))

vi.mock('../src/store/board.js', () => ({
  boardStore: { openIssue: (...args) => openIssue(...args) },
}))

import IssueBreadcrumb from '../src/components/IssueBreadcrumb.vue'

const ancestors = [
  { id: 'EPIC-1', key: 'EPIC-1', summary: 'Epic' },
  { id: 'STORY-2', key: 'STORY-2', summary: 'A story with a deliberately long summary that must truncate' },
  { id: 'TASK-3', key: 'TASK-3', summary: 'Task' },
]

const mountBreadcrumb = (props = { ancestors }) => mount(IssueBreadcrumb, { props })

beforeEach(() => {
  openIssue.mockReset()
})

describe('IssueBreadcrumb', () => {
  it('renders every ancestor from root to direct parent in order', () => {
    const wrapper = mountBreadcrumb()

    expect(wrapper.get('nav').attributes('aria-label')).toBe('Issue hierarchy')
    expect(wrapper.findAll('ol > li')).toHaveLength(3)
    expect(wrapper.findAll('.issue-breadcrumb-id').map((item) => item.text())).toEqual([
      'EPIC-1',
      'STORY-2',
      'TASK-3',
    ])
    expect(wrapper.findAll('.issue-breadcrumb-summary').map((item) => item.text())).toEqual([
      'Epic',
      'A story with a deliberately long summary that must truncate',
      'Task',
    ])
  })

  it('separates ancestors with a visual chevron hidden from assistive tech', () => {
    const wrapper = mountBreadcrumb()
    const separators = wrapper.findAll('.issue-breadcrumb-separator')

    expect(separators).toHaveLength(2)
    expect(separators.map((separator) => separator.text())).toEqual(['>', '>'])
    expect(separators.every((separator) => separator.attributes('aria-hidden') === 'true')).toBe(true)
  })

  it('shows the full summary as title and accessible name while the visible text truncates', () => {
    const wrapper = mountBreadcrumb()
    const button = wrapper.findAll('.issue-breadcrumb-link')[1]

    expect(button.attributes('title')).toBe(ancestors[1].summary)
    expect(button.attributes('aria-label')).toBe(`STORY-2: ${ancestors[1].summary}`)
  })

  it('renders nothing for a root issue', () => {
    const wrapper = mountBreadcrumb({ ancestors: [] })

    expect(wrapper.find('nav').exists()).toBe(false)
  })

  it('opens the clicked ancestor', async () => {
    const wrapper = mountBreadcrumb()

    await wrapper.findAll('.issue-breadcrumb-link')[1].trigger('click')

    expect(openIssue).toHaveBeenCalledExactlyOnceWith('STORY-2')
  })

  it('activates the native button click that Enter and Space dispatch, exactly once', async () => {
    const wrapper = mountBreadcrumb()
    const [first, , last] = wrapper.findAll('.issue-breadcrumb-link')

    expect(first.element.tagName).toBe('BUTTON')
    expect(first.attributes('type')).toBe('button')

    await first.trigger('keydown', { key: 'Enter' })
    first.element.click()
    await last.trigger('keydown', { key: ' ' })
    last.element.click()

    expect(openIssue.mock.calls).toEqual([['EPIC-1'], ['TASK-3']])
  })
})
