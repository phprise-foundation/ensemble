import { createParentBackend } from '../../tests/support/parent-backend.js'

const stamp = Date.now()
const created = []

function createIssueType(workflowId, name, level) {
  return cy
    .wsRequest('POST', `/workflows/${workflowId}/issue-types`, { name, level })
    .then((response) => {
      expect(response.status, JSON.stringify(response.body)).to.eq(201)
      return response.body.issueType.id
    })
}

function createIssue(payload) {
  return cy.wsRequest('POST', '/issues', payload).then((response) => {
    expect(response.status, JSON.stringify(response.body)).to.eq(201)
    created.push(response.body.issue.key)
    return response.body.issue
  })
}

describe('seletor de pai e hierarquia viva', () => {
  let workflowId
  let epicType
  let featureType
  let taskType
  let epicParent
  let epicReplacement
  let archivedEpic
  let current
  let child
  let sibling
  let backend

  before(() => {
    cy.viewport(1400, 900)
    cy.wsSnapshot().then((snapshot) => {
      workflowId = snapshot.workflows[0].id
      taskType = snapshot.issueTypes.find((type) => type.level === 1)
    })
    cy.then(() => createIssueType(workflowId, `Epic ${stamp}`, 0)).then((id) => {
      epicType = id
    })
    cy.then(() => createIssueType(workflowId, `Feature ${stamp}`, 2)).then((id) => {
      featureType = id
    })
    cy.then(() => createIssue({ issueTypeId: epicType, summary: `Epic parent ${stamp}` })).then((issue) => {
      epicParent = issue.key
    })
    cy.then(() => createIssue({ issueTypeId: epicType, summary: `Epic replacement ${stamp}` })).then((issue) => {
      epicReplacement = issue.key
    })
    cy.then(() => createIssue({ issueTypeId: epicType, summary: `Epic archived ${stamp}` })).then((issue) => {
      archivedEpic = issue.key
      return cy.wsRequest('POST', `/issues/${archivedEpic}/archive`)
    })
    cy.then(() =>
      createIssue({
        issueTypeId: taskType.id,
        summary: `Hierarchy task ${stamp}`,
        parentKey: epicParent,
      }),
    ).then((issue) => {
      current = issue.key
    })
    cy.then(() =>
      createIssue({
        issueTypeId: featureType,
        summary: `Hierarchy child ${stamp}`,
        parentKey: current,
      }),
    ).then((issue) => {
      child = issue.key
    })
    cy.then(() =>
      createIssue({
        issueTypeId: taskType.id,
        summary: `Hierarchy sibling ${stamp}`,
        parentKey: epicParent,
      }),
    ).then((issue) => {
      sibling = issue.key
    })
    cy.then(() => {
      cy.wsSnapshot().then((snapshot) => {
        backend = createParentBackend({ issues: snapshot.issues, issueTypes: snapshot.issueTypes })
      })
    })
    cy.then(() => {
      cy.intercept('PATCH', `**/api/workspaces/*/issues/${current}`, (request) => {
        const body = typeof request.body === 'string' ? JSON.parse(request.body) : request.body
        const result = backend.reparent(current, body.parentKey ?? null)
        request.reply({ statusCode: result.statusCode, body: result.body })
      }).as('reparent')
      cy.intercept('GET', `**/api/workspaces/*/issues/${current}/events`, (request) => {
        request.reply({
          statusCode: 200,
          body: { events: backend.eventsFor(current) },
        })
      }).as('events')
    })
  })

  after(() => {
    for (const key of created) {
      cy.wsRequest('POST', `/issues/${key}/archive`, undefined, { failOnStatusCode: false })
    }
  })

  it('filtra pais, troca, destaca para a raiz e atualiza breadcrumb, filhos e histórico sem recarregar a página', () => {
    cy.visitApp('/')
    cy.get('.column', { timeout: 10000 }).should('have.length.at.least', 1)
    cy.contains('.card', `Hierarchy task ${stamp}`).click()

    cy.get('.panel-hierarchy').should('be.visible')
    cy.get('.hierarchy-breadcrumb').should('contain', `Epic parent ${stamp}`)
    cy.get('.hierarchy-breadcrumb').should('contain', `Hierarchy task ${stamp}`)
    cy.get('.hierarchy-child-list').should('contain', `Hierarchy child ${stamp}`)

    cy.get('.hierarchy-parent option').then(($options) => {
      const values = [...$options].map((option) => option.value)
      expect(values, JSON.stringify(values)).to.include(epicParent)
      expect(values, JSON.stringify(values)).to.include(epicReplacement)
      expect(values, JSON.stringify(values)).not.to.include(archivedEpic)
      expect(values, JSON.stringify(values)).not.to.include(child)
      expect(values, JSON.stringify(values)).not.to.include(sibling)
      expect(values, JSON.stringify(values)).not.to.include(current)
    })

    cy.get('.hierarchy-parent').select(epicReplacement)
    cy.wait('@reparent').its('request.body.parentKey').should('eq', epicReplacement)
    cy.get('.hierarchy-breadcrumb').should('contain', `Epic replacement ${stamp}`)
    cy.get('.hierarchy-breadcrumb').should('not.contain', `Epic parent ${stamp}`)
    cy.get('.hierarchy-child-list').should('contain', `Hierarchy child ${stamp}`)
    cy.get('.toast.success').should('contain', 'Parent updated.')

    cy.contains('#issue-tab-history', 'History').click()
    cy.wait('@events')
    cy.get('#issue-panel-history').should('contain', `Parent ${epicParent} -> ${epicReplacement}`)

    cy.get('.hierarchy-parent').select('')
    cy.wait('@reparent').its('request.body.parentKey').should('be.null')
    cy.get('.hierarchy-breadcrumb').should('not.contain', `Epic replacement ${stamp}`)
    cy.get('.hierarchy-breadcrumb').should('contain', `Hierarchy task ${stamp}`)
    cy.get('#issue-panel-history').should('contain', `Parent ${epicReplacement} -> Root`)
  })
})
