<script setup>
import { computed, onMounted, ref, shallowRef } from 'vue'
import { ApiReference } from '@scalar/api-reference'
import '@scalar/api-reference/style.css'
import { request } from '../api/client.js'
import { session } from '../store/session.js'
import { theme } from '../theme.js'

const spec = shallowRef(null)
const loading = ref(true)
const error = ref('')

const hiddenClients = {
  angular: true,
  c: true,
  clojure: true,
  csharp: true,
  dart: true,
  fsharp: true,
  go: true,
  java: true,
  js: true,
  julia: true,
  kotlin: true,
  node: true,
  objc: true,
  ocaml: true,
  php: true,
  powershell: true,
  python: true,
  r: true,
  ruby: true,
  rust: true,
  shell: true,
  swift: true,
}

const configuration = computed(() => ({
  content: spec.value ? JSON.stringify(spec.value) : '',
  darkMode: theme.mode === 'dark',
  hideClientButton: true,
  hideTestRequestButton: true,
  withDefaultFonts: false,
  defaultHttpClient: 'http/http1.1',
  featuredClients: ['http/http1.1'],
  hiddenClients,
}))

onMounted(async () => {
  if (!session.isAdmin) {
    loading.value = false
    return
  }
  try {
    spec.value = await request('GET', '/api/docs/openapi.json')
  } catch (problem) {
    error.value = problem?.message || 'Could not load the API reference.'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="api-reference-page">
    <p v-if="!session.isAdmin" class="api-reference-empty">Admin access required.</p>
    <p v-else-if="loading" class="api-reference-empty">Loading API reference…</p>
    <p v-else-if="error" class="api-reference-empty" role="alert">{{ error }}</p>
    <ApiReference v-else :configuration="configuration" />
  </div>
</template>
