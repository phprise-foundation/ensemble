describe('dedicated issue page', () => {
  let issueKey

  before(() => {
    cy.wsSnapshot().then((snapshot) => {
      issueKey = snapshot.issues.find((issue) => !issue.archivedAt).key
    })
  })

  it('opens an issue straight from a deep link in a new tab', () => {
    cy.visitApp(`/#/issues/${issueKey}`)

    cy.get('.issue-panel').should('be.visible')
    cy.get('.issue-panel .card-id').should('have.text', issueKey)
    cy.get('.issue-panel [aria-label="Close"]').should('not.exist')
    cy.location('hash').should('eq', `#/issues/${issueKey}`)
  })

  it('reloads on the same stable address', () => {
    cy.visitApp(`/#/issues/${issueKey}`)
    cy.get('.issue-panel .card-id').should('have.text', issueKey)

    cy.reload()

    cy.get('.issue-panel .card-id').should('have.text', issueKey)
    cy.location('hash').should('eq', `#/issues/${issueKey}`)
  })

  it('opens the dedicated page when a card id is clicked', () => {
    cy.visitApp('/')
    cy.get('.card .card-id').first().then(($link) => {
      const issueKey = $link.text().trim()
      cy.wrap($link).click()
      cy.location('hash').should('eq', `#/issues/${issueKey}`)
      cy.get('.issue-panel .card-id').should('have.text', issueKey)
    })
  })

  it('opens the dedicated page from a card id with the keyboard', () => {
    cy.visitApp('/')
    cy.get('.card .card-id').first().then(($link) => {
      const issueKey = $link.text().trim()
      cy.wrap($link).focus().type('{enter}')
      cy.location('hash').should('eq', `#/issues/${issueKey}`)
    })
  })

  it('opens the panel from the card body without navigating', () => {
    cy.visitApp('/')
    cy.get('.card .card-summary').first().click()
    cy.get('.issue-panel').should('be.visible')
    cy.location('hash').should('not.contain', '/issues/')
  })

  it('opens the panel from the card keyboard target', () => {
    cy.visitApp('/')
    cy.get('.card .card-open').first().focus().type('{enter}')
    cy.get('.issue-panel').should('be.visible')
    cy.location('hash').should('not.contain', '/issues/')
  })

  it('shows only the not-found state and the way back for an unknown key', () => {
    cy.visitApp('/#/issues/KANB-999999')

    cy.get('[data-issue-missing]').should('be.visible').and('contain', 'Back to board')
    cy.get('.issue-panel').should('not.exist')
    cy.get('.panel-section').should('not.exist')

    cy.contains('[data-issue-missing] button', 'Back to board').click()
    cy.location('hash').should('match', /^#\/boards/)
  })
})
