const keyOf = (issue) => issue?.key ?? issue?.id ?? null

function indexByKey(issues) {
  return new Map((issues ?? []).map((issue) => [keyOf(issue), issue]))
}

function isArchived(issue) {
  return Boolean(issue?.archived || issue?.archivedAt)
}

function levelOf(issue, typeLevel) {
  return issue ? typeLevel(issue.issueTypeId) : null
}

function sameWorkspace(left, right) {
  return left.workspaceId === right.workspaceId
}

export function ancestorChain(issues, issue) {
  const byKey = indexByKey(issues)
  const chain = []
  const visited = new Set()
  let current = issue ?? null
  while (current && !visited.has(keyOf(current))) {
    visited.add(keyOf(current))
    chain.unshift(current)
    current = current.parentKey ? byKey.get(current.parentKey) ?? null : null
  }
  return chain
}

export function childrenOf(issues, issue) {
  if (!issue) {
    return []
  }
  return (issues ?? [])
    .filter((candidate) => !isArchived(candidate) && candidate.parentKey === keyOf(issue))
    .slice()
    .sort((left, right) => String(keyOf(left)).localeCompare(String(keyOf(right))))
}

export function descendantKeys(issues, issue) {
  if (!issue) {
    return new Set()
  }
  const visited = new Set([keyOf(issue)])
  const pending = [keyOf(issue)]
  while (pending.length > 0) {
    const parent = pending.shift()
    for (const candidate of issues ?? []) {
      const key = keyOf(candidate)
      if (candidate.parentKey === parent && !visited.has(key)) {
        visited.add(key)
        pending.push(key)
      }
    }
  }
  visited.delete(keyOf(issue))
  return visited
}

export function parentCandidates(issues, issue, typeLevel) {
  const ownLevel = levelOf(issue, typeLevel)
  if (!issue || ownLevel === null || ownLevel <= 0) {
    return []
  }
  const descendants = descendantKeys(issues, issue)
  return (issues ?? [])
    .filter((candidate) => {
      if (keyOf(candidate) === keyOf(issue) || descendants.has(keyOf(candidate))) {
        return false
      }
      if (isArchived(candidate) || !sameWorkspace(issue, candidate)) {
        return false
      }
      return levelOf(candidate, typeLevel) === ownLevel - 1
    })
    .slice()
    .sort((left, right) => String(keyOf(left)).localeCompare(String(keyOf(right))))
}
