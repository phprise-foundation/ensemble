<script setup>
import { computed } from 'vue'
import { boardStore } from '../store/board.js'
import IssueCard from './IssueCard.vue'
import EmptyState from './EmptyState.vue'

const props = defineProps({
  column: { type: Object, required: true },
  dragIssueId: { type: String, default: null },
  dragOver: { type: Boolean, default: false },
  invalid: { type: Boolean, default: false },
  dropBefore: { type: String, default: null },
  columnDragging: { type: Boolean, default: false },
  columnDropTarget: { type: Boolean, default: false },
  suppressEmpty: { type: Boolean, default: false },
  createStatusId: { type: String, default: null },
  lanes: { type: Boolean, default: false },
})

const emit = defineEmits([
  'over',
  'drop',
  'drag-start',
  'drag-end',
  'card-over',
  'card-drop',
  'column-drag-start',
  'column-over',
  'column-drag-end',
  'column-drop',
  'create',
])

const issues = computed(() => boardStore.issuesForColumn(props.column.id))
const issueGroups = computed(() => {
  if (!props.lanes) {
    return [{ key: '__all__', title: null, issues: issues.value }]
  }
  const groups = new Map()
  for (const issue of issues.value) {
    const key = issue.parentKey || '__root__'
    if (!groups.has(key)) {
      groups.set(key, [])
    }
    groups.get(key).push(issue)
  }
  return [...groups.entries()].map(([key, grouped]) => ({
    key,
    title: key === '__root__' ? 'No parent' : key,
    issues: grouped,
  }))
})
const emptyMessage = computed(() =>
  props.createStatusId ? 'No tasks in this column.' : 'No tasks here. Drag one from another column.',
)
const emptyActionLabel = computed(() => (props.createStatusId ? 'Create task here' : ''))
const requestCreate = () => emit('create', props.createStatusId)
</script>

<template>
  <section
    class="column"
    :data-column-id="column.id"
    :class="{ 'drag-over': dragOver, invalid, dragging: columnDragging }"
    @dragover.prevent="emit('over', column.id)"
    @drop.prevent="emit('drop', column.id)"
  >
    <header
      class="column-header"
      data-column-header
      tabindex="-1"
      :class="{ 'drop-target': columnDropTarget }"
      draggable="true"
      title="Reorder column"
      @dragstart="emit('column-drag-start', column)"
      @dragover.prevent="emit('column-over', column)"
      @dragend="emit('column-drag-end')"
      @drop="emit('column-drop', column)"
    >
      <span class="column-title">{{ column.name }}</span>
      <span class="column-count">
        {{ issues.length }}<template v-if="column.wip"> / {{ column.wip }}</template>
      </span>
    </header>

    <div class="column-body">
      <template v-if="lanes">
        <div v-for="lane in issueGroups" :key="lane.key" class="column-lane" :data-lane-parent="lane.key">
          <div class="lane-title">{{ lane.title }}</div>
          <IssueCard
            v-for="issue in lane.issues"
            :key="issue.id"
            :issue="issue"
            :dragging="issue.id === dragIssueId"
            :drop-target="issue.id === dropBefore"
            @dragstart="emit('drag-start', issue)"
            @dragend="emit('drag-end')"
            @over="emit('card-over', issue.id)"
            @drop="emit('card-drop', issue.id)"
          />
        </div>
      </template>
      <template v-else>
        <IssueCard
          v-for="issue in issues"
          :key="issue.id"
          :issue="issue"
          :dragging="issue.id === dragIssueId"
          :drop-target="issue.id === dropBefore"
          @dragstart="emit('drag-start', issue)"
          @dragend="emit('drag-end')"
          @over="emit('card-over', issue.id)"
          @drop="emit('card-drop', issue.id)"
        />
      </template>
      <EmptyState
        v-if="!issues.length && !suppressEmpty"
        class="column-empty"
        :message="emptyMessage"
        :action-label="emptyActionLabel"
        @action="requestCreate"
      />
    </div>
  </section>
</template>
