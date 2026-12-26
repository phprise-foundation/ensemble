<script setup>
import MarkdownText from './MarkdownText.vue'

defineProps({
  messages: { type: Array, required: true },
})

function formatTime(value) {
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) {
    return String(value ?? '')
  }
  return new Intl.DateTimeFormat('pt-BR', { dateStyle: 'short', timeStyle: 'short' }).format(date)
}
</script>

<template>
  <div class="chat-feed" data-testid="chat-feed">
    <p v-if="messages.length === 0" class="chat-empty" role="status" data-testid="chat-empty">
      Nenhuma mensagem ainda. Envie uma mensagem para começar.
    </p>
    <article
      v-for="message in messages"
      :key="message.id"
      class="chat-message"
      data-testid="chat-message"
      :data-message-id="message.id"
    >
      <header class="chat-message-meta">
        <span class="chat-author" data-testid="chat-author">{{ message.author }}</span>
        <time class="chat-time" :datetime="message.createdAt" data-testid="chat-time">{{ formatTime(message.createdAt) }}</time>
      </header>
      <MarkdownText class="chat-body" :text="message.body" />
    </article>
  </div>
</template>
