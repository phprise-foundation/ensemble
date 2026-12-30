let adminToken
const createdWorkspaces = []

function authorization(token) {
  return { Authorization: `Bearer ${token}` }
}

function createWorkspace(name, prefix) {
  return cy
    .request({
      method: 'POST',
      url: '/api/workspaces',
      headers: authorization(adminToken),
      body: { name, prefix },
    })
    .its('body.workspace.id')
    .then((id) => {
      createdWorkspaces.push(id)
      return id
    })
}

function createUser(login, password, displayName) {
  return cy
    .request({
      method: 'POST',
      url: '/api/users',
      headers: authorization(adminToken),
      body: { login, password, displayName },
    })
    .its('body.user.id')
}

function addMember(workspaceId, login, role = 'member') {
  return cy.request({
    method: 'POST',
    url: `/api/workspaces/${workspaceId}/members`,
    headers: authorization(adminToken),
    body: { login, role },
  })
}

function loginAs(login, password) {
  return cy.request('POST', '/api/auth/login', { login, password }).its('body.token')
}

function openAs(token) {
  cy.on('window:before:load', (win) => {
    win.localStorage.setItem('ensemble.token', token)
  })
  return cy.visitApp('/')
}

function openChat() {
  cy.get('.console-toggle').then(($toggle) => {
    if ($toggle.attr('aria-expanded') === 'false') {
      cy.wrap($toggle).click()
    }
  })
  cy.get('#app-console').should('be.visible')
  cy.get('.console-tab').contains('Chat').click()
  cy.get('[data-testid="chat-panel"]').should('be.visible')
}

function selectWorkspace(workspaceId) {
  cy.then(() => {
    const resolved = typeof workspaceId === 'function' ? workspaceId() : workspaceId
    cy.get('select.workspace-switch').should('be.visible').select(resolved)
  })
}

function seedMessage(workspaceId, token, body) {
  return cy.request({
    method: 'POST',
    url: `/api/workspaces/${workspaceId}/chat/messages`,
    headers: authorization(token),
    body: { body },
  })
}

function seedMessages(workspaceId, token, bodies) {
  return bodies.reduce(
    (chain, body) => chain.then(() => seedMessage(workspaceId, token, body)),
    cy.wrap(null),
  )
}

function setDraft(value) {
  cy.get('[data-testid="chat-input"]').invoke('val', value).trigger('input')
}

function submitDraft() {
  cy.get('[data-testid="chat-send"]').click()
}

function messageBodies() {
  return cy
    .get('[data-testid="chat-message"] .chat-body')
    .then(($bodies) => Array.from($bodies, (element) => element.textContent.trim()))
}

function numberedBodies(prefix, from, to) {
  const result = []
  for (let index = from; index <= to; index += 1) {
    result.push(`${prefix}-${String(index).padStart(2, '0')}`)
  }
  return result
}

