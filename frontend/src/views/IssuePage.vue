<script setup>
import { computed, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { boardStore } from '../store/board.js'
import { session } from '../store/session.js'
import IssueHierarchy from '../components/IssueHierarchy.vue'
import IssuePanel from '../components/IssuePanel.vue'

const route = useRoute()
const router = useRouter()
const state = ref('loading')
const hierarchy = ref({ parent: null, children: [] })
const issue = boardStore.selectedIssue
let latestRequest = 0
let mounted = true

const issueKey = computed(() =>
  typeof route.params.issueId === 'string' ? route.params.issueId : '',
)
const ready = computed(() => Boolean(session.workspaceId) && !boardStore.state.loading)
const backToBoard = computed(() => {
  const boardId = boardStore.state.boardId || boardStore.state.boards?.[0]?.id
  return boardId ? `/boards/${boardId}` : '/boards'
})

function releaseStaleSelection() {
  if (!mounted) {
    boardStore.clearSelection()
  }
}

async function loadIssue(key) {
  const request = ++latestRequest
  boardStore.clearSelection()
  hierarchy.value = { parent: null, children: [] }
  state.value = 'loading'
  if (!key) {
    state.value = 'missing'
    return
  }
  try {
    const result = await boardStore.readIssue(key)
    if (latestRequest !== request) {
      releaseStaleSelection()
      return
    }
    const ancestors = Array.isArray(result?.ancestors) ? result.ancestors : []
    hierarchy.value = {
      parent: result?.parent ?? ancestors[ancestors.length - 1] ?? null,
      children: result?.children ?? [],
    }
    state.value = result?.issue ? 'ready' : 'missing'
  } catch (failure) {
    if (latestRequest !== request) {
      releaseStaleSelection()
      return
    }
    state.value = failure?.status === 404 || failure?.status === 403 ? 'missing' : 'error'
  }
}

watch(
  [issueKey, ready],
  ([key, isReady]) => {
    if (!isReady) {
      latestRequest++
      boardStore.clearSelection()
      state.value = 'loading'
      return
    }
    void loadIssue(key)
  },
  { immediate: true },
)

onUnmounted(() => {
  mounted = false
  latestRequest++
  boardStore.clearSelection()
})

function goBack() {
  void router.push(backToBoard.value)
}
</script>

<template>
  <div class="issue-page">
    <div v-if="state === 'loading'" class="issue-page-state" role="status" aria-live="polite">
      <p class="muted">Loading issue…</p>
    </div>

    <section v-else-if="state === 'missing'" class="issue-page-state issue-page-missing" data-issue-missing role="status">
      <p>Issue not found.</p>
      <button type="button" class="button" @click="goBack">Back to board</button>
    </section>

    <section v-else-if="state === 'error'" class="issue-page-state" role="alert">
      <p>Could not load the issue.</p>
      <button type="button" class="button" @click="goBack">Back to board</button>
    </section>

    <template v-else>
      <IssueHierarchy
        v-if="issue"
        :issue="issue"
        :parent="hierarchy.parent"
        :children="hierarchy.children"
      />
      <IssuePanel standalone />
    </template>
  </div>
</template>
