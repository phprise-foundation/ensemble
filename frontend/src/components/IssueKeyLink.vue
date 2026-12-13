<script setup>
import { computed } from 'vue'

const props = defineProps({
  issue: { type: Object, required: true },
  current: { type: Boolean, default: false },
})

const key = computed(() => props.issue.key ?? props.issue.id)
const target = computed(() => `/issues/${encodeURIComponent(key.value)}`)
const label = computed(() =>
  props.issue.summary ? `${key.value}: ${props.issue.summary}` : key.value,
)
</script>

<template>
  <span
    v-if="current"
    class="issue-key-link current"
    :title="issue.summary"
    aria-current="page"
    data-issue-key
  >{{ key }}</span>
  <RouterLink
    v-else
    class="issue-key-link"
    :to="target"
    :title="issue.summary"
    :aria-label="label"
    data-issue-key
  >{{ key }}</RouterLink>
</template>

<style scoped>
.issue-key-link {
  color: var(--text);
  font-family: var(--font-mono);
  font-size: 12px;
  font-weight: 600;
  text-decoration: none;
  white-space: nowrap;
}

a.issue-key-link:hover,
a.issue-key-link:focus-visible {
  color: var(--accent);
  text-decoration: underline;
}

.issue-key-link.current {
  color: var(--muted);
}
</style>
