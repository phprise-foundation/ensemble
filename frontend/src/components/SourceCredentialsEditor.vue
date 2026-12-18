<script setup>
import { computed, ref, watch } from 'vue'
import { boardStore } from '../store/board.js'
import { dialog } from '../store/dialog.js'
import { toast } from '../store/toast.js'
import AppIcon from './AppIcon.vue'
import CredentialInlineList from './CredentialInlineList.vue'
import { credentialBelongsToScope, credentialErrorMessage, redactSecretValues } from '../lib/credentials.js'

const props = defineProps({
  sourceId: { type: String, default: '' },
  existing: { type: Boolean, default: false },
  credentials: { type: Array, default: () => [] },
  resetKey: { type: Number, default: 0 },
})

const emit = defineEmits(['update:credentials'])
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const visible = ref(true)

const sourceCredentials = computed(() =>
  (boardStore.state.sourceCredentials?.[props.sourceId] ?? []).filter((credential) =>
    credentialBelongsToScope(credential, 'source', props.sourceId),
  ),
)

watch(
  () => [props.existing, props.sourceId],
  () => {
    void loadSourceCredentials()
  },
  { immediate: true },
)

watch(
  () => props.resetKey,
  () => {
    error.value = ''
    if (props.existing) {
      return
    }
    if (props.credentials.some((entry) => entry.value)) {
      emit(
        'update:credentials',
        props.credentials.map((entry) => ({ ...entry, value: '' })),
      )
    }
  },
)

async function loadSourceCredentials() {
  error.value = ''
  visible.value = true
  if (!props.existing || !props.sourceId) {
    return
  }
  if (typeof boardStore.loadSourceCredentials !== 'function') {
    return
  }
  loading.value = true
  try {
    await boardStore.loadSourceCredentials(props.sourceId)
    visible.value = true
  } catch (problem) {
    if (problem?.status === 403 || problem?.status === 404) {
      visible.value = false
      return
    }
    error.value = credentialErrorMessage(problem, 'Could not load the source credentials.')
  } finally {
    loading.value = false
  }
}

function emptyDraftRow() {
  return { name: '', value: '' }
}

function updateDraftRow(index, field, fieldValue) {
  const next = props.credentials.map((entry, entryIndex) =>
    entryIndex === index ? { ...entry, [field]: fieldValue } : entry,
  )
  emit('update:credentials', next)
}

function addDraftRow() {
  const last = props.credentials.at(-1)
  if (last && !last.name && !last.value) {
    return
  }
  emit('update:credentials', [...props.credentials, emptyDraftRow()])
}

function removeDraftRow(index) {
  emit(
    'update:credentials',
    props.credentials.filter((_, entryIndex) => entryIndex !== index),
  )
}

async function createCredential({ name, value }) {
  saving.value = true
  error.value = ''
  try {
    await boardStore.createSourceCredential(props.sourceId, { name, value })
    toast.success(`"${name}" saved.`)
  } catch (problem) {
    error.value = redactSecretValues(
      credentialErrorMessage(problem, 'Could not save the credential.'),
      [value],
    )
  } finally {
    saving.value = false
  }
}

async function rotateCredential({ id, value }) {
  saving.value = true
  error.value = ''
  try {
    await boardStore.rotateSourceCredential(props.sourceId, { id, value })
    toast.success('Credential rotated.')
  } catch (problem) {
    error.value = redactSecretValues(
      credentialErrorMessage(problem, 'Could not rotate the credential.'),
      [value],
    )
  } finally {
    saving.value = false
  }
}

async function removeCredential(credential) {
  const confirmed = await dialog.confirm({
    title: 'Delete?',
    message: `"${credential.name}" will be removed.`,
    confirmLabel: 'Delete',
    danger: true,
  })
  if (!confirmed) {
    return
  }
  saving.value = true
  error.value = ''
  try {
    await boardStore.deleteSourceCredential(props.sourceId, credential.id)
    toast.success(`"${credential.name}" deleted.`)
  } catch (problem) {
    error.value = credentialErrorMessage(problem, 'Could not delete the credential.')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <section class="source-credentials">
    <template v-if="!existing">
      <div class="section-heading">
        <h4>Source credentials</h4>
        <button type="button" class="button ghost" @click="addDraftRow">
          <AppIcon name="plus" size="14" /> Add credential
        </button>
      </div>
      <p v-if="!credentials.length" class="muted small">
        No source credentials yet. Add one or more to create them with the source.
      </p>
      <div
        v-for="(entry, index) in credentials"
        :key="index"
        class="credential-draft-row"
        data-credential-draft
      >
        <label class="field">
          <span>Credential name</span>
          <input
            :value="entry.name"
            type="text"
            aria-label="Credential name"
            @input="updateDraftRow(index, 'name', $event.target.value)"
          />
        </label>
        <label class="field">
          <span>Credential value</span>
          <input
            :value="entry.value"
            type="password"
            autocomplete="new-password"
            aria-label="Credential value"
            @input="updateDraftRow(index, 'value', $event.target.value)"
          />
        </label>
        <button
          type="button"
          class="icon-btn"
          title="Remove credential"
          aria-label="Remove credential"
          @click="removeDraftRow(index)"
        >
          <AppIcon name="close" size="14" />
        </button>
      </div>
    </template>

    <template v-else>
      <div class="section-heading">
        <h4>Source credentials</h4>
      </div>
      <p v-if="!visible" class="muted small">Source credentials are not available.</p>
      <CredentialInlineList
        v-else
        :credentials="sourceCredentials"
        :loading="loading"
        :busy="saving"
        :error="error"
        :reset-key="resetKey"
        name-label="Credential name"
        value-label="Credential value"
        empty-message="No source credentials yet."
        @create="createCredential"
        @rotate="rotateCredential"
        @delete="removeCredential"
      />
    </template>
  </section>
</template>
