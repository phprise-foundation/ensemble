<script setup>
import { computed, ref, watch } from 'vue'
import AppIcon from './AppIcon.vue'
import { formatCredentialDate, formatCredentialScope } from '../lib/credentials.js'

const props = defineProps({
  credentials: { type: Array, default: () => [] },
  error: { type: String, default: '' },
  busy: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },
  emptyMessage: { type: String, default: 'No credentials yet.' },
  loadingMessage: { type: String, default: 'Loading credentials…' },
  nameLabel: { type: String, default: 'Name' },
  valueLabel: { type: String, default: 'Value' },
  resetKey: { type: Number, default: 0 },
})

const emit = defineEmits(['create', 'rotate', 'delete'])
const createName = ref('')
const createValue = ref('')
const rotatingId = ref(null)
const rotateValue = ref('')
const validationError = ref('')

const displayedError = computed(() => props.error || validationError.value)

watch(
  () => props.resetKey,
  () => {
    createName.value = ''
    createValue.value = ''
    rotatingId.value = null
    rotateValue.value = ''
    validationError.value = ''
  },
)

function submitCreate() {
  validationError.value = ''
  const name = createName.value.trim()
  const value = createValue.value
  if (!name) {
    validationError.value = 'Name is required'
    return
  }
  if (!value) {
    validationError.value = 'Value is required'
    return
  }
  emit('create', { name, value })
  createName.value = ''
  createValue.value = ''
}

function startRotate(credential) {
  validationError.value = ''
  rotatingId.value = credential.id
  rotateValue.value = ''
}

function cancelRotate() {
  rotatingId.value = null
  rotateValue.value = ''
  validationError.value = ''
}

function submitRotate(credential) {
  validationError.value = ''
  if (!rotateValue.value) {
    validationError.value = 'Value is required'
    return
  }
  const value = rotateValue.value
  rotatingId.value = null
  rotateValue.value = ''
  emit('rotate', { id: credential.id, value })
}

function remove(credential) {
  emit('delete', credential)
}
</script>

<template>
  <div class="credential-manager">
    <p v-if="loading" class="muted small credential-loading" role="status">{{ loadingMessage }}</p>
    <p v-else-if="!credentials.length" class="muted small credential-empty">{{ emptyMessage }}</p>
    <ul v-else class="credential-list">
      <li
        v-for="credential in credentials"
        :key="credential.id"
        class="credential-row"
        :data-credential-id="credential.id"
      >
        <div class="credential-meta">
          <span class="credential-name">{{ credential.name }}</span>
          <span class="muted small credential-scope" :data-scope-type="credential.scope?.type">
            {{ formatCredentialScope(credential) }}
          </span>
          <span class="muted small credential-updated">{{ formatCredentialDate(credential.updatedAt) }}</span>
        </div>
        <span class="credential-actions">
          <button
            type="button"
            class="icon-btn"
            title="Rotate"
            aria-label="Rotate"
            :disabled="busy"
            @click="startRotate(credential)"
          >
            <AppIcon name="edit" size="14" />
          </button>
          <button
            type="button"
            class="icon-btn"
            title="Delete"
            aria-label="Delete"
            :disabled="busy"
            @click="remove(credential)"
          >
            <AppIcon name="delete" size="14" />
          </button>
        </span>
        <form
          v-if="rotatingId === credential.id"
          class="credential-form credential-rotate"
          @submit.prevent="submitRotate(credential)"
        >
          <label class="field">
            <span>New value</span>
            <input v-model="rotateValue" type="password" autocomplete="new-password" />
            <small class="muted">Replacing the value keeps the same credential reference.</small>
          </label>
          <div class="credential-form-actions">
            <button type="button" class="button ghost" @click="cancelRotate">Cancel</button>
            <button type="submit" class="button" :disabled="busy">
              <AppIcon name="check" size="16" /> Save
            </button>
          </div>
        </form>
      </li>
    </ul>

    <form class="credential-form credential-create" @submit.prevent="submitCreate">
      <label class="field">
        <span>{{ nameLabel }}</span>
        <input v-model="createName" type="text" />
      </label>
      <label class="field">
        <span>{{ valueLabel }}</span>
        <input v-model="createValue" type="password" autocomplete="new-password" />
        <small class="muted">The value is encrypted and never displayed again.</small>
      </label>
      <p v-if="displayedError" class="error small" role="alert">{{ displayedError }}</p>
      <div class="credential-form-actions">
        <button type="submit" class="button" :disabled="busy">
          <AppIcon name="plus" size="16" /> Add credential
        </button>
      </div>
    </form>
  </div>
</template>
