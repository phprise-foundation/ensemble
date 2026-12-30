<script setup>
import { computed, nextTick, onMounted, onUnmounted, ref, watch } from 'vue'
import { boardStore } from '../store/board.js'
import AppIcon from './AppIcon.vue'
import Avatar from './Avatar.vue'
import AssigneePicker from './AssigneePicker.vue'
import FieldLimit from './FieldLimit.vue'
import FieldValueInput from './FieldValueInput.vue'
import MarkdownText from './MarkdownText.vue'
import MarkdownTextarea from './MarkdownTextarea.vue'
import IssueBreadcrumb from './IssueBreadcrumb.vue'
import IssueChildren from './IssueChildren.vue'
import IssueCredentials from './IssueCredentials.vue'
import IssueHistory from './IssueHistory.vue'
import IssueKeyLink from './IssueKeyLink.vue'
import StatusBadge from './StatusBadge.vue'
import { focusElement, useFocusFallback } from '../composables/useFocusFallback.js'
import { formatCommentTimestamp, resolveAuthor } from '../lib/comment-author.js'
import { canManageIssueCredentials } from '../lib/credentials.js'
import { ancestorChain, childrenOf, parentCandidates } from '../lib/hierarchy.js'
import { statusOf } from '../lib/status.js'
import { session } from '../store/session.js'
import { toast } from '../store/toast.js'
import { dialog } from '../store/dialog.js'
import {
  COMMENT_LIMIT,
  DESCRIPTION_LIMIT,
  countCharacters,
  limitError,
  limitExceeded,
} from '../../shared/limits.js'

const props = defineProps({
  standalone: { type: Boolean, default: false },
})
const issue = boardStore.selectedIssue
const canUseCredentials = computed(() => canManageIssueCredentials(session))
const panel = ref(null)
const summaryInput = ref(null)
const comment = ref('')
const commentInput = ref(null)
const mentionOpen = ref(false)
const mentionSearch = ref('')
const mentionIndex = ref(0)
const mentionUsed = ref(false)
const activeTab = ref('comments')
const commentsTab = ref(null)
const historyTab = ref(null)
const focusFallback = useFocusFallback()

useFocusFallback({
  root: panel,
  groupSelector: '.panel-tabs',
  headerSelector: '.tabs',
  sectionSelector: '.issue-panel',
})
const commentsBody = ref(null)
const pendingComments = ref([])
let commentsTimer = null

const TABS = [
  { id: 'comments', ref: commentsTab },
  { id: 'history', ref: historyTab },
]

const editingSummary = ref(false)
const summaryDraft = ref('')
const summaryError = ref('')
const editingDescription = ref(false)
const descriptionDraft = ref('')
const descriptionError = ref('')
const descriptionLength = computed(() => countCharacters(descriptionDraft.value))
const descriptionOver = computed(() => limitExceeded(descriptionLength.value, DESCRIPTION_LIMIT))

const commentPayload = computed(() => comment.value.trim())
const commentLength = computed(() => countCharacters(commentPayload.value))
const commentOver = computed(() => limitExceeded(commentLength.value, COMMENT_LIMIT))
const commentError = ref('')
const buyInTransition = ref(null)
const buyInBudget = ref('')
const fieldsDraft = ref({})
const fieldsSaving = ref(false)
const fieldsError = ref('')
const parentSaving = ref(false)
const parentError = ref('')

const commentRows = computed(() =>
  [...issue.value.comments]
    .sort((left, right) => Date.parse(right.at ?? 0) - Date.parse(left.at ?? 0))
    .map((entry) => ({
    id: entry.id,
    author: resolveAuthor({
      agents: boardStore.state.agents,
      user: {
        login: session.login,
        displayName: session.displayName,
        avatar: session.avatar,
        avatarColor: session.avatarColor,
      },
      author: entry.author,
    }),
    at: formatCommentTimestamp(entry.at),
    body: entry.body,
  })),
)

