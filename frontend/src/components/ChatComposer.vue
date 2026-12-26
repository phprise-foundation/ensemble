<script setup>
import { ref, watch } from 'vue'
import { session } from '../store/session.js'
import { workspaceChat } from '../store/workspaceChat.js'

const draft = ref('')
const warning = ref('')

function clearOnScopeChange() {
  draft.value = ''
  warning.value = ''
}

watch(() => [session.signedIn, session.workspaceId], clearOnScopeChange, { flush: 'sync' })

function applyOutcome(outcome, submitted) {
  if (!outcome) {
    return
  }
  if (!outcome.ok) {
    warning.value = outcome.warning
    return
  }
  warning.value = ''
  if (draft.value === submitted) {
    draft.value = ''
  }
}

function submit() {
  const submitted = draft.value
  const invalid = workspaceChat.validate(submitted)
  if (invalid) {
    warning.value = invalid
    return
  }
  warning.value = ''
  workspaceChat.send(submitted).then((outcome) => applyOutcome(outcome, submitted))
}
</script>

<template>
  <form class="chat-composer" aria-label="Enviar mensagem no chat" data-testid="chat-composer" @submit.prevent="submit">
    <p v-if="warning" class="chat-warning" role="alert" data-testid="chat-warning">{{ warning }}</p>
    <div class="chat-composer-row">
      <textarea
        v-model="draft"
        class="chat-input"
        name="message"
        rows="2"
        aria-label="Mensagem"
        placeholder="Escreva uma mensagem…"
        data-testid="chat-input"
      ></textarea>
      <button class="chat-send" type="submit" data-testid="chat-send">Enviar</button>
    </div>
  </form>
</template>
