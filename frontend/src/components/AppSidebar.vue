<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, Teleport, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import AppIcon from './AppIcon.vue'
import EnsembleLogo from './EnsembleLogo.vue'
import EntityModal from './EntityModal.vue'
import SourceCredentialsEditor from './SourceCredentialsEditor.vue'
import BoardEditor from './BoardEditor.vue'
import { boardStore } from '../store/board.js'
import { session } from '../store/session.js'
import { dialog } from '../store/dialog.js'
import { toast } from '../store/toast.js'
import { credentialBelongsToScope, isWorkspaceCredential, canManageWorkspaceCredentials, redactSecretValues } from '../lib/credentials.js'
import { focusElement } from '../composables/useFocusFallback.js'
import { isActiveLeaf, sidebarNavigation, railSections } from '../navigation.js'
import { appVersion } from '../version.js'

const props = defineProps({
  open: { type: Boolean, default: false },
  isMobile: { type: Boolean, default: false },
  narrow: { type: Boolean, default: false },
  collapsed: { type: Boolean, default: false },
})
const emit = defineEmits(['close'])

const route = useRoute()
const router = useRouter()
const sidebar = ref(null)

const isModal = computed(() => props.isMobile && props.open)
let returnFocusTarget = null
let navigationFocusPending = false

function focusViewContainer() {
  const view = document.querySelector('[data-view-focus]') ?? document.querySelector('main')
  focusElement(view)
}

router.afterEach(() => {
  navigationFocusPending = true
  if (props.open) {
    emit('close')
  }
  nextTick(() => {
    focusViewContainer()
    navigationFocusPending = false
  })
})

function focusableElements() {
  if (!sidebar.value) {
    return []
  }
  return Array.from(
    sidebar.value.querySelectorAll(
      'button:not([disabled]), [href]:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'
    )
  ).filter((element) => {
    if (element.hidden || !element.isConnected) {
      return false
    }
    const style = window.getComputedStyle(element)
    return style.display !== 'none' && style.visibility !== 'hidden'
  })
}

function focusTrap(event) {
  if (event.key !== 'Tab') {
    return
  }
  const elements = focusableElements()
  if (elements.length === 0) {
    return
  }
  const first = elements[0]
  const last = elements[elements.length - 1]
  const movingBack = event.shiftKey
  const atStart = document.activeElement === first
  const atEnd = document.activeElement === last
  if (movingBack && atStart) {
    event.preventDefault()
    last.focus()
    return
  }
  if (!movingBack && atEnd) {
    event.preventDefault()
    first.focus()
  }
}

function handleKeydown(event) {
  if (event.key === 'Escape') {
    emit('close')
    return
  }
  focusTrap(event)
}

function attachKeydown() {
  document.addEventListener('keydown', handleKeydown)
}

function detachKeydown() {
  document.removeEventListener('keydown', handleKeydown)
}

function focusFirst() {
  const first = focusableElements()[0]
  first?.focus()
}

function captureReturnFocus() {
  const active = document.activeElement
  if (active && active !== document.body && typeof active.focus === 'function') {
    returnFocusTarget = active
  }
}

function restoreReturnFocus() {
  const target = returnFocusTarget
  returnFocusTarget = null
  if (target?.isConnected) {
    target.focus()
    return
  }
  focusViewContainer()
}

function activateTrap() {
  if (!returnFocusTarget?.isConnected) {
    captureReturnFocus()
  }
  attachKeydown()
  nextTick(focusFirst)
}

watch(
  () => props.open,
  (isOpen, wasOpen) => {
    if (props.isMobile && isOpen) {
      activateTrap()
      return
    }
    if (!wasOpen) {
      return
    }
    detachKeydown()
    if (!props.isMobile) {
      return
    }
    if (navigationFocusPending) {
      returnFocusTarget = null
      return
    }
    nextTick(restoreReturnFocus)
  }
)

watch(
  () => props.isMobile,
  (mobile) => {
    if (!mobile) {
      detachKeydown()
      return
    }
    if (props.open) {
      activateTrap()
    }
  }
)

onMounted(() => {
  if (props.isMobile && props.open) {
    activateTrap()
  }
})

onUnmounted(() => {
  detachKeydown()
})

const openBoards = ref(true)
const openWorkflows = ref(true)
const openTeams = ref(true)
const openSources = ref(true)
const editor = ref(null)
const testing = ref(false)
const credentialsResetKey = ref(0)

