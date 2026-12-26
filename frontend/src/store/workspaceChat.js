import { reactive, watch } from 'vue'
import { request } from '../api/client.js'
import { session } from './session.js'
import { CHAT_MESSAGE_LIMIT, countCharacters } from '../../shared/limits.js'

const ACCESS_WARNING = 'Não foi possível acessar o chat. Tente novamente.'
const SEND_WARNING = 'Não foi possível enviar a mensagem. Tente novamente.'
const EMPTY_WARNING = 'Digite uma mensagem antes de enviar.'
const LIMIT_WARNING = `A mensagem excede o limite de ${CHAT_MESSAGE_LIMIT} caracteres.`
const BLANK = /^[\s\p{Z}\u0085\u180E\u200B\uFEFF]*$/u

const state = reactive({
  messages: [],
  hasOlder: false,
  olderCursor: null,
  loading: false,
  loadingOlder: false,
  error: false,
})

let generation = 0
let sendChain = Promise.resolve()
let stopWatcher = null

function activeWorkspace() {
  if (!session.signedIn || !session.workspaceId) {
    return null
  }
  return session.workspaceId
}

function pathOf(workspaceId) {
  return `/api/workspaces/${encodeURIComponent(workspaceId)}/chat/messages`
}

function clearState() {
  state.messages = []
  state.hasOlder = false
  state.olderCursor = null
  state.loading = false
  state.loadingOlder = false
  state.error = false
}

function invalidate() {
  generation += 1
  sendChain = Promise.resolve()
  clearState()
}

function isCurrent(current, workspaceId) {
  return generation === current && activeWorkspace() === workspaceId
}

function timestampOf(message) {
  const value = Date.parse(message?.createdAt)
  return Number.isNaN(value) ? 0 : value
}

function chronological(messages) {
  return messages.slice().sort((left, right) => timestampOf(left) - timestampOf(right))
}

function uniqueById(messages) {
  const seen = new Set()
  return messages.filter((message) => {
    const key = String(message.id)
    if (seen.has(key)) {
      return false
    }
    seen.add(key)
    return true
  })
}

function listOf(payload) {
  return Array.isArray(payload?.messages) ? payload.messages : []
}

function applyPagination(payload) {
  state.hasOlder = Boolean(payload?.hasOlder)
  state.olderCursor = state.hasOlder ? (payload?.olderCursor ?? null) : null
}

function applyInitial(payload) {
  state.messages = chronological(uniqueById(listOf(payload)))
  applyPagination(payload)
}

function applyOlder(payload) {
  state.messages = chronological(uniqueById([...listOf(payload), ...state.messages]))
  applyPagination(payload)
}

function appendMessage(message) {
  if (!message) {
    return
  }
  state.messages = chronological(uniqueById([...state.messages, message]))
}

function fail() {
  state.messages = []
  state.hasOlder = false
  state.olderCursor = null
  state.loading = false
  state.loadingOlder = false
  state.error = true
}

async function fetchInitial(workspaceId, current) {
  try {
    const payload = await request('GET', pathOf(workspaceId))
    if (!isCurrent(current, workspaceId)) {
      return null
    }
    applyInitial(payload)
    return payload
  } catch {
    if (!isCurrent(current, workspaceId)) {
      return null
    }
    fail()
    return null
  } finally {
    if (isCurrent(current, workspaceId)) {
      state.loading = false
    }
  }
}

function load() {
  const workspaceId = activeWorkspace()
  invalidate()
  if (!workspaceId) {
    return Promise.resolve(null)
  }
  const current = generation
  state.loading = true
  return fetchInitial(workspaceId, current)
}

async function fetchOlder(workspaceId, current, cursor) {
  try {
    const path = `${pathOf(workspaceId)}?before=${encodeURIComponent(cursor)}`
    const payload = await request('GET', path)
    if (!isCurrent(current, workspaceId)) {
      return null
    }
    applyOlder(payload)
    return payload
  } catch {
    if (!isCurrent(current, workspaceId)) {
      return null
    }
    fail()
    return null
  } finally {
    if (isCurrent(current, workspaceId)) {
      state.loadingOlder = false
    }
  }
}

function loadOlder() {
  const workspaceId = activeWorkspace()
  if (!workspaceId || state.error || !state.hasOlder || !state.olderCursor || state.loadingOlder) {
    return Promise.resolve(null)
  }
  const current = generation
  const cursor = state.olderCursor
  state.loadingOlder = true
  return fetchOlder(workspaceId, current, cursor)
}

function validate(raw) {
  const text = String(raw ?? '')
  if (BLANK.test(text)) {
    return EMPTY_WARNING
  }
  if (countCharacters(text) > CHAT_MESSAGE_LIMIT) {
    return LIMIT_WARNING
  }
  return null
}

function isAccessDenied(error) {
  return [401, 403, 404].includes(error?.status)
}

async function postMessage(text, workspaceId, current) {
  if (!isCurrent(current, workspaceId) || state.error) {
    return null
  }
  try {
    const payload = await request('POST', pathOf(workspaceId), { body: text })
    if (!isCurrent(current, workspaceId)) {
      return null
    }
    appendMessage(payload?.message)
    return { ok: true, message: payload?.message ?? null }
  } catch (error) {
    if (!isCurrent(current, workspaceId)) {
      return null
    }
    if (isAccessDenied(error)) {
      fail()
      return { ok: false, warning: ACCESS_WARNING }
    }
    return { ok: false, warning: SEND_WARNING }
  }
}

function send(raw) {
  const workspaceId = activeWorkspace()
  if (!workspaceId || state.error) {
    return Promise.resolve(null)
  }
  const warning = validate(raw)
  if (warning) {
    return Promise.resolve({ ok: false, warning })
  }
  const current = generation
  const text = String(raw)
  const task = sendChain.then(() => postMessage(text, workspaceId, current))
  sendChain = task.catch(() => null)
  return task
}

function handleScopeChange() {
  if (!activeWorkspace()) {
    invalidate()
    return
  }
  load()
}

function start() {
  stopWatcher?.()
  stopWatcher = watch(
    () => [session.signedIn, session.workspaceId],
    handleScopeChange,
    { flush: 'sync' },
  )
  load()
}

function stop() {
  stopWatcher?.()
  stopWatcher = null
  invalidate()
}

export const workspaceChat = {
  state,
  start,
  stop,
  load,
  loadOlder,
  send,
  validate,
  reset: invalidate,
}
