<script setup>
import { computed } from 'vue'
import { boardStore } from '../store/board.js'
import { statusOf } from '../lib/status.js'
import Avatar from './Avatar.vue'
import StatusBadge from './StatusBadge.vue'

const props = defineProps({
  children: { type: Array, default: () => [] },
})

const rows = computed(() =>
  props.children.map((child) => ({
    key: String(child.key ?? child.id),
    summary: child.summary ?? '',
    status: statusOf(child.statusId),
    assignee: boardStore.agent(child.assigneeId),
  })),
)

function open(row) {
  void boardStore.openIssue(row.key)
}
</script>

<template>
  <section class="panel-section panel-children">
    <div class="section-heading"><h3>Children</h3></div>
    <ul v-if="rows.length" class="child-issues" tabindex="0" aria-label="Child issues">
      <li v-for="row in rows" :key="row.key" class="child-issue" @click="open(row)">
        <button
          type="button"
          class="child-issue-key"
          @keydown.enter.prevent="open(row)"
          @keydown.space.prevent="open(row)"
        >{{ row.key }}</button>
        <span class="child-issue-summary">{{ row.summary }}</span>
        <StatusBadge :status="row.status" />
        <Avatar
          v-if="row.assignee"
          size="sm"
          :name="row.assignee.name"
          :image="row.assignee.portrait ?? null"
          :color="row.assignee.avatarColor"
        />
        <Avatar v-else size="sm" name="?" label="Unassigned" color="var(--text)" />
      </li>
    </ul>
    <p v-else class="muted small">No child issues</p>
  </section>
</template>

<style scoped>
.child-issues {
  display: grid;
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
  max-block-size: 16rem;
  overflow-y: auto;
  overscroll-behavior: contain;
  scrollbar-gutter: stable;
}

.child-issue {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto auto;
  align-items: center;
  gap: 8px;
}

.child-issue-key {
  padding: 0;
  color: var(--text);
  font-family: var(--font-mono);
  font-size: 12px;
  font-weight: 600;
  text-align: left;
  white-space: nowrap;
}

.child-issue-key:hover,
.child-issue-key:focus-visible {
  color: var(--accent);
  text-decoration: underline;
}

.child-issue-summary {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
