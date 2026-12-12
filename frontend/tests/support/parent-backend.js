import { descendantKeys } from '../../src/lib/hierarchy.js'

const keyOf = (issue) => issue?.key ?? issue?.id ?? null

function levelOf(issue, issueTypes) {
  return issueTypes.find((type) => type.id === issue.issueTypeId)?.level ?? null
}

function archived(issue) {
  return Boolean(issue?.archived || issue?.archivedAt)
}

function rejection(message) {
  return { statusCode: 422, body: { error: message, field: 'parentKey' } }
}

export function createParentBackend({ issues, issueTypes }) {
  const state = issues.map((issue) => ({ ...issue }))
  const events = new Map()

  function issueByKey(key) {
    return state.find((issue) => keyOf(issue) === key) ?? null
  }

  function record(issue, previous, next) {
    const summary = `${previous ?? 'Root'} -> ${next ?? 'Root'}`
    const entries = events.get(keyOf(issue)) ?? []
    entries.push({
      type: 'parent',
      actor: 'admin',
      summary,
      createdAt: new Date().toISOString(),
    })
    events.set(keyOf(issue), entries)
  }

  function validate(issue, parentKey) {
    if (archived(issue)) {
      return rejection('An archived issue cannot change its parent.')
    }
    if (parentKey === null) {
      return null
    }
    const parent = issueByKey(parentKey)
    if (!parent) {
      return rejection('The parent issue does not exist in this workspace.')
    }
    if (archived(parent)) {
      return rejection('An archived issue cannot be used as a parent.')
    }
    const ownLevel = levelOf(issue, issueTypes)
    if (ownLevel === 0) {
      return rejection('A top-level issue cannot have a parent.')
    }
    if (levelOf(parent, issueTypes) !== ownLevel - 1) {
      return rejection('The parent issue type must be exactly one level above the issue.')
    }
    if (keyOf(parent) === keyOf(issue)) {
      return rejection('An issue cannot be its own parent.')
    }
    if (descendantKeys(state, issue).has(keyOf(parent))) {
      return rejection('The parent cannot be a descendant of the issue.')
    }
    return null
  }

  function reparent(key, parentKey) {
    const issue = issueByKey(key)
    if (!issue) {
      return { statusCode: 404, body: { error: 'Issue not found.' } }
    }
    const failure = validate(issue, parentKey)
    if (failure) {
      return failure
    }
    const previous = issue.parentKey ?? null
    if (previous !== (parentKey ?? null)) {
      issue.parentKey = parentKey ?? null
      record(issue, previous, parentKey ?? null)
    }
    return { statusCode: 200, body: { issue: { ...issue } } }
  }

  function eventsFor(key) {
    return events.get(key) ?? []
  }

  return { reparent, eventsFor }
}
