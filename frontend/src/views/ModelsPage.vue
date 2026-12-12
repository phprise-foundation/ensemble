<script setup>
import { onMounted, ref } from 'vue'
import { request } from '../api/client.js'
import AppIcon from '../components/AppIcon.vue'
import ModelsSkeleton from '../components/skeletons/ModelsSkeleton.vue'

const models = ref([])
const defaultModel = ref('')
const error = ref('')
const loading = ref(true)

const price = (value) => `$${Number(value || 0).toFixed(3)}`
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
    <div v-else class="crud-cards models-grid" :aria-busy="loading">
      <ModelsSkeleton v-if="loading" />
      <template v-else>
        <article v-for="model in models" :key="model.id" class="crud-card model-card">
          <header class="crud-card-head">
            <div class="model-heading">
              <h3 class="crud-card-title">{{ model.name }}</h3>
              <p class="muted small model-id">{{ model.id }}</p>
            </div>
            <span v-if="model.id === defaultModel" class="chip">Default</span>
          </header>

          <div class="model-sections">
            <section class="model-section model-subcard" :aria-labelledby="`price-${model.id}`">
              <h4 :id="`price-${model.id}`" class="model-section-title">
                Price <span class="muted">/ 1M tokens</span>
              </h4>
              <dl class="model-meta">
                <div class="model-meta-row model-meta-input">
                  <dt>Input</dt>
                  <dd class="model-input-prices">
                    <span><span class="muted">Cache hit</span><span class="model-price">{{ price(model.pricePerMillion?.cachedInputTokens) }}</span></span>
                    <span><span class="muted">Cache miss</span><span class="model-price">{{ price(model.pricePerMillion?.inputTokens) }}</span></span>
                  </dd>
                </div>
                <div class="model-meta-row">
                  <dt>Output</dt>
                  <dd class="model-price">{{ price(model.pricePerMillion?.outputTokens) }}</dd>
                </div>
              </dl>
            </section>

            <section class="model-section model-subcard" :aria-labelledby="`capabilities-${model.id}`">
              <h4 :id="`capabilities-${model.id}`" class="model-section-title">Capabilities</h4>
              <dl class="model-meta">
                <div class="model-meta-row">
                  <dt>Economy</dt>
                  <dd><span class="model-badge">{{ model.economy || 'balanced' }}</span></dd>
                </div>
                <div class="model-meta-row">
                  <dt>Context window</dt>
                  <dd>{{ model.contextWindow ? `${number(model.contextWindow)} tokens` : 'off' }}</dd>
                </div>
                <div class="model-meta-row">
                  <dt>Output cap</dt>
                  <dd>{{ model.maxOutputTokens ? `${number(model.maxOutputTokens)} tokens` : 'default' }}</dd>
                </div>
                <div class="model-meta-row">
                  <dt>Requests / min</dt>
                  <dd>{{ model.limits?.requestsPerMinute ?? '—' }}</dd>
                </div>
                <div class="model-meta-row">
                  <dt>Tokens / min</dt>
                  <dd>{{ model.limits ? number(model.limits.tokensPerMinute) : '—' }}</dd>
                </div>
              </dl>
            </section>
          </div>

          <p class="muted small model-note">
            <AppIcon name="roles" size="14" /> Prices are charged by Ensemble; provider details are internal.
          </p>
        </article>
      </template>
    </div>
  </div>
</template>

<style scoped>
.models-grid {
  grid-template-columns: repeat(auto-fill, minmax(min(340px, 100%), 1fr));
}

.model-card {
  gap: 12px;
}

.model-heading {
  min-width: 0;
}

.model-id {
  margin: 2px 0 0;
}

.model-sections {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 10px;
}

.model-section {
  min-width: 0;
}

.model-subcard {
  padding: 10px 12px;
  border: 1px solid var(--border);
  border-radius: var(--radius-sm);
  background: var(--surface-2);
}

.model-section-title {
  margin: 0 0 6px;
  font-size: 11px;
  font-weight: 600;
  letter-spacing: 0.06em;
  text-transform: uppercase;
}

.model-section-title .muted {
  font-weight: 400;
  letter-spacing: 0;
  text-transform: none;
}

.model-meta {
  display: grid;
  gap: 0;
  margin: 0;
}

.model-meta-row {
  display: flex;
  align-items: baseline;
  justify-content: space-between;
  gap: 12px;
  padding: 6px 0;
  border-bottom: 1px solid var(--border);
}

.model-meta-row:last-child {
  border-bottom: 0;
}

.model-meta dt {
  color: var(--muted);
  font-size: 12px;
}

.model-meta dd {
  margin: 0;
  min-width: 0;
  text-align: right;
  font-family: var(--font-mono);
  font-size: 12px;
  white-space: nowrap;
}

.model-meta-input {
  align-items: flex-start;
}

.model-input-prices {
  display: grid;
  gap: 4px;
}

.model-input-prices > span {
  display: flex;
  justify-content: space-between;
  gap: 18px;
}

.model-input-prices .muted {
  font-family: var(--font);
}

.model-price {
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}

.model-badge {
  display: inline-flex;
  padding: 1px 8px;
  border-radius: 999px;
  border: 1px solid var(--border);
  background: var(--surface-2);
  font-size: 11px;
}

.model-note {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
}

@media (max-width: 560px) {
  .model-sections {
    grid-template-columns: 1fr;
  }
}
</style>