const status = computed(() => (issue.value ? statusOf(issue.value.statusId) : null))
const statusName = (id) => boardStore.status(id)?.name || id
const statusColor = (id) => boardStore.status(id)?.color || 'var(--border)'
const agent = computed(() => (issue.value ? boardStore.agent(issue.value.assigneeId) : null))
const role = computed(() => (agent.value ? agent.value.roleIds.map((id) => boardStore.role(id)?.name).filter(Boolean).join(', ') : ''))
const targets = computed(() => (issue.value ? boardStore.userTargets(issue.value.statusId, issue.value.issueTypeId) : []))
const transitions = computed(() => (issue.value && typeof boardStore.userTransitions === 'function' ? boardStore.userTransitions(issue.value.statusId, issue.value.issueTypeId) : []))
const overdue = computed(() => (issue.value ? boardStore.isOverdue(issue.value) : false))
const typeFields = computed(
  () => (issue.value ? boardStore.issueType(issue.value.issueTypeId)?.fields ?? [] : []),
)
const fieldsDirty = computed(
  () => Boolean(issue.value) && JSON.stringify(fieldsDraft.value) !== JSON.stringify(issue.value.fields ?? {}),
)
const currentLevel = computed(() =>
  issue.value ? boardStore.issueType(issue.value.issueTypeId)?.level ?? 0 : 0,
)
const hierarchy = computed(() => ancestorChain(boardStore.state.issues, issue.value))
const parentOptions = computed(() =>
  parentCandidates(boardStore.state.issues, issue.value, (issueTypeId) => boardStore.issueType(issueTypeId)?.level ?? null),
)
const children = computed(() => childrenOf(boardStore.state.issues, issue.value))
const pullRequestUrl = computed(() => {
  const runs = issue.value?.runs ?? []
  return [...runs].reverse().find((run) => run.pullRequestUrl)?.pullRequestUrl ?? null
})
const repositories = computed(() => boardStore.state.sources ?? [])
const repository = computed(
  () => repositories.value.find((candidate) => candidate.id === issue.value?.repositoryId) ?? null,
)
const workdirState = computed(() => issue.value?.workdirState ?? null)
const runs = computed(() =>
  (issue.value?.runs ?? []).slice().sort((left, right) => Date.parse(right.createdAt) - Date.parse(left.createdAt)),
)
const repositoryDraft = ref('')
const attaching = ref(false)
const resolving = ref('')
const mergeState = ref(null)
const mergeChecking = ref(false)
const mergeError = ref('')
const requesting = ref(false)
const merging = ref(false)
const archiving = ref(false)
let runPoll = null

watch(
  () => (issue.value?.runs ?? []).some((run) => run.state === 'claimed' || run.state === 'running'),
  (active) => {
    if (runPoll) {
      clearInterval(runPoll)
      runPoll = null
    }
    if (active) {
      runPoll = setInterval(() => {
        if (typeof document !== 'undefined' && document.visibilityState !== 'visible') return
        void refreshRuns().catch(() => {})
      }, 5000)
    }
  },
  { immediate: true },
)

onUnmounted(() => {
  if (runPoll) {
    clearInterval(runPoll)
    runPoll = null
  }
})
const mentionCandidates = computed(() => {
  const query = mentionSearch.value.toLowerCase()
  const people = [
    ...boardStore.state.agents.map((agent) => ({
      id: agent.id,
      name: agent.name,
      image: agent.portrait ?? null,
      color: agent.avatarColor,
    })),
    {
      id: 'user',
      name: session.displayName || session.login,
      image: session.avatar || null,
      color: session.avatarColor,
    },
  ]
  const seen = new Set()
  return people.filter((person) => {
    const key = person.name.toLowerCase()
    if (!person.name || seen.has(key) || !key.includes(query)) {
      return false
    }
    seen.add(key)
    return true
  })
})

watch(
  () => issue.value?.id,
  () => {
    rememberPanelTrigger()
    activeTab.value = 'comments'
    editingSummary.value = false
    editingDescription.value = false
    descriptionDraft.value = ''
    descriptionError.value = ''
    fieldsDraft.value = JSON.parse(JSON.stringify(issue.value?.fields ?? {}))
    fieldsError.value = ''
    parentError.value = ''
    mentionOpen.value = false
    mentionUsed.value = false
    mentionSearch.value = ''
    repositoryDraft.value = ''
    resolving.value = ''
    mergeState.value = null
    mergeError.value = ''
    nextTick(() => panel.value?.focus())
  },
  { immediate: true },
)
watch(descriptionDraft, () => { descriptionError.value = '' })
watch(comment, () => { commentError.value = '' })

function agentName(id) {
  return boardStore.agent(id)?.name ?? id
}

function formatRunTime(value) {
  return value ? new Date(value).toLocaleString() : '—'
}

async function attachRepository() {
  if (!repositoryDraft.value) return
  attaching.value = true
  try {
    await boardStore.attachRepository(issue.value.id, repositoryDraft.value)
    toast.success('Repository attached.')
    repositoryDraft.value = ''
  } catch (failure) {
    toast.error(failure?.message ?? 'Could not attach the repository.')
  } finally {
    attaching.value = false
  }
}

async function resolveWorkdir(strategy) {
  resolving.value = strategy
  try {
    await boardStore.resolveWorkdir(issue.value.id, strategy)
    toast.success('Workdir resolved.')
  } catch (failure) {
    toast.error(failure?.message ?? 'Could not resolve the workdir.')
  } finally {
    resolving.value = ''
  }
}

async function refreshRuns() {
  if (issue.value) {
    await boardStore.refreshIssueRuns(issue.value.id)
  }
}

async function toggleArchive() {
  if (!issue.value || archiving.value) {
    return
  }
  archiving.value = true
  try {
    const updated = await boardStore.setArchived(issue.value.id, !issue.value.archived)
    toast.success(updated.archived ? 'Issue archived.' : 'Issue restored.')
  } catch (error) {
    toast.error(error.message)
  } finally {
    archiving.value = false
  }
}

