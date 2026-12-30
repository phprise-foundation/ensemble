<script setup>
import { computed, onMounted, ref } from 'vue'
import AppIcon from '../components/AppIcon.vue'
import EmptyState from '../components/EmptyState.vue'
import SecretsSkeleton from '../components/skeletons/SecretsSkeleton.vue'
import { boardStore } from '../store/board.js'
import { session } from '../store/session.js'
import { dialog } from '../store/dialog.js'
import { toast } from '../store/toast.js'
import { useDialogFocus } from '../composables/useDialogFocus.js'
import {
  canManageWorkspaceCredentials,
  credentialBelongsToScope,
  credentialErrorMessage,
  isWorkspaceCredential,
  redactSecretValues,
} from '../lib/credentials.js'

const canManage = computed(() => canManageWorkspaceCredentials(session))
const secrets = computed(() =>
  canManage.value
    ? (boardStore.state.secrets ?? []).filter(
      (secret) => isWorkspaceCredential(secret) && credentialBelongsToScope(secret, 'workspace', session.workspaceId),
    )
    : [],
)
const loading = ref(true)
const error = ref('')
const creating = ref(false)
const rotating = ref(null)
const draft = ref({ name: '', value: '' })
const formError = ref('')
const saving = ref(false)
const createCard = ref(null)
const rotateCard = ref(null)

useDialogFocus(createCard, creating)
useDialogFocus(rotateCard, () => Boolean(rotating.value))

onMounted(load)

async function load() {
  loading.value = true
  error.value = ''
  if (!canManage.value) {
    loading.value = false
    return
  }
  try {
    await boardStore.loadSecrets()
  } catch (problem) {
    error.value = credentialErrorMessage(problem, 'Could not load the secrets.')
  } finally {
    loading.value = false
  }
}

function openCreate() {
  if (!canManage.value) {
    return
  }
  draft.value = { name: '', value: '' }
  formError.value = ''
  creating.value = true
}

function openRotate(secret) {
  if (!canManage.value) {
    return
  }
  draft.value = { name: secret.name, value: '' }
  formError.value = ''
  rotating.value = secret
}

function close() {
  creating.value = false
  rotating.value = null
  formError.value = ''
  draft.value = { name: '', value: '' }
}

async function save() {
  formError.value = ''
  const name = draft.value.name.trim()
  const value = draft.value.value
  if (!name) {
    formError.value = 'Name is required'
    return
  }
  if (!value) {
    formError.value = 'Value is required'
    return
  }
  saving.value = true
  try {
    await boardStore.createSecret(name, value)
    toast.success(`"${name}" saved.`)
    close()
  } catch (problem) {
    formError.value = redactSecretValues(
      credentialErrorMessage(problem, 'Could not save the secret.'),
      [value],
    )
  } finally {
    draft.value.value = ''
    saving.value = false
  }
}

async function rotate() {
  formError.value = ''
  const value = draft.value.value
  if (!value) {
    formError.value = 'Value is required'
    return
  }
  const name = rotating.value.name
  saving.value = true
  try {
    await boardStore.rotateSecret(rotating.value.id, value)
    toast.success(`"${name}" rotated.`)
    close()
  } catch (problem) {
    formError.value = redactSecretValues(
      credentialErrorMessage(problem, 'Could not rotate the secret.'),
      [value],
    )
  } finally {
    draft.value.value = ''
    saving.value = false
  }
}

async function remove(secret) {
  const ok = await dialog.confirm({
    title: 'Delete?',
    message: `"${secret.name}" will be removed. Repositories using it lose access.`,
    confirmLabel: 'Delete',
    danger: true,
  })
  if (!ok) return
  try {
    await boardStore.deleteSecret(secret.id)
    toast.success(`"${secret.name}" deleted.`)
  } catch (problem) {
    toast.error(credentialErrorMessage(problem, 'Could not delete the secret.'))
  }
}

function format(value) {
  return value ? new Date(value).toLocaleString() : '—'
}
</script>

<template>
  <section class="crud secrets-page">
    <header class="crud-header">
      <h2>Secrets</h2>
      <span class="spacer"></span>
      <RouterLink class="button ghost" to="/integrations"><AppIcon name="roles" size="16" /> How to create a token</RouterLink>
      <button v-if="canManage" class="button" @click="openCreate"><AppIcon name="plus" size="16" /> New secret</button>
    </header>

    <p class="muted pad">
      Credentials are encrypted and never shown again. Use them on a repository to clone and
      push private code.
    </p>
    <p v-if="error" class="error pad">{{ error }}</p>

    <div class="table" :aria-busy="loading">
      <div class="table-row head">
        <span>Name</span>
        <span>Updated</span>
        <span class="actions">Actions</span>
      </div>
      <SecretsSkeleton v-if="loading" />
      <template v-else>
        <div class="table-row" v-for="secret in secrets" :key="secret.id">
          <span>{{ secret.name }}</span>
          <span>{{ format(secret.updatedAt) }}</span>
          <span class="actions">
            <template v-if="canManage">
              <button class="icon-btn" title="Rotate" aria-label="Rotate" @click="openRotate(secret)">
                <AppIcon name="edit" size="14" />
              </button>
              <button class="icon-btn" title="Delete" aria-label="Delete" @click="remove(secret)">
                <AppIcon name="delete" size="14" />
              </button>
            </template>
          </span>
        </div>
        <EmptyState
          v-if="!secrets.length && !error"
          message="No secrets yet."
          :action-label="canManage ? 'New secret' : ''"
          @action="openCreate"
        />
      </template>
    </div>

    <div v-if="creating" class="modal" @click.self="close">
      <div ref="createCard" class="modal-card">
        <header class="modal-header">
          <h3>New secret</h3>
          <button class="icon-btn" title="Close" aria-label="Close" @click="close">
            <AppIcon name="close" size="20" />
          </button>
        </header>
        <div class="modal-body">
          <label class="field"><span>Name</span><input v-model="draft.name" type="text" /></label>
          <label class="field">
            <span>Value</span>
            <input v-model="draft.value" type="password" autocomplete="new-password" />
            <small class="muted">The token is encrypted; it is never displayed again.</small>
          </label>
          <p v-if="formError" class="error">{{ formError }}</p>
        </div>
        <footer class="modal-footer">
          <button class="button ghost" @click="close">Cancel</button>
          <button class="button" :disabled="saving" @click="save">
            <AppIcon name="check" size="16" /> Save
          </button>
        </footer>
      </div>
    </div>

    <div v-if="rotating" class="modal" @click.self="close">
      <div ref="rotateCard" class="modal-card">
        <header class="modal-header">
          <h3>Rotate "{{ rotating.name }}"</h3>
          <button class="icon-btn" title="Close" aria-label="Close" @click="close">
            <AppIcon name="close" size="20" />
          </button>
        </header>
        <div class="modal-body">
          <label class="field">
            <span>New value</span>
            <input v-model="draft.value" type="password" autocomplete="new-password" />
            <small class="muted">Replacing the value keeps the same secret reference.</small>
          </label>
          <p v-if="formError" class="error">{{ formError }}</p>
        </div>
        <footer class="modal-footer">
          <button class="button ghost" @click="close">Cancel</button>
          <button class="button" :disabled="saving" @click="rotate">
            <AppIcon name="check" size="16" /> Save
          </button>
        </footer>
      </div>
    </div>
  </section>
</template>
