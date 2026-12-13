<script setup>
import { computed } from 'vue'
import { boardStore } from '../store/board.js'
import { statusOf } from '../lib/status.js'
import AppIcon from './AppIcon.vue'
import Avatar from './Avatar.vue'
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
const issueHref = computed(() => `#/issues/${encodeURIComponent(props.issue.key ?? props.issue.id)}`)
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
    role="button"
    tabindex="0"
    :aria-label="issue.summary"
    :data-issue-id="issue.id"
    draggable="true"
    @dragstart="onDragStart"
    @dragend="emit('dragend')"
    @dragover.prevent.stop="emit('over')"
    @drop.prevent.stop="emit('drop')"
    @click="select"
    @keydown.enter.prevent="select"
    @keydown.space.prevent="select"
  >
    <div class="card-top">
      <Avatar
        size="sm"
        :name="agent?.name ?? '?'"
        :image="agent?.portrait ?? null"
        :color="agent?.avatarColor ?? 'var(--text)'"
        :title="agent?.name ?? 'Unassigned'"
      />
      <a
        class="card-id card-id-link muted"
        :href="issueHref"
        :aria-label="`Open ${issue.id}`"
        @click.stop
        @keydown.stop
      >{{ issue.id }}</a>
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
  </article>
</template>
