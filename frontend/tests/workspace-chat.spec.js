import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import { nextTick } from 'vue'
import ChatPanel from '../src/components/ChatPanel.vue'
import ChatFeed from '../src/components/ChatFeed.vue'
import { session } from '../src/store/session.js'
import { workspaceChat } from '../src/store/workspaceChat.js'

const client = vi.hoisted(() => ({ request: vi.fn() }))

vi.mock('../src/api/client.js', () => ({
  request: (...args) => client.request(...args),
  token: () => localStorage.getItem('ensemble.token'),
  setToken: (value) => (value ? localStorage.setItem('ensemble.token', value) : localStorage.removeItem('ensemble.token')),
}))

const wrappers = []

function mountPanel() {
  const wrapper = mount(ChatPanel, { attachTo: document.body })
  wrappers.push(wrapper)
  return wrapper
}

function deferred() {
  let resolve
  let reject
  const promise = new Promise((res, rej) => {
    resolve = res
    reject = rej
  })
  return { promise, resolve, reject }
}

function message(number, overrides = {}) {
  return {
    id: `m${number}`,
    author: `Autor ${number}`,
    body: `Mensagem ${number}`,
    createdAt: new Date(Date.UTC(2026, 11, 26, 12, number, 0)).toISOString(),
    ...overrides,
  }
}

function authReply() {
  return async (method, path) => {
    if (path === '/api/auth/login') {
      return { token: 'token-chat', user: { login: 'ken', displayName: 'Ken' } }
    }
    if (path === '/api/workspaces') {
      return { workspaces: [{ id: 'ws1', name: 'Workspace 1' }, { id: 'ws2', name: 'Workspace 2' }] }
    }
    throw new Error(`unexpected ${method} ${path}`)
  }
}

async function signIn(chatHandler = authReply()) {
  client.request.mockImplementation(chatHandler)
  await session.signIn('ken', 'senha')
}

beforeEach(async () => {
  localStorage.clear()
  client.request.mockReset()
  const base = authReply()
  client.request.mockImplementation(async (method, path) => {
    if (path === '/api/auth/login' || path === '/api/workspaces') {
      return base(method, path)
    }
    throw new Error(`unexpected ${method} ${path}`)
  })
  await session.signIn('ken', 'senha')
  client.request.mockReset()
})

afterEach(async () => {
  while (wrappers.length > 0) {
    wrappers.pop().unmount()
  }
  localStorage.clear()
  await session.signOut()
  client.request.mockReset()
  workspaceChat.reset()
})

