<script setup>
import { computed } from 'vue'
import { boardStore } from '../store/board.js'
import { statusOf } from '../lib/status.js'
import AppIcon from './AppIcon.vue'
import Avatar from './Avatar.vue'
import IssueKeyLink from './IssueKeyLink.vue'
import StatusBadge from './StatusBadge.vue'

const props = defineProps({
  issue: { type: Object, required: true },
  dragging: { type: Boolean, default: false },
  dropTarget: { type: Boolean, default: false },
})

const emit = defineEmits(['dragstart', 'dragend', 'over', 'drop'])

const status = computed(() => statusOf(props.issue.statusId))
const agent = computed(() => boardStore.agent(props.issue.assigneeId))
const overdue = computed(() => boardStore.isOverdue(props.issue))
const running = computed(() => boardStore.activityRunFor?.(props.issue.id) ?? null)
const runningAgent = computed(() =>
  running.value
    ? boardStore.activityAgent?.(running.value.agentId) ?? boardStore.agent(running.value.agentId)
    : null,
)

function onDragStart(event) {
  event.dataTransfer.effectAllowed = 'move'
  event.dataTransfer.setData('text/plain', props.issue.id)
  emit('dragstart')
}

function select(event) {
  if (event?.currentTarget instanceof HTMLElement) {
    event.currentTarget.focus()
  }
  boardStore.select(props.issue.id)
}
</script>

<template>
  <article
    class="card"
    :class="{ dragging, 'drop-target': dropTarget, overdue }"
    :style="{ '--status-color': status?.color }"
    :data-issue-id="issue.id"
    draggable="true"
    @click="select"
    @dragstart="onDragStart"
    @dragend="emit('dragend')"
    @dragover.prevent.stop="emit('over')"
    @drop.prevent.stop="emit('drop')"
  >
    <button type="button" class="card-open" :aria-label="issue.summary" @click.stop="select"></button>
    <div class="card-content">
      <div class="card-top">
        <Avatar
          size="sm"
          :name="agent?.name ?? '?'"
          :image="agent?.portrait ?? null"
          :color="agent?.avatarColor ?? 'var(--text)'"
          :title="agent?.name ?? 'Unassigned'"
        />
        <IssueKeyLink class="card-id muted" :issue-id="issue.id" />
        <span class="spacer"></span>
        <AppIcon v-if="overdue" name="warning" size="14" class="overdue-flag" />
      </div>
      <p class="card-summary">{{ issue.summary }}</p>
      <div class="card-flags">
        <StatusBadge :status="status" />
        <span v-if="overdue" class="flag overdue">aging</span>
        <span v-if="running" class="card-running" :title="`${runningAgent?.name ?? 'agent'} está executando`">
          <span class="card-running-dot" aria-hidden="true"></span>
          {{ runningAgent?.name ?? 'agent' }}
        </span>
      </div>
    </div>
  </article>
</template>

<style scoped>
.card {
  position: relative;
}

.card-open {
  position: absolute;
  inset: 0;
  z-index: 0;
  width: 100%;
  border: 0;
  border-radius: inherit;
  background: transparent;
  cursor: pointer;
}

.card-open:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: -2px;
}

.card-content {
  position: relative;
  z-index: 0;
}
</style>
