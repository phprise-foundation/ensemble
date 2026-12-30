<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { boardStore } from '../store/board.js'
import BoardColumn from '../components/BoardColumn.vue'
import EmptyState from '../components/EmptyState.vue'
import IssuePanel from '../components/IssuePanel.vue'
import IssueIdLabel from '../components/IssueIdLabel.vue'
import BoardSkeleton from '../components/skeletons/BoardSkeleton.vue'
import BacklogSkeleton from '../components/skeletons/BacklogSkeleton.vue'
import SearchSkeleton from '../components/skeletons/SearchSkeleton.vue'
import StatusBadge from '../components/StatusBadge.vue'
import AppIcon from '../components/AppIcon.vue'
import FieldLimit from '../components/FieldLimit.vue'
import FieldValueInput from '../components/FieldValueInput.vue'
import MarkdownTextarea from '../components/MarkdownTextarea.vue'
import { useFocusFallback } from '../composables/useFocusFallback.js'
import { statusOf } from '../lib/status.js'
import { toast } from '../store/toast.js'
import { DESCRIPTION_LIMIT, SUMMARY_LIMIT, countCharacters, limitError, limitExceeded } from '../../shared/limits.js'

const route = useRoute()

const dragIssueId = ref(null)
const dragOverColumn = ref(null)
const dropBefore = ref(null)
const editing = ref(false)
const draft = ref({})
const error = ref('')
const summaryInput = ref(null)
const summaryError = ref('')
const statusError = ref('')
const descriptionError = ref('')
const fieldErrors = ref({})
const descriptionOver = computed(() => limitExceeded(countCharacters(draft.value.description), DESCRIPTION_LIMIT))
const activeTab = ref('board')
const backlogIssues = ref([])
const backlogLoading = ref(false)
const searchQuery = ref('')
const searchResults = ref([])
const searchLoading = ref(false)
const boardRoot = ref(null)

useFocusFallback({
  root: boardRoot,
  itemSelector: '[data-issue-id]',
  groupSelector: '[data-column-id]',
  headerSelector: '[data-column-header]',
  sectionSelector: '[data-board-section]',
})

const board = computed(() => boardStore.board.value)
const columns = computed(() => boardStore.boardColumns.value)
const statuses = computed(() => boardStore.boardStatuses.value)
const issueTypes = computed(() => boardStore.boardIssueTypes.value)
const repositories = computed(() => boardStore.state.sources)
const selectableTypes = computed(() =>
  statuses.value.some((status) => status.type === 'initial') ? issueTypes.value : [],
)
const initialStatuses = computed(() =>
  statuses.value.filter((status) => status.type === 'initial'),
)
const hasTasks = computed(() =>
  columns.value.some((column) => boardStore.issuesForColumn(column.id).length > 0),
)
const useLanes = computed(() => {
  const workflow = (boardStore.state.workflows || []).find((candidate) => candidate.id === board.value?.workflowId)
  return Boolean(workflow?.wipLimit) && issueTypes.value.length > 0 && issueTypes.value.every((type) => (type.level ?? 0) >= 1)
})
const typeFields = computed(
  () => issueTypes.value.find((type) => type.id === draft.value.typeId)?.fields ?? [],
)
const dragIssue = computed(
  () => boardStore.state.issues.find((issue) => issue.id === dragIssueId.value) || null,
)
const backlogGroups = computed(() => {
  const ids = board.value?.backlogStatusIds ?? []
  return boardStore.boardStatuses.value
    .filter((status) => ids.includes(status.id))
    .map((status) => ({
      status,
      issues: backlogIssues.value.filter((issue) => issue.statusId === status.id),
    }))
    .filter((group) => group.issues.length)
})

watch(
  [() => route.params.boardId, () => boardStore.state.boards.length],
  () => {
    const id = typeof route.params.boardId === 'string' ? route.params.boardId : null
    activeTab.value = 'board'
    backlogIssues.value = []
    boardStore.setBoard(id)
  },
  { immediate: true },
)

