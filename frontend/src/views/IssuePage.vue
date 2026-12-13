<script setup>
import { computed, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { boardStore } from '../store/board.js'
import { session } from '../store/session.js'
import IssuePanel from '../components/IssuePanel.vue'

const route = useRoute()
const router = useRouter()
const state = ref('loading')
const context = ref(null)
let latestRequest = 0

const issueKey = computed(() =>
  typeof route.params.issueId === 'string' ? route.params.issueId : '',
)
const ready = computed(() => Boolean(session.workspaceId) && !boardStore.state.loading)
const typeName = computed(() => {
  const typeId = context.value?.issue?.issueTypeId
  return typeId ? boardStore.issueType?.(typeId)?.name ?? '' : ''
})
const parent = computed(() => context.value?.parent ?? null)
const children = computed(() => context.value?.children ?? [])
const issueHref = (issue) => `#/issues/${encodeURIComponent(issue.key ?? issue.id)}`
const backToBoard = computed(() => {
  const boardId = boardStore.state.boardId || boardStore.state.boards?.[0]?.id
  return boardId ? `/boards/${boardId}` : '/boards'
})

async function loadIssue(key) {
  const request = ++latestRequest
  boardStore.clearSelection()
  context.value = null
  state.value = 'loading'
  if (!key) {
    state.value = 'missing'
    return
  }
  try {
    const result = await boardStore.readIssue(key)
    if (latestRequest !== request) {
      return
    }
    context.value = result?.issue ? result : null
    state.value = result?.issue ? 'ready' : 'missing'
  } catch (failure) {
    if (latestRequest !== request) {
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
      context.value = null
      state.value = 'loading'
      return
    }
    void loadIssue(key)
  },
  { immediate: true },
)

onUnmounted(() => {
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
      <section v-if="context" class="issue-page-context">
        <p v-if="typeName" class="muted small" data-issue-type>Type: {{ typeName }}</p>
        <p v-if="parent" class="muted small" data-issue-parent>
          Parent: <a :href="issueHref(parent)">{{ parent.key }}</a> {{ parent.summary }}
        </p>
        <ul v-if="children.length" class="issue-page-children" data-issue-children>
          <li v-for="child in children" :key="child.id ?? child.key">
            <a :href="issueHref(child)">{{ child.key }}</a> {{ child.summary }}
          </li>
        </ul>
      </section>
      <IssuePanel standalone />
    </template>
  </div>
</template>