describe('chat por workspace', () => {
  before(() => {
    cy.request('POST', '/api/auth/login', { login: 'admin', password: 'admin1234' })
      .its('body.token')
      .then((token) => {
        adminToken = token
      })
  })

  beforeEach(() => {
    cy.viewport(1280, 800)
  })

  afterEach(() => {
    const workspaces = createdWorkspaces.splice(0)
    workspaces.forEach((workspace) => {
      cy.request({
        method: 'DELETE',
        url: `/api/workspaces/${workspace}`,
        headers: authorization(adminToken),
        failOnStatusCode: false,
      })
    })
  })

  it('mostra para outro membro a mensagem enviada com autor e horário após reabrir e recarregar', () => {
    let workspace
    let aliceToken
    let bobToken

    createWorkspace('Chat Kan85 Equipe', 'K85A')
      .then((id) => {
        workspace = id
        return createUser('kan85alice', 'alice12345', 'Alice Kan')
      })
      .then(() => createUser('kan85bob', 'bob1234567', 'Bob Kan'))
      .then(() => addMember(workspace, 'kan85alice'))
      .then(() => addMember(workspace, 'kan85bob'))
      .then(() => loginAs('kan85alice', 'alice12345'))
      .then((token) => {
        aliceToken = token
        return loginAs('kan85bob', 'bob1234567')
      })
      .then((token) => {
        bobToken = token
        openAs(aliceToken)
      })

    openChat()
    cy.get('[data-testid="chat-empty"]').should('be.visible')
    setDraft('olá do alice')
    submitDraft()

    cy.get('[data-testid="chat-message"]').should('have.length', 1)
    cy.get('[data-testid="chat-author"]').should('have.text', 'Alice Kan')
    cy.get('[data-testid="chat-time"]').should(($time) => {
      const iso = $time.attr('datetime')
      expect(Number.isNaN(Date.parse(iso)), iso).to.equal(false)
      expect($time.text().trim()).not.to.equal('')
    })
    messageBodies().should('deep.equal', ['olá do alice'])

    openAs(bobToken)
    openChat()
    cy.get('[data-testid="chat-message"]').should('have.length', 1)
    cy.get('[data-testid="chat-author"]').should('have.text', 'Alice Kan')
    cy.get('[data-testid="chat-time"]').should(($time) => {
      expect(Number.isNaN(Date.parse($time.attr('datetime')))).to.equal(false)
      expect($time.text().trim()).not.to.equal('')
    })
    messageBodies().should('deep.equal', ['olá do alice'])

    cy.reload()
    openChat()
    cy.get('[data-testid="chat-message"]').should('have.length', 1)
    cy.get('[data-testid="chat-author"]').should('have.text', 'Alice Kan')
    messageBodies().should('deep.equal', ['olá do alice'])
  })

  it('alterna workspace com o chat aberto resetando feed e paginação para o selecionado', () => {
    let workspaceA
    let workspaceB

    createWorkspace('Chat Kan85 A', 'K85B')
      .then((id) => {
        workspaceA = id
        return createWorkspace('Chat Kan85 B', 'K85C')
      })
      .then((id) => {
        workspaceB = id
        return seedMessages(workspaceA, adminToken, numberedBodies('A', 1, 22))
      })
      .then(() => seedMessages(workspaceB, adminToken, numberedBodies('B', 1, 2)))
      .then(() => openAs(adminToken))

    selectWorkspace(() => workspaceA)
    openChat()
    cy.get('[data-testid="chat-message"]').should('have.length', 20)
    cy.get('[data-testid="chat-older"]').should('be.visible')
    messageBodies().should('deep.equal', numberedBodies('A', 3, 22))

    cy.get('[data-testid="chat-older"]').click()
    cy.get('[data-testid="chat-message"]').should('have.length', 22)
    cy.get('[data-testid="chat-older"]').should('not.exist')
    messageBodies().should('deep.equal', numberedBodies('A', 1, 22))

    selectWorkspace(() => workspaceB)
    cy.get('[data-testid="chat-message"]').should('have.length', 2)
    cy.get('[data-testid="chat-older"]').should('not.exist')
    cy.get('[data-testid="chat-feed"]').should('not.contain.text', 'A-')
    messageBodies().should('deep.equal', numberedBodies('B', 1, 2))

    selectWorkspace(() => workspaceA)
    cy.get('[data-testid="chat-message"]').should('have.length', 20)
    cy.get('[data-testid="chat-older"]').should('be.visible')
    cy.get('[data-testid="chat-feed"]').should('not.contain.text', 'B-')
    messageBodies().should('deep.equal', numberedBodies('A', 3, 22))
  })

  it('carrega histórico maior que 20 em blocos de 20 sem duplicar nem omitir até o controle sumir', () => {
    let workspace

    createWorkspace('Chat Kan85 Histórico', 'K85D')
      .then((id) => {
        workspace = id
        return seedMessages(workspace, adminToken, numberedBodies('H', 1, 45))
      })
      .then(() => openAs(adminToken))

    selectWorkspace(() => workspace)
    openChat()
    cy.get('[data-testid="chat-message"]').should('have.length', 20)
    cy.get('[data-testid="chat-older"]').should('be.visible')
    messageBodies().should('deep.equal', numberedBodies('H', 26, 45))

    cy.get('[data-testid="chat-older"]').click()
    cy.get('[data-testid="chat-message"]').should('have.length', 40)
    cy.get('[data-testid="chat-older"]').should('be.visible')
    messageBodies().should('deep.equal', numberedBodies('H', 6, 45))

    cy.get('[data-testid="chat-older"]').click()
    cy.get('[data-testid="chat-message"]').should('have.length', 45)
    cy.get('[data-testid="chat-older"]').should('not.exist')
    messageBodies().should('deep.equal', numberedBodies('H', 1, 45))
    cy.get('[data-testid="chat-message"]').then(($messages) => {
      const ids = Array.from($messages, (element) => element.getAttribute('data-message-id'))
      expect(ids).to.have.length(45)
      expect(new Set(ids).size).to.equal(45)
    })
  })

  it('rejeita vazio e acima de 1023 mantendo o composer habilitado e envia seguidos em ordem uma vez cada', () => {
    let workspace

    createWorkspace('Chat Kan85 Envio', 'K85E')
      .then((id) => {
        workspace = id
        return openAs(adminToken)
      })

    selectWorkspace(() => workspace)
    openChat()
    cy.get('[data-testid="chat-empty"]').should('be.visible')

    setDraft('   ')
    submitDraft()
    cy.get('[data-testid="chat-warning"]').should('contain.text', 'Digite uma mensagem')
    cy.get('[data-testid="chat-message"]').should('not.exist')
    cy.get('[data-testid="chat-input"]').should('be.enabled').and('have.value', '   ')
    cy.get('[data-testid="chat-send"]').should('be.enabled')

    const tooLong = 'x'.repeat(1024)
    setDraft(tooLong)
    submitDraft()
    cy.get('[data-testid="chat-warning"]').should('contain.text', '1023')
    cy.get('[data-testid="chat-message"]').should('not.exist')
    cy.get('[data-testid="chat-input"]').should('be.enabled').and('have.value', tooLong)
    cy.get('[data-testid="chat-send"]').should('be.enabled')

    setDraft('primeira')
    submitDraft()
    setDraft('segunda')
    submitDraft()
    setDraft('terceira')
    submitDraft()

    cy.get('[data-testid="chat-message"]').should('have.length', 3)
    messageBodies().should('deep.equal', ['primeira', 'segunda', 'terceira'])
    cy.get('[data-testid="chat-warning"]').should('not.exist')
    cy.get('[data-testid="chat-input"]').should('be.enabled').and('have.value', '')
  })

  it('renderiza Markdown seguro e neutraliza HTML, atributos de evento, script e URLs perigosas', () => {
    let workspace
    const payload = [
      '# Título seguro',
      '',
      '**negrito** e *itálico* e ~~riscado~~ e `código`',
      '',
      '- item um',
      '- item dois',
      '',
      '> citação segura',
      '',
      '```js',
      'const seguro = true',
      '```',
      '',
      '[https](https://example.com) [http](http://example.com) [email](mailto:teste@example.com)',
      '',
      '<script>window.__kan85Xss = true</script>',
      '<img src=x onerror="window.__kan85Xss = true">',
      '<div onclick="window.__kan85Xss = true">html</div>',
      '<iframe src="javascript:window.__kan85Xss=true"></iframe>',
      '[js](javascript:window.__kan85Xss=true) [data](data:text/html,<script>window.__kan85Xss=true</script>)',
    ].join('\n')

    createWorkspace('Chat Kan85 Markdown', 'K85F')
      .then((id) => {
        workspace = id
        return seedMessage(workspace, adminToken, payload)
      })
      .then(() => openAs(adminToken))

    selectWorkspace(() => workspace)
    openChat()
    cy.get('[data-testid="chat-message"]').should('have.length', 1)

    cy.get('.chat-body h1').should('have.text', 'Título seguro')
    cy.get('.chat-body strong').should('have.text', 'negrito')
    cy.get('.chat-body em').should('have.text', 'itálico')
    cy.get('.chat-body del').should('have.text', 'riscado')
    cy.get('.chat-body code').should('contain.text', 'código')
    cy.get('.chat-body ul li').should('have.length', 2)
    cy.get('.chat-body blockquote').should('contain.text', 'citação segura')
    cy.get('.chat-body pre code.language-js').should('contain.text', 'const seguro = true')
    cy.get('.chat-body a').should('have.length', 3)
    cy.get('.chat-body a[href="https://example.com/"]').should('have.length', 1)
    cy.get('.chat-body a[href="http://example.com/"]').should('have.length', 1)
    cy.get('.chat-body a[href="mailto:teste@example.com"]').should('have.length', 1)
    cy.get('.chat-body a').each(($link) => {
      expect($link.attr('href')).to.match(/^(https?:\/\/|mailto:)/)
      expect($link.attr('target')).to.equal('_blank')
      expect($link.attr('rel')).to.equal('noopener noreferrer')
    })

    cy.get('.chat-body script').should('not.exist')
    cy.get('.chat-body img').should('not.exist')
    cy.get('.chat-body iframe').should('not.exist')
    cy.get('.chat-body [onerror]').should('not.exist')
    cy.get('.chat-body [onclick]').should('not.exist')
    cy.get('.chat-body').should('contain.text', '<script>window.__kan85Xss = true</script>')
    cy.window().should('not.have.property', '__kan85Xss')
  })

  it('mostra aviso sem feed nem composer quando o vínculo do workspace é removido', () => {
    let workspace
    let userId
    let carlaToken

    createWorkspace('Chat Kan85 Restrito', 'K85G')
      .then((id) => {
        workspace = id
        return createUser('kan85carla', 'carla12345', 'Carla Kan')
      })
      .then((id) => {
        userId = id
        return addMember(workspace, 'kan85carla')
      })
      .then(() => cy.e2eContext())
      .then((context) => addMember(context.workspaceId, 'kan85carla'))
      .then(() => loginAs('kan85carla', 'carla12345'))
      .then((token) => {
        carlaToken = token
        return openAs(carlaToken)
      })

    cy.e2eContext().then((context) => {
      selectWorkspace(context.workspaceId)
    })
    openChat()
    cy.get('[data-testid="chat-error"]').should('not.exist')

    cy.then(() => {
      cy.request({
        method: 'DELETE',
        url: `/api/workspaces/${workspace}/members/${userId}`,
        headers: authorization(adminToken),
      })
    })

    selectWorkspace(() => workspace)
    cy.get('[data-testid="chat-error"]')
      .should('be.visible')
      .and('contain.text', 'Não foi possível acessar o chat')
    cy.get('[data-testid="chat-feed"]').should('not.exist')
    cy.get('[data-testid="chat-composer"]').should('not.exist')
    cy.get('[data-testid="chat-older"]').should('not.exist')
    cy.get('[data-testid="chat-panel"] form').should('not.exist')
  })
})
