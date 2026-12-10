<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import EnsembleLogo from '../components/EnsembleLogo.vue'
import { request } from '../api/client.js'
import { boardStore } from '../store/board.js'
import { session } from '../store/session.js'
import { theme } from '../theme.js'

const route = useRoute()
const router = useRouter()
const token = computed(() => String(route.params.token ?? ''))
const loading = ref(true)
const invalid = ref(false)
const invitation = ref(null)
const error = ref('')
const errorField = ref('')
const submitting = ref(false)

const form = reactive({
  login: '',
  displayName: '',
  password: '',
  passwordConfirmation: '',
  workspaceName: '',
  prefix: '',
})

const creditLabel = computed(() => {
  const micros = invitation.value?.creditMicros
  if (typeof micros !== 'number') {
    return ''
  }
  return `US$ ${(micros / 1_000_000).toFixed(2)}`
})

const passwordRules = computed(() => [
  { label: 'At least 8 characters', ok: form.password.length >= 8 },
  { label: 'One uppercase letter', ok: /[A-Z]/.test(form.password) },
  { label: 'One lowercase letter', ok: /[a-z]/.test(form.password) },
  { label: 'One number', ok: /[0-9]/.test(form.password) },
  { label: 'One special character', ok: /[^A-Za-z0-9\s]/.test(form.password) },
])

const passwordStrong = computed(() => passwordRules.value.every((rule) => rule.ok))
const passwordsMatch = computed(
  () => form.password !== '' && form.password === form.passwordConfirmation,
)
const confirmationError = computed(
  () => form.passwordConfirmation !== '' && form.password !== form.passwordConfirmation,
)

const canSubmit = computed(
  () =>
    form.login.trim() !== '' &&
    passwordStrong.value &&
    passwordsMatch.value &&
    form.workspaceName.trim() !== '' &&
    !submitting.value,
)

function messageFor(error) {
  if (error?.status === 410) {
    return 'This invitation has already been used or has expired.'
  }
  if (error?.status === 404) {
    return 'This invitation link is not valid.'
  }
  return error?.message || 'Something went wrong. Please try again.'
}

async function loadInvitation() {
  if (!token.value) {
    invalid.value = true
    loading.value = false
    return
  }
  try {
    const payload = await request('GET', `/api/invites/${encodeURIComponent(token.value)}`)
    invitation.value = payload.invite
  } catch (loadError) {
    invalid.value = true
    error.value = messageFor(loadError)
  } finally {
    loading.value = false
  }
}

async function submit() {
  if (!canSubmit.value) {
    return
  }
  error.value = ''
  errorField.value = ''
  submitting.value = true
  try {
    await session.acceptInvite(token.value, {
      login: form.login.trim(),
      password: form.password,
      displayName: form.displayName.trim(),
      workspaceName: form.workspaceName.trim(),
      prefix: form.prefix.trim(),
    })
    await boardStore.load()
    boardStore.startActivityPolling?.()
    await router.replace('/boards')
  } catch (submitError) {
    error.value = messageFor(submitError)
    errorField.value = submitError?.field || ''
    if (submitError?.status === 410) {
      invalid.value = true
    }
  } finally {
    submitting.value = false
  }
}

onMounted(loadInvitation)
</script>

<template>
  <div class="session-ended invite-page">
    <div v-if="loading" class="session-ended-box invite-box">
      <EnsembleLogo variant="full" :tone="theme.mode === 'dark' ? 'white' : 'black'" class="session-ended-logo" />
      <p class="session-ended-message">Checking your invitation…</p>
    </div>

    <div v-else-if="invalid" class="session-ended-box invite-box">
      <EnsembleLogo variant="full" :tone="theme.mode === 'dark' ? 'white' : 'black'" class="session-ended-logo" />
      <h1 class="session-ended-title">Invitation unavailable</h1>
      <p class="session-ended-message" role="alert">{{ error }}</p>
      <RouterLink class="button" to="/">Go to sign in</RouterLink>
    </div>

    <form v-else class="session-ended-box invite-box" @submit.prevent="submit">
      <EnsembleLogo variant="full" :tone="theme.mode === 'dark' ? 'white' : 'black'" class="session-ended-logo" />
      <h1 class="session-ended-title">Create your workspace</h1>
      <p class="session-ended-message">
        Your trial starts with <strong>{{ creditLabel }}</strong> of credit.
      </p>

      <label class="invite-field">
        <span>Login</span>
        <input
          v-model="form.login"
          class="input"
          id="invite-login"
          autocomplete="username"
          :aria-invalid="errorField === 'login' ? 'true' : undefined"
        />
      </label>

      <label class="invite-field">
        <span>Display name</span>
        <input v-model="form.displayName" class="input" id="invite-display-name" autocomplete="name" />
      </label>

      <label class="invite-field">
        <span>Password</span>
        <input
          v-model="form.password"
          class="input"
          id="invite-password"
          type="password"
          autocomplete="new-password"
          aria-describedby="invite-password-rules"
          :aria-invalid="errorField === 'password' ? 'true' : undefined"
        />
      </label>
      <ul id="invite-password-rules" class="invite-rules">
        <li v-for="rule in passwordRules" :key="rule.label" :class="{ 'invite-rule-ok': rule.ok }">
          {{ rule.ok ? '✓' : '•' }} {{ rule.label }}
        </li>
      </ul>

      <label class="invite-field">
        <span>Confirm password</span>
        <input
          v-model="form.passwordConfirmation"
          class="input"
          id="invite-password-confirmation"
          type="password"
          autocomplete="new-password"
          :aria-invalid="confirmationError ? 'true' : undefined"
          :aria-describedby="confirmationError ? 'invite-password-mismatch' : undefined"
        />
        <small v-if="confirmationError" id="invite-password-mismatch" class="invite-error">
          Passwords do not match.
        </small>
      </label>

      <label class="invite-field">
        <span>Workspace name</span>
        <input
          v-model="form.workspaceName"
          class="input"
          id="invite-workspace-name"
          autocomplete="organization"
          :aria-invalid="errorField === 'name' ? 'true' : undefined"
        />
      </label>

      <label class="invite-field">
        <span>Workspace prefix</span>
        <input
          v-model="form.prefix"
          class="input"
          id="invite-prefix"
          maxlength="10"
          placeholder="Derived from the workspace name"
          :aria-invalid="errorField === 'prefix' ? 'true' : undefined"
        />
        <small class="invite-hint">2 to 10 letters/digits, starting with a letter. Used in issue keys.</small>
      </label>

      <p v-if="error" class="invite-error" role="alert">{{ error }}</p>
      <button class="button" type="submit" :disabled="!canSubmit">
        {{ submitting ? 'Creating…' : 'Create workspace' }}
      </button>
    </form>
  </div>
</template>
