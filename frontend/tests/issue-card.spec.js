import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'

const { select } = vi.hoisted(() => ({ select: vi.fn() }))

vi.mock('../src/store/board.js', () => ({
  boardStore: {
    select,
    status: (id) => ({ id, name: 'Todo', color: '#0052cc' }),
    agent: () => null,
    isOverdue: () => false,
    activityRunFor: () => null,
    activityAgent: () => null,
  },
}))

import IssueCard from '../src/components/IssueCard.vue'

const issue = { id: 'KANB-1', summary: 'Open the card body', statusId: 'todo' }
const Blank = { template: '<div />' }

async function mountCard() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: Blank },
      { path: '/issues/:issueId', name: 'issue', component: Blank },
    ],
  })
  await router.push('/')
  await router.isReady()
  const wrapper = mount(IssueCard, {
    props: { issue },
    attachTo: document.body,
    global: { plugins: [router] },
  })
  return { router, wrapper }
}

describe('IssueCard links and panel opening', () => {
  beforeEach(() => {
    select.mockReset()
  })

  it('opens the panel when the card body is clicked', async () => {
    const { router, wrapper } = await mountCard()

    await wrapper.get('.card-summary').trigger('click')
    await flushPromises()

    expect(select).toHaveBeenCalledExactlyOnceWith(issue.id)
    expect(router.currentRoute.value.name).toBe('home')
  })

  it('opens the panel from the keyboard target', async () => {
    const { wrapper } = await mountCard()
    const target = wrapper.get('.card-open')

    target.element.focus()
    expect(document.activeElement).toBe(target.element)

    await target.trigger('click')

    expect(select).toHaveBeenCalledExactlyOnceWith(issue.id)
  })

  it('navigates to the dedicated issue page from the id without opening the panel', async () => {
    const { router, wrapper } = await mountCard()

    await wrapper.get('.card-id').trigger('click')
    await flushPromises()

    expect(select).not.toHaveBeenCalled()
    expect(router.currentRoute.value.name).toBe('issue')
    expect(router.currentRoute.value.params.issueId).toBe(issue.id)
  })

  it('keeps the id link outside the panel-opening target', async () => {
    const { wrapper } = await mountCard()

    expect(wrapper.get('.card-open').find('.card-id').exists()).toBe(false)
    expect(wrapper.get('.card-id').element.closest('button')).toBeNull()
  })
})
