<script setup>
import { computed } from 'vue'

const FALLBACK_NAME = 'Unknown'
const FALLBACK_COLOR = 'var(--border)'

const props = defineProps({
  status: { type: Object, required: true },
})

const statusId = computed(() => props.status?.id ?? '')
const name = computed(() => props.status?.name || FALLBACK_NAME)
const color = computed(() => props.status?.color || FALLBACK_COLOR)
const style = computed(() => ({ '--status-color': color.value }))
</script>

<template>
  <span
    class="status-badge"
    :style="style"
    :data-status-id="statusId"
    :title="name"
  >
    <span class="status-badge-dot" aria-hidden="true"></span>
    <span class="status-badge-name">{{ name }}</span>
  </span>
</template>
