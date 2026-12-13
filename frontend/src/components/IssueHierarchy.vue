<script setup>
import { computed } from 'vue'
import { boardStore } from '../store/board.js'
import { statusOf } from '../lib/status.js'
import IssueKeyLink from './IssueKeyLink.vue'
import StatusBadge from './StatusBadge.vue'

const props = defineProps({
  issue: { type: Object, required: true },
  parent: { type: Object, default: null },
  children: { type: Array, default: () => [] },
})

const board = boardStore.board
const typeName = computed(() => boardStore.issueType(props.issue.issueTypeId)?.name)
const typeLabel = computed(() => typeName.value ?? props.issue.issueTypeId ?? '')
const boardName = computed(() => board.value?.name ?? 'Board')
const boardTarget = computed(() => (board.value ? `/boards/${board.value.id}` : '/boards'))
const isArchived = (issue) => Boolean(issue.archived || issue.archivedAt)
</script>

<template>
  <section class="issue-hierarchy" aria-label="Issue hierarchy">
    <div class="issue-hierarchy-head">
      <span class="issue-type" data-issue-type>{{ typeLabel }}</span>
      <IssueKeyLink v-if="!parent" :issue="issue" current />
    </div>

    <nav v-if="parent" class="issue-breadcrumb" aria-label="Issue breadcrumb">
      <RouterLink class="issue-breadcrumb-board" :to="boardTarget">{{ boardName }}</RouterLink>
      <span class="issue-breadcrumb-separator" aria-hidden="true">/</span>
      <IssueKeyLink :issue="parent" />
      <span class="issue-breadcrumb-separator" aria-hidden="true">/</span>
      <IssueKeyLink :issue="issue" current />
    </nav>

    <section class="issue-children" aria-labelledby="issue-children-title">
      <h3 id="issue-children-title">Child issues</h3>
      <ul v-if="children.length" class="issue-children-list">
        <li
          v-for="child in children"
          :key="child.key ?? child.id"
          class="issue-child"
          :class="{ archived: isArchived(child) }"
          :data-issue-id="child.id ?? child.key"
        >
          <IssueKeyLink :issue="child" />
          <span class="issue-child-summary">{{ child.summary }}</span>
          <StatusBadge :status="statusOf(child.statusId)" />
          <span v-if="isArchived(child)" class="issue-child-archived" data-archived>Archived</span>
        </li>
      </ul>
      <p v-else class="issue-children-empty">No child issues</p>
    </section>
  </section>
</template>

<style scoped>
.issue-hierarchy {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 14px 16px;
  border-bottom: 1px solid var(--border);
  background: var(--surface);
}

.issue-hierarchy-head,
.issue-breadcrumb {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}

.issue-type {
  color: var(--muted);
  font-size: 11px;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
}

.issue-breadcrumb-board {
  color: var(--muted);
  font-size: 12px;
}

.issue-breadcrumb-board:hover,
.issue-breadcrumb-board:focus-visible {
  color: var(--accent);
}

.issue-breadcrumb-separator {
  color: var(--muted);
  font-size: 12px;
}

.issue-children {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.issue-children h3 {
  margin: 0;
  color: var(--muted);
  font-size: 11px;
  text-transform: uppercase;
}

.issue-children-list {
  display: flex;
  flex-direction: column;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.issue-child {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
}

.issue-child-summary {
  flex: 1;
  min-width: 0;
  overflow: hidden;
  font-size: 12px;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.issue-child.archived .issue-child-summary {
  color: var(--muted);
  text-decoration: line-through;
}

.issue-child-archived {
  color: var(--muted);
  font-size: 10px;
  font-weight: 700;
  text-transform: uppercase;
}

.issue-children-empty {
  margin: 0;
  color: var(--muted);
  font-size: 12px;
}
</style>