async function openBacklog() {
  activeTab.value = 'backlog'
  if (!board.value) {
    return
  }
  backlogLoading.value = true
  try {
    backlogIssues.value = await boardStore.loadBacklog(board.value.id)
  } catch (error) {
    toast.error(error.message)
  } finally {
    backlogLoading.value = false
  }
}

async function runSearch() {
  const query = searchQuery.value.trim()
  if (query.length < 2) {
    searchResults.value = []
    return
  }
  searchLoading.value = true
  try {
    searchResults.value = await boardStore.searchIssues(query)
  } catch (error) {
    toast.error(error.message)
  } finally {
    searchLoading.value = false
  }
}

async function openFound(issue) {
  await boardStore.selectFound(issue)
  searchResults.value = []
  searchQuery.value = ''
}

let refreshTimer = null
let refreshTick = 0

async function refreshBoard() {
  if (typeof document !== 'undefined' && document.visibilityState !== 'visible') {
    return
  }
  if (dragIssueId.value || editing.value) {
    return
  }
  refreshTick++
  try {
    if (boardStore.state.needsRefresh || refreshTick % 12 === 0) {
      await boardStore.refresh()
    }
    if (activeTab.value === 'backlog' && board.value && refreshTick % 3 === 0) {
      backlogIssues.value = await boardStore.loadBacklog(board.value.id)
    }
  } catch {
    // keep the last good snapshot
  }
}

onMounted(() => {
  refreshTimer = setInterval(refreshBoard, 5000)
})

onUnmounted(() => {
  clearInterval(refreshTimer)
})

function createStatusIdFor(column) {
  return initialStatuses.value.find((status) => column.statusIds.includes(status.id))?.id ?? null
}

async function openCreate(statusId = null) {
  const requested = initialStatuses.value.find((status) => status.id === statusId)
  const nextStatusId = requested?.id ?? initialStatuses.value[0]?.id ?? ''
  draft.value = {
    boardId: board.value?.id,
    summary: '',
    description: '',
    typeId: selectableTypes.value[0]?.id ?? null,
    statusId: nextStatusId,
    assigneeId: null,
    repositoryId: '',
    fields: {},
  }
  error.value = ''
  summaryError.value = ''
  statusError.value = ''
  descriptionError.value = ''
  fieldErrors.value = {}
  editing.value = true
  await nextTick()
  draft.value.statusId = nextStatusId
  summaryInput.value?.focus()
}

watch(() => draft.value.summary, () => { summaryError.value = '' })
watch(() => draft.value.statusId, () => { statusError.value = '' })
watch(() => draft.value.description, () => { descriptionError.value = '' })
watch(
  () => draft.value.typeId,
  () => {
    draft.value.fields = {}
    draft.value.statusId = initialStatuses.value[0]?.id || ''
    fieldErrors.value = {}
  },
)
watch(selectableTypes, (types) => {
  if (!editing.value || types.some((type) => type.id === draft.value.typeId)) {
    return
  }
  draft.value.typeId = types[0]?.id ?? null
  draft.value.fields = {}
  draft.value.statusId = ''
})
watch(initialStatuses, (initials) => {
  if (!editing.value) return
  if (initials.some((status) => status.id === draft.value.statusId)) return
  draft.value.statusId = initials[0]?.id || ''
})

function applyFailure(failure) {
  if (failure.field === 'summary') {
    summaryError.value = failure.message
    return
  }
  if (failure.field === 'statusId') {
    statusError.value = failure.message
    return
  }
  if (failure.field === 'description') {
    descriptionError.value = failure.message
    return
  }
  if (typeof failure.field === 'string' && failure.field.startsWith('fields.')) {
    fieldErrors.value = { ...fieldErrors.value, [failure.field.slice('fields.'.length)]: failure.message }
    return
  }
  error.value = failure.message || 'Não foi possível criar a task.'
}

