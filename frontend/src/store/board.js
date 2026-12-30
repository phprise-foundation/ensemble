import { computed, reactive } from 'vue'
import { token, request } from '../api/client.js'
import { normalizeCredential, normalizeCredentials, redactSecretValues } from '../lib/credentials.js'
import { session } from './session.js'

const scoped = (path) => `/api/workspaces/${session.workspaceId}${path}`
const issueOf = (issueId) => state.issues.find((issue) => issue.id === issueId)
const presented = (payload) => normalizeEntity('issues', payload?.issue ?? payload ?? null)
const orderKeyOf = (issue) => issue.rank ?? 0
const statusPositionOf = (issue) => boardStore.status(issue.statusId)?.position ?? 0
let latestRead = 0

const REAL_ROUTES = {
  workspaces: { key: 'workspace', path: () => '/api/workspaces', editPath: (data) => `/api/workspaces/${data.id}` },
  workflows: { key: 'workflow', path: () => 'workflows' },
  boards: { key: 'board', path: () => 'boards' },
  teams: { key: 'team', path: () => 'teams' },
  sources: { key: 'repository', path: () => 'repositories' },
  statuses: { key: 'status', path: (data) => `workflows/${data.workflowId}/statuses`, editPath: (data) => `statuses/${data.id}` },
  transitions: { key: 'transition', path: (data) => `workflows/${data.workflowId}/transitions`, editPath: (data) => `transitions/${data.id}` },
  issueTypes: { key: 'issueType', path: (data) => `workflows/${data.workflowId}/issue-types`, editPath: (data) => `issue-types/${data.id}` },
  fields: { key: 'field', path: (data) => `issue-types/${data.issueTypeId}/fields`, editPath: (data) => `fields/${data.id}` },
  columns: { key: 'column', path: (data) => `boards/${data.boardId}/columns`, editPath: (data) => `columns/${data.id}` },
  roles: { key: 'role', path: (data) => `teams/${data.teamId}/roles`, editPath: (data) => `roles/${data.id}` },
  profiles: { key: 'profile', path: (data) => `teams/${data.teamId}/profiles`, editPath: (data) => `profiles/${data.id}` },
  agents: { key: 'agent', path: (data) => `teams/${data.teamId}/agents`, editPath: (data) => `agents/${data.id}` },
}

const LEGACY_TO_REAL_KEYS = {
  transitions: { from: 'fromStatusId', to: 'toStatusId', type: 'actor' },
}

const REAL_BODY_DROPS = {
  workflows: ['id', 'templateId', 'workspaceId'],
  boards: ['id', 'workspaceId', 'filters', 'columns'],
  teams: ['id', 'workspaceId'],
  sources: ['id', 'workspaceId'],
  workspaces: ['id', 'prefix', 'role', 'createdAt', 'updatedAt'],
  statuses: ['id', 'workflowId'],
  transitions: ['id', 'workflowId', 'typeId'],
  issueTypes: ['id', 'workflowId', 'fields'],
  fields: ['id', 'issueTypeId'],
  columns: ['id', 'boardId'],
  roles: ['id', 'teamId'],
  profiles: ['id', 'teamId'],
  agents: ['id'],
}

const backendPath = (path) => (path.startsWith('/api/') ? path : scoped(`/${path}`))
const ISSUE_DETAIL_FIELDS = ['comments', 'history', 'runs', 'ancestors', 'children']

function sameValue(left, right) {
  if (left === right) return true
  if (left === null || right === null || typeof left !== 'object' || typeof right !== 'object') return false
  return JSON.stringify(left) === JSON.stringify(right)
}

function applyChanges(target, fresh, preserve = []) {
  if (!fresh || typeof fresh !== 'object') return false
  let changed = false
  for (const [key, value] of Object.entries(fresh)) {
    if (key === 'id' || preserve.includes(key)) continue
    if (!sameValue(target[key], value)) {
      target[key] = value
      changed = true
    }
  }
  return changed
}

function mergeCollection(target, key, incoming, preserve = []) {
  const current = Array.isArray(target[key]) ? target[key] : []
  const byId = new Map(current.map((item) => [item.id, item]))
  const next = incoming.map((fresh) => {
    const existing = byId.get(fresh.id)
    if (!existing) return fresh
    applyChanges(existing, fresh, preserve)
    return existing
  })
  const same = current.length === next.length && next.every((item, index) => item === current[index])
  if (!same) {
    current.splice(0, current.length, ...next)
  }
  return !same
}

