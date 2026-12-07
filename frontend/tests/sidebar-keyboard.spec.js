import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'

vi.mock('vue-router', () => ({
  useRoute: () => ({}),
  useRouter: () => ({ afterEach: () => {} }),
}))

import AppSidebar from '../src/components/AppSidebar.vue'
import { boardStore } from '../src/store/board.js'

const workspace = { id: 'ws', name: 'Workspace' }

function mountSidebar() {
  return mount(AppSidebar, {
    global: { stubs: { RouterLink: 'a', AppIcon: 'span' } },
  })
}

function sectionToggles(wrapper) {
  return wrapper.findAll('.nav-entry[role="button"]')
}

beforeEach(() => {
  boardStore.state.workspaces.splice(0, boardStore.state.workspaces.length, workspace)
})

describe('sidebar section toggles', () => {
  it('is a Tab stop with an expanded state', () => {
    const wrapper = mountSidebar()
    const toggles = sectionToggles(wrapper)

    expect(toggles).toHaveLength(4)
    for (const toggle of toggles) {
      expect(toggle.attributes('tabindex')).toBe('0')
      expect(toggle.attributes('aria-expanded')).toBe('true')
    }
  })

  it('opens and closes with Enter and Space', async () => {
    const wrapper = mountSidebar()
    const boards = sectionToggles(wrapper)[0]

    await boards.trigger('keydown', { key: 'Enter' })
    expect(boards.attributes('aria-expanded')).toBe('false')

    await boards.trigger('keydown', { key: ' ' })
    expect(boards.attributes('aria-expanded')).toBe('true')
  })
})