describe('Chat store e painel', () => {
  it('não carrega nem grava sem sessão ou workspace', async () => {
    localStorage.clear()
    await session.signOut()
    client.request.mockReset()
    client.request.mockImplementation(authReply())

    mountPanel()
    await flushPromises()

    expect(client.request).not.toHaveBeenCalled()
    expect(workspaceChat.state.messages).toEqual([])
  })

  it('mostra estado vazio com composer habilitado', async () => {
    await signIn(async (method, path) => {
      if (path === '/api/workspaces/ws1/chat/messages') {
        return { messages: [], hasOlder: false, olderCursor: null }
      }
      return authReply()(method, path)
    })

    const wrapper = mountPanel()
    await flushPromises()

    expect(wrapper.find('[data-testid="chat-empty"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="chat-empty"]').text()).toMatch(/nenhuma mensagem/i)
    expect(wrapper.find('[data-testid="chat-input"]').attributes('disabled')).toBeUndefined()
    expect(wrapper.find('[data-testid="chat-send"]').attributes('disabled')).toBeUndefined()
    expect(wrapper.find('[data-testid="chat-older"]').exists()).toBe(false)
  })

  it('renderiza até 20 mensagens em ordem cronológica sem controle de anteriores', async () => {
    const messages = [message(3), message(1), message(2)]
    await signIn(async (method, path) => {
      if (path === '/api/workspaces/ws1/chat/messages') {
        return { messages, hasOlder: false, olderCursor: null }
      }
      return authReply()(method, path)
    })

    const wrapper = mountPanel()
    await flushPromises()

    const ids = wrapper.findAll('[data-testid="chat-message"]').map((item) => item.attributes('data-message-id'))
    expect(ids).toEqual(['m1', 'm2', 'm3'])
    expect(wrapper.find('[data-testid="chat-older"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="chat-author"]').text()).toBe('Autor 1')
    expect(wrapper.find('time').attributes('datetime')).toBe(messages[1].createdAt)
  })

  it('carrega anteriores acima, deduplica e esconde o controle no fim', async () => {
    const initial = Array.from({ length: 20 }, (_, index) => message(index + 6))
    const older = [message(1), message(2), message(3), message(4), message(5), message(6)]
    const calls = []
    await signIn(async (method, path) => {
      calls.push({ method, path })
      if (method === 'GET' && path === '/api/workspaces/ws1/chat/messages') {
        return { messages: initial, hasOlder: true, olderCursor: 'cursor-m6' }
      }
      if (method === 'GET' && path === '/api/workspaces/ws1/chat/messages?before=cursor-m6') {
        return { messages: older, hasOlder: false, olderCursor: null }
      }
      return authReply()(method, path)
    })

    const wrapper = mountPanel()
    await flushPromises()
    expect(wrapper.find('[data-testid="chat-older"]').exists()).toBe(true)

    await wrapper.find('[data-testid="chat-older"]').trigger('click')
    await flushPromises()

    const ids = wrapper.findAll('[data-testid="chat-message"]').map((item) => item.attributes('data-message-id'))
    expect(ids).toEqual(Array.from({ length: 25 }, (_, index) => `m${index + 1}`))
    expect(new Set(ids).size).toBe(25)
    expect(wrapper.find('[data-testid="chat-older"]').exists()).toBe(false)
    expect(calls.at(-1).path).toBe('/api/workspaces/ws1/chat/messages?before=cursor-m6')
  })

  it('troca de workspace limpa imediatamente e ignora respostas em voo da workspace anterior', async () => {
    const first = deferred()
    const second = deferred()
    const paths = []
    await signIn(async (method, path) => {
      if (method === 'GET' && path === '/api/workspaces/ws1/chat/messages') {
        paths.push(path)
        return first.promise
      }
      if (method === 'GET' && path === '/api/workspaces/ws2/chat/messages') {
        paths.push(path)
        return second.promise
      }
      return authReply()(method, path)
    })

    const wrapper = mountPanel()
    await flushPromises()
    expect(paths).toEqual(['/api/workspaces/ws1/chat/messages'])

    await session.switchWorkspace('ws2')
    expect(workspaceChat.state.messages).toEqual([])
    expect(workspaceChat.state.hasOlder).toBe(false)
    expect(workspaceChat.state.olderCursor).toBe(null)
    expect(workspaceChat.state.error).toBe(false)
    expect(paths).toEqual(['/api/workspaces/ws1/chat/messages', '/api/workspaces/ws2/chat/messages'])

    first.resolve({ messages: [message(1)], hasOlder: true, olderCursor: 'c1' })
    await flushPromises()
    expect(workspaceChat.state.messages).toEqual([])
    expect(wrapper.findAll('[data-testid="chat-message"]')).toHaveLength(0)

    second.resolve({ messages: [message(2)], hasOlder: false, olderCursor: null })
    await flushPromises()
    const ids = wrapper.findAll('[data-testid="chat-message"]').map((item) => item.attributes('data-message-id'))
    expect(ids).toEqual(['m2'])
  })

  it.each([
    ['401', 401],
    ['403', 403],
    ['404', 404],
    ['500', 500],
  ])('oculta feed, composer e anteriores em erro %s com aviso genérico', async (_label, status) => {
    await signIn(async (method, path) => {
      if (path === '/api/workspaces/ws1/chat/messages') {
        const error = new Error(`${status}`)
        error.status = status
        throw error
      }
      return authReply()(method, path)
    })

    const wrapper = mountPanel()
    await flushPromises()

    const alert = wrapper.find('[role="alert"]')
    expect(alert.exists()).toBe(true)
    expect(alert.text()).toMatch(/não foi possível acessar o chat/i)
    expect(wrapper.find('[data-testid="chat-feed"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="chat-composer"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="chat-older"]').exists()).toBe(false)
    expect(wrapper.find('form').exists()).toBe(false)
  })
})

