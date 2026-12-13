<script setup>
import { computed, ref, watch } from 'vue'
import { readableInk } from '../lib/readable-ink.js'

const props = defineProps({
  name: { type: String, required: true },
  image: { type: String, default: '' },
  color: { type: String, default: '#333333' },
  size: {
    type: String,
    default: 'md',
    validator: (value) => ['sm', 'md', 'lg'].includes(value),
  },
  ring: { type: Boolean, default: false },
  decorative: { type: Boolean, default: false },
  label: { type: String, default: '' },
})

const failed = ref(false)

watch(
  () => props.image,
  () => {
    failed.value = false
  },
)

const initial = computed(
  () => (props.name.trim().charAt(0) || '?').toUpperCase(),
)

const ink = computed(() => readableInk(props.color))

const style = computed(() => ({
  backgroundColor: props.color,
  color: ink.value,
}))

const accessibleLabel = computed(() => props.label || `Avatar de ${props.name}`)
</script>

<template>
  <span
    class="avatar"
    :class="[size, { ring }]"
    :style="style"
    :role="decorative ? undefined : 'img'"
    :aria-label="decorative ? undefined : accessibleLabel"
    :aria-hidden="decorative || undefined"
  >
    <img v-if="image && !failed" :src="image" alt="" @error="failed = true" />
    <template v-else>{{ initial }}</template>
  </span>
</template>
