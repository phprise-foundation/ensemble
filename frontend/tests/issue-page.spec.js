import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { computed, nextTick } from 'vue'

const ctx = await vi.hoisted(async () => {
  const { computed, reactive } = await import('vue')
  return {
    route: reactive({ params: { issueId: 'KANB-2' } }),
    router: { push: vi.fn() },
    session: reactive({ workspaceId: 'w1' }),
    state: reactive({ loading: false, boardId: 'b1', boards: [{ id: 'b1' }], selectedIssue: null }),
    boardStore: {
      readIssue: vi.fn(),
      clearSelection: vi.fn(),
    },
  }
})

ctx.boardStore.state = ctx.state
ctx.boardStore.selectedIssue = computed(() => ctx.state.selectedIssue)

vi.mock('vue-router', () => ({
  useRoute: () => ctx.route,
  useRouter: () => ctx.router,
}))

vi.mock('../src/store/board.js', () => ({ boardStore: ctx.boardStore }))
vi.mock('../src/store/session.js', () => ({ session: ctx.session }))

import IssuePage from '../src/views/IssuePage.vue'

const panelStub = {
  name: 'IssuePanel',
  props: { standalone: Boolean },
  template: '<aside class="issue-panel-stub" :class="{ standalone }"></aside>',
}

const hierarchyStub = {
  name: 'IssueHierarchy',
  props: { issue: Object, parent: Object, children: Array },
  template: '<section class="issue-hierarchy-stub" :data-parent="parent?.key ?? parent?.id ?? \'\'" :data-children="children.length"></section>',
}

const settle = async () => {
  await flushPromises()
  await nextTick()
  await nextTick()
}

function mountPage() {
  return mount(IssuePage, {
    global: { stubs: { IssuePanel: panelStub, IssueHierarchy: hierarchyStub, AppIcon: true } },
  })
}

beforeEach(() => {
  ctx.route.params.issueId = 'KANB-2'
  ctx.session.workspaceId = 'w1'
  ctx.state.loading = false
  ctx.state.boardId = 'b1'
  ctx.state.boards = [{ id: 'b1' }]
  ctx.state.selectedIssue = null
  ctx.boardStore.readIssue.mockReset()
  ctx.boardStore.clearSelection.mockReset()
  ctx.router.push.mockReset()
})

describe('IssuePage loading and data', () => {
  it('waits for the workspace and the end of the snapshot before reading the issue', async () => {
    ctx.session.workspaceId = null
    ctx.boardStore.readIssue.mockResolvedValue({ issue: { id: 'KANB-2' } })
    const wrapper = mountPage()

    await settle()
    expect(ctx.boardStore.readIssue).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Loading issue…')

    ctx.session.workspaceId = 'w1'
    await settle()
    expect(ctx.boardStore.readIssue).toHaveBeenCalledWith('KANB-2')

    wrapper.unmount()
  })

  it('waits for the board snapshot before reading the issue', async () => {
    ctx.state.loading = true
    ctx.boardStore.readIssue.mockResolvedValue({ issue: { id: 'KANB-2' } })
    const wrapper = mountPage()

    await settle()
    expect(ctx.boardStore.readIssue).not.toHaveBeenCalled()

    ctx.state.loading = false
    await settle()
    expect(ctx.boardStore.readIssue).toHaveBeenCalledWith('KANB-2')

    wrapper.unmount()
  })

  it('renders the shared panel in standalone mode once the issue is loaded', async () => {
    ctx.boardStore.readIssue.mockResolvedValue({ issue: { id: 'KANB-2', summary: 'Stable page' } })
    const wrapper = mountPage()

    await settle()

    expect(wrapper.find('.issue-panel-stub').exists()).toBe(true)
    expect(wrapper.find('.issue-panel-stub').classes()).toContain('standalone')

    wrapper.unmount()
  })

  it('renders the hierarchy from the issue payload above the panel', async () => {
    ctx.state.selectedIssue = { id: 'KANB-2', summary: 'Child' }
    ctx.boardStore.readIssue.mockResolvedValue({
      issue: { id: 'KANB-2', summary: 'Child' },
      parent: { id: 'KANB-1', summary: 'Parent' },
      children: [{ id: 'KANB-3' }, { id: 'KANB-4', archived: true }],
    })
    const wrapper = mountPage()

    await settle()

    const hierarchy = wrapper.find('.issue-hierarchy-stub')
    expect(hierarchy.exists()).toBe(true)
    expect(hierarchy.attributes('data-parent')).toBe('KANB-1')
    expect(hierarchy.attributes('data-children')).toBe('2')
    expect(hierarchy.element.nextElementSibling.classList.contains('issue-panel-stub')).toBe(true)

    wrapper.unmount()
  })

  it('derives the parent from the last ancestor of the API payload', async () => {
    ctx.state.selectedIssue = { id: 'KANB-2', key: 'KANB-2', summary: 'Child' }
    ctx.boardStore.readIssue.mockResolvedValue({
      issue: { id: 'KANB-2', key: 'KANB-2', summary: 'Child' },
      ancestors: [
        { key: 'KANB-1', summary: 'Epic' },
        { key: 'KANB-5', summary: 'Parent' },
      ],
      children: [{ key: 'KANB-3' }],
    })
    const wrapper = mountPage()

    await settle()

    const hierarchy = wrapper.find('.issue-hierarchy-stub')
    expect(hierarchy.attributes('data-parent')).toBe('KANB-5')
    expect(hierarchy.attributes('data-children')).toBe('1')

    wrapper.unmount()
  })
})

