import { beforeEach, describe, expect, it } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import IssueKeyLink from '../src/components/IssueKeyLink.vue'

const Blank = { template: '<div />' }

function buildRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: Blank },
      { path: '/issues/:issueId', name: 'issue', component: Blank },
    ],
  })
}

async function mountLink(issueId = 'KANB-1') {
  const router = buildRouter()
  await router.push('/')
  await router.isReady()
  const wrapper = mount(IssueKeyLink, {
    props: { issueId },
    global: { plugins: [router] },
  })
  return { router, wrapper }
}

describe('IssueKeyLink', () => {
  let router
  let wrapper

  beforeEach(async () => {
    ({ router, wrapper } = await mountLink())
  })

  it('renders the issue as a link to the dedicated page', () => {
    const link = wrapper.get('a')

    expect(link.text()).toBe('KANB-1')
    expect(link.attributes('href')).toBe('/issues/KANB-1')
    expect(link.classes()).toEqual(expect.arrayContaining(['issue-key-link', 'card-id']))
    expect(link.attributes('draggable')).toBe('false')
  })

  it('navigates on click', async () => {
    await wrapper.get('a').trigger('click')
    await flushPromises()

    expect(router.currentRoute.value.name).toBe('issue')
    expect(router.currentRoute.value.params.issueId).toBe('KANB-1')
  })

  it('navigates on Enter and Space', async () => {
    await wrapper.get('a').trigger('keydown', { key: 'Enter' })
    await flushPromises()
    expect(router.currentRoute.value.params.issueId).toBe('KANB-1')

    await router.push('/')
    await wrapper.get('a').trigger('keydown', { key: ' ' })
    await flushPromises()
    expect(router.currentRoute.value.params.issueId).toBe('KANB-1')
  })
})