function replaceIfChanged(target, key, value) {
  if (sameValue(target[key], value)) return false
  target[key] = value
  return true
}

function applySnapshot(snapshot) {
  for (const [key, value] of Object.entries(snapshot)) {
    if (Array.isArray(value)) {
      const incoming = value.map((item) => normalizeEntity(key, item))
      const preserve = key === 'issues' ? ISSUE_DETAIL_FIELDS : []
      mergeCollection(state, key, incoming, preserve)
      continue
    }
    if (key !== 'fields') {
      replaceIfChanged(state, key, value)
    }
  }
  const fields = (state.issueTypes ?? []).flatMap((type) =>
    (type.fields ?? []).map((field) => ({ ...field, issueTypeId: type.id })))
  replaceIfChanged(state, 'fields', fields)
  boardStore.setBoard(state.boardId)
}

const SOURCE_FIELDS = ['id', 'workspaceId', 'name', 'provider', 'url', 'baseBranch', 'secretId', 'createdAt', 'updatedAt']

function normalizeSource(raw) {
  const source = {}
  if (!raw || typeof raw !== 'object') {
    return source
  }
  for (const field of SOURCE_FIELDS) {
    if (raw[field] !== undefined) {
      source[field] = raw[field]
    }
  }
  return source
}

function credentialInputs(entries) {
  if (!Array.isArray(entries)) {
    return []
  }
  return entries
    .filter((entry) => entry && typeof entry === 'object')
    .map((entry) => ({ name: String(entry.name ?? '').trim(), value: String(entry.value ?? '') }))
    .filter((entry) => entry.name.length > 0 && entry.value.length > 0)
}

function replaceInCollection(collection, key, value) {
  state[collection] = { ...state[collection], [key]: value }
}

async function credentialRequest({ method, path, body = undefined, secretValues = [] }) {
  try {
    return await request(method, path, body)
  } catch (problem) {
    const message = redactSecretValues(
      problem?.message || 'Credential request failed.',
      secretValues,
    )
    const failure = new Error(message)
    failure.status = problem?.status ?? null
    failure.field = problem?.field ?? null
    throw failure
  }
}

function normalizeEntity(collection, entity) {
  if (collection === 'issues' && entity && typeof entity === 'object') {
    return {
      ...entity,
      id: entity.key ?? entity.id,
      comments: entity.comments ?? [],
      history: entity.history ?? [],
      runs: entity.runs ?? [],
      ancestors: entity.ancestors ?? [],
      children: entity.children ?? [],
      repositoryId: entity.repositoryId ?? null,
      workdirState: entity.workdirState ?? null,
      readyToMerge: entity.readyToMerge ?? false,
      archived: Boolean(entity.archivedAt),
    }
  }
  const map = LEGACY_TO_REAL_KEYS[collection]
  if (!map) {
    return entity
  }
  const merged = { ...entity }
  for (const [legacy, real] of Object.entries(map)) {
    if (entity[real] !== undefined) {
      merged[legacy] = entity[real]
    }
  }
  return merged
}

function entityById(collection, id) {
  return (state[collection] ?? []).find((item) => item.id === id) ?? null
}

function upsertIssue(issue) {
  const existing = state.issues.find((candidate) => candidate.id === issue.id)
  if (!existing) {
    state.issues.push(issue)
    return issue
  }
  applyChanges(existing, issue, ISSUE_DETAIL_FIELDS)
  return existing
}

function realPayload(collection, data) {
  const drops = REAL_BODY_DROPS[collection] ?? ['id', 'workspaceId']
  const map = LEGACY_TO_REAL_KEYS[collection]
  const payload = {}
  for (const [key, value] of Object.entries(data)) {
    if (drops.includes(key) || key === '__existing' || value === undefined) {
      continue
    }
    payload[map?.[key] ?? key] = value
  }
  return payload
}