async function mergePullRequest() {
  if (!issue.value?.readyToMerge || merging.value) {
    return
  }
  const confirmed = await dialog.confirm({
    title: 'Merge pull request?',
    message: 'The pull request is merged, the work branch is deleted and the issue moves to Done.',
    confirmLabel: 'Merge',
  })
  if (!confirmed) {
    return
  }
  merging.value = true
  try {
    const result = await boardStore.mergeIssue(issue.value.id)
    toast.success(result?.merge?.branchDeleted ? 'Pull request merged and branch deleted.' : 'Pull request merged.')
    await loadMergeState()
  } catch (failure) {
    toast.error(failure?.message ?? 'Could not merge the pull request.')
    await loadMergeState()
  } finally {
    merging.value = false
  }
}

async function loadMergeState() {
  mergeState.value = null
  mergeError.value = ''
  if (!issue.value?.readyToMerge || !issue.value?.canMerge) {
    mergeChecking.value = false
    return
  }
  mergeChecking.value = true
  try {
    const payload = await boardStore.mergeState(issue.value.id)
    mergeState.value = payload?.merge ?? null
  } catch (failure) {
    mergeError.value = failure?.message ?? 'Could not check the pull request.'
  } finally {
    mergeChecking.value = false
  }
}

async function unblockIssue() {
  try {
    await boardStore.updateIssue(issue.value.id, { blocked: false })
    toast.success('Issue unblocked.')
  } catch (failure) {
    toast.error(failure?.message ?? 'Could not unblock the issue.')
  }
}

async function requestRun() {
  if (!issue.value?.assigneeId) {
    toast.error('Assign an agent before running this issue.')
    return
  }
  requesting.value = true
  try {
    await boardStore.requestRun(issue.value.id)
    toast.success('Run requested.')
  } catch (failure) {
    toast.error(failure?.message ?? 'Could not request a run.')
  } finally {
    requesting.value = false
  }
}

async function saveFields() {
  if (!fieldsDirty.value || fieldsSaving.value) return
  fieldsSaving.value = true
  fieldsError.value = ''
  try {
    await boardStore.updateIssue(issue.value.id, { fields: fieldsDraft.value })
    toast.success('Fields saved.')
  } catch (failure) {
    fieldsError.value = failure?.message ?? 'Could not save the fields.'
  } finally {
    fieldsSaving.value = false
  }
}

function selectTab(tabId) {
  activeTab.value = tabId
  nextTick(() => focusActiveTab(tabId))
}

function focusActiveTab(tabId) {
  focusElement(TABS.find((tab) => tab.id === tabId)?.ref.value)
}

function focusInsideTabPanel() {
  const tabPanel = document.activeElement?.closest?.('[role="tabpanel"]')
  return Boolean(tabPanel && panel.value?.contains(tabPanel))
}

watch(activeTab, (tabId) => {
  const focusedTab = TABS.find((tab) => tab.ref.value === document.activeElement)
  if (focusedTab && focusedTab.id !== tabId) {
    nextTick(() => focusActiveTab(tabId))
    return
  }
  if (focusInsideTabPanel()) {
    nextTick(() => focusActiveTab(tabId))
  }
})

watch(
  issue,
  (current, previous) => {
    if (!current && previous) {
      focusAfterPanelClose(previous.id, previous.statusId)
    }
  },
  { flush: 'post' },
)

function rememberPanelTrigger() {
  if (panel.value?.contains(document.activeElement)) {
    return
  }
  focusFallback.remember(document.activeElement)
}

function boardCard(issueId) {
  return Array.from(document.querySelectorAll('[data-issue-id]'))
    .find((card) => card.dataset.issueId === issueId) ?? null
}

function columnFor(statusId) {
  const columnId = boardStore.columnOf?.(statusId)
  return Array.from(document.querySelectorAll('[data-column-id]'))
    .find((column) => column.dataset.columnId === columnId) ?? null
}

function focusColumnFallback(statusId) {
  const column = columnFor(statusId)
  if (focusElement(column?.querySelector('[data-issue-id]'))) {
    return
  }
  if (focusElement(column?.querySelector('[data-column-header]'))) {
    return
  }
  if (focusElement(document.querySelector('[data-board-section]'))) {
    return
  }
  focusElement(document.querySelector('[data-view-focus]') ?? document.querySelector('main'))
}

function focusAfterPanelClose(issueId, statusId) {
  if (focusElement(boardCard(issueId))) {
    return
  }
  if (focusFallback.restore()) {
    return
  }
  focusColumnFallback(statusId)
}

async function closePanel() {
  const closedIssueId = issue.value?.id
  const statusId = issue.value?.statusId
  boardStore.clearSelection()
  await nextTick()
  focusAfterPanelClose(closedIssueId, statusId)
}