async function save() {
  error.value = ''
  summaryError.value = ''
  statusError.value = ''
  descriptionError.value = ''
  fieldErrors.value = {}
  if (!draft.value.summary) {
    summaryError.value = 'Summary is required.'
    summaryInput.value?.focus()
    return
  }
  if (!draft.value.typeId) {
    error.value = 'Nenhum tipo de issue disponível neste workflow.'
    return
  }
  if (!initialStatuses.value.length) return
  if (!draft.value.statusId) {
    statusError.value = 'Selecione um status inicial.'
    return
  }
  if (descriptionOver.value) {
    descriptionError.value = limitError('description', countCharacters(draft.value.description), DESCRIPTION_LIMIT)
    return
  }
  try {
    await boardStore.createIssue({
      issueTypeId: draft.value.typeId,
      summary: draft.value.summary,
      description: draft.value.description,
      ...(draft.value.assigneeId ? { assigneeId: draft.value.assigneeId } : {}),
      ...(draft.value.repositoryId ? { repositoryId: draft.value.repositoryId } : {}),
      ...(typeFields.value.length ? { fields: draft.value.fields } : {}),
    })
  } catch (failure) {
    applyFailure(failure)
    return
  }
  editing.value = false
}

const draggingColumnId = ref(null)
const columnDropTargetId = ref(null)

function onColumnDragStart(column) {
  draggingColumnId.value = column.id
  columnDropTargetId.value = null
}

function onColumnHeaderOver(column) {
  if (!draggingColumnId.value || draggingColumnId.value === column.id) {
    return
  }
  columnDropTargetId.value = column.id
}

function onColumnDragEnd() {
  draggingColumnId.value = null
  columnDropTargetId.value = null
}

async function onColumnDrop(targetColumn) {
  const draggedId = draggingColumnId.value
  onColumnDragEnd()
  if (!draggedId || draggedId === targetColumn.id) {
    return
  }
  const ordered = columns.value.slice()
  const from = ordered.findIndex((column) => column.id === draggedId)
  const to = ordered.findIndex((column) => column.id === targetColumn.id)
  if (from < 0 || to < 0) {
    return
  }
  const [moved] = ordered.splice(from, 1)
  ordered.splice(to, 0, moved)
  try {
    await boardStore.reorderColumns(board.value.id, ordered.map((column) => column.id))
  } catch (problem) {
    toast.error(problem.message)
  }
}

function startDrag(issue) {
  dragIssueId.value = issue.id
}

function endDrag() {
  dragIssueId.value = null
  dragOverColumn.value = null
  dropBefore.value = null
}

function onColumnOver(columnId) {
  if (!dragIssueId.value) {
    return
  }
  dragOverColumn.value = columnId
  dropBefore.value = null
}

function onCardOver(columnId, issueId) {
  if (!dragIssueId.value) {
    return
  }
  dragOverColumn.value = columnId
  dropBefore.value = issueId
}

function invalid(columnId) {
  return Boolean(dragIssue.value) && dragOverColumn.value === columnId && !boardStore.canEnterColumn(dragIssue.value.statusId, columnId)
}

async function drop(columnId, beforeId) {
  const id = dragIssueId.value
  if (!id) {
    return
  }
  const issue = boardStore.state.issues.find((candidate) => candidate.id === id)
  if (!issue || !boardStore.canEnterColumn(issue.statusId, columnId)) {
    return endDrag()
  }
  const column = columns.value.find((candidate) => candidate.id === columnId)
  const sameColumn = column.statusIds.includes(issue.statusId)
  let statusId = issue.statusId
  if (!sameColumn) {
    statusId = column.statusIds.find((candidate) => boardStore.canUserMove(issue.statusId, candidate))
  }
  const payload = { columnId, statusId }
  if (sameColumn) {
    const list = boardStore
      .issuesForColumn(columnId)
      .filter((candidate) => candidate.id !== id && candidate.statusId === issue.statusId)
    let index = list.length
    if (beforeId) {
      const position = list.findIndex((candidate) => candidate.id === beforeId)
      if (position >= 0) {
        index = position
      }
    }
    payload.position = index
  }
  try {
    await boardStore.moveIssue(id, payload)
  } catch (problem) {
    toast.error(problem.message)
  } finally {
    endDrag()
  }
}
</script>

