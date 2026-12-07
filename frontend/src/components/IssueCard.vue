<script setup>
import { computed } from 'vue'
import { boardStore } from '../store/board.js'
import { readableInk } from '../lib/readable-ink.js'
import AppIcon from './AppIcon.vue'
import Avatar from './Avatar.vue'

const props = defineProps({
  issue: { type: Object, required: true },
  dragging: { type: Boolean, default: false },
  dropTarget: { type: Boolean, default: false },
})

const emit = defineEmits(['dragstart', 'dragend', 'over', 'drop'])

const status = computed(() => boardStore.status(props.issue.statusId))
const statusInk = computed(() => readableInk(status.value?.color))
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
</script>

<template>
  <article
    class="card"
    :class="{ dragging, 'drop-target': dropTarget, overdue }"
    :style="{ '--status-color': status?.color }"
    draggable="true"
    @dragstart="onDragStart"
    @dragend="emit('dragend')"
    @dragover.prevent.stop="emit('over')"
    @drop.prevent.stop="emit('drop')"
    @click="boardStore.select(issue.id)"
  >
    <div class="card-top">
      <Avatar
        size="sm"
        :name="agent?.name ?? '?'"
        :image="agent?.portrait ?? null"
        :color="agent?.avatarColor ?? 'var(--text)'"
        :title="agent?.name ?? 'Unassigned'"
      />
      <span class="card-id muted">{{ issue.id }}</span>
      <span class="spacer"></span>
      <AppIcon v-if="overdue" name="warning" size="14" class="overdue-flag" />
    </div>
    <p class="card-summary">{{ issue.summary }}</p>
    <div class="card-flags">
      <span class="flag" :style="{ background: status?.color, color: statusInk }">{{ status?.name }}</span>
      <span v-if="overdue" class="flag overdue">aging</span>
      <span v-if="running" class="card-running" :title="`${runningAgent?.name ?? 'agent'} está executando`">
        <span class="card-running-dot" aria-hidden="true"></span>
        {{ runningAgent?.name ?? 'agent' }}
      </span>
    </div>
  </article>
</template>