function onTabKeydown(event) {
  if (event.key === 'ArrowRight' || event.key === 'ArrowLeft' || event.key === 'Home' || event.key === 'End') {
    event.preventDefault()
  }
  const offset = event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0
  if (offset !== 0) {
    const current = TABS.findIndex((tab) => tab.id === activeTab.value)
    const next = (current + offset + TABS.length) % TABS.length
    selectTab(TABS[next].id)
    return
  }
  if (event.key === 'Home') {
    selectTab(TABS[0].id)
    return
  }
  if (event.key === 'End') {
    selectTab(TABS[TABS.length - 1].id)
    return
  }
  if (event.key === 'Enter' || event.key === ' ') {
    event.preventDefault()
    event.target.click()
  }
}

async function pollComments() {
  if (!issue.value || comment.value.trim() !== '' || activeTab.value !== 'comments') {
    return
  }
  if (typeof document !== 'undefined' && document.visibilityState !== 'visible') {
    return
  }
  try {
    const added = await boardStore.fetchNewComments(issue.value.id)
    if (added.length === 0) {
      return
    }
    const scroller = panel.value
    if (!scroller || scroller.scrollTop <= 8) {
      boardStore.addComments(issue.value.id, added)
      await nextTick()
      if (scroller) scroller.scrollTop = 0
      return
    }
    const wasEmpty = pendingComments.value.length === 0
    const previousTop = scroller.scrollTop
    const previousHeight = scroller.scrollHeight
    pendingComments.value = [...added, ...pendingComments.value]
    if (wasEmpty) {
      await nextTick()
      scroller.scrollTop = previousTop + Math.max(0, scroller.scrollHeight - previousHeight)
    }
  } catch {
    // keep the last comments on transient failures
  }
}

function showPendingComments() {
  if (!issue.value || pendingComments.value.length === 0) {
    return
  }
  boardStore.addComments(issue.value.id, pendingComments.value)
  pendingComments.value = []
  void nextTick(() => {
    commentsBody.value?.scrollIntoView?.({ block: 'start' })
  })
}

watch(() => issue.value?.id, () => {
  pendingComments.value = []
})
watch(
  () => [issue.value?.id, issue.value?.readyToMerge, issue.value?.canMerge],
  loadMergeState,
  { immediate: true },
)

onMounted(() => {
  commentsTimer = setInterval(pollComments, 5000)
})

onUnmounted(() => clearInterval(commentsTimer))

async function applyTransition(transition) {
  if (transition.collectsBudget) {
    buyInTransition.value = transition
    buyInBudget.value = ''
    return
  }
  const statusId = transition.toStatusId ?? transition.to
  await boardStore.moveIssue(issue.value.id, { statusId, columnId: boardStore.columnOf(statusId) })
}

async function confirmBuyIn() {
  const transition = buyInTransition.value
  if (!transition) return
  const value = buyInBudget.value.trim()
  if (!/^\d+(\.\d{1,2})?$/.test(value)) {
    toast.error('Enter an approved budget in USDT with up to two decimals.')
    return
  }
  const statusId = transition.toStatusId ?? transition.to
  try {
    await boardStore.moveIssue(issue.value.id, {
      statusId,
      columnId: boardStore.columnOf(statusId),
      budget: { approvedUsdt: value },
    })
    buyInTransition.value = null
  } catch (failure) {
    toast.error(failure.message)
  }
}

function cancelBuyIn() {
  buyInTransition.value = null
}

async function changeStatus(event) {
  const statusId = event.target.value
  const transition = transitions.value.find((candidate) => (candidate.toStatusId ?? candidate.to) === statusId)
  if (transition) {
    await applyTransition(transition)
    return
  }
  await boardStore.moveIssue(issue.value.id, { columnId: boardStore.columnOf(statusId), statusId })
}

async function changeAssignee(assigneeId) {
  await boardStore.updateIssue(issue.value.id, { assigneeId: assigneeId || null })
}

function selectParent(event) {
  const select = event.target
  const next = select.value || null
  const current = issue.value.parentKey ?? null
  if (next === current) {
    select.value = current ?? ''
    return
  }
  void saveParent({ select, next, current })
}

async function saveParent({ select, next, current }) {
  parentSaving.value = true
  parentError.value = ''
  try {
    await boardStore.updateIssue(issue.value.id, { parentKey: next })
    toast.success(next ? 'Parent updated.' : 'Parent removed.')
  } catch (failure) {
    select.value = current ?? ''
    reportParentFailure(failure)
  } finally {
    parentSaving.value = false
  }
}

function reportParentFailure(failure) {
  const inline = failure?.status === 422 && failure?.field === 'parentKey'
  parentError.value = inline ? failure.message : ''
  if (!inline) {
    toast.error(failure?.message ?? 'Could not change the parent.')
  }
}

function onCommentInput(event) {
  const value = event.target.value
  const caret = event.target.selectionStart ?? value.length
  const before = value.slice(0, caret)
  const match = before.match(/(?:^|\s)@([^\s@]*)$/)
  if (!match || mentionUsed.value) {
    mentionOpen.value = false
    return
  }
  mentionSearch.value = match[1]
  mentionIndex.value = 0
  mentionOpen.value = true
}

