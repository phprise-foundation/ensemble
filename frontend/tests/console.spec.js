import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { nextTick } from 'vue'
import App from '../src/App.vue'
import ConsoleInput from '../src/components/ConsoleInput.vue'
import ConsoleOutput from '../src/components/ConsoleOutput.vue'
import { consoleStore } from '../src/store/console.js'
import { session } from '../src/store/session.js'
import { boardStore } from '../src/store/board.js'
import { DEFAULT_CONSOLE_HEIGHT } from '../src/store/consoleHeight.js'

vi.mock('../src/store/board.js', () => ({
  boardStore: {
    load: vi.fn(),
    state: {},
    workspace: { value: { id: 'ws', name: 'Workspace' } },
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

const feed = vi.hoisted(() => ({
  responses: [],
  requests: [],
  workspaces: [
    { id: 'ws', name: 'Workspace' },
    { id: 'ws-2', name: 'Workspace 2' },
  ],
}))
const client = vi.hoisted(() => ({ tokenValue: 't', request: vi.fn() }))

vi.mock('../src/api/client.js', () => ({
  token: () => client.tokenValue,
  setToken: (value) => {
    client.tokenValue = value
  },
  request: (...args) => client.request(...args),
}))

client.request.mockImplementation(async (method, path) => {
  if (path === '/api/me') {
    return { user: { login: 'admin', displayName: 'Admin' } }
  }
  if (path === '/api/workspaces') {
    return { workspaces: feed.workspaces }
  }
  if (path.includes('/console/feed')) {
    feed.requests.push(path)
    const next = feed.responses.shift()
    if (next instanceof Error) {
      throw next
    }
    return next ?? { comments: [], cursor: '0' }
  }
  throw new Error(`unexpected ${method} ${path}`)
})

function queueFeed(...responses) {
  feed.responses.push(...responses)
}

function feedComment(id, author, body, createdAt = '2026-10-19T10:00:00.000Z') {
  return { id, author, body, createdAt }
}

vi.mock('vue-router', () => ({
  useRoute: () => ({ meta: { title: 'Test' } }),
  useRouter: () => ({ afterEach: () => {} }),
}))

vi.mock('../src/theme.js', () => ({
  theme: { mode: 'dark' },
  toggleTheme: () => {},
}))

const DEFAULT_HEIGHT = DEFAULT_CONSOLE_HEIGHT
const MIN_HEIGHT = 120
const STEP = 16

function setupMatchMedia(matches) {
  Object.defineProperty(window, 'matchMedia', {
    writable: true,
    configurable: true,
    value: vi.fn().mockImplementation(() => ({
      matches,
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
      dispatchEvent: vi.fn(),
    })),
  })
}

async function mountApp(isMobile = false) {
  localStorage.clear()
  setupMatchMedia(isMobile)
  document.documentElement.style.setProperty('--breakpoint-sidebar', '100px')
  const wrapper = mount(App, {
    global: {
      stubs: {
        RouterView: true,
        RouterLink: 'a',
        AppIcon: 'span',
        AppSidebar: true,
        AppCopilot: true,
      },
    },
    attachTo: document.body,
  })
  await flushPromises()
  return wrapper
}

function pressCtrlJ() {
  const event = new window.KeyboardEvent('keydown', {
    key: 'j',
    ctrlKey: true,
    cancelable: true,
    bubbles: true,
  })
  window.dispatchEvent(event)
  return event
}

function heightOf(wrapper) {
  return wrapper.element.style.getPropertyValue('--console-height')
}

function mountConsoleInApp() {
  localStorage.clear()
  setupMatchMedia(false)
  return mount(App, {
    global: {
      stubs: {
        ConsoleInput: true,
        ConsoleOutput: true,
      },
    },
    attachTo: document.body,
  })
}

function appendMessages() {
  consoleStore.append({ actor: 'Vivy', kind: 'agent', text: 'Linha da Vivy.', at: '2026-10-19T09:00:00.000Z' })
  consoleStore.append({ actor: 'David', kind: 'agent', text: 'Linha do David.', at: '2026-10-19T09:05:00.000Z' })
  consoleStore.append({ actor: 'Vivy', kind: 'agent', text: 'Segunda linha da Vivy.', at: '2026-10-19T09:10:00.000Z' })
}

async function settle() {
  await nextTick()
  await new Promise((resolve) => setTimeout(resolve, 0))
  await nextTick()
}

beforeEach(async () => {
  consoleStore.stop()
  consoleStore.clear()
  consoleStore.resetDedupe()
  client.tokenValue = 't'
  feed.responses.length = 0
  feed.requests.length = 0
  feed.workspaces = [
    { id: 'ws', name: 'Workspace' },
    { id: 'ws-2', name: 'Workspace 2' },
  ]
  delete document.hidden
  await session.load()
})

function dispatchPointer(type, target, clientY) {
  target.dispatchEvent(new window.PointerEvent(type, { clientY, bubbles: true, cancelable: true }))
}

describe('App console grid', () => {
  it('is born closed and toggles from the console button', async () => {
    const wrapper = await mountApp(false)
    await nextTick()

    expect(wrapper.find('#app-console').exists()).toBe(false)
    const toggle = wrapper.find('.console-toggle')
    expect(toggle.exists()).toBe(true)
    expect(toggle.attributes('aria-expanded')).toBe('false')

    await toggle.trigger('click')
    await nextTick()

    const panel = wrapper.find('#app-console')
    expect(panel.exists()).toBe(true)
    expect(panel.find('[role="log"]').exists()).toBe(true)
    expect(panel.find('form.console-input').exists()).toBe(true)
    expect(wrapper.find('.console-toggle').attributes('aria-expanded')).toBe('true')

    await wrapper.find('.console-toggle').trigger('click')
    await consoleStore.pollOnce()
    await nextTick()

    expect(wrapper.find('#app-console').exists()).toBe(false)
    expect(wrapper.find('.console-toggle').attributes('aria-expanded')).toBe('false')
    wrapper.unmount()
  })

  it('toggles with Ctrl+J on desktop and prevents the browser default', async () => {
    const wrapper = await mountApp(false)
    await nextTick()

    const event = pressCtrlJ()
    await nextTick()

    expect(event.defaultPrevented).toBe(true)
    expect(wrapper.find('#app-console').exists()).toBe(true)
    expect(wrapper.find('.console-toggle').attributes('aria-expanded')).toBe('true')

    pressCtrlJ()
    await nextTick()

    expect(wrapper.find('#app-console').exists()).toBe(false)
    expect(wrapper.find('.console-toggle').attributes('aria-expanded')).toBe('false')
    wrapper.unmount()
  })

  it('is inert on mobile: no toggle button and the shortcut does nothing', async () => {
    const wrapper = await mountApp(true)
    await nextTick()

    expect(wrapper.find('.console-toggle').exists()).toBe(false)

    pressCtrlJ()
    await nextTick()

    expect(wrapper.find('#app-console').exists()).toBe(false)
    wrapper.unmount()
  })

  it('labels the log in English and pluralizes the unread pill', async () => {
    const wrapper = mount(ConsoleOutput, { attachTo: document.body })
    await nextTick()

    expect(wrapper.find('form.console-input').exists()).toBe(false)
    expect(wrapper.find('.console-empty').text()).toBe('No messages')
    expect(wrapper.find('.console-filter').attributes('aria-label')).toBe('Filter by actor')
    expect(wrapper.find('.console-filter option').text()).toBe('All')
    expect(wrapper.find('.console-activity').attributes('aria-label')).toBe('Idle')

    consoleStore.append({ actor: 'Vivy', kind: 'agent', text: 'uma' })
    await nextTick()
    await nextTick()
    expect(wrapper.findAll('.console-filter option').map((node) => node.text())).toContain('All')

    consoleStore.append({ actor: 'Vivy', kind: 'agent', text: 'duas' })
    await nextTick()
    expect(wrapper.find('.console-activity').attributes('aria-label')).toBe('New output')
    wrapper.unmount()
  })
})

describe('AppConsole resizing', () => {
  async function openConsole() {
    const app = mountConsoleInApp()
    await nextTick()
    await nextTick()
    await app.find('.console-toggle').trigger('click')
    await nextTick()
    const panel = app.find('#app-console')
    return { app, panel, handle: panel.find('.console-resize') }
  }

  it('starts at 240px and grows or shrinks by 16px with the arrow keys', async () => {
    const { app, panel, handle } = await openConsole()

    expect(heightOf(panel)).toBe(`${DEFAULT_HEIGHT}px`)

    await handle.trigger('keydown', { key: 'ArrowUp' })
    await nextTick()
    expect(heightOf(app.find('#app-console'))).toBe(`${DEFAULT_HEIGHT + STEP}px`)

    await handle.trigger('keydown', { key: 'ArrowDown' })
    await handle.trigger('keydown', { key: 'ArrowDown' })
    await nextTick()
    expect(heightOf(app.find('#app-console'))).toBe(`${DEFAULT_HEIGHT - STEP}px`)
    app.unmount()
  })

  it('clamps the height at the 120px minimum', async () => {
    const { app, handle } = await openConsole()

    for (let index = 0; index < 20; index += 1) {
      await handle.trigger('keydown', { key: 'ArrowDown' })
    }
    await nextTick()

    expect(heightOf(app.find('#app-console'))).toBe(`${MIN_HEIGHT}px`)
    app.unmount()
  })

  it('restores 240px on double click over the handle', async () => {
    const { app, handle } = await openConsole()

    await handle.trigger('keydown', { key: 'ArrowUp' })
    await nextTick()
    expect(heightOf(app.find('#app-console'))).toBe(`${DEFAULT_HEIGHT + STEP}px`)

    await handle.trigger('dblclick')
    await nextTick()
    expect(heightOf(app.find('#app-console'))).toBe(`${DEFAULT_HEIGHT}px`)
    app.unmount()
  })

  it('resizes with the pointer drag and stops following once released', async () => {
    const { app, handle } = await openConsole()

    expect(heightOf(app.find('#app-console'))).toBe(`${DEFAULT_HEIGHT}px`)

    dispatchPointer('pointerdown', handle.element, 600)
    dispatchPointer('pointermove', window, 500)
    await nextTick()
    expect(heightOf(app.find('#app-console'))).toBe(`${DEFAULT_HEIGHT + 100}px`)

    dispatchPointer('pointerup', window, 500)
    dispatchPointer('pointermove', window, 300)
    await nextTick()
    expect(heightOf(app.find('#app-console'))).toBe(`${DEFAULT_HEIGHT + 100}px`)
    app.unmount()
  })

  it('clamps the pointer drag at the 60vh ceiling', async () => {
    const { app, handle } = await openConsole()
    const ceiling = Math.round(window.innerHeight * 0.6)

    dispatchPointer('pointerdown', handle.element, 700)
    dispatchPointer('pointermove', window, -5000)
    await nextTick()

    expect(heightOf(app.find('#app-console'))).toBe(`${Math.max(ceiling, MIN_HEIGHT)}px`)
    dispatchPointer('pointerup', window, -5000)
    app.unmount()
  })

  it('closes from the header button of the grid', async () => {
    const app = mountConsoleInApp()
    await nextTick()
    await nextTick()
    await app.find('.console-toggle').trigger('click')
    await nextTick()

    await app.find('button[aria-label="Close console"]').trigger('click')
    await nextTick()

    expect(app.find('#app-console').exists()).toBe(false)
    expect(app.find('.console-toggle').attributes('aria-expanded')).toBe('false')
    app.unmount()
  })

  it('keeps the height in App.vue so the grid survives closing and reopening', async () => {
    const app = await mountApp(false)
    await nextTick()

    expect(app.find('.console-toggle').attributes('style')).toBeUndefined()

    await app.find('.console-toggle').trigger('click')
    await nextTick()

    const panel = app.find('#app-console')
    expect(panel.exists()).toBe(true)
    expect(panel.attributes('style')).toContain(`--console-height: ${DEFAULT_HEIGHT}px`)

    await panel.find('.console-resize').trigger('keydown', { key: 'ArrowUp' })
    await nextTick()

    expect(app.find('#app-console').attributes('style')).toContain(`--console-height: ${DEFAULT_HEIGHT + STEP}px`)

    await app.find('.console-toggle').trigger('click')
    await nextTick()
    await app.find('.console-toggle').trigger('click')
    await nextTick()

    expect(app.find('#app-console').attributes('style')).toContain(`--console-height: ${DEFAULT_HEIGHT + STEP}px`)
    app.unmount()
  })
})

describe('console feed', () => {
  it('faz a carga inicial no endpoint do workspace e mapeia os comentários em ordem', async () => {
    queueFeed({
      comments: [
        feedComment('c1', 'Vivy', 'primeira', '2026-10-19T09:00:00-03:00'),
        feedComment('c2', 'David', 'segunda'),
      ],
      cursor: '2',
    })

    await consoleStore.pollOnce()

    expect(feed.requests).toEqual(['/api/workspaces/ws/console/feed'])
    expect(consoleStore.state.cursor).toBe('2')
    expect(consoleStore.state.messages.map(({ actor, kind, text }) => ({ actor, kind, text }))).toEqual([
      { actor: 'Vivy', kind: 'agent', text: 'primeira' },
      { actor: 'David', kind: 'agent', text: 'segunda' },
    ])
    expect(consoleStore.state.messages[0].at).toBe('2026-10-19T12:00:00.000Z')
  })

  it('consulta apenas novos depois do cursor e ignora ids já vistos sem duplicar', async () => {
    const first = feedComment('c1', 'Vivy', 'um')
    const second = feedComment('c2', 'Vivy', 'dois')
    const third = feedComment('c3', 'David', 'três')
    queueFeed({ comments: [first, second], cursor: '2' })
    await consoleStore.pollOnce()

    queueFeed(
      { comments: [second, third], cursor: '4' },
      { comments: [], cursor: '5' },
    )
    await consoleStore.pollOnce()
    expect(feed.requests[1]).toBe('/api/workspaces/ws/console/feed?after=2')
    expect(consoleStore.state.messages.map((message) => message.text)).toEqual(['um', 'dois', 'três'])

    await consoleStore.pollOnce()
    expect(feed.requests[2]).toBe('/api/workspaces/ws/console/feed?after=4')
    expect(consoleStore.state.messages.map((message) => message.text)).toEqual(['um', 'dois', 'três'])
    expect(consoleStore.state.cursor).toBe('5')
  })

  it('preserva mais de 10 mensagens e anexa novos sem recarregar nem reordenar', async () => {
    const initial = Array.from({ length: 10 }, (_, index) =>
      feedComment(`c${index + 1}`, 'Vivy', `mensagem ${index + 1}`, `2026-10-19T10:00:${String(index).padStart(2, '0')}.000Z`),
    )
    queueFeed({ comments: initial, cursor: '10' })
    await consoleStore.pollOnce()

    const extra = Array.from({ length: 3 }, (_, index) =>
      feedComment(`c${index + 11}`, 'David', `mensagem ${index + 11}`, `2026-10-19T10:01:${String(index).padStart(2, '0')}.000Z`),
    )
    queueFeed({ comments: extra, cursor: '13' })
    await consoleStore.pollOnce()

    expect(consoleStore.state.messages.map((message) => message.text)).toEqual(
      Array.from({ length: 13 }, (_, index) => `mensagem ${index + 1}`),
    )
    expect(feed.requests).toHaveLength(2)
    expect(feed.requests[1]).toBe('/api/workspaces/ws/console/feed?after=10')
  })

  it('mantém a ordem recebida no empate e usa autor, at e hash como fallback de dedupe', async () => {
    const tie = '2026-10-19T10:00:00.000Z'
    const untagged = (body) => ({ author: 'Vivy', body, createdAt: tie })
    queueFeed({
      comments: [untagged('alpha'), untagged('beta'), feedComment('c3', 'David', 'delta', tie)],
      cursor: '3',
    })
    await consoleStore.pollOnce()
    expect(consoleStore.state.messages.map((message) => message.text)).toEqual(['alpha', 'beta', 'delta'])

    queueFeed({
      comments: [untagged('alpha'), feedComment('c4', 'Vivy', 'epsilon', tie)],
      cursor: '5',
    })
    await consoleStore.pollOnce()
    expect(consoleStore.state.messages.map((message) => message.text)).toEqual([
      'alpha',
      'beta',
      'delta',
      'epsilon',
    ])
  })

  it('mantém mensagens e registra erro de poll uma vez sem vazar comentários', async () => {
    queueFeed({ comments: [feedComment('c1', 'Vivy', 'segredo')], cursor: '1' })
    await consoleStore.pollOnce()

    queueFeed(new Error('falha de rede'), new Error('falha de rede'))
    await consoleStore.pollOnce()
    await consoleStore.pollOnce()

    const errors = consoleStore.state.messages.filter((message) => message.kind === 'error')
    expect(errors).toHaveLength(1)
    expect(errors[0].text).toContain('Failed to read the console feed')
    expect(errors[0].text).not.toContain('segredo')
    expect(consoleStore.state.messages.filter((message) => message.kind === 'agent').map((message) => message.text)).toEqual([
      'segredo',
    ])
    expect(consoleStore.state.cursor).toBe('1')
  })

  it('limpa apenas a sessão local mantendo seen, cursor, loaded e polling', async () => {
    Object.defineProperty(document, 'hidden', { configurable: true, get: () => true })
    const first = feedComment('c1', 'Vivy', 'apagada')
    const second = feedComment('c2', 'David', 'nova')
    queueFeed({ comments: [first], cursor: '1' })
    await consoleStore.pollOnce()
    consoleStore.start()
    queueFeed({ comments: [first, second], cursor: '2' })

    try {
      expect(consoleStore.state.polling).toBe(true)
      consoleStore.clear()

      expect(consoleStore.state.messages).toEqual([])
      expect(consoleStore.state.unread).toBe(0)
      expect(consoleStore.state.cursor).toBe('1')
      expect(consoleStore.state.loaded).toBe(true)
      expect(consoleStore.state.polling).toBe(true)

      await consoleStore.pollOnce()
      expect(feed.requests[1]).toBe('/api/workspaces/ws/console/feed?after=1')
      expect(consoleStore.state.messages.map((message) => message.text)).toEqual(['nova'])
      expect(consoleStore.state.cursor).toBe('2')
    } finally {
      consoleStore.stop()
      delete document.hidden
    }
  })

  it('zera o feed e refaz a carga inicial quando o token da sessão muda', async () => {
    queueFeed(
      { comments: [feedComment('c1', 'Vivy', 'sessão antiga')], cursor: '1' },
      { comments: [feedComment('c9', 'David', 'sessão nova')], cursor: '4' },
    )
    await consoleStore.pollOnce()

    client.tokenValue = 't2'
    await consoleStore.pollOnce()

    expect(feed.requests[1]).toBe('/api/workspaces/ws/console/feed')
    expect(consoleStore.state.messages.map((message) => message.text)).toEqual(['sessão nova'])
    expect(consoleStore.state.cursor).toBe('4')
  })

  it('zera o feed e refaz a carga inicial quando o workspace muda', async () => {
    queueFeed(
      { comments: [feedComment('c1', 'Vivy', 'workspace antigo')], cursor: '1' },
      { comments: [feedComment('c2', 'David', 'workspace novo')], cursor: '7' },
    )
    await consoleStore.pollOnce()

    await session.switchWorkspace('ws-2')
    await consoleStore.pollOnce()

    expect(feed.requests[1]).toBe('/api/workspaces/ws-2/console/feed')
    expect(consoleStore.state.messages.map((message) => message.text)).toEqual(['workspace novo'])
    expect(consoleStore.state.cursor).toBe('7')
  })

  it('resetDedupe permite refazer a carga inicial em testes', async () => {
    queueFeed(
      { comments: [feedComment('c1', 'Vivy', 'primeira')], cursor: '1' },
      { comments: [feedComment('c1', 'Vivy', 'primeira')], cursor: '1' },
    )
    await consoleStore.pollOnce()
    consoleStore.clear()
    consoleStore.resetDedupe()
    await consoleStore.pollOnce()

    expect(feed.requests[1]).toBe('/api/workspaces/ws/console/feed')
    expect(consoleStore.state.messages.map((message) => message.text)).toEqual(['primeira'])
  })
})

describe('console reopen', () => {
  it('normaliza createdAt para ISO UTC e renderiza no fuso local', async () => {
    const raw = '2026-10-19T09:00:00-03:00'
    const at = '2026-10-19T12:00:00.000Z'
    queueFeed({ comments: [feedComment('c-time', 'Vivy', 'timestamp', raw)], cursor: '1' })

    await consoleStore.pollOnce()

    expect(consoleStore.state.messages.at(-1).at).toBe(at)
    expect(consoleStore.state.messages.at(-1).at).toMatch(/Z$/)
    const wrapper = mount(ConsoleOutput, { attachTo: document.body })
    await nextTick()
    expect(wrapper.find('.console-line .console-time').text()).toBe(new Date(at).toLocaleTimeString())
    wrapper.unmount()
  })

  it('reabrir na mesma sessão apenas retoma o polling sem carga inicial', async () => {
    queueFeed({ comments: [feedComment('c1', 'Vivy', 'primeira')], cursor: '1' })
    const wrapper = await mountApp()
    await wrapper.find('.console-toggle').trigger('click')
    await settle()
    await flushPromises()
    expect(feed.requests[0]).toBe('/api/workspaces/ws/console/feed')
    expect(consoleStore.state.messages.map((message) => message.text)).toEqual(['primeira'])

    pressCtrlJ()
    await settle()
    expect(consoleStore.state.polling).toBe(false)

    queueFeed({ comments: [feedComment('c2', 'David', 'segunda')], cursor: '2' })
    pressCtrlJ()
    await settle()
    await flushPromises()

    expect(feed.requests[1]).toBe('/api/workspaces/ws/console/feed?after=1')
    expect(feed.requests).toHaveLength(2)
    expect(wrapper.findAll('.console-line').map((node) => node.find('.console-text').text())).toEqual([
      'primeira',
      'segunda',
    ])
    consoleStore.stop()
    wrapper.unmount()
  })
})

describe('AppConsole start', () => {
  it('starts polling with an immediate tick when the console opens', async () => {
    queueFeed({
      comments: [
        feedComment('c1', 'Vivy', 'primeira'),
        feedComment('c2', 'David', 'segunda'),
      ],
      cursor: '2',
    })
    const wrapper = await mountApp(false)
    try {
      expect(consoleStore.state.polling).toBe(false)

      pressCtrlJ()
      await settle()
      await flushPromises()

      expect(consoleStore.state.polling).toBe(true)
      expect(feed.requests[0]).toBe('/api/workspaces/ws/console/feed')
      expect(wrapper.findAll('.console-line').map((node) => node.find('.console-text').text())).toEqual([
        'primeira',
        'segunda',
      ])
    } finally {
      wrapper.unmount()
    }
  })

  it('reopens without duplicating messages and resumes from the saved cursor', async () => {
    Object.defineProperty(document, 'hidden', { configurable: true, get: () => false })
    queueFeed(
      { comments: [feedComment('c1', 'Vivy', 'primeira')], cursor: '1' },
      { comments: [feedComment('c1', 'Vivy', 'primeira')], cursor: '1' },
    )
    const first = await mountApp(false)
    try {
      await first.find('.console-toggle').trigger('click')
      await settle()
      await flushPromises()
      first.unmount()

      const reopened = await mountApp(false)
      try {
        await reopened.find('.console-toggle').trigger('click')
        await settle()
        await flushPromises()

        expect(feed.requests[1]).toBe('/api/workspaces/ws/console/feed?after=1')
        expect(consoleStore.state.messages.map((message) => message.text)).toEqual(['primeira'])
      } finally {
        consoleStore.stop()
        reopened.unmount()
      }
    } finally {
      consoleStore.stop()
      delete document.hidden
    }
  })

  it('preserva DOM e posição de scroll do log quando issue ou board mudam', async () => {
    queueFeed({
      comments: [
        feedComment('c1', 'Vivy', 'primeira'),
        feedComment('c2', 'David', 'segunda'),
      ],
      cursor: '2',
    })
    const wrapper = await mountApp(false)
    try {
      await wrapper.find('.console-toggle').trigger('click')
      await settle()
      await flushPromises()
      const output = wrapper.find('.console-output')
      const outputElement = output.element
      Object.defineProperty(outputElement, 'scrollHeight', { configurable: true, value: 1000 })
      Object.defineProperty(outputElement, 'clientHeight', { configurable: true, value: 200 })
      outputElement.scrollTop = 40
      await output.trigger('scroll')
      await nextTick()
      const lineElements = wrapper.findAll('.console-line').map((node) => node.element)
      const requestsBefore = feed.requests.length

      boardStore.state.selectedIssue = 'ISSUE-2'
      boardStore.state.boardId = 'board-2'
      await nextTick()

      expect(wrapper.find('.console-output').element).toBe(outputElement)
      expect(wrapper.findAll('.console-line').map((node) => node.element)).toEqual(lineElements)
      expect(outputElement.scrollTop).toBe(40)
      expect(feed.requests).toHaveLength(requestsBefore)
    } finally {
      consoleStore.stop()
      wrapper.unmount()
    }
  })
})

describe('ConsoleOutput', () => {
  it('filters lines by the selected actor while the store keeps every message', async () => {
    appendMessages()
    const wrapper = mount(ConsoleOutput, { attachTo: document.body })
    await nextTick()

    expect(wrapper.findAll('.console-line')).toHaveLength(3)

    await wrapper.find('.console-filter').setValue('Vivy')
    await nextTick()

    const actors = wrapper.findAll('.console-actor').map((node) => node.text())
    expect(actors).toEqual(['Vivy', 'Vivy'])
    expect(wrapper.findAll('.console-text').map((node) => node.text())).toEqual([
      'Linha da Vivy.',
      'Segunda linha da Vivy.',
    ])
    expect(consoleStore.state.messages).toHaveLength(3)
    wrapper.unmount()
  })

  it('exposes the log as an aria live region', async () => {
    const wrapper = mount(ConsoleOutput, { attachTo: document.body })
    await nextTick()

    const log = wrapper.find('.console-output')
    expect(log.attributes('role')).toBe('log')
    expect(log.attributes('aria-live')).toBe('polite')
    wrapper.unmount()
  })

  it('shows the jump pill when unpinned with unread and clears unread on click', async () => {
    const wrapper = mount(ConsoleOutput, { attachTo: document.body })
    const scroller = wrapper.find('.console-output').element
    Object.defineProperty(scroller, 'scrollHeight', { configurable: true, value: 1000 })
    Object.defineProperty(scroller, 'clientHeight', { configurable: true, value: 200 })
    await nextTick()
    await nextTick()
    scroller.scrollTop = 0

    await wrapper.find('.console-output').trigger('scroll')
    await nextTick()

    expect(wrapper.find('.console-jump').exists()).toBe(false)

    appendMessages()
    await settle()

    const jump = wrapper.find('.console-jump')
    expect(jump.exists()).toBe(true)
    expect(jump.text()).toBe('3 new')
    expect(consoleStore.state.unread).toBe(3)

    await jump.trigger('click')

    expect(consoleStore.state.unread).toBe(0)
    await nextTick()
    expect(wrapper.find('.console-jump').exists()).toBe(false)
    wrapper.unmount()
  })
})

describe('ConsoleInput', () => {
  it('labels the command bar in English', async () => {
    const wrapper = mount(ConsoleInput)
    await nextTick()

    expect(wrapper.find('form.console-input').attributes('aria-label')).toBe('Console input')
    expect(wrapper.find('.console-input-field').attributes('placeholder')).toBe('Type a command… (/help)')
    expect(wrapper.find('.console-input-send').text()).toBe('Send')
    wrapper.unmount()
  })
})

describe('console module reload', () => {
  it('starts empty and fetches the initial feed after a module reload', async () => {
    queueFeed({ comments: [feedComment('old', 'Vivy', 'antiga')], cursor: '1' })
    await consoleStore.pollOnce()
    expect(consoleStore.state.messages).toHaveLength(1)

    vi.resetModules()
    const freshSession = (await import('../src/store/session.js')).session
    const freshConsole = (await import('../src/store/console.js')).consoleStore
    client.tokenValue = 't'
    await freshSession.load()
    queueFeed({ comments: [feedComment('new', 'David', 'nova')], cursor: '1' })
    await freshConsole.pollOnce()

    expect(freshConsole.state.messages.map((message) => message.text)).toEqual(['nova'])
    expect(freshConsole.state.cursor).toBe('1')
    expect(freshConsole.state.unread).toBe(1)
  })
})
