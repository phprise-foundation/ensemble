import { reactive } from 'vue'
import { request, token } from '../api/client.js'
import { session } from './session.js'

const POLL_INTERVAL_MS = 5000
const SYSTEM_ACTOR = 'system'

const state = reactive({
  messages: [],
  busy: false,
  unread: 0,
  polling: false,
  cursor: '',
  loaded: false,
})

let seq = 0
let timer = null
let inFlight = null
let failureReported = false
let activeContext = null
let generation = 0
const seen = new Set()

function stampOf(comment) {
  return comment.created_at ?? comment.at ?? comment.createdAt
}

function textOf(comment) {
  return String(comment.body ?? '')
}

function fingerprint(text) {
  let hash = 5381
  for (let index = 0; index < text.length; index += 1) {
    hash = ((hash << 5) + hash + text.charCodeAt(index)) >>> 0
  }
  return hash.toString(36)
}

function keyOf(comment) {
  if (comment.id !== undefined && comment.id !== null) {
    return `id:${comment.id}`
  }
  return `${comment.author}@${stampOf(comment) ?? ''}#${fingerprint(textOf(comment))}`
}

function instantOf(value) {
  if (value === undefined || value === null || value === '') {
    return new Date().toISOString()
  }
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? String(value) : date.toISOString()
}

function nextMessage({ actor, kind, text, at }) {
  seq += 1
  return { seq, at: instantOf(at), actor, kind, text }
}

function appendEntry(comment) {
  consoleStore.append({
    actor: comment.author,
    kind: 'agent',
    text: textOf(comment),
    at: stampOf(comment),
  })
}

function visible(comment) {
  return comment.author !== 'user'
}

function entriesOf(comments) {
  const entries = (comments ?? []).filter(visible)
  return entries.map((comment) => ({ key: keyOf(comment), comment }))
}

function absorb(entries) {
  for (const entry of entries) {
    if (seen.has(entry.key)) {
      continue
    }
    seen.add(entry.key)
    appendEntry(entry.comment)
  }
}

function contextOf() {
  return `${token() ?? ''}|${session.workspaceId ?? ''}`
}

function resetFeed() {
  generation += 1
  state.messages = []
  state.unread = 0
  state.cursor = ''
  state.loaded = false
  inFlight = null
  failureReported = false
  seen.clear()
}

function syncContext() {
  const context = contextOf()
  if (activeContext === null) {
    activeContext = context
    return
  }
  if (context === activeContext) {
    return
  }
  activeContext = context
  resetFeed()
}

function feedPath() {
  const workspace = encodeURIComponent(session.workspaceId ?? '')
  const base = `/api/workspaces/${workspace}/console/feed`
  if (!state.loaded) {
    return base
  }
  return `${base}?after=${encodeURIComponent(state.cursor)}`
}

async function collect(myGeneration) {
  if (!session.workspaceId) {
    return
  }
  const payload = await request('GET', feedPath())
  if (myGeneration !== generation) {
    return
  }
  absorb(entriesOf(payload?.comments))
  const nextCursor = payload?.cursor ?? (state.loaded ? state.cursor : '0')
  state.cursor = String(nextCursor)
  state.loaded = true
}

function reportFailure(error) {
  if (failureReported) {
    return
  }
  failureReported = true
  consoleStore.append({
    actor: SYSTEM_ACTOR,
    kind: 'error',
    text: `Failed to read the console feed: ${error?.message ?? error}`,
    at: new Date().toISOString(),
  })
}

function run() {
  const myGeneration = generation
  const operation = collect(myGeneration)
  const tracked = operation
    .then(() => {
      if (myGeneration === generation) {
        failureReported = false
      }
    })
    .catch((error) => {
      if (myGeneration === generation) {
        reportFailure(error)
      }
    })
    .finally(() => {
      if (inFlight === tracked) {
        inFlight = null
      }
    })
  inFlight = tracked
  return tracked
}

export async function pollTick() {
  if (document.hidden) {
    return
  }
  try {
    await consoleStore.pollOnce()
  } catch (error) {
    reportFailure(error)
  }
}

export const consoleStore = {
  state,

  append(draft) {
    state.messages.push(nextMessage(draft))
    state.unread += 1
  },

  clearUnread() {
    state.unread = 0
  },

  resetDedupe() {
    generation += 1
    seen.clear()
    inFlight = null
    failureReported = false
    state.cursor = ''
    state.loaded = false
  },

  recordError(text) {
    const trimmed = String(text ?? '').trim()
    if (trimmed === '') {
      return
    }
    consoleStore.append({
      actor: SYSTEM_ACTOR,
      kind: 'error',
      text: trimmed,
      at: new Date().toISOString(),
    })
  },

  clear() {
    state.messages = []
    state.unread = 0
  },

  pollOnce() {
    syncContext()
    if (inFlight) {
      return inFlight
    }
    return run()
  },

  start() {
    if (state.polling || typeof window === 'undefined') {
      return
    }
    state.polling = true
    timer = window.setInterval(pollTick, POLL_INTERVAL_MS)
    document.addEventListener('visibilitychange', pollTick)
    pollTick()
  },

  stop() {
    if (!state.polling) {
      return
    }
    state.polling = false
    window.clearInterval(timer)
    timer = null
    document.removeEventListener('visibilitychange', pollTick)
  },
}
