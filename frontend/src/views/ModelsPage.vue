<script setup>
import { onMounted, ref } from 'vue'
import { request } from '../api/client.js'
import AppIcon from '../components/AppIcon.vue'
import ModelsSkeleton from '../components/skeletons/ModelsSkeleton.vue'

const models = ref([])
const defaultModel = ref('')
const error = ref('')
const loading = ref(true)

const usd = (value) => `$${Number(value || 0).toFixed(2)}`
const number = (value) => Number(value || 0).toLocaleString('en-US')

onMounted(async () => {
  try {
    const payload = await request('GET', '/api/models')
    models.value = payload.models || []
    defaultModel.value = payload.default || ''
  } catch (failure) {
    error.value = failure.message
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="crud">
    <header class="crud-header">
      <h2>Models</h2>
      <span class="spacer"></span>
      <span class="muted small">Read-only catalog</span>
    </header>
    <p v-if="error" class="error">{{ error }}</p>
    <div v-else class="crud-cards" :aria-busy="loading">
      <ModelsSkeleton v-if="loading" />
      <template v-else>
        <article v-for="model in models" :key="model.id" class="crud-card">
          <header class="crud-card-head">
            <h3 class="crud-card-title">{{ model.name }}</h3>
            <span v-if="model.id === defaultModel" class="chip">Default</span>
          </header>
          <p class="muted small">{{ model.id }}</p>
          <dl class="crud-card-meta">
            <dt>Cached input / 1M</dt><dd>{{ usd(model.pricePerMillion.cachedInputTokens) }}</dd>
            <dt>Input / 1M</dt><dd>{{ usd(model.pricePerMillion.inputTokens) }}</dd>
            <dt>Output / 1M</dt><dd>{{ usd(model.pricePerMillion.outputTokens) }}</dd>
            <dt>Economy</dt><dd>{{ model.economy || 'balanced' }}</dd>
            <dt>Context window</dt><dd>{{ model.contextWindow ? `${number(model.contextWindow)} tokens` : 'off' }}</dd>
            <dt>Output cap</dt><dd>{{ model.maxOutputTokens ? `${number(model.maxOutputTokens)} tokens` : 'default' }}</dd>
            <dt>Requests / min</dt><dd>{{ model.limits?.requestsPerMinute ?? '—' }}</dd>
            <dt>Tokens / min</dt><dd>{{ model.limits ? number(model.limits.tokensPerMinute) : '—' }}</dd>
          </dl>
          <p class="muted small"><AppIcon name="roles" size="14" /> Prices are charged by Ensemble; provider details are internal.</p>
        </article>
      </template>
    </div>
  </div>
</template>