function onCommentKeydown(event) {
  if (!mentionOpen.value) {
    return
  }
  if (event.key === 'Escape') {
    mentionOpen.value = false
    return
  }
  if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
    if (!mentionCandidates.value.length) {
      return
    }
    event.preventDefault()
    const offset = event.key === 'ArrowDown' ? 1 : -1
    mentionIndex.value =
      (mentionIndex.value + offset + mentionCandidates.value.length) % mentionCandidates.value.length
    return
  }
  if (event.key === 'Enter' && mentionCandidates.value.length) {
    event.preventDefault()
    chooseMention(mentionCandidates.value[mentionIndex.value] ?? mentionCandidates.value[0])
  }
}

function chooseMention(person) {
  const input = commentInput.value?.textarea ?? commentInput.value
  const caret = input?.selectionStart ?? comment.value.length
  const before = comment.value.slice(0, caret).replace(/(?:^|\s)@[^\s@]*$/, (token) => {
    const prefix = token.startsWith('@') ? '' : token.charAt(0)
    return `${prefix}@${person.name} `
  })
  comment.value = before + comment.value.slice(caret)
  mentionOpen.value = false
  mentionUsed.value = true
  nextTick(() => {
    input?.focus()
    input?.setSelectionRange(before.length, before.length)
  })
}

function startSummaryEdit() {
  summaryDraft.value = issue.value.summary ?? ''
  summaryError.value = ''
  editingSummary.value = true
  nextTick(() => summaryInput.value?.focus())
}

function cancelSummaryEdit() {
  editingSummary.value = false
  summaryDraft.value = ''
  summaryError.value = ''
}

async function saveSummary() {
  if (!summaryDraft.value.trim()) {
    summaryError.value = 'The summary is required.'
    return
  }
  try {
    await boardStore.updateIssue(issue.value.id, { summary: summaryDraft.value.trim() })
  } catch (failure) {
    summaryError.value = failure.message
    return
  }
  editingSummary.value = false
  summaryDraft.value = ''
  summaryError.value = ''
}

function startDescriptionEdit() {
  descriptionDraft.value = issue.value.description ?? ''
  descriptionError.value = ''
  editingDescription.value = true
}

function cancelDescriptionEdit() {
  editingDescription.value = false
  descriptionDraft.value = ''
  descriptionError.value = ''
}

async function saveDescription() {
  if (descriptionOver.value) {
    descriptionError.value = limitError('description', descriptionLength.value, DESCRIPTION_LIMIT)
    return
  }
  try {
    await boardStore.updateIssue(issue.value.id, { description: descriptionDraft.value })
  } catch (failure) {
    descriptionError.value = failure.message
    return
  }
  editingDescription.value = false
  descriptionDraft.value = ''
  descriptionError.value = ''
}

async function submitComment() {
  if (!commentPayload.value) {
    return
  }
  if (commentOver.value) {
    commentError.value = limitError('comment', commentLength.value, COMMENT_LIMIT)
    return
  }
  const scroller = panel.value
  const previousTop = scroller?.scrollTop ?? 0
  const previousHeight = scroller?.scrollHeight ?? 0
  try {
    await boardStore.addComment(issue.value.id, commentPayload.value)
  } catch (failure) {
    commentError.value = failure.message
    return
  }
  comment.value = ''
  commentError.value = ''
  mentionOpen.value = false
  mentionUsed.value = false
  if (scroller && previousTop > 8) {
    await nextTick()
    scroller.scrollTop = previousTop + Math.max(0, scroller.scrollHeight - previousHeight)
  }
}

</script>

