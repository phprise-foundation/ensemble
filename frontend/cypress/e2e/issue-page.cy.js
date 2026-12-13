describe('dedicated issue page', () => {
  let issueKey

  before(() => {
    cy.wsSnapshot().then((snapshot) => {
      issueKey = snapshot.issues.find((issue) => !issue.archivedAt).key
    })
  })

  const createIssue = (summary) =>
    cy.wsSnapshot().then((snapshot) =>
      cy
        .wsRequest('POST', '/issues', { issueTypeId: snapshot.issueTypes[0].id, summary })
        .then((response) => response.body.issue.key),
    )

  it('opens an issue straight from a deep link in a new tab', () => {
    cy.visitApp(`/#/issues/${issueKey}`)

    cy.get('.issue-panel').should('be.visible')
    cy.get('.issue-panel .card-id').should('have.text', issueKey)
    cy.get('.issue-panel [aria-label="Close"]').should('not.exist')
    cy.get('[data-issue-type]').should('contain', 'Type:')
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

  it('shows the same not-found state when the issue is not accessible', () => {
    cy.intercept('GET', '**/issues/KANB-1', {
      statusCode: 403,
      body: { error: 'Forbidden' },
    }).as('deniedIssue')

    cy.visitApp('/#/issues/KANB-1')
    cy.wait('@deniedIssue')

    cy.get('[data-issue-missing]').should('be.visible').and('contain', 'Back to board')
    cy.get('.issue-panel').should('not.exist')
  })

  it('opens the page from the id link and the panel from the card body', () => {
    cy.visitApp('/')
    cy.get('.card')
      .first()
      .then(($card) => {
        const key = $card.find('.card-id').text().trim()
        cy.wrap($card).find('.card-id').click()
        cy.location('hash').should('eq', `#/issues/${key}`)
        cy.get('.issue-panel').should('have.class', 'standalone')
      })

    cy.visitApp('/')
    cy.get('.card').first().find('.card-summary').click()
    cy.get('.issue-panel').should('be.visible').and('not.have.class', 'standalone')
    cy.get('.issue-panel [aria-label="Close"]').should('exist')
    cy.location('hash').should('match', /^#\/boards/)
  })

  it('archives and restores from the page and reflects it on the board', () => {
    const summary = `Archive from the page ${Date.now()}`

    createIssue(summary).then((key) => {
      cy.visitApp(`/#/issues/${key}`)
      cy.intercept('POST', `**/issues/${key}/archive`).as('archiveIssue')
      cy.get('.panel-archive button').click()
      cy.wait('@archiveIssue')

      cy.get('.panel-archived').should('be.visible')
      cy.get('.panel-archive button').should('have.text', 'Restore issue')

      cy.visitApp('/')
      cy.contains('.card-summary', summary).should('not.exist')

      cy.visitApp(`/#/issues/${key}`)
      cy.get('.panel-archived').should('be.visible')
      cy.intercept('POST', `**/issues/${key}/restore`).as('restoreIssue')
      cy.get('.panel-archive button').click()
      cy.wait('@restoreIssue')

      cy.get('.panel-archived').should('not.exist')
      cy.get('.panel-archive button').should('have.text', 'Archive issue')

      cy.visitApp('/')
      cy.contains('.card-summary', summary).should('exist')
    })
  })

  it('saves a page edit and shows it on the board when going back', () => {
    const summary = `Page edit ${Date.now()}`
    const edited = `${summary} updated`

    createIssue(summary).then((key) => {
      cy.visitApp('/')
      cy.get(`.card[data-issue-id="${key}"] .card-id`).click()
      cy.location('hash').should('eq', `#/issues/${key}`)

      cy.get('.issue-panel [aria-label="Edit summary"]').click()
      cy.get('.issue-panel input[aria-label="Summary"]').clear().type(edited)
      cy.intercept('PATCH', `**/issues/${key}`).as('patchIssue')
      cy.get('.panel-summary-edit').contains('button', 'Save').click()
      cy.wait('@patchIssue').its('response.statusCode').should('eq', 200)
      cy.get('.panel-title').should('have.text', edited)

      cy.go('back')

      cy.get(`.card[data-issue-id="${key}"] .card-summary`).should('have.text', edited)
    })
  })

  it('shows the same merge gate on the page and the panel without ownership', () => {
    const summary = `Merge gate ${Date.now()}`

    createIssue(summary).then((key) => {
      cy.wsRequest('PATCH', `/issues/${key}`, { readyToMerge: true })
        .its('status')
        .should('eq', 200)

      cy.visitApp('/')
      cy.get(`.card[data-issue-id="${key}"] .card-summary`).click()
      cy.get('.panel-ready').should('contain', 'shares the work branch')
      cy.get('.panel-ready button').should('not.exist')
      cy.get('.issue-panel [aria-label="Close"]').click()

      cy.visitApp(`/#/issues/${key}`)
      cy.get('.panel-ready').should('contain', 'shares the work branch')
      cy.get('.panel-ready button').should('not.exist')

      cy.wsRequest('PATCH', `/issues/${key}`, { readyToMerge: false })
    })
  })

  it('hides the merge action when the pull request is not open yet', () => {
    const summary = `Merge without a pull request ${Date.now()}`

    createIssue(summary).then((key) => {
      cy.wsRequest('GET', `/issues/${key}`).then((response) => {
        const detail = response.body
        cy.intercept('GET', `**/issues/${key}`, {
          body: {
            ...detail,
            issue: { ...detail.issue, readyToMerge: true, canMerge: true },
          },
        }).as('issueDetail')

        cy.visitApp(`/#/issues/${key}`)
        cy.wait('@issueDetail')

        cy.get('.panel-ready').should('contain', 'pull request is being opened')
        cy.get('.panel-ready button').should('not.exist')
      })
    })
  })

  it('keeps the release version and the usage panel on the issue page', () => {
    cy.viewport(1280, 900)
    cy.visitApp(`/#/issues/${issueKey}`)

    cy.get('.issue-panel').should('be.visible')
    cy.get('#app-sidebar .sidebar-version').should('be.visible').and('not.be.empty')

    cy.get('.copilot-toggle').click()
    cy.get('#app-copilot').should('be.visible')
    cy.get('#app-copilot .usage-balance').should('exist')

    cy.wsRequest('GET', '/usage').then((response) => {
      if (Number(response.body.bonusRemainingMicros || 0) > 0) {
        cy.get('#app-copilot .usage-caption').then(($captions) => {
          const text = [...$captions].map((caption) => caption.textContent).join(' ')
          expect(text).to.contain('bonus')
        })
      }
    })
  })
})