async function realSave(collection, data) {
  const spec = REAL_ROUTES[collection]
  if (!spec) {
    throw new Error(`${collection} is not available on the real backend yet`)
  }
  const exists = Boolean(data.__existing)
  const payload = realPayload(collection, data)
  const entity = exists ? entityById(collection, data.id) ?? data : data
  const path = exists
    ? spec.editPath ? spec.editPath(entity) : `${spec.path(entity)}/${data.id}`
    : spec.path(entity)
  const wrapper = exists
    ? await request('PATCH', backendPath(path), payload)
    : await request('POST', backendPath(path), payload)
  return normalizeEntity(collection, wrapper?.[spec.key] ?? wrapper)
}

async function realRemove(collection, id) {
  const spec = REAL_ROUTES[collection]
  if (!spec) {
    throw new Error(`${collection} is not available on the real backend yet`)
  }
  const entity = entityById(collection, id)
  if (!entity) {
    return
  }
  const path = spec.editPath ? spec.editPath(entity) : `${spec.path(entity)}/${id}`
  await request('DELETE', backendPath(path))
}

async function moveReal(issueId, target) {
  const issue = issueOf(issueId)
  if (!issue) {
    throw new Error('Unknown issue')
  }
  const statusId = typeof target === 'string' ? target : target?.statusId
  const position = typeof target === 'object' ? target?.position : undefined
  const budget = typeof target === 'object' ? target?.budget : undefined
  await request('POST', scoped(`/issues/${issue.key}/move`), {
    statusId,
    ...(position === undefined ? {} : { position }),
    ...(budget === undefined ? {} : { budget }),
  })
  return presented(await request('GET', scoped(`/issues/${issue.key}`)))
}

function mergeDetail(target, detail) {
  if (!detail) {
    return
  }
  const { comments, history, runs, ancestors, children, ...fresh } = normalizeEntity('issues', detail.issue ?? detail)
  applyChanges(target, fresh, ISSUE_DETAIL_FIELDS)
  replaceIfChanged(target, 'ancestors', detail.ancestors ?? ancestors)
  replaceIfChanged(target, 'children', detail.children ?? children)
}

async function hydrateIssue(issue, detail = null) {
  if (!issue?.key) {
    return
  }
  const [detailResult, commentsResult, eventsResult, runsResult] = await Promise.allSettled([
    detail !== null ? Promise.resolve(detail) : request('GET', scoped(`/issues/${issue.key}`)),
    request('GET', scoped(`/issues/${issue.key}/comments`)),
    request('GET', scoped(`/issues/${issue.key}/events`)),
    request('GET', scoped(`/issues/${issue.key}/runs`)),
  ])
  const target = issueOf(issue.id)
  if (!target) {
    return
  }
  if (detailResult.status === 'fulfilled') {
    mergeDetail(target, detailResult.value)
  }
  if (commentsResult.status === 'fulfilled') {
    const comments = (commentsResult.value?.comments ?? []).map((entry) => ({ ...entry, at: entry.createdAt ?? entry.at }))
    mergeCollection(target, 'comments', comments)
  }
  if (eventsResult.status === 'fulfilled') {
    const history = (eventsResult.value?.events ?? []).map((event) => ({
      type: event.type ?? (event.fromStatusId ? 'status' : 'created'),
      actor: event.actor,
      at: event.createdAt,
      from: event.fromStatusId,
      to: event.toStatusId,
      summary: event.summary ?? null,
    }))
    replaceIfChanged(target, 'history', history)
  }
  if (runsResult.status === 'fulfilled') {
    mergeCollection(target, 'runs', runsResult.value?.runs ?? [])
  }
}

async function updateReal(issueId, patch) {
  const issue = issueOf(issueId)
  if (!issue) {
    throw new Error('Unknown issue')
  }
  return presented(await request('PATCH', scoped(`/issues/${issue.key}`), patch))
}

let activityTimer = null
const OVERDUE_MS = 24 * 60 * 60 * 1000
const find = (list, id) => list.find((item) => item.id === id) ?? null

const state = reactive({
  loading: true,
  error: '',
  workspaces: [],
  workflows: [],
  statuses: [],
  transitions: [],
  issueTypes: [],
  fields: [],
  boards: [],
  teams: [],
  roles: [],
  profiles: [],
  agents: [],
  models: [],
  defaultModel: '',
  experiences: [],
  sources: [],
  secrets: [],
  sourceCredentials: {},
  issueCredentials: {},
  needsRefresh: false,
  activityRuns: [],
  activityAgents: [],
  issues: [],
  columns: [],
  boardId: null,
  selectedIssueId: null,
})