<template>
  <div class="board-layout">
    <div ref="boardRoot" class="board-main" data-board-section tabindex="-1">
      <div class="board-toolbar">
        <strong>{{ board?.name || 'Board' }}</strong>
        <div class="board-tabs">
          <button class="board-tab" :class="{ active: activeTab === 'board' }" @click="activeTab = 'board'">Board</button>
          <button class="board-tab" :class="{ active: activeTab === 'backlog' }" @click="openBacklog">Backlog</button>
        </div>
        <span class="spacer"></span>
        <div class="board-search">
          <input v-model="searchQuery" type="search" placeholder="Search all issues…" @keyup.enter="runSearch" />
          <button class="button ghost" :disabled="searchLoading" @click="runSearch">Search</button>
        </div>
        <button v-if="columns.length" class="button" @click="openCreate">
          <AppIcon name="plus" size="16" /> New task
        </button>
      </div>

      <SearchSkeleton v-if="searchLoading" />
      <div v-else-if="searchResults.length" class="board-search-results">
        <button
          v-for="issue in searchResults"
          :key="issue.id"
          class="search-result"
          :data-issue-id="issue.id"
          @click="openFound(issue)"
        >
          <IssueIdLabel :issue-key="issue.key" :issue-type-id="issue.issueTypeId" />
          <span>{{ issue.summary }}</span>
          <StatusBadge :status="statusOf(issue.statusId)" />
          <span v-if="issue.archived" class="badge">archived</span>
        </button>
      </div>

      <BoardSkeleton v-if="boardStore.state.loading" />
      <p v-else-if="boardStore.state.error" class="error pad">{{ boardStore.state.error }}</p>

      <BacklogSkeleton v-else-if="activeTab === 'backlog' && backlogLoading" />
      <div v-else-if="activeTab === 'backlog'" class="backlog">
        <EmptyState
          v-if="!backlogGroups.length"
          message="No tasks in the backlog."
          action-label="Create task"
          @action="openCreate()"
        />
        <div v-for="group in backlogGroups" :key="group.status.id" class="backlog-group">
          <h3><StatusBadge :status="group.status" /> <span class="muted small">{{ group.issues.length }}</span></h3>
          <button
            v-for="issue in group.issues"
            :key="issue.id"
            class="backlog-card"
            :data-issue-id="issue.id"
            @click="openFound(issue)"
          >
            <IssueIdLabel :issue-key="issue.key" :issue-type-id="issue.issueTypeId" />
            <span>{{ issue.summary }}</span>
            <span v-if="issue.archived" class="badge">archived</span>
          </button>
        </div>
      </div>

      <template v-else>
        <EmptyState
          v-if="!columns.length && board"
          message="This board has no columns yet."
          action-label="Configure columns"
          :to="{ name: 'columns', params: { boardId: board?.id } }"
        />
        <EmptyState
          v-else-if="!hasTasks"
          message="No tasks on this board yet."
          action-label="Create first task"
          @action="openCreate()"
        />
        <div v-if="columns.length" class="columns">
          <BoardColumn
            v-for="column in columns"
            :key="column.id"
            :column="column"
            :drag-issue-id="dragIssueId"
            :drag-over="dragOverColumn === column.id"
            :invalid="invalid(column.id)"
            :drop-before="dragOverColumn === column.id ? dropBefore : null"
            :column-dragging="draggingColumnId === column.id"
            :column-drop-target="columnDropTargetId === column.id"
            :suppress-empty="!hasTasks"
            :create-status-id="createStatusIdFor(column)"
            :lanes="useLanes"
            @over="onColumnOver"
            @drop="drop(column.id, null)"
            @drag-start="startDrag"
            @drag-end="endDrag"
            @card-over="(issueId) => onCardOver(column.id, issueId)"
            @card-drop="(issueId) => drop(column.id, issueId)"
            @column-drag-start="onColumnDragStart"
            @column-over="onColumnHeaderOver"
            @column-drag-end="onColumnDragEnd"
            @column-drop="onColumnDrop"
            @create="openCreate"
          />
        </div>
      </template>
    </div>

    <IssuePanel />

    <div v-if="editing" class="modal" @click.self="editing = false">
      <div class="modal-card new-task-modal">
        <header class="modal-header">
          <h3>New task</h3>
          <button class="icon-btn" title="Close" aria-label="Close" @click="editing = false"><AppIcon name="close" size="20" /></button>
        </header>
        <div class="modal-body">
          <p v-if="!initialStatuses.length" id="create-no-initial" class="error field-error" role="alert">
            Este workflow não tem status inicial. A criação de task está bloqueada.
          </p>
          <label class="field" for="create-summary">
            <span>Summary</span>
            <input
              id="create-summary"
              ref="summaryInput"
              type="text"
              v-model="draft.summary"
              :maxlength="SUMMARY_LIMIT"
              :aria-invalid="Boolean(summaryError)"
              aria-describedby="create-summary-limit"
            />
            <FieldLimit
              id="create-summary-limit"
              field="summary"
              :text="draft.summary"
              :limit="SUMMARY_LIMIT"
              :error="summaryError"
            />
          </label>
          <div class="field">
            <label for="create-description">Description</label>
            <MarkdownTextarea
              id="create-description"
              v-model="draft.description"
              :rows="5"
              aria-label="Description"
              described-by="create-description-limit"
              :aria-invalid="descriptionOver || Boolean(descriptionError)"
            />
            <FieldLimit
              id="create-description-limit"
              field="description"
              :text="draft.description"
              :limit="DESCRIPTION_LIMIT"
              :error="descriptionError"
            />
          </div>
          <label class="field" for="create-type">
            <span>Type</span>
            <select id="create-type" v-model="draft.typeId">
              <option v-for="type in issueTypes" :key="type.id" :value="type.id">{{ type.name }}</option>
            </select>
          </label>
          <label class="field" for="create-status">
            <span>Status</span>
            <select
              id="create-status"
              v-model="draft.statusId"
              :disabled="!initialStatuses.length"
              :aria-invalid="Boolean(statusError)"
              :aria-describedby="statusError ? 'create-status-error' : undefined"
            >
              <option v-for="status in initialStatuses" :key="status.id" :value="status.id">
                {{ status.name }}
              </option>
            </select>
          </label>
          <p v-if="statusError" id="create-status-error" class="error field-error" role="alert">
            {{ statusError }}
          </p>
          <FieldValueInput
            v-for="field in typeFields"
            :key="field.id"
            v-model="draft.fields[field.key]"
            :field="field"
          >
            <small v-if="fieldErrors[field.key]" class="error">{{ fieldErrors[field.key] }}</small>
          </FieldValueInput>
          <label class="field" for="create-assignee">
            <span>Assignee</span>
            <select id="create-assignee" v-model="draft.assigneeId">
              <option :value="null">Unassigned</option>
              <option v-for="agent in boardStore.state.agents" :key="agent.id" :value="agent.id">{{ agent.name }}</option>
            </select>
          </label>
          <label class="field" for="create-repository">
            <span>Repository (optional)</span>
            <select id="create-repository" v-model="draft.repositoryId">
              <option value="">No repository (scratch)</option>
              <option v-for="repository in repositories" :key="repository.id" :value="repository.id">
                {{ repository.name }}
              </option>
            </select>
          </label>
          <p v-if="!draft.repositoryId" class="muted small">
            Tasks without a repository run in a scratch workdir and are not executed by agents.
          </p>
          <p v-if="error" id="create-form-error" class="error" role="alert">{{ error }}</p>
        </div>
        <footer class="modal-footer">
          <button class="button ghost" @click="editing = false">Cancel</button>
          <button class="button" :disabled="!initialStatuses.length || descriptionOver" @click="save"><AppIcon name="check" size="16" /> Create</button>
        </footer>
      </div>
    </div>
  </div>
</template>
