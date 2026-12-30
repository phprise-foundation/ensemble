<script setup>
import { computed, ref, watch } from 'vue'
import { boardStore } from '../store/board.js'
import { dialog } from '../store/dialog.js'
import { toast } from '../store/toast.js'
import CredentialInlineList from './CredentialInlineList.vue'
import { credentialBelongsToScope, credentialErrorMessage, redactSecretValues } from '../lib/credentials.js'

const props = defineProps({
  issueKey: { type: String, default: '' },
  authorized: { type: Boolean, default: false },
})

const credentials = computed(() =>
  (boardStore.state.issueCredentials?.[props.issueKey] ?? []).filter((credential) =>
    credentialBelongsToScope(credential, 'issue', props.issueKey),
  ),
)
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const visible = ref(true)

watch(
  () => [props.issueKey, props.authorized],
  () => {
    void loadCredentials()
  },
  { immediate: true },
)

async function loadCredentials() {
  error.value = ''
  if (!props.authorized || !props.issueKey) {
    return
  }
  if (typeof boardStore.loadIssueCredentials !== 'function') {
    return
  }
  loading.value = true
  try {
    await boardStore.loadIssueCredentials(props.issueKey)
    visible.value = true
  } catch (problem) {
    if (problem?.status === 403 || problem?.status === 404) {
      visible.value = false
      return
    }
    error.value = credentialErrorMessage(problem, 'Could not load credentials.')
  } finally {
    loading.value = false
  }
}

async function createCredential({ name, value }) {
  saving.value = true
  error.value = ''
  try {
    await boardStore.createIssueCredential(props.issueKey, { name, value })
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
    await boardStore.rotateIssueCredential(props.issueKey, { id, value })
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
    await boardStore.deleteIssueCredential(props.issueKey, credential.id)
    toast.success(`"${credential.name}" deleted.`)
  } catch (problem) {
    error.value = credentialErrorMessage(problem, 'Could not delete the credential.')
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <section
    v-if="authorized && visible"
    class="panel-section panel-credentials"
    data-issue-credentials
  >
    <div class="section-heading">
      <h3>Credentials</h3>
    </div>
    <CredentialInlineList
      :credentials="credentials"
      :loading="loading"
      :busy="saving"
      :error="error"
      empty-message="No issue credentials yet."
      @create="createCredential"
      @rotate="rotateCredential"
      @delete="removeCredential"
    />
  </section>
</template>
