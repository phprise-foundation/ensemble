import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest'
import { mount } from '@vue/test-utils'

const sessionState = vi.hoisted(() => ({ isAdmin: true }))
const boardState = vi.hoisted(() => ({
  workspace: { value: { id: 'ws', name: 'Workspace' } },
  board: { value: null },
  sourcesOf: () => [],
  loadSecrets: vi.fn(),
  saveEntity: vi.fn(),
  removeEntity: vi.fn(),
  boardsOf: () => [],
  workflowsOf: () => [],
  teamsOf: () => [],
}))

vi.mock('../src/store/session.js', () => ({ session: sessionState }))
vi.mock('../src/store/board.js', () => ({ boardStore: boardState }))
vi.mock('../src/store/dialog.js', () => ({ dialog: { confirm: vi.fn() } }))
vi.mock('../src/store/toast.js', () => ({ toast: { error: vi.fn(), success: vi.fn() } }))
vi.mock('vue-router', () => ({
  useRoute: () => ({ name: 'board', params: {} }),
  useRouter: () => ({ afterEach: () => {} }),
}))

import AppSidebar from '../src/components/AppSidebar.vue'

let wrapper

function mountSidebar() {
  wrapper = mount(AppSidebar, {
    attachTo: document.body,
    global: {
      stubs: {
        RouterLink: { template: '<a><slot /></a>' },
        AppIcon: 'span',
        EnsembleLogo: 'span',
        EntityModal: true,
        BoardEditor: true,
      },
    },
  })
  return wrapper
}

function linkByText(text) {
  return wrapper.findAll('a').find((link) => link.text().trim() === text)
}

beforeEach(() => {
  sessionState.isAdmin = true
  sessionState.workspaces = [{ id: 'ws', name: 'Workspace' }]
  sessionState.workspaceId = 'ws'
})

afterEach(() => {
  wrapper?.unmount()
})

describe('AppSidebar sections', () => {
  it('keeps workspace tools inside the workspace and platform links outside it', () => {
    mountSidebar()

    const sources = wrapper.findAll('.nav-entry').find((entry) => entry.text().trim() === 'Sources')
    expect(sources).toBeTruthy()
    expect(linkByText('Secrets')?.element.closest('.submenu')).toBeTruthy()

    for (const label of ['Models', 'Integrations', 'API Reference']) {
      const link = linkByText(label)
      expect(link, label).toBeTruthy()
      expect(link.element.closest('.submenu'), label).toBeNull()
    }
  })

  it('shows the API Reference entry only for admins', () => {
    sessionState.isAdmin = false
    mountSidebar()

    expect(linkByText('API Reference')).toBeUndefined()
    expect(linkByText('Models')).toBeTruthy()
    expect(linkByText('Integrations')).toBeTruthy()
  })
})
