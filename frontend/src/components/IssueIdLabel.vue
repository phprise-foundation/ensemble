<script setup>
import { computed } from 'vue'
import { boardStore } from '../store/board.js'
import { readableInk } from '../lib/readable-ink.js'

const FALLBACK_COLOR = '#6b7280'
const FALLBACK_NAME = 'Unknown'

const props = defineProps({
  issueKey: { type: String, required: true },
  issueTypeId: { type: String, default: '' },
  issueTypeName: { type: String, default: '' },
  color: { type: String, default: '' },
})

const issueType = computed(() =>
  typeof boardStore.issueType === 'function' ? boardStore.issueType(props.issueTypeId) : null,
)
const typeName = computed(() => props.issueTypeName || issueType.value?.name || FALLBACK_NAME)
const background = computed(() => props.color || issueType.value?.color || FALLBACK_COLOR)
const ink = computed(() => readableInk(background.value))
const style = computed(() => ({ backgroundColor: background.value, color: ink.value }))
const label = computed(() => `${props.issueKey}, ${typeName.value}`)
</script>

<template>
  <span class="issue-id-label" :style="style" :aria-label="label">{{ issueKey }}</span>
</template>

<style scoped>
.issue-id-label {
  display: inline-flex;
  align-items: center;
  padding: 1px 6px;
  border-radius: 3px;
  font-family: var(--font-mono);
  font-size: 11px;
  font-weight: 600;
  line-height: 1.4;
  white-space: nowrap;
}
</style>
