<script setup>
import { onMounted, onUnmounted } from 'vue'
import ChatComposer from './ChatComposer.vue'
import ChatFeed from './ChatFeed.vue'
import { workspaceChat } from '../store/workspaceChat.js'

const state = workspaceChat.state

function loadOlder() {
  workspaceChat.loadOlder()
}

onMounted(() => {
  workspaceChat.start()
})

onUnmounted(() => {
  workspaceChat.stop()
})
</script>

<template>
  <section class="chat-panel" role="region" aria-label="Chat do workspace" data-testid="chat-panel">
    <div v-if="state.error" class="chat-error" role="alert" data-testid="chat-error">
      Não foi possível acessar o chat. Tente novamente.
    </div>
    <template v-else>
      <button
        v-if="state.hasOlder"
        type="button"
        class="chat-older"
        data-testid="chat-older"
        :disabled="state.loadingOlder"
        @click="loadOlder"
      >
        Carregar anteriores
      </button>
      <ChatFeed :messages="state.messages" />
      <ChatComposer />
    </template>
  </section>
</template>
