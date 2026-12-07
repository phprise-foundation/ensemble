<script setup>
defineProps({
  width: { type: String, default: '100%' },
  height: { type: String, default: '1em' },
  radius: { type: String, default: 'var(--radius-sm)' },
})
</script>

<template>
  <span
    class="skeleton-block"
    aria-hidden="true"
    :style="{ width, height, borderRadius: radius }"
  />
</template>
