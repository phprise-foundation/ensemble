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

  it('navigates from a parent to a child and back through the hierarchy', () => {
    cy.wsSnapshot().then((snapshot) => {
      const [parent, child] = snapshot.issues
      const type = snapshot.issueTypes.find((entry) => entry.id === parent.issueTypeId)

      cy.intercept('GET', `**/api/workspaces/*/issues/${parent.key}`, {
        body: { issue: parent, parent: null, children: [child], comments: [], history: [] },
      }).as('readParent')
      cy.intercept('GET', `**/api/workspaces/*/issues/${child.key}`, {
        body: { issue: child, parent, children: [], comments: [], history: [] },
      }).as('readChild')

      cy.visitApp(`/#/issues/${parent.key}`)
      cy.wait('@readParent')
      cy.get('.issue-hierarchy').within(() => {
        cy.get('[data-issue-type]').should('have.text', type.name)
        cy.get('.issue-breadcrumb').should('not.exist')
        cy.get('.issue-child').should('have.length', 1).and('contain.text', child.key)
        cy.get('.issue-child').should('contain.text', child.summary)
        cy.get('.issue-child [data-issue-key]').click()
      })

      cy.wait('@readChild')
      cy.location('hash').should('eq', `#/issues/${child.key}`)
      cy.get('.issue-hierarchy .issue-breadcrumb').should('contain.text', parent.key)
      cy.get('.issue-hierarchy .issue-breadcrumb').should('contain.text', child.key)
      cy.get('.issue-hierarchy .issue-children-empty').should('have.text', 'No child issues')
      cy.get('.issue-hierarchy .issue-breadcrumb a[href*="/issues/"]').click()

      cy.wait('@readParent')
      cy.location('hash').should('eq', `#/issues/${parent.key}`)
      cy.get('.issue-hierarchy .issue-child').should('have.length', 1).and('contain.text', child.key)
    })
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