<template>
  <aside ref="panel" class="issue-panel" :class="{ standalone: props.standalone }" tabindex="-1" v-if="issue">
    <header class="panel-header">
      <IssueKeyLink class="card-id" :issue="issue" colored />
      <div class="spacer"></div>
      <button v-if="!props.standalone" class="icon-btn" title="Close" aria-label="Close" @click="closePanel">
        <AppIcon name="close" size="20" />
      </button>
    </header>

    <IssueBreadcrumb :ancestors="issue.ancestors ?? []" />

    <div v-if="issue.archived" class="panel-archived">
      <AppIcon name="warning" size="16" />
      <div>
        <strong>Archived</strong>
        <p class="muted small">Hidden from boards and the runner. Restore it to continue.</p>
      </div>
    </div>

    <div class="panel-title-row" v-if="!editingSummary">
      <h2
        class="panel-title editable"
        role="button"
        tabindex="0"
        title="Click to edit"
        aria-label="Edit summary"
        @click="startSummaryEdit"
        @keydown.enter.prevent="startSummaryEdit"
        @keydown.space.prevent="startSummaryEdit"
      >{{ issue.summary }}</h2>
    </div>
    <form v-else class="panel-summary-edit" @submit.prevent="saveSummary">
      <input
        ref="summaryInput"
        v-model="summaryDraft"
        class="input"
        aria-label="Summary"
        aria-describedby="issue-summary-error"
        :aria-invalid="summaryError ? 'true' : undefined"
      />
      <p id="issue-summary-error" class="error" v-if="summaryError" role="alert">{{ summaryError }}</p>
      <div class="panel-summary-actions">
        <button type="button" class="button ghost" @click="cancelSummaryEdit">Cancel</button>
        <button type="submit" class="button">Save</button>
      </div>
    </form>

    <div v-if="issue.readyToMerge && !issue.blocked" class="panel-ready">
      <AppIcon name="check" size="16" />
      <div>
        <strong>Ready to merge</strong>
        <p v-if="!issue.canMerge" class="muted small">
          QA passed, but this issue shares the work branch of its Story. Merge the pull request from the Story that owns the branch.
        </p>
        <template v-else>
          <p v-if="mergeChecking" class="muted small">Checking the pull request…</p>
          <p v-else-if="mergeState?.ready" class="muted small">
            QA passed on the branch. Merge the PR to move the issue to Done.
          </p>
          <p v-else-if="mergeState?.conflicts" class="muted small">
            The pull request has conflicts with the base branch.
          </p>
          <p v-else class="muted small">
            {{ mergeState?.reason || mergeError || 'The pull request is not open yet.' }}
          </p>
        </template>
      </div>
      <button v-if="issue.canMerge && mergeState?.ready" class="button" :disabled="merging" @click="mergePullRequest">
        {{ merging ? 'Merging…' : 'Merge PR' }}
      </button>
      <a
        v-else-if="issue.canMerge && (mergeState?.url || pullRequestUrl)"
        class="button ghost"
        :href="mergeState?.url || pullRequestUrl"
        target="_blank"
        rel="noopener noreferrer"
      >
        {{ mergeState?.conflicts ? 'Resolve conflicts' : 'Open pull request' }}
      </a>
    </div>
    <div v-if="issue.blocked" class="panel-blocked">
      <AppIcon name="warning" size="16" />
      <div>
        <strong>Blocked</strong>
        <p class="muted small">Check the latest run/comment; unblock when the impediment is resolved.</p>
      </div>
      <button class="button ghost" @click="unblockIssue">Unblock</button>
    </div>

    <div class="panel-meta">
      <AssigneePicker
        :assignee="agent"
        :agents="boardStore.state.agents"
        @select="changeAssignee"
      />
      <span class="muted small">{{ role || 'No role' }}</span>
    </div>

    <div v-if="transitions.length < 3" class="field-status status-readonly">
      <span class="muted small">Status</span>
      <StatusBadge :status="status" />
    </div>

    <div v-if="transitions.length > 0 && transitions.length < 3" class="status-actions">
      <button
        v-for="transition in transitions"
        :key="transition.id"
        class="button ghost status-action"
        :style="{ borderLeftColor: statusColor(transition.toStatusId ?? transition.to) }"
        @click="applyTransition(transition)"
      >
        {{ transition.name || statusName(transition.toStatusId ?? transition.to) }}
      </button>
    </div>

    <div v-if="buyInTransition" class="field">
      <span>Approved budget (USDT)</span>
      <input v-model="buyInBudget" inputmode="decimal" placeholder="10.00" aria-label="Approved budget in USDT" />
      <div class="status-actions">
        <button class="button" @click="confirmBuyIn">Confirm BUY IN</button>
        <button class="button ghost" @click="cancelBuyIn">Cancel</button>
      </div>
    </div>

    <label v-if="transitions.length >= 3" class="field">
      <span>Status</span>
      <div class="field-status">
        <StatusBadge :status="status" />
      </div>
      <select :value="issue.statusId" @change="changeStatus">
        <option v-for="option in targets" :key="option.id" :value="option.id">{{ option.name }}</option>
      </select>
    </label>

    <div class="panel-archive">
      <button class="button ghost" :disabled="archiving" @click="toggleArchive">
        {{ issue.archived ? 'Restore issue' : 'Archive issue' }}
      </button>
    </div>

    <section class="panel-section panel-repository">
      <div class="section-heading"><h3>Repository</h3></div>
      <template v-if="issue.repositoryId">
        <p class="body">{{ repository?.name ?? issue.repositoryId }}</p>
        <p class="muted small">Workdir: {{ workdirState }}</p>
      </template>
      <template v-else>
        <p class="muted small">
          Scratch workdir: agents do not execute this issue until a repository is attached.
        </p>
        <template v-if="repositories.length">
          <label class="field">
            <span>Attach repository</span>
            <select v-model="repositoryDraft">
              <option value="">Choose a repository</option>
              <option v-for="candidate in repositories" :key="candidate.id" :value="candidate.id">
                {{ candidate.name }}
              </option>
            </select>
          </label>
          <button class="button" :disabled="!repositoryDraft || attaching" @click="attachRepository">
            Attach
          </button>
        </template>
        <p v-else class="muted small">Register a repository in Sources first.</p>
      </template>
      <div v-if="workdirState === 'conflict'" class="conflict-box">
        <p class="error small">The workdir is in conflict. Choose how to resolve it:</p>
        <div class="conflict-actions">
          <button class="button" :disabled="Boolean(resolving)" @click="resolveWorkdir('remote_wins')">
            Remote wins
          </button>
          <button class="button" :disabled="Boolean(resolving)" @click="resolveWorkdir('local_wins')">
            Local wins
          </button>
          <button class="button" :disabled="Boolean(resolving)" @click="resolveWorkdir('merge')">
            Merge
          </button>
        </div>
      </div>
    </section>

    <IssueCredentials
      v-if="issue.key ?? issue.id"
      :issue-key="issue.key ?? issue.id"
      :authorized="canUseCredentials"
    />

    <section class="panel-section panel-hierarchy">
      <div class="section-heading">
        <h3>Hierarchy</h3>
      </div>

      <nav class="hierarchy-breadcrumb" aria-label="Hierarchy">
        <template v-for="(node, index) in hierarchy" :key="node.id">
          <span v-if="index > 0" class="hierarchy-separator" aria-hidden="true">/</span>
          <span
            class="hierarchy-node"
            :aria-current="index === hierarchy.length - 1 ? 'page' : undefined"
          >
            <span class="card-id muted">{{ node.id }}</span>
            <span class="hierarchy-summary">{{ node.summary }}</span>
          </span>
        </template>
      </nav>

      <label class="field">
        <span>Parent</span>
        <select
          class="hierarchy-parent"
          :value="issue.parentKey ?? ''"
          :disabled="issue.archived || parentSaving"
          aria-label="Parent issue"
          @change="selectParent"
        >
          <option v-if="currentLevel === 0" value="" disabled>Top-level issue</option>
          <option v-else value="">No parent (root)</option>
          <option v-for="candidate in parentOptions" :key="candidate.id" :value="candidate.key">
            {{ candidate.id }} — {{ candidate.summary }}
          </option>
        </select>
      </label>
      <p v-if="parentError" class="error small" role="alert">{{ parentError }}</p>

      <div class="hierarchy-children">
        <p class="muted small">Children</p>
        <ul v-if="children.length" class="hierarchy-child-list">
          <li v-for="child in children" :key="child.id">
            <span class="card-id muted">{{ child.id }}</span>
            <span>{{ child.summary }}</span>
          </li>
        </ul>
        <p v-else class="muted small">No children.</p>
      </div>
    </section>

    <div v-if="overdue" class="panel-flag">
      <AppIcon name="warning" size="16" /> More than 24h without activity
    </div>

    <section class="panel-section">
      <div class="section-heading">
        <h3>Description</h3>
      </div>

      <template v-if="editingDescription">
        <MarkdownTextarea
          id="issue-description"
          v-model="descriptionDraft"
          :rows="5"
          aria-label="Description"
          described-by="issue-description-limit"
          :aria-invalid="descriptionOver || Boolean(descriptionError)"
        />
        <FieldLimit
          id="issue-description-limit"
          field="description"
          :text="descriptionDraft"
          :limit="DESCRIPTION_LIMIT"
          :error="descriptionError"
        />
        <div class="section-actions">
          <button type="button" class="button ghost" @click="cancelDescriptionEdit">Cancel</button>
          <button type="button" class="button" :disabled="descriptionOver" @click="saveDescription">Save</button>
        </div>
      </template>

      <MarkdownText
        v-else
        class="body editable"
        :text="issue.description || 'No description'"
        role="button"
        tabindex="0"
        title="Click to edit"
        aria-label="Edit description"
        @click="startDescriptionEdit"
        @keydown.enter.prevent="startDescriptionEdit"
        @keydown.space.prevent="startDescriptionEdit"
      />
    </section>

    <section v-if="typeFields.length" class="panel-section panel-fields">
      <div class="section-heading">
        <h3>Fields</h3>
      </div>
      <FieldValueInput
        v-for="field in typeFields"
        :key="field.id"
        v-model="fieldsDraft[field.key]"
        :field="field"
      />
      <p v-if="fieldsError" class="error small" role="alert">{{ fieldsError }}</p>
      <div class="section-actions">
        <button type="button" class="button" :disabled="!fieldsDirty || fieldsSaving" @click="saveFields">
          Save fields
        </button>
      </div>
    </section>

    <IssueChildren :children="children" />

    <section class="panel-section panel-runs">
      <div class="section-heading">
        <h3>Runs</h3>
        <div class="section-actions-inline">
          <button
            type="button"
            class="button ghost"
            :disabled="issue.blocked || issue.readyToMerge || !issue.assigneeId || requesting"
            @click="requestRun"
          >
            Run now
          </button>
          <button type="button" class="link-button" @click="refreshRuns">Refresh</button>
        </div>
      </div>
      <p v-if="!issue.assigneeId" class="muted small">Assign an agent to run this issue.</p>
      <p v-else-if="!runs.length" class="muted small">No runs yet.</p>
      <ol v-else class="run-list">
        <li v-for="run in runs" :key="run.id" class="run-entry" :data-run-state="run.state">
          <div class="run-head">
            <span class="run-state" :class="'run-' + run.state">{{ run.state }}</span>
            <span class="muted small">{{ agentName(run.agentId) }}</span>
            <span class="spacer"></span>
            <a
              v-if="run.pullRequestUrl"
              class="run-pr"
              :href="run.pullRequestUrl"
              target="_blank"
              rel="noreferrer"
            >
              Pull request
            </a>
            <button
              v-if="run.state === 'failed'"
              type="button"
              class="link-button"
              @click="requestRun"
            >
              Retry
            </button>
            <time class="muted small" :datetime="run.createdAt">
              {{ formatRunTime(run.finishedAt || run.startedAt || run.createdAt) }}
            </time>
          </div>
          <p v-if="run.reason" class="small">{{ run.reason }}</p>
          <details v-if="run.message" class="run-output">
            <summary>Output</summary>
            <pre>{{ run.message }}</pre>
          </details>
        </li>
      </ol>
    </section>

    <section class="panel-section panel-tabs">
      <div class="tabs" role="tablist" aria-label="Issue details">
        <button
          id="issue-tab-comments"
          ref="commentsTab"
          type="button"
          class="tab"
          role="tab"
          :aria-selected="activeTab === 'comments'"
          aria-controls="issue-panel-comments"
          :tabindex="activeTab === 'comments' ? 0 : -1"
          @click="selectTab('comments')"
          @keydown="onTabKeydown"
        >
          <AppIcon name="comment" size="16" />
          Comments ({{ issue.comments.length }})
        </button>
        <button
          id="issue-tab-history"
          ref="historyTab"
          type="button"
          class="tab"
          role="tab"
          :aria-selected="activeTab === 'history'"
          aria-controls="issue-panel-history"
          :tabindex="activeTab === 'history' ? 0 : -1"
          @click="selectTab('history')"
          @keydown="onTabKeydown"
        >
          History
        </button>
      </div>

      <div
        id="issue-panel-comments"
        role="tabpanel"
        aria-labelledby="issue-tab-comments"
        v-show="activeTab === 'comments'"
      >
        <div ref="commentsBody" class="comments-body">
          <button
            v-if="pendingComments.length"
            class="button ghost new-comments"
            type="button"
            @click="showPendingComments"
          >
            {{ pendingComments.length }} new comment{{ pendingComments.length > 1 ? 's' : '' }}
          </button>
          <div
            class="comment"
            v-for="row in commentRows"
            :key="row.id"
            v-memo="[row.id, row.at, row.author.name, row.author.image, row.author.color, row.body]"
          >
            <div class="comment-header">
              <Avatar
                class="comment-avatar"
                size="sm"
                :name="row.author.name"
                :image="row.author.image ?? null"
                :color="row.author.color"
                decorative
              />
              <div class="comment-author-info">
                <span class="comment-author">{{ row.author.name }}</span>
                <span class="muted small">{{ row.at }}</span>
              </div>
            </div>
            <MarkdownText class="comment-body" :text="row.body" />
          </div>
          <p v-if="!issue.comments.length" class="muted small">No comments yet</p>
          <div class="comment-editor">
            <MarkdownTextarea
              ref="commentInput"
              v-model="comment"
              :rows="4"
              placeholder="Write a comment... use @ to mention"
              aria-label="Comment"
              described-by="issue-comment-limit"
              :aria-invalid="commentOver || Boolean(commentError)"
              @input="onCommentInput"
              @keydown="onCommentKeydown"
            />
            <ul
              v-if="mentionOpen && mentionCandidates.length"
              class="mention-menu"
              role="listbox"
              aria-label="Mention"
            >
              <li v-for="(person, index) in mentionCandidates" :key="person.id">
                <button
                  type="button"
                  role="option"
                  :aria-selected="index === mentionIndex"
                  :class="{ active: index === mentionIndex }"
                  @mousedown.prevent="chooseMention(person)"
                >
                  <Avatar
                    size="sm"
                    :name="person.name"
                    :image="person.image"
                    :color="person.color"
                    decorative
                  />
                  <span class="mention-name">{{ person.name }}</span>
                </button>
              </li>
            </ul>
            <p v-if="mentionUsed" class="muted small">One mention per comment.</p>
          </div>
          <FieldLimit
            id="issue-comment-limit"
            field="comment"
            :text="commentPayload"
            :limit="COMMENT_LIMIT"
            :error="commentError"
          />
          <button class="button" :disabled="commentOver" @click="submitComment">Comment</button>
        </div>
      </div>

      <div
        id="issue-panel-history"
        role="tabpanel"
        aria-labelledby="issue-tab-history"
        tabindex="0"
        v-show="activeTab === 'history'"
      >
        <IssueHistory :events="issue.history || []" />
      </div>
    </section>
  </aside>
</template>
