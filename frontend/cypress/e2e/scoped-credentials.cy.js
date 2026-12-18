const collectErrors = (win, errors) => {
  win.addEventListener('error', (event) => errors.push(`error: ${event.message}`))
  win.addEventListener('unhandledrejection', (event) =>
    errors.push(`unhandledrejection: ${event.reason}`),
  )
}

const unique = (prefix) => `${prefix} ${Date.now()}`

function createIssue(summary) {
  return cy.wsSnapshot().then((snapshot) =>
    cy
      .wsRequest('POST', '/issues', { issueTypeId: snapshot.issueTypes[0].id, summary })
      .then((response) => response.body.issue.key),
  )
}

function exerciseIssueCredentials(key, valueSeed) {
  const name = unique('Issue token')
  const original = `${valueSeed}-original`
  const rotated = `${valueSeed}-rotated`
  const base = `**/api/workspaces/*/issues/${key}/credentials`
  const section = '[data-issue-credentials]'
  cy.intercept('POST', base).as('createCredential')
  cy.intercept('PATCH', `${base}/*`).as('rotateCredential')
  cy.intercept('DELETE', `${base}/*`).as('deleteCredential')

  cy.get(section).should('be.visible')
  cy.get(section).should('not.contain', original)
  cy.get(section).should('not.contain', rotated)
  cy.get(`${section} input[type="password"]`).should('exist')
  cy.get(section).invoke('text').then((text) => expect(text.toLowerCase()).not.to.contain('reveal'))

  cy.get(`${section} .credential-create input[type="text"]`).type(name)
  cy.get(`${section} .credential-create input[type="password"]`).type(original)
  cy.get(`${section} .credential-create button[type="submit"]`).click()
  cy.wait('@createCredential').then((call) => {
    expect(call.request.body).to.deep.equal({ name, value: original })
  })
  cy.get(`${section} .credential-create input[type="password"]`).should('have.value', '')
  cy.contains(`${section} .credential-row`, name).should('exist')
  cy.contains(original).should('not.exist')

  cy.contains(`${section} .credential-row`, name).find('button[aria-label="Rotate"]').click()
  cy.get(`${section} .credential-rotate input[type="password"]`).type(rotated)
  cy.get(`${section} .credential-rotate button[type="submit"]`).click()
  cy.wait('@rotateCredential').then((call) => {
    expect(call.request.body).to.deep.equal({ value: rotated })
  })
  cy.contains(rotated).should('not.exist')

  cy.contains(`${section} .credential-row`, name).find('button[aria-label="Delete"]').click()
  cy.get('.dialog-confirm').click()
  cy.wait('@deleteCredential')
  cy.contains(`${section} .credential-row`, name).should('not.exist')
}

describe('scoped credentials surfaces', () => {
  let errors

  beforeEach(() => {
    errors = []
    cy.on('window:before:load', (win) => collectErrors(win, errors))
    cy.viewport(1400, 900)
  })

  it('creates a source with source-scoped credentials atomically and rotates/deletes inline', () => {
    const name = unique('E2E source credentials')
    const credentialName = unique('Source token')
    const original = 'e2e-source-original-value'
    const rotated = 'e2e-source-rotated-value'
    let repositoryId = null

    cy.intercept('GET', '**/api/workspaces/*/secrets').as('loadSecrets')
    cy.intercept('POST', '**/api/workspaces/*/repositories').as('createRepository')
    cy.intercept('GET', '**/api/workspaces/*/repositories/*/credentials').as('loadSourceCredentials')
    cy.intercept('PATCH', '**/api/workspaces/*/repositories/*/credentials/*').as('rotateSourceCredential')
    cy.intercept('DELETE', '**/api/workspaces/*/repositories/*/credentials/*').as('deleteSourceCredential')

    cy.visitApp('/')
    cy.get('button[title="New source"]').click({ force: true })
    cy.get('.modal-card').should('be.visible')
    cy.get('.modal-body label').filter((_, element) => element.querySelector('span')?.textContent.trim() === 'Name').find('input').type(name)
    cy.get('.modal-body label').filter((_, element) => element.querySelector('span')?.textContent.trim() === 'HTTPS URL').find('input').type('https://github.com/example/e2e-source-credentials.git')
    cy.get('[data-credential-draft]').find('input[type="text"]').type(credentialName)
    cy.get('[data-credential-draft]').find('input[type="password"]').type(original)
    cy.get('.modal-footer').contains('button', 'Save').click()
    cy.wait('@createRepository').then((call) => {
      expect(call.response.statusCode, JSON.stringify(call.response.body)).to.eq(201)
      expect(call.request.body.credentials).to.deep.equal([{ name: credentialName, value: original }])
      repositoryId = call.response.body.repository.id
    })
    cy.get('.modal-card').should('not.exist')
    cy.contains(original).should('not.exist')

    cy.contains('.nav-entry', name).find('button[title="Edit source"]').click({ force: true })
    cy.wait('@loadSourceCredentials')
    cy.get('.source-credentials .credential-row').should('contain', credentialName).and('contain', `Source · ${repositoryId}`)
    cy.get('.source-credentials').should('not.contain', original)
    cy.get('.source-credentials').invoke('text').then((text) => expect(text.toLowerCase()).not.to.contain('reveal'))

    cy.contains('.source-credentials .credential-row', credentialName).find('button[aria-label="Rotate"]').click()
    cy.get('.source-credentials .credential-rotate input[type="password"]').type(rotated)
    cy.get('.source-credentials .credential-rotate button[type="submit"]').click()
    cy.wait('@rotateSourceCredential').then((call) => {
      expect(call.request.body).to.deep.equal({ value: rotated })
    })
    cy.contains(rotated).should('not.exist')

    cy.contains('.source-credentials .credential-row', credentialName).find('button[aria-label="Delete"]').click()
    cy.get('.dialog-confirm').click()
    cy.wait('@deleteSourceCredential')
    cy.contains('.source-credentials .credential-row', credentialName).should('not.exist')

    cy.then(() => expect(errors, `runtime errors:\n${errors.join('\n')}`).to.deep.equal([]))
  })

  it('manages issue credentials inline on the dedicated issue page', () => {
    createIssue(unique('Issue credentials page')).then((key) => {
      cy.visitApp(`/#/issues/${key}`)
      cy.get('.issue-panel.standalone').should('be.visible')
      exerciseIssueCredentials(key, 'e2e-issue-page')
      cy.then(() => expect(errors, `runtime errors:\n${errors.join('\n')}`).to.deep.equal([]))
    })
  })

  it('manages issue credentials inline on the board slide-over', () => {
    const summary = unique('Issue credentials panel')
    createIssue(summary).then((key) => {
      cy.visitApp('/')
      cy.contains('.card-summary', summary).click()
      cy.get('.issue-panel').should('be.visible').and('not.have.class', 'standalone')
      exerciseIssueCredentials(key, 'e2e-board-panel')
      cy.then(() => expect(errors, `runtime errors:\n${errors.join('\n')}`).to.deep.equal([]))
    })
  })
})