describe('Chat composer e envios', () => {
  function setupSend(handler) {
    return signIn(async (method, path, payload) => {
      if (method === 'GET' && path === '/api/workspaces/ws1/chat/messages') {
        return { messages: [], hasOlder: false, olderCursor: null }
      }
      if (method === 'POST' && path === '/api/workspaces/ws1/chat/messages') {
        return handler(payload.body)
      }
      return authReply()(method, path)
    })
  }

  it.each(['', '   ', '\t\n\u00a0\u2003\u3000', 'x'.repeat(1024)])(
    'rejeita %j com aviso acessível, sem POST e preserva o texto',
    async (value) => {
      const posts = []
      await setupSend(async (body) => {
        posts.push(body)
        return { message: message(99, { body }) }
      })

      const wrapper = mountPanel()
      await flushPromises()
      const input = wrapper.find('[data-testid="chat-input"]')
      await input.setValue(value)
      await wrapper.find('form').trigger('submit')
      await nextTick()

      expect(wrapper.find('[role="alert"]').exists()).toBe(true)
      expect(posts).toEqual([])
      expect(input.element.value).toBe(value)
      expect(input.attributes('disabled')).toBeUndefined()
      expect(wrapper.findAll('[data-testid="chat-message"]')).toHaveLength(0)
    },
  )

  it('aceita 1023 pontos de código com acentos, emoji e quebras de linha e limpa após aceite', async () => {
    const posts = []
    await setupSend(async (body) => {
      posts.push(body)
      return { message: message(77, { body }) }
    })
    const text = Array.from('é😀\n'.repeat(400)).slice(0, 1023).join('')
    expect(Array.from(text)).toHaveLength(1023)

    const wrapper = mountPanel()
    await flushPromises()
    await wrapper.find('[data-testid="chat-input"]').setValue(text)
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(posts).toEqual([text])
    expect(wrapper.find('[data-testid="chat-input"]').element.value).toBe('')
    expect(wrapper.findAll('[data-testid="chat-message"]')).toHaveLength(1)
  })

  it('enfileira envios seguidos em ordem e só limpa o texto após o aceite', async () => {
    const pending = []
    const posts = []
    await setupSend(async (body) => {
      posts.push(body)
      const task = deferred()
      pending.push({ body, task })
      return task.promise
    })

    const wrapper = mountPanel()
    await flushPromises()
    const input = wrapper.find('[data-testid="chat-input"]')
    const form = wrapper.find('form')

    await input.setValue('primeira')
    await form.trigger('submit')
    expect(posts).toEqual(['primeira'])
    expect(input.element.value).toBe('primeira')

    await input.setValue('segunda')
    await form.trigger('submit')
    expect(posts).toEqual(['primeira'])
    expect(input.element.value).toBe('segunda')

    pending[0].task.resolve({ message: message(1, { body: 'primeira' }) })
    await flushPromises()
    expect(posts).toEqual(['primeira', 'segunda'])
    expect(input.element.value).toBe('segunda')
    expect(wrapper.findAll('[data-testid="chat-message"]').map((item) => item.attributes('data-message-id'))).toEqual(['m1'])

    pending[1].task.resolve({ message: message(2, { body: 'segunda' }) })
    await flushPromises()
    expect(input.element.value).toBe('')
    expect(wrapper.findAll('[data-testid="chat-message"]').map((item) => item.attributes('data-message-id'))).toEqual(['m1', 'm2'])
  })

  it('mantém mensagens iguais separadas como distintas', async () => {
    let count = 0
    await setupSend(async (body) => {
      count += 1
      return { message: message(count, { body }) }
    })

    const wrapper = mountPanel()
    await flushPromises()
    const input = wrapper.find('[data-testid="chat-input"]')
    const form = wrapper.find('form')

    await input.setValue('igual')
    await form.trigger('submit')
    await flushPromises()
    await input.setValue('igual')
    await form.trigger('submit')
    await flushPromises()

    expect(wrapper.findAll('[data-testid="chat-message"]')).toHaveLength(2)
    expect(wrapper.findAll('[data-testid="chat-message"]').map((item) => item.attributes('data-message-id'))).toEqual(['m1', 'm2'])
  })

  it('preserva a ordem de aceitação mesmo com horários iguais', async () => {
    const sameTime = '2026-12-26T12:00:00.000Z'
    let count = 0
    await setupSend(async (body) => {
      count += 1
      return { message: message(count, { body, createdAt: sameTime }) }
    })

    const wrapper = mountPanel()
    await flushPromises()
    const input = wrapper.find('[data-testid="chat-input"]')
    const form = wrapper.find('form')

    await input.setValue('primeira')
    await form.trigger('submit')
    await flushPromises()
    await input.setValue('segunda')
    await form.trigger('submit')
    await flushPromises()

    expect(wrapper.findAll('[data-testid="chat-message"]').map((item) => item.attributes('data-message-id'))).toEqual(['m1', 'm2'])
  })

  it('em erro 422/5xx mostra aviso, preserva texto e não duplica', async () => {
    await setupSend(async () => {
      const error = new Error('falha')
      error.status = 500
      throw error
    })

    const wrapper = mountPanel()
    await flushPromises()
    const input = wrapper.find('[data-testid="chat-input"]')
    await input.setValue('não enviar')
    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.find('[role="alert"]').text()).toMatch(/não foi possível enviar/i)
    expect(wrapper.findAll('[data-testid="chat-message"]')).toHaveLength(0)
    expect(input.element.value).toBe('não enviar')
    expect(input.attributes('disabled')).toBeUndefined()
  })
})

