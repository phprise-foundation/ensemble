const CREDENTIAL_FIELDS = ['id', 'name', 'scopeType', 'scopeId', 'scope', 'createdAt', 'updatedAt']

function normalizeScope(credential) {
  if (credential.scope && typeof credential.scope === 'object') {
    return {
      type: credential.scope.type ?? credential.scopeType ?? '',
      ownerId: credential.scope.ownerId ?? credential.scopeId ?? null,
    }
  }
  return {
    type: typeof credential.scope === 'string' ? credential.scope : credential.scopeType ?? '',
    ownerId: credential.scopeId ?? null,
  }
}

export function normalizeCredential(raw) {
  if (!raw || typeof raw !== 'object') {
    return null
  }
  const scope = normalizeScope(raw)
  const credential = {
    id: raw.id ?? null,
    name: raw.name ?? '',
    scope,
    createdAt: raw.createdAt ?? null,
    updatedAt: raw.updatedAt ?? null,
  }
  for (const field of CREDENTIAL_FIELDS) {
    if (field === 'scope' || field === 'id' || field === 'name' || field === 'createdAt' || field === 'updatedAt') {
      continue
    }
    credential[field] = raw[field] ?? (field === 'scopeType' ? scope.type : scope.ownerId)
  }
  return credential
}

export function normalizeCredentials(list) {
  if (!Array.isArray(list)) {
    return []
  }
  return list.map((entry) => normalizeCredential(entry)).filter(Boolean)
}

export function isWorkspaceCredential(credential) {
  const scope = credential?.scope
  const type = (typeof scope === 'string' ? scope : scope?.type) ?? credential?.scopeType
  return type === undefined || type === null || type === '' || type === 'workspace'
}

export function credentialBelongsToScope(credential, scopeType, scopeOwnerId) {
  const scope = credential?.scope
  const type = (typeof scope === 'string' ? scope : scope?.type) ?? credential?.scopeType
  const owner = (typeof scope === 'object' ? scope?.ownerId : undefined) ?? credential?.scopeId
  if (type && type !== scopeType) {
    return false
  }
  return !owner || !scopeOwnerId || owner === scopeOwnerId
}

export function redactSecretValues(message, values = []) {
  const text = typeof message === 'string' ? message : ''
  return values
    .filter((value) => typeof value === 'string' && value.length > 0)
    .reduce((current, value) => current.split(value).join('••••••'), text)
}

export function credentialErrorMessage(problem, fallbackMessage) {
  const message = typeof problem?.message === 'string' ? problem.message.trim() : ''
  return message || fallbackMessage
}

export function workspaceRole(sessionState) {
  const workspaces = sessionState?.workspaces
  if (!Array.isArray(workspaces)) {
    return undefined
  }
  return workspaces.find((workspace) => workspace.id === sessionState.workspaceId)?.role
}

export function canManageWorkspaceCredentials(sessionState) {
  if (sessionState?.isAdmin) {
    return true
  }
  const role = workspaceRole(sessionState)
  if (role === undefined && Array.isArray(sessionState?.workspaces) && !sessionState.workspaces.length) {
    return Boolean(sessionState?.workspaceId) === false
  }
  return role !== 'member'
}

export function canManageIssueCredentials(sessionState) {
  if (sessionState?.isAdmin) {
    return true
  }
  if (!sessionState?.workspaceId) {
    return false
  }
  const workspaces = sessionState.workspaces
  if (!Array.isArray(workspaces)) {
    return true
  }
  const workspace = workspaces.find((candidate) => candidate.id === sessionState.workspaceId)
  if (!workspace) {
    return false
  }
  return workspace.role === 'owner' || workspace.role === 'member' || workspace.role === undefined
}

export function formatCredentialScope(credential) {
  const scope = credential?.scope
  const type = (typeof scope === 'string' ? scope : scope?.type) ?? credential?.scopeType ?? ''
  const labels = { workspace: 'Workspace', source: 'Source', issue: 'Issue' }
  const owner = (typeof scope === 'object' ? scope?.ownerId : undefined) ?? credential?.scopeId ?? ''
  const label = labels[type] ?? (type || 'Credential')
  return owner ? `${label} · ${owner}` : label
}

export function formatCredentialDate(value) {
  return value ? new Date(value).toLocaleString() : '—'
}
