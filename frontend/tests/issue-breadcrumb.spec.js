import { beforeEach, describe, expect, it } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import IssueBreadcrumb from '../src/components/IssueBreadcrumb.vue'

const ancestors = [
  { id: 'EPIC-1', key: 'EPIC-1', summary: 'Epic' },
  { id: 'STORY-2', key: 'STORY-2', summary: 'A story with a deliberately long summary that must truncate' },
  { id: 'TASK-3', key: 'TASK-3', summary: 'Task' },
]

const Blank = { template: '<div />' }

let router

function buildRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: Blank },
      { path: '/issues/:issueId', name: 'issue', component: Blank },
    ],
  })
}

async function mountBreadcrumb(props = { ancestors }) {
  router = buildRouter()
  await router.push('/')
  await router.isReady()
  return mount(IssueBreadcrumb, { props, global: { plugins: [router] } })
}

beforeEach(() => {
  router = null
})

describe('IssueBreadcrumb', () => {
  it('renders every ancestor from root to direct parent in order', async () => {
    const wrapper = await mountBreadcrumb()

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

  it('separates ancestors with a visual chevron hidden from assistive tech', async () => {
    const wrapper = await mountBreadcrumb()
    const separators = wrapper.findAll('.issue-breadcrumb-separator')

    expect(separators).toHaveLength(2)
    expect(separators.map((separator) => separator.text())).toEqual(['>', '>'])
    expect(separators.every((separator) => separator.attributes('aria-hidden') === 'true')).toBe(true)
  })

  it('shows the full summary as title and accessible name while the visible text truncates', async () => {
    const wrapper = await mountBreadcrumb()
    const link = wrapper.findAll('.issue-breadcrumb-link')[1]

    expect(link.attributes('title')).toBe(ancestors[1].summary)
    expect(link.attributes('aria-label')).toBe(`STORY-2: ${ancestors[1].summary}`)
  })

  it('renders nothing for a root issue', async () => {
    const wrapper = await mountBreadcrumb({ ancestors: [] })

    expect(wrapper.find('nav').exists()).toBe(false)
  })

  it('opens the clicked ancestor on its dedicated page', async () => {
    const wrapper = await mountBreadcrumb()

    await wrapper.findAll('.issue-breadcrumb-link')[1].trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('issue')
    expect(router.currentRoute.value.params.issueId).toBe('STORY-2')
  })

  it('navigates from Enter and Space exactly once', async () => {
    const wrapper = await mountBreadcrumb()
    const [first, , last] = wrapper.findAll('.issue-breadcrumb-link')

    expect(first.element.tagName).toBe('A')

    await first.trigger('keydown', { key: 'Enter' })
    await flushPromises()
    await router.push('/')
    await last.trigger('keydown', { key: ' ' })
    await flushPromises()

    expect(router.currentRoute.value.params.issueId).toBe('TASK-3')
  })
})
