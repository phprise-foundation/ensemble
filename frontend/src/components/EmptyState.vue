<script setup>
import { computed } from 'vue'

const MESSAGE_LIMIT = 80
const ACTION_LIMIT = 30

const props = defineProps({
  message: {
    type: String,
    required: true,
    validator: (value) => value.length <= MESSAGE_LIMIT,
  },
  actionLabel: {
    type: String,
    default: '',
    validator: (value) => value.length <= ACTION_LIMIT,
  },
  to: {
    type: [String, Object],
    default: null,
  },
})

const emit = defineEmits(['action'])

const messageText = computed(() => props.message.slice(0, MESSAGE_LIMIT))
const actionText = computed(() => props.actionLabel.slice(0, ACTION_LIMIT))
const hasAction = computed(() => actionText.value.length > 0)
const hasLink = computed(() => hasAction.value && props.to !== null)

const emitAction = () => emit('action')
</script>

<template>
  <section class="empty-state">
    <p class="empty-state-message">{{ messageText }}</p>
    <RouterLink
      v-if="hasLink"
      class="button"
      :to="to"
      @click="emitAction"
    >
      {{ actionText }}
    </RouterLink>
    <button
      v-else-if="hasAction"
      class="button"
      type="button"
      @click="emitAction"
    >
      {{ actionText }}
    </button>
  </section>
</template>