describe('Chat feed, horário e Markdown', () => {
  it('formata horário local com time datetime e autor snapshot', () => {
    const createdAt = '2026-12-26T15:30:00.000Z'
    const wrapper = mount(ChatFeed, {
      props: { messages: [{ id: 'm1', author: 'Vivy', body: 'Olá', createdAt }] },
    })
    const time = wrapper.find('time')
    expect(time.attributes('datetime')).toBe(createdAt)
    expect(time.text()).toBe(new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short' }).format(new Date(createdAt)))
    expect(wrapper.find('[data-testid="chat-author"]').text()).toBe('Vivy')
  })

  it('renderiza Markdown com segurança sem scripts, handlers ou URLs perigosas', () => {
    const body = [
      '# Título',
      '**negrito** *itálico* ~~riscado~~',
      '- item',
      '> citação',
      '`código`',
      '<script>alert(1)</script>',
      '<img src=x onerror="alert(1)">',
      '[js](javascript:alert(1))',
      '[dados](data:text/html,<script>alert(1)</script>)',
      '[site](https://example.com) [email](mailto:ken@example.com) [http](http://example.org)',
    ].join('\n\n')
    const wrapper = mount(ChatFeed, {
      props: { messages: [{ id: 'm1', author: 'Ken', body, createdAt: '2026-12-26T12:00:00.000Z' }] },
    })

    expect(wrapper.find('script').exists()).toBe(false)
    expect(wrapper.find('img').exists()).toBe(false)
    expect(wrapper.find('[onerror]').exists()).toBe(false)
    expect(wrapper.find('h1').text()).toBe('Título')
    expect(wrapper.find('strong').text()).toBe('negrito')
    expect(wrapper.find('em').text()).toBe('itálico')
    expect(wrapper.find('del').text()).toBe('riscado')
    expect(wrapper.find('ul li').text()).toBe('item')
    expect(wrapper.find('blockquote').text()).toContain('citação')
    expect(wrapper.find('code').text()).toBe('código')

    const links = wrapper.findAll('a')
    expect(links.map((link) => link.attributes('href'))).toEqual([
      'https://example.com/',
      'mailto:ken@example.com',
      'http://example.org/',
    ])
    for (const link of links) {
      expect(link.attributes('rel')).toBe('noopener noreferrer')
      expect(link.attributes('target')).toBe('_blank')
    }
    expect(wrapper.html()).not.toContain('href="javascript:')
    expect(wrapper.html()).not.toContain('href="data:')
  })
})
