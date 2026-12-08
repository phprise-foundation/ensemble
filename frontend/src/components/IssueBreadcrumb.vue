<script setup>
import { boardStore } from '../store/board.js'

const props = defineProps({
  ancestors: { type: Array, default: () => [] },
})

const ancestorKey = (ancestor) => ancestor.key ?? ancestor.id

function open(ancestor) {
  boardStore.openIssue(ancestorKey(ancestor))
}
</script>

<template>
  <nav v-if="props.ancestors.length" class="issue-breadcrumb" aria-label="Issue hierarchy">
    <ol>
      <li v-for="(ancestor, index) in props.ancestors" :key="ancestorKey(ancestor)">
        <span v-if="index > 0" class="issue-breadcrumb-separator" aria-hidden="true">&gt;</span>
        <button
          type="button"
          class="issue-breadcrumb-link"
          :title="ancestor.summary"
          :aria-label="`${ancestorKey(ancestor)}: ${ancestor.summary}`"
          @click="open(ancestor)"
          @keydown.enter.prevent="open(ancestor)"
          @keydown.space.prevent="open(ancestor)"
        >
          <span class="issue-breadcrumb-id">{{ ancestorKey(ancestor) }}</span>
          <span class="issue-breadcrumb-summary">{{ ancestor.summary }}</span>
        </button>
      </li>
    </ol>
  </nav>
</template>

<style scoped>
.issue-breadcrumb {
  margin-bottom: 4px;
}

.issue-breadcrumb ol {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.issue-breadcrumb li {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  min-width: 0;
}

.issue-breadcrumb-separator {
  color: var(--muted);
}

.issue-breadcrumb-link {
  display: inline-flex;
  align-items: baseline;
  gap: 4px;
  max-width: 30ch;
  padding: 0;
  color: var(--muted);
  font-size: 12px;
  text-align: left;
}

.issue-breadcrumb-link:hover .issue-breadcrumb-summary,
.issue-breadcrumb-link:focus-visible .issue-breadcrumb-summary {
  color: var(--accent);
  text-decoration: underline;
}

.issue-breadcrumb-id {
  color: var(--text);
  font-family: var(--font-mono);
  font-weight: 600;
  white-space: nowrap;
}

.issue-breadcrumb-summary {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
</style>