const workspace = computed(() => boardStore.workspace.value)
const canManageSources = computed(() => canManageWorkspaceCredentials(session))
const workspaceId = computed(() => workspace.value?.id)
const navigation = computed(() => sidebarNavigation(boardStore, workspaceId.value))
const railGroups = computed(() => railSections(navigation.value))
const railLeaves = computed(() =>
  railGroups.value.map((leaves) => leaves.map((leaf) => ({ ...leaf, current: isActiveLeaf(leaf, route, boardStore.board.value) }))),
)
const workflows = computed(() => navigation.value.workflows.map((entry) => entry.entity))
const showRail = computed(() => Boolean(props.collapsed && !props.isMobile))
const sources = computed(() => (workspaceId.value ? boardStore.sourcesOf(workspaceId.value) : []))

const slugify = (text) =>
  String(text || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')

const PEOPLE_LEAF_FEATURES = ['agents', 'roles', 'profiles']

function isPeopleLeaf(leaf) {
  return PEOPLE_LEAF_FEATURES.includes(leaf.feature)
}

function openEditor(kind, draft, title, fields) {
  emit('close')
  editor.value = { kind, draft, title, fields, error: '' }
}

function close() {
  editor.value = null
}

/* Editors */
async function switchWorkspace(workspaceId) {
  try {
    await session.switchWorkspace(workspaceId)
    await boardStore.load()
  } catch (problem) {
    toast.error(problem.message)
  }
}

function editWorkspace() {
  openEditor('workspace', { ...workspace.value, __existing: true }, 'Edit workspace', [{ key: 'name', label: 'Name' }])
}

function addBoard() {
  openEditor('board', { id: '', name: '', workflowId: workflows.value[0]?.id || '', workspaceId: workspaceId.value, filters: { statusIds: [] }, columns: [] }, 'New board', [])
}

function editBoard(board) {
  openEditor('board', JSON.parse(JSON.stringify({ ...board, __existing: true })), 'Edit board', [])
}

function addWorkflow() {
  openEditor(
    'workflow',
    { id: '', name: '', workspaceId: workspaceId.value, templateId: '', priority: 10, wipLimit: null },
    'New workflow',
    [
      { key: 'id', label: 'ID', hint: 'letters, digits or dashes' },
      { key: 'name', label: 'Name' },
      { key: 'priority', label: 'Priority (lower runs first)', type: 'number' },
      { key: 'wipLimit', label: 'WIP limit (transition statuses; blank = none)', type: 'number' },
      {
        key: 'templateId',
        label: 'Start from a template (optional)',
        type: 'select',
        options: () => [{ value: '', label: 'Empty' }, ...workflows.value.map((workflow) => ({ value: workflow.id, label: workflow.name }))],
      },
    ],
  )
}

function editWorkflow(workflow) {
  openEditor('workflow', { ...workflow, __existing: true }, 'Edit workflow', [
    { key: 'name', label: 'Name' },
    { key: 'priority', label: 'Priority (lower runs first)', type: 'number' },
    { key: 'wipLimit', label: 'WIP limit (transition statuses; blank = none)', type: 'number' },
  ])
}

function addTeam() {
  openEditor('team', { id: '', name: '', workspaceId: workspaceId.value }, 'New team', [
    { key: 'name', label: 'Name' },
    { key: 'id', label: 'ID (optional)' },
  ])
}

function editTeam(team) {
  openEditor('team', { ...team, __existing: true }, 'Edit team', [{ key: 'name', label: 'Name' }])
}

const PROVIDERS = [
  { value: 'github', label: 'GitHub' },
  { value: 'gitlab', label: 'GitLab' },
  { value: 'bitbucket', label: 'Bitbucket' },
]

const PRIVACY_MODES = [
  { value: 'default', label: 'Default' },
  { value: 'anonymous', label: 'Anonymous' },
]

const PRIVACY_MODE_HINT = 'Applies to new work only; existing artifacts are not rewritten. Anonymous sources need an automation/bot token: branches, commits, PRs and merges are neutral, but the provider token owner still authors PRs and comments.'

const secretOptions = () => [
  { value: '', label: 'None' },
  ...boardStore.state.secrets
    .filter((secret) => isWorkspaceCredential(secret) && credentialBelongsToScope(secret, 'workspace', workspaceId.value))
    .map((secret) => ({ value: secret.id, label: secret.name })),
]

function addSource() {
  void boardStore.loadSecrets().catch(() => {})
  openEditor(
    'source',
    {
      id: '',
      name: '',
      provider: 'github',
      url: '',
      baseBranch: 'main',
      workspaceId: workspaceId.value,
      privacyMode: 'default',
      secretId: '',
      credentials: [{ name: '', value: '' }],
    },
    'New source',
    [
      { key: 'name', label: 'Name' },
      { key: 'provider', label: 'Provider', type: 'select', options: PROVIDERS },
      { key: 'url', label: 'HTTPS URL', hint: 'https://github.com/owner/repository' },
      { key: 'baseBranch', label: 'Base branch', hint: 'defaults to main' },
      { key: 'privacyMode', label: 'Privacy mode', type: 'select', options: PRIVACY_MODES, hint: PRIVACY_MODE_HINT },
      { key: 'secretId', label: 'Credential (optional)', type: 'select', options: secretOptions, hint: 'Create the token in Secrets → Integrations' },
    ],
  )
  credentialsResetKey.value += 1
}

function editSource(source) {
  void boardStore.loadSecrets().catch(() => {})
  openEditor('source', { ...source, privacyMode: source.privacyMode ?? 'default', secretId: source.secretId ?? '', __existing: true }, 'Edit source', [
    { key: 'name', label: 'Name' },
    { key: 'url', label: 'HTTPS URL' },
    { key: 'baseBranch', label: 'Base branch' },
    { key: 'privacyMode', label: 'Privacy mode', type: 'select', options: PRIVACY_MODES, hint: PRIVACY_MODE_HINT },
    { key: 'secretId', label: 'Credential (optional)', type: 'select', options: secretOptions },
  ])
  credentialsResetKey.value += 1
}

function prepareSourceCredentials(current) {
  const entries = Array.isArray(current.draft.credentials) ? current.draft.credentials : []
  const filled = entries.filter((entry) => entry.name.trim() || entry.value)
  const incomplete = filled.find((entry) => !entry.name.trim() || !entry.value)
  if (incomplete) {
    return 'Credential name and value are required.'
  }
  current.draft.credentials = filled.map((entry) => ({ name: entry.name.trim(), value: entry.value }))
  return ''
}

function sourceSecretValues(current) {
  if (!Array.isArray(current?.draft?.credentials)) {
    return []
  }
  return current.draft.credentials
    .map((entry) => entry.value)
    .filter((value) => typeof value === 'string' && value.length > 0)
}

function clearSourceSecrets(current) {
  if (!Array.isArray(current?.draft?.credentials)) {
    return
  }
  current.draft.credentials = current.draft.credentials.map((entry) => ({ ...entry, value: '' }))
}

async function testSource() {
  const current = editor.value
  if (!current) {
    return
  }
  current.error = ''
  if (!current.draft.url) {
    current.error = 'HTTPS URL is required.'
    return
  }
  testing.value = true
  try {
    const result = await boardStore.probeRepository({
      provider: current.draft.provider || 'github',
      url: current.draft.url,
      secretId: current.draft.secretId || null,
    })
    if (result?.ok) {
      toast.success('Connection OK.')
    } else {
      current.error = result?.message || 'Could not reach the repository.'
    }
  } catch (problem) {
    current.error = problem?.message ?? 'Could not test the repository.'
  } finally {
    testing.value = false
  }
}

function normalizeBoard(board) {
  if (!board.name) {
    throw new Error('Name is required')
  }
  board.columns = (board.columns || []).map((column) => ({
    id: column.id || slugify(column.name),
    name: column.name,
    wip: column.wip ?? null,
    statusIds: column.statusIds || [],
  }))
  board.filters = board.filters || { statusIds: [] }
}

async function copyWorkflow(templateId, workflow) {
  const idMap = {}
  for (const status of boardStore.statusesOf(templateId)) {
    const saved = await boardStore.saveEntity('statuses', { workflowId: workflow.id, name: status.name, type: status.type, color: status.color, roleIds: status.roleIds || [] })
    idMap[status.id] = saved.id
  }
  for (const transition of boardStore.transitionsOf(templateId)) {
    if (transition.from === '*') {
      continue
    }
    await boardStore.saveEntity('transitions', {
      workflowId: workflow.id,
      from: transition.from === '*' ? '*' : idMap[transition.from],
      to: idMap[transition.to],
      type: transition.type,
    })
  }
  for (const type of boardStore.issueTypesOf(templateId)) {
    await boardStore.saveEntity('issueTypes', { workflowId: workflow.id, id: `${workflow.id}-${type.id}`, name: type.name, level: type.level, fields: type.fields })
  }
}

async function saveEditor() {
  const current = editor.value
  current.error = ''
  const secretValues = sourceSecretValues(current)
  try {
    if (current.kind === 'board') {
      normalizeBoard(current.draft)
    }
    if (current.kind === 'workflow') {
      const isNew = !current.draft.__existing
      const templateId = current.draft.templateId
      delete current.draft.templateId
      if (!isNew && !current.draft.id && current.draft.name) {
        current.draft.id = slugify(current.draft.name)
      }
      const workflow = await boardStore.saveEntity('workflows', current.draft)
      if (isNew && templateId) {
        await copyWorkflow(templateId, workflow)
      }
      editor.value = null
      return
    }
    if (current.kind === 'team' && current.draft.__existing && !current.draft.id && current.draft.name) {
      current.draft.id = slugify(current.draft.name)
    }
    if (current.kind === 'source' && current.draft.__existing && !current.draft.id) {
      current.draft.id = slugify(current.draft.name)
    }
    if (current.kind === 'source' && !current.draft.__existing) {
      const credentialError = prepareSourceCredentials(current)
      if (credentialError) {
        current.error = credentialError
        return
      }
    }
    await boardStore.saveEntity(collectionOf(current.kind), current.draft)
    editor.value = null
  } catch (problem) {
    if (current.kind === 'source') {
      clearSourceSecrets(current)
      credentialsResetKey.value += 1
    }
    const message = redactSecretValues(problem.message, secretValues)
    if (problem.field) {
      current.error = message
      return
    }
    toast.error(message)
  }
}

function collectionOf(kind) {
  return { workspace: 'workspaces', board: 'boards', workflow: 'workflows', team: 'teams', source: 'sources' }[kind]
}

async function removeEntity(kind, id, label) {
  const ok = await dialog.confirm({
    title: 'Delete?',
    message: `"${label}" will be removed.`,
    confirmLabel: 'Delete',
    danger: true,
  })
  if (!ok) return
  try {
    if (kind === 'workflow') {
      for (const status of boardStore.statusesOf(id)) await boardStore.removeEntity('statuses', status.id)
      for (const transition of boardStore.transitionsOf(id)) await boardStore.removeEntity('transitions', transition.id)
      for (const type of boardStore.issueTypesOf(id)) await boardStore.removeEntity('issueTypes', type.id)
    }
    if (kind === 'team') {
      for (const agent of boardStore.agentsOf(id)) await boardStore.removeEntity('agents', agent.id)
      for (const role of boardStore.rolesOf(id)) await boardStore.removeEntity('roles', role.id)
      for (const profile of boardStore.profilesOf(id)) await boardStore.removeEntity('profiles', profile.id)
    }
    await boardStore.removeEntity(collectionOf(kind), id)
    toast.success(`"${label}" deleted.`)
  } catch (problem) {
    toast.error(problem.message)
  }
}
</script>

<template>
  <aside
    id="app-sidebar"
    ref="sidebar"
    class="sidebar"
    :class="{ open, collapsed }"
    :role="isModal ? 'dialog' : undefined"
    :aria-modal="isModal ? 'true' : undefined"
    :aria-hidden="props.isMobile ? !open : undefined"
    aria-label="Menu"
  >
    <div class="brand">
      <span class="brand-icon"><EnsembleLogo variant="mark" /></span>
      <span>Ensemble</span>
      <button
        v-if="narrow && isMobile"
        class="icon-btn sidebar-close"
        type="button"
        title="Fechar menu"
        aria-label="Fechar menu"
        @click="emit('close')"
      >
        <AppIcon name="close" size="14" />
      </button>
    </div>

    <nav v-if="showRail" class="nav rail" aria-label="Pages">
      <template v-for="(leaves, index) in railLeaves" :key="leaves[0].key">
        <div v-if="index > 0" class="rail-divider" role="separator" aria-orientation="vertical"></div>
        <RouterLink v-for="leaf in leaves" :key="leaf.key" class="leaf rail-leaf" :to="leaf.to" :title="leaf.railTitle" :aria-label="leaf.railTitle" :aria-current="leaf.current ? 'page' : undefined">
          <AppIcon :name="leaf.icon" :size="18" />
        </RouterLink>
      </template>
    </nav>

    <nav v-else class="nav">
      <div class="nav-entry" title="Workspaces">
        <AppIcon name="workspace" size="18" />
        <span>Workspaces</span>
        <span class="entry-actions">
          <button class="icon-btn" title="New workspace (coming soon)" aria-label="New workspace (coming soon)" disabled><AppIcon name="plus" size="14" /></button>
        </span>
      </div>

      <div class="submenu">
        <div class="nav-entry" v-if="workspace" :title="workspace?.name">
          <AppIcon name="workspace" size="14" />
          <select
            v-if="session.workspaces.length > 1"
            class="workspace-switch"
            :value="session.workspaceId"
            aria-label="Active workspace"
            @change="switchWorkspace($event.target.value)"
          >
            <option v-for="candidate in session.workspaces" :key="candidate.id" :value="candidate.id">{{ candidate.name }}</option>
          </select>
          <span v-else>{{ workspace.name }}</span>
          <span class="entry-actions">
            <button class="icon-btn" title="Edit workspace" aria-label="Edit workspace" @click.stop="editWorkspace"><AppIcon name="edit" size="14" /></button>
          </span>
        </div>

        <div class="submenu">
          <!-- Boards -->
          <div
            class="nav-entry"
            :class="{ open: openBoards }"
            title="Boards"
            role="button"
            tabindex="0"
            :aria-expanded="openBoards"
            @click="openBoards = !openBoards"
            @keydown.enter.prevent.self="openBoards = !openBoards"
            @keydown.space.prevent.self="openBoards = !openBoards"
          >
            <AppIcon name="board" size="18" />
            <span>Boards</span>
            <AppIcon class="chevron" name="chevron" size="14" />
            <span class="entry-actions">
              <button class="icon-btn" title="New board" aria-label="New board" @click.stop="addBoard"><AppIcon name="plus" size="14" /></button>
            </span>
          </div>
          <div v-show="openBoards" class="submenu">
            <div v-for="entry in navigation.boards" :key="entry.entity.id" class="nav-entry">
              <RouterLink v-for="leaf in entry.leaves" :key="leaf.key" class="leaf" :to="leaf.to" :title="leaf.title">
                <AppIcon :name="leaf.icon" size="14" />
                <span class="label">{{ leaf.label }}</span>
                <span class="badge-id">{{ entry.entity.key || entry.entity.id }}</span>
              </RouterLink>
              <span class="entry-actions">
                <button class="icon-btn" title="Edit board" aria-label="Edit board" @click.stop="editBoard(entry.entity)"><AppIcon name="edit" size="14" /></button>
              </span>
            </div>
          </div>

          <!-- Workflows -->
          <div
            class="nav-entry"
            :class="{ open: openWorkflows }"
            title="Workflows"
            role="button"
            tabindex="0"
            :aria-expanded="openWorkflows"
            @click="openWorkflows = !openWorkflows"
            @keydown.enter.prevent.self="openWorkflows = !openWorkflows"
            @keydown.space.prevent.self="openWorkflows = !openWorkflows"
          >
            <AppIcon name="layers" size="18" />
            <span>Workflows</span>
            <AppIcon class="chevron" name="chevron" size="14" />
            <span class="entry-actions">
              <button class="icon-btn" title="New workflow" aria-label="New workflow" @click.stop="addWorkflow"><AppIcon name="plus" size="14" /></button>
            </span>
          </div>
          <div v-show="openWorkflows" class="submenu">
            <div v-for="entry in navigation.workflows" :key="entry.entity.id">
              <div class="nav-entry" :title="entry.entity.name">
                <AppIcon name="layers" size="14" />
                <span>{{ entry.entity.name }}</span>
                <span class="entry-actions">
                  <button class="icon-btn" title="Edit workflow" aria-label="Edit workflow" @click.stop="editWorkflow(entry.entity)"><AppIcon name="edit" size="14" /></button>
                </span>
              </div>
              <div class="submenu">
                <RouterLink v-for="leaf in entry.leaves" :key="leaf.key" class="leaf" :to="leaf.to" :title="leaf.title">
                  <AppIcon :name="leaf.icon" size="14" />
                  <span class="label">{{ leaf.label }}</span>
                </RouterLink>
              </div>
            </div>
          </div>

          <!-- Teams -->
          <div
            class="nav-entry"
            :class="{ open: openTeams }"
            title="Teams"
            role="button"
            tabindex="0"
            :aria-expanded="openTeams"
            @click="openTeams = !openTeams"
            @keydown.enter.prevent.self="openTeams = !openTeams"
            @keydown.space.prevent.self="openTeams = !openTeams"
          >
            <AppIcon name="agents" size="18" />
            <span>Teams</span>
            <AppIcon class="chevron" name="chevron" size="14" />
            <span class="entry-actions">
              <button class="icon-btn" title="New team" aria-label="New team" @click.stop="addTeam"><AppIcon name="plus" size="14" /></button>
            </span>
          </div>
          <div v-show="openTeams" class="submenu">
            <div v-for="entry in navigation.teams" :key="entry.entity.id">
              <div class="nav-entry" :title="entry.entity.name">
                <AppIcon name="agents" size="14" />
                <span>{{ entry.entity.name }}</span>
                <span class="entry-actions">
                  <button class="icon-btn" title="Edit team" aria-label="Edit team" @click.stop="editTeam(entry.entity)"><AppIcon name="edit" size="14" /></button>
                </span>
              </div>
              <div class="submenu">
                <RouterLink v-for="leaf in entry.leaves" :key="leaf.key" class="leaf" :to="leaf.to" :title="leaf.title">
                  <AppIcon :name="leaf.icon" size="14" />
                  <span class="label" :class="{ 'mono-label': isPeopleLeaf(leaf) }">{{ leaf.label }}</span>
                </RouterLink>
              </div>
            </div>
          </div>

          <!-- Sources -->
          <div
            class="nav-entry"
            :class="{ open: openSources }"
            title="Sources"
            role="button"
            tabindex="0"
            :aria-expanded="openSources"
            @click="openSources = !openSources"
            @keydown.enter.prevent.self="openSources = !openSources"
            @keydown.space.prevent.self="openSources = !openSources"
          >
            <AppIcon name="folder" size="18" />
            <span>Sources</span>
            <AppIcon class="chevron" name="chevron" size="14" />
            <span class="entry-actions">
              <button v-if="canManageSources" class="icon-btn" title="New source" aria-label="New source" @click.stop="addSource"><AppIcon name="plus" size="14" /></button>
            </span>
          </div>
          <div v-show="openSources" class="submenu">
            <p v-if="!sources.length" class="nav-empty">Add a repository</p>
            <div v-for="source in sources" :key="source.id" class="nav-entry" :title="source.name">
              <AppIcon name="folder" size="14" />
              <span class="label">{{ source.name }}</span>
              <span class="source-path" :title="source.url">{{ source.url }}</span>
              <span class="entry-actions">
                <template v-if="canManageSources">
                  <button class="icon-btn" title="Edit source" aria-label="Edit source" @click.stop="editSource(source)"><AppIcon name="edit" size="14" /></button>
                  <button class="icon-btn" title="Delete source" aria-label="Delete source" @click.stop="removeEntity('source', source.id, source.name)"><AppIcon name="delete" size="14" /></button>
                </template>
              </span>
            </div>
          </div>
          <RouterLink class="nav-entry" to="/secrets" title="Secrets">
            <AppIcon name="roles" size="18" />
            <span>Secrets</span>
          </RouterLink>
        </div>
      </div>

      <div class="nav-section-label">Platform</div>
      <RouterLink class="nav-entry" to="/models" title="Models">
        <AppIcon name="layers" size="18" />
        <span>Models</span>
      </RouterLink>
      <RouterLink class="nav-entry" to="/integrations" title="Integrations">
        <AppIcon name="layers" size="18" />
        <span>Integrations</span>
      </RouterLink>
      <RouterLink v-if="session.isAdmin" class="nav-entry" to="/api-reference" title="API Reference">
        <AppIcon name="issues" size="18" />
        <span>API Reference</span>
      </RouterLink>
    </nav>

    <p v-if="!collapsed" class="sidebar-version" :title="`Ensemble ${appVersion}`">{{ appVersion }}</p>

  </aside>
  <Teleport to="body">
    <EntityModal
      v-if="editor && editor.kind !== 'board'"
      :title="editor.title"
      :fields="editor.fields"
      :draft="editor.draft"
      :error="editor.error"
      :extra-label="editor.kind === 'source' ? 'Test connection' : ''"
      :extra-busy="testing"
      @extra="testSource"
      @save="saveEditor"
      @close="close"
    >
      <template #after>
        <SourceCredentialsEditor
          v-if="editor.kind === 'source'"
          :source-id="editor.draft.id"
          :existing="Boolean(editor.draft.__existing)"
          :credentials="editor.draft.credentials ?? []"
          :reset-key="credentialsResetKey"
          @update:credentials="editor.draft.credentials = $event"
        />
      </template>
    </EntityModal>
    <BoardEditor
      v-else-if="editor"
      :draft="editor.draft"
      :error="editor.error"
      @save="saveEditor"
      @close="close"
    />
  </Teleport>
</template>
