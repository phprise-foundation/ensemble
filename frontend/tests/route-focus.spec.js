import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'

const router = vi.hoisted(() => ({ hooks: [] }))

vi.mock('vue-router', () => ({
  useRoute: () => ({}),
  useRouter: () => ({ afterEach: (hook) => router.hooks.push(hook) }),
}))

vi.mock('../src/store/board.js', () => ({
  boardStore: {
    workspace: { value: { id: 'ws', name: 'Workspace' } },
    board: { value: null },
    state: { secrets: [] },
    boardsOf: () => [],
    workflowsOf: () => [],
    teamsOf: () => [],
    sourcesOf: () => [],
    statusesOf: () => [],
    transitionsOf: () => [],
    issueTypesOf: () => [],
    agentsOf: () => [],
    rolesOf: () => [],
    profilesOf: () => [],
  },
}))

vi.mock('../src/api/index.js', () => ({
  isSimulated: () => false,
  setFeature: () => {},
  setAll: () => {},
  hasSimulation: { value: false },
  simulatedFeatures: { value: [] },
  simulation: { features: {} },
}))

import AppSidebar from '../src/components/AppSidebar.vue'

const flush = async () => {
  await nextTick()
  await nextTick()
}

function mountSidebar(props = {}) {
  return mount(AppSidebar, {
    props: { open: false, isMobile: false, narrow: false, collapsed: false, ...props },
    global: { stubs: { RouterLink: 'a', AppIcon: true, EnsembleLogo: true } },
    attachTo: document.body,
  })
}

function viewContainer() {
  return document.querySelector('[data-view-focus]')
}

describe('AppSidebar route focus', () => {
  beforeEach(() => {
    document.body.innerHTML = ''
    const main = document.createElement('main')
    main.tabIndex = -1
    main.dataset.viewFocus = ''
    document.body.append(main)
    router.hooks.length = 0
    document.activeElement?.blur()
  })

  it('marks the destination view container after every navigation', async () => {
    const wrapper = mountSidebar()
    const hook = router.hooks.at(-1)
    document.activeElement?.blur()

    hook()
    await flush()

    expect(document.activeElement).toBe(viewContainer())
    wrapper.unmount()
  })

  it('closes the drawer and lands focus on the destination view', async () => {
    const wrapper = mountSidebar({ open: true, isMobile: true })
    await flush()
    const hook = router.hooks.at(-1)

    hook()
    await flush()

    expect(wrapper.emitted('close')).toHaveLength(1)
    expect(document.activeElement).toBe(viewContainer())
    wrapper.unmount()
  })

  it('declares the main app container as a focusable view target', () => {
    const here = dirname(fileURLToPath(import.meta.url))
    const app = readFileSync(join(here, '..', 'src', 'App.vue'), 'utf8')

    expect(app).toMatch(/<main[^>]*tabindex="-1"[^>]*data-view-focus/)
  })

  it('falls back to the main landmark when no view target is marked', async () => {
    const main = viewContainer()
    main.removeAttribute('data-view-focus')
    const wrapper = mountSidebar()
    const hook = router.hooks.at(-1)
    document.activeElement?.blur()

    hook()
    await flush()

    expect(document.activeElement).toBe(main)
    wrapper.unmount()
  })
})
