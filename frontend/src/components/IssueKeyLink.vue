<script setup>
import { computed } from 'vue'
import { RouterLink } from 'vue-router'

const props = defineProps({
  issueId: { type: String, required: true },
})

const target = computed(() => ({ name: 'issue', params: { issueId: props.issueId } }))

function activate(event) {
  event.preventDefault()
  event.currentTarget.click()
}
</script>

<template>
  <RouterLink
    :to="target"
    class="issue-key-link card-id"
    draggable="false"
    @click.stop
    @keydown.enter="activate"
    @keydown.space="activate"
  >
    <slot>{{ props.issueId }}</slot>
  </RouterLink>
</template>

<style scoped>
.issue-key-link {
  pointer-events: auto;
  color: inherit;
  text-decoration: none;
}

.issue-key-link.muted {
  color: var(--muted);
}

.issue-key-link:hover {
  color: var(--accent);
  text-decoration: underline;
}

.issue-key-link:focus-visible {
  outline: 2px solid var(--accent);
  outline-offset: 2px;
  border-radius: 2px;
}
</style>