const board = computed(() => find(state.boards, state.boardId))
const boardColumns = computed(() =>
  state.columns
    .filter((column) => column.boardId === board.value?.id)
    .slice()
    .sort((a, b) => (a.position ?? 0) - (b.position ?? 0)),
)
const boardStatuses = computed(() => state.statuses.filter((status) => status.workflowId === board.value?.workflowId))
const boardTransitions = computed(() => state.transitions.filter((transition) => transition.workflowId === board.value?.workflowId))
const boardIssueTypes = computed(() => state.issueTypes.filter((type) => type.workflowId === board.value?.workflowId))

export const boardStore = {
  state,
  board,
  boardColumns,
  boardStatuses,
  boardTransitions,
  boardIssueTypes,
  workspace: computed(() => state.workspaces[0] ?? null),
  selectedIssue: computed(() => find(state.issues, state.selectedIssueId)),

  status: (id) => find(state.statuses, id),
  workflow: (id) => find(state.workflows, id),
  team: (id) => find(state.teams, id),
  role: (id) => find(state.roles, id),
  profile: (id) => find(state.profiles, id),
  agent: (id) => find(state.agents, id),
  issueType: (id) => find(state.issueTypes, id),

  statusesOf: (workflowId) => state.statuses.filter((status) => status.workflowId === workflowId),
  transitionsOf: (workflowId) => state.transitions.filter((transition) => transition.workflowId === workflowId),
  issueTypesOf: (workflowId) => state.issueTypes.filter((type) => type.workflowId === workflowId),
  agentsOf: (teamId) => state.agents.filter((agent) => agent.teamId === teamId),
  rolesOf: (teamId) => state.roles.filter((role) => role.teamId === teamId),
  profilesOf: (teamId) => state.profiles.filter((profile) => profile.teamId === teamId),
  boardsOf: (workspaceId) => state.boards.filter((item) => item.workspaceId === workspaceId),
  workflowsOf: (workspaceId) => state.workflows.filter((item) => item.workspaceId === workspaceId),
  teamsOf: (workspaceId) => state.teams.filter((item) => item.workspaceId === workspaceId),
  sourcesOf: (workspaceId) => state.sources.filter((item) => item.workspaceId === workspaceId),
  sourceCredentialsFor: (sourceId) => state.sourceCredentials[sourceId] ?? [],
  issueCredentialsFor: (issueKey) => state.issueCredentials[issueKey] ?? [],

  setBoard(id) {
    state.boardId = id || state.boards[0]?.id || null
  },

  issuesForColumn(columnId) {
    const column = boardColumns.value.find((candidate) => candidate.id === columnId)
    if (!column) {
      return []
    }
    return state.issues
      .filter((issue) => !issue.archived && column.statusIds.includes(issue.statusId))
      .sort((a, b) => statusPositionOf(b) - statusPositionOf(a) || orderKeyOf(a) - orderKeyOf(b))
  },

  canUserMove(fromStatusId, toStatusId) {
    if (fromStatusId === toStatusId) {
      return true
    }
    const current = boardStore.status(fromStatusId)
    if (current?.type === 'final') {
      return false
    }
    return boardTransitions.value.some((transition) => {
      const from = transition.from ?? transition.fromStatusId
      return (
        (transition.to ?? transition.toStatusId) === toStatusId &&
        (from === '*' || from === fromStatusId) &&
        transition.type !== 'agent' &&
        transition.actor !== 'agent'
      )
    })
  },

  canEnterColumn(fromStatusId, columnId) {
    const column = boardColumns.value.find((candidate) => candidate.id === columnId)
    return column ? column.statusIds.some((statusId) => boardStore.canUserMove(fromStatusId, statusId)) : false
  },

  userTransitions(fromStatusId, issueTypeId) {
    const issueType = boardStore.issueType(issueTypeId)
    const workflowId = issueType?.workflowId
    return boardTransitions.value.filter((transition) => {
      const from = transition.fromStatusId ?? transition.from
      const to = transition.toStatusId ?? transition.to
      const toStatus = boardStore.status(to)
      const source = from === '*' ? toStatus : boardStore.status(from)
      if (!source || (workflowId && source.workflowId !== workflowId)) {
        return false
      }
      if (transition.type === 'agent' || transition.actor === 'agent') {
        return false
      }
      return from === '*' || from === fromStatusId
    })
  },

  userTargets(fromStatusId, issueTypeId) {
    const issueType = boardStore.issueType(issueTypeId)
    return boardStatuses.value.filter(
      (status) => (!issueType || status.workflowId === issueType.workflowId)
        && (status.id === fromStatusId || boardStore.canUserMove(fromStatusId, status.id)),
    )
  },

  columnOf(statusId) {
    return boardColumns.value.find((column) => column.statusIds.includes(statusId))?.id ?? null
  },

  isOverdue(issue) {
    const status = boardStore.status(issue.statusId)
    if (!status || status.type === 'final') {
      return false
    }
    return Date.now() - Date.parse(issue.updatedAt) > OVERDUE_MS
  },


  async refresh() {
    if (!session.workspaceId) return
    const snapshot = await request('GET', scoped('/snapshot'))
    applySnapshot(snapshot)
    state.needsRefresh = false
  },

  async load() {
    if (!session.workspaceId) return
    state.loading = true
    state.error = ''
    try {
      const snapshot = await request('GET', scoped('/snapshot'))
      applySnapshot(snapshot)
    } catch (error) {
      state.error = error.message
    } finally {
      state.loading = false
    }
  },

  select(id) {
    state.selectedIssueId = id
    void hydrateIssue(issueOf(id))
  },

  async selectFound(issue, detail = null) {
    const existing = state.issues.find((candidate) => candidate.id === issue.id)
    if (existing) {
      applyChanges(existing, issue, ISSUE_DETAIL_FIELDS)
    } else {
      state.issues.push(issue)
    }
    state.selectedIssueId = issue.id
    await hydrateIssue(issueOf(issue.id), detail)
  },

  async openIssue(key) {
    const payload = await request('GET', scoped(`/issues/${key}`))
    const issue = presented(payload)
    await boardStore.selectFound(issue, payload)
    return issueOf(issue.id)
  },

  async readIssue(issueKey) {
    const read = ++latestRead
    try {
      const payload = await request('GET', scoped(`/issues/${encodeURIComponent(issueKey)}`))
      const issue = presented(payload)
      if (!issue) {
        return { issue: null, parent: null, children: [] }
      }
      upsertIssue(issue)
      if (latestRead === read) {
        state.selectedIssueId = issue.id
      }
      await hydrateIssue(issueOf(issue.id), payload)
      return {
        issue: issueOf(issue.id),
        parent: normalizeEntity('issues', payload?.parent ?? null),
        children: (payload?.children ?? []).map((child) => normalizeEntity('issues', child)),
      }
    } catch (failure) {
      if (failure?.status !== 404 && failure?.status !== 403) {
        throw failure
      }
      return { issue: null, parent: null, children: [] }
    }
  },

  async loadBacklog(boardId) {
    const payload = await request('GET', scoped(`/issues?boardId=${boardId}&scope=backlog`))
    return (payload.issues ?? []).map((issue) => normalizeEntity('issues', issue))
  },

  async searchIssues(query) {
    const payload = await request('GET', scoped(`/issues?q=${encodeURIComponent(query)}&includeArchived=1`))
    return (payload.issues ?? []).map((issue) => normalizeEntity('issues', issue))
  },

  async setArchived(issueId, archived) {
    const issue = issueOf(issueId)
    if (!issue) {
      throw new Error('Unknown issue')
    }
    const updated = presented(await request('POST', scoped(`/issues/${issue.key}/${archived ? 'archive' : 'restore'}`)))
    applyChanges(issue, updated, ISSUE_DETAIL_FIELDS)
    return issue
  },

  clearSelection() {
    state.selectedIssueId = null
  },

  async moveIssue(issueId, target) {
    const updated = await moveReal(issueId, target)
    const issue = issueOf(issueId)
    if (issue) {
      applyChanges(issue, updated, ISSUE_DETAIL_FIELDS)
    }
  },

  async createIssue(payload) {
    const created = presented(await request('POST', scoped('/issues'), payload))
    state.issues.push(created)
    return created
  },

  async updateIssue(id, patch) {
    const updated = await updateReal(id, patch)
    const issue = issueOf(id)
    if (issue) {
      applyChanges(issue, updated, ISSUE_DETAIL_FIELDS)
    }
    return issue ?? updated
  },

  async addComment(issueId, body) {
    const issue = issueOf(issueId)
    if (!issue) {
      throw new Error('Unknown issue')
    }
    const payload = await request('POST', scoped(`/issues/${issue.key}/comments`), { body })
    const comment = payload?.comment
    if (comment) {
      boardStore.addComments(issueId, [{ ...comment, at: comment.createdAt ?? comment.at }])
    }
  },

  async refreshIssueRuns(issueId) {
    const issue = issueOf(issueId)
    if (!issue?.key) return []
    const payload = await request('GET', scoped(`/issues/${issue.key}/runs`))
    const runs = payload?.runs ?? []
    mergeCollection(issue, 'runs', runs)
    return runs
  },

  activityRunFor(issueKey) {
    return state.activityRuns.find((run) => run.issueKey === issueKey) ?? null
  },

  activityAgent(agentId) {
    return state.activityAgents.find((agent) => agent.id === agentId) ?? null
  },

  async refreshActivity() {
    const payload = await request('GET', scoped('/activity'))
    let unknown = 0
    for (const update of payload.issues ?? []) {
      const issue = state.issues.find((candidate) => candidate.id === update.key)
      if (!issue) {
        unknown++
        continue
      }
      applyChanges(issue, {
        statusId: update.statusId,
        assigneeId: update.assigneeId ?? null,
        blocked: Boolean(update.blocked),
        readyToMerge: Boolean(update.readyToMerge),
        rank: update.rank,
        enteredAt: update.enteredAt,
        updatedAt: update.updatedAt,
      }, ISSUE_DETAIL_FIELDS)
    }
    if (unknown > 0) {
      state.needsRefresh = true
    }
    mergeCollection(state, 'activityRuns', payload.runs ?? [])
    mergeCollection(state, 'activityAgents', payload.agents ?? [])
    return payload
  },

  async fetchNewComments(issueId) {
    const issue = issueOf(issueId)
    if (!issue?.key) return []
    const payload = await request('GET', scoped(`/issues/${issue.key}/comments`))
    const incoming = (payload.comments ?? []).map((entry) => ({ ...entry, at: entry.createdAt ?? entry.at }))
    const known = new Set((issue.comments ?? []).map((entry) => entry.id))
    return incoming.filter((entry) => !known.has(entry.id))
  },

  addComments(issueId, comments) {
    const issue = issueOf(issueId)
    if (!issue || comments.length === 0) return
    const existing = Array.isArray(issue.comments) ? issue.comments : []
    const known = new Set(existing.map((entry) => entry.id))
    const fresh = comments.filter((entry) => !known.has(entry.id))
    if (fresh.length === 0) return
    if (!Array.isArray(issue.comments)) issue.comments = existing
    issue.comments.unshift(...fresh)
  },

  startActivityPolling(interval = 3000) {
    if (activityTimer !== null) return
    const tick = () => {
      if (typeof document !== 'undefined' && document.visibilityState !== 'visible') return
      void this.refreshActivity().catch(() => {})
    }
    tick()
    activityTimer = setInterval(tick, interval)
  },

  stopActivityPolling() {
    if (activityTimer === null) return
    clearInterval(activityTimer)
    activityTimer = null
  },

  async loadSecrets() {
    const payload = await request('GET', scoped('/secrets'))
    state.secrets = normalizeCredentials(payload?.secrets)
  },

  async createSecret(name, value) {
    const payload = await credentialRequest({
      method: 'POST',
      path: scoped('/secrets'),
      body: { name, value },
      secretValues: [value],
    })
    const secret = normalizeCredential(payload?.secret)
    if (secret) {
      state.secrets.push(secret)
    }
    return secret
  },

  async rotateSecret(id, value) {
    const payload = await credentialRequest({
      method: 'PATCH',
      path: scoped(`/secrets/${id}`),
      body: { value },
      secretValues: [value],
    })
    const secret = normalizeCredential(payload?.secret)
    const index = state.secrets.findIndex((entry) => entry.id === id)
    if (secret && index >= 0) {
      state.secrets.splice(index, 1, secret)
    }
    return secret
  },

  async deleteSecret(id) {
    await request('DELETE', scoped(`/secrets/${id}`))
    state.secrets = state.secrets.filter((secret) => secret.id !== id)
  },

  async loadIssueCredentials(issueKey) {
    if (!session.workspaceId) {
      return []
    }
    const payload = await credentialRequest({
      method: 'GET',
      path: scoped(`/issues/${encodeURIComponent(issueKey)}/credentials`),
    })
    const credentials = normalizeCredentials(payload?.credentials)
    replaceInCollection('issueCredentials', issueKey, credentials)
    return credentials
  },

  async createIssueCredential(issueKey, { name, value }) {
    const payload = await credentialRequest({
      method: 'POST',
      path: scoped(`/issues/${encodeURIComponent(issueKey)}/credentials`),
      body: { name, value },
      secretValues: [value],
    })
    const credential = normalizeCredential(payload?.credential)
    if (credential) {
      const current = state.issueCredentials[issueKey] ?? []
      replaceInCollection('issueCredentials', issueKey, [...current, credential])
    }
    return credential
  },

  async rotateIssueCredential(issueKey, { id, value }) {
    const payload = await credentialRequest({
      method: 'PATCH',
      path: scoped(`/issues/${encodeURIComponent(issueKey)}/credentials/${id}`),
      body: { value },
      secretValues: [value],
    })
    const credential = normalizeCredential(payload?.credential)
    const current = state.issueCredentials[issueKey] ?? []
    const index = current.findIndex((entry) => entry.id === id)
    if (credential && index >= 0) {
      const next = current.slice()
      next.splice(index, 1, credential)
      replaceInCollection('issueCredentials', issueKey, next)
    }
    return credential
  },

  async deleteIssueCredential(issueKey, credentialId) {
    await request('DELETE', scoped(`/issues/${encodeURIComponent(issueKey)}/credentials/${credentialId}`))
    const current = state.issueCredentials[issueKey] ?? []
    replaceInCollection('issueCredentials', issueKey, current.filter((entry) => entry.id !== credentialId))
  },

  async loadSourceCredentials(sourceId) {
    if (!session.workspaceId) {
      return []
    }
    const payload = await credentialRequest({
      method: 'GET',
      path: scoped(`/repositories/${encodeURIComponent(sourceId)}/credentials`),
    })
    const credentials = normalizeCredentials(payload?.credentials)
    replaceInCollection('sourceCredentials', sourceId, credentials)
    return credentials
  },

  async createSourceCredential(sourceId, { name, value }) {
    const payload = await credentialRequest({
      method: 'POST',
      path: scoped(`/repositories/${encodeURIComponent(sourceId)}/credentials`),
      body: { name, value },
      secretValues: [value],
    })
    const credential = normalizeCredential(payload?.credential)
    if (credential) {
      const current = state.sourceCredentials[sourceId] ?? []
      replaceInCollection('sourceCredentials', sourceId, [...current, credential])
    }
    return credential
  },

  async rotateSourceCredential(sourceId, { id, value }) {
    const payload = await credentialRequest({
      method: 'PATCH',
      path: scoped(`/repositories/${encodeURIComponent(sourceId)}/credentials/${id}`),
      body: { value },
      secretValues: [value],
    })
    const credential = normalizeCredential(payload?.credential)
    const current = state.sourceCredentials[sourceId] ?? []
    const index = current.findIndex((entry) => entry.id === id)
    if (credential && index >= 0) {
      const next = current.slice()
      next.splice(index, 1, credential)
      replaceInCollection('sourceCredentials', sourceId, next)
    }
    return credential
  },

  async deleteSourceCredential(sourceId, credentialId) {
    await request('DELETE', scoped(`/repositories/${encodeURIComponent(sourceId)}/credentials/${credentialId}`))
    const current = state.sourceCredentials[sourceId] ?? []
    replaceInCollection('sourceCredentials', sourceId, current.filter((entry) => entry.id !== credentialId))
  },

  async saveSource(data) {
    const existing = Boolean(data.__existing)
    const credentials = existing ? [] : credentialInputs(data.credentials)
    const payload = realPayload('sources', data)
    delete payload.credentials
    if (credentials.length > 0) {
      payload.credentials = credentials
    }
    const wrapper = existing
      ? await credentialRequest({
        method: 'PATCH',
        path: scoped(`/repositories/${data.id}`),
        body: payload,
        secretValues: credentialInputs(data.credentials).map((entry) => entry.value),
      })
      : await credentialRequest({
        method: 'POST',
        path: scoped('/repositories'),
        body: payload,
        secretValues: credentials.map((entry) => entry.value),
      })
    const repository = existing
      ? { ...normalizeSource(data), ...normalizeSource(wrapper?.repository ?? wrapper) }
      : normalizeSource(wrapper?.repository ?? wrapper)
    if (existing) {
      const index = state.sources.findIndex((entry) => entry.id === data.id)
      const current = index >= 0 ? state.sources[index] : normalizeSource(data)
      const merged = { ...current, ...repository }
      if (index >= 0) {
        state.sources.splice(index, 1, merged)
      } else {
        state.sources.push(merged)
      }
      return merged
    }
    const index = state.sources.findIndex((entry) => entry.id === repository.id)
    if (index >= 0) {
      state.sources.splice(index, 1, { ...state.sources[index], ...repository })
    } else {
      state.sources.push(repository)
    }
    if (repository.id) {
      replaceInCollection('sourceCredentials', repository.id, normalizeCredentials(wrapper?.credentials))
    }
    return repository
  },

  async probeRepository({ provider, url, secretId }) {
    return request('POST', scoped('/repositories/test'), { provider, url, secretId })
  },

  async refreshIssue(issueId) {
    const issue = issueOf(issueId)
    if (issue) {
      await hydrateIssue(issue)
    }
  },

  async mergeState(issueId) {
    const issue = issueOf(issueId)
    if (!issue) {
      throw new Error('Unknown issue')
    }
    return request('GET', scoped(`/issues/${issue.key}/merge-state`))
  },

  async mergeIssue(issueId, method = 'merge') {
    const issue = issueOf(issueId)
    if (!issue) {
      throw new Error('Unknown issue')
    }
    const payload = await request('POST', scoped(`/issues/${issue.key}/merge`), { method })
    const updated = presented(payload.issue)
    const index = state.issues.findIndex((item) => item.id === issueId)
    if (index >= 0) {
      state.issues.splice(index, 1, updated)
      await hydrateIssue(state.issues[index])
    }
    return payload
  },

  async requestRun(issueId) {
    const issue = issueOf(issueId)
    if (!issue) {
      throw new Error('Unknown issue')
    }
    const payload = await request('POST', scoped(`/issues/${issue.key}/runs`))
    issue.runs = [...(issue.runs ?? []), payload.run]
    await hydrateIssue(issue)
    return payload.run
  },

  async attachRepository(issueId, repositoryId) {
    const issue = issueOf(issueId)
    if (!issue) {
      throw new Error('Unknown issue')
    }
    const payload = await request('POST', scoped(`/issues/${issue.key}/repository`), { repositoryId })
    issue.repositoryId = payload?.binding?.repositoryId ?? repositoryId
    issue.workdirState = payload?.binding?.state ?? issue.workdirState
    await hydrateIssue(issue)
    return payload
  },

  async syncWorkBranch(issueId, strategy) {
    const issue = issueOf(issueId)
    if (!issue) {
      throw new Error('Unknown issue')
    }
    const payload = await request('POST', scoped(`/issues/${issue.key}/merge/resolve`), { strategy })
    await hydrateIssue(issue)
    return payload
  },

  async resolveWorkdir(issueId, strategy) {
    const issue = issueOf(issueId)
    if (!issue) {
      throw new Error('Unknown issue')
    }
    const payload = await request('POST', scoped(`/issues/${issue.key}/workdir/resolve`), { strategy })
    issue.repositoryId = payload?.binding?.repositoryId ?? issue.repositoryId
    issue.workdirState = payload?.binding?.state ?? issue.workdirState
    await hydrateIssue(issue)
    return payload
  },

  async reorderColumns(boardId, columnIds) {
    await request('POST', scoped(`/boards/${boardId}/columns/reorder`), { columnIds })
    await boardStore.load()
  },

  async saveEntity(collection, data) {
    if (collection === 'sources') {
      return boardStore.saveSource(data)
    }
    const saved = await realSave(collection, data)
    await boardStore.load()
    return saved
  },

  async removeEntity(collection, id) {
    await realRemove(collection, id)
    await boardStore.load()
  },
}