describe('IssuePage missing state', () => {
  it('shares one detail-free not-found state for missing keys', async () => {
    ctx.boardStore.readIssue.mockResolvedValue({ issue: null, parent: null, children: [] })
    const wrapper = mountPage()

    await settle()

    expect(wrapper.find('[data-issue-missing]').exists()).toBe(true)
    expect(wrapper.find('.issue-panel-stub').exists()).toBe(false)
    expect(wrapper.text()).toContain('Back to board')
    expect(wrapper.text()).not.toContain('Description')
    expect(wrapper.text()).not.toContain('Comments')

    wrapper.unmount()
  })

  it('treats 403 as the same not-found state', async () => {
    const denied = Object.assign(new Error('Forbidden'), { status: 403 })
    ctx.boardStore.readIssue.mockRejectedValue(denied)
    const wrapper = mountPage()

    await settle()

    expect(wrapper.find('[data-issue-missing]').exists()).toBe(true)
    expect(wrapper.find('.issue-panel-stub').exists()).toBe(false)

    wrapper.unmount()
  })

  it('returns to the current board when one is selected', async () => {
    ctx.boardStore.readIssue.mockResolvedValue({ issue: null, parent: null, children: [] })
    const wrapper = mountPage()

    await settle()
    await wrapper.find('[data-issue-missing] button').trigger('click')

    expect(ctx.router.push).toHaveBeenCalledWith('/boards/b1')
    wrapper.unmount()
  })

  it('falls back to the first board and then to the boards index', async () => {
    ctx.boardStore.readIssue.mockResolvedValue({ issue: null, parent: null, children: [] })
    ctx.state.boardId = null
    ctx.state.boards = [{ id: 'b2' }]
    const first = mountPage()

    await settle()
    await first.find('[data-issue-missing] button').trigger('click')
    expect(ctx.router.push).toHaveBeenLastCalledWith('/boards/b2')

    first.unmount()
    ctx.router.push.mockReset()
    ctx.state.boards = []
    const second = mountPage()

    await settle()
    await second.find('[data-issue-missing] button').trigger('click')
    expect(ctx.router.push).toHaveBeenCalledWith('/boards')

    second.unmount()
  })
})

describe('IssuePage route changes', () => {
  it('reloads the new key without showing the previous issue', async () => {
    let resolveNext
    const nextIssue = new Promise((resolve) => {
      resolveNext = resolve
    })
    ctx.boardStore.readIssue
      .mockResolvedValueOnce({ issue: { id: 'KANB-2', summary: 'First' } })
      .mockReturnValueOnce(nextIssue)
    const wrapper = mountPage()

    await settle()
    expect(wrapper.find('.issue-panel-stub').exists()).toBe(true)

    ctx.route.params.issueId = 'KANB-3'
    await nextTick()

    expect(ctx.boardStore.readIssue).toHaveBeenLastCalledWith('KANB-3')
    expect(wrapper.find('.issue-panel-stub').exists()).toBe(false)
    expect(wrapper.text()).toContain('Loading issue…')

    resolveNext({ issue: { id: 'KANB-3', summary: 'Second' } })
    await settle()

    expect(wrapper.find('.issue-panel-stub').exists()).toBe(true)
    expect(ctx.boardStore.clearSelection).toHaveBeenCalledTimes(2)

    wrapper.unmount()
  })

  it('replaces the hierarchy when another issue is opened on the page', async () => {
    ctx.state.selectedIssue = { id: 'KANB-2', summary: 'Parent' }
    ctx.boardStore.readIssue
      .mockResolvedValueOnce({
        issue: { id: 'KANB-2', summary: 'Parent' },
        parent: null,
        children: [{ id: 'KANB-3' }, { id: 'KANB-4', archived: true }],
      })
      .mockResolvedValueOnce({
        issue: { id: 'KANB-3', summary: 'Child' },
        parent: { id: 'KANB-2', summary: 'Parent' },
        children: [],
      })
    const wrapper = mountPage()

    await settle()
    expect(wrapper.get('.issue-hierarchy-stub').attributes('data-children')).toBe('2')

    ctx.route.params.issueId = 'KANB-3'
    await settle()

    const hierarchy = wrapper.get('.issue-hierarchy-stub')
    expect(hierarchy.attributes('data-parent')).toBe('KANB-2')
    expect(hierarchy.attributes('data-children')).toBe('0')

    wrapper.unmount()
  })

  it('clears the selection when the page is left', async () => {
    ctx.boardStore.readIssue.mockResolvedValue({ issue: { id: 'KANB-2' } })
    const wrapper = mountPage()

    await settle()
    wrapper.unmount()

    expect(ctx.boardStore.clearSelection).toHaveBeenCalled()
  })

  it('clears a selection that resolves after the page is left', async () => {
    let resolveLate
    ctx.boardStore.readIssue.mockReturnValue(new Promise((resolve) => {
      resolveLate = resolve
    }))
    const wrapper = mountPage()

    await settle()
    wrapper.unmount()
    ctx.boardStore.clearSelection.mockClear()

    resolveLate({ issue: { id: 'KANB-2' } })
    await settle()

    expect(ctx.boardStore.clearSelection).toHaveBeenCalled()
  })
})
