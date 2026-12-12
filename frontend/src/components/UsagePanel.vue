<script setup>
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { request } from '../api/client.js'
import { session } from '../store/session.js'
import { balanceLevel } from '../utils/balanceLevel.js'

const data = ref(null)
const error = ref('')
const cleaning = ref(false)
const cleanMessage = ref('')
let timer = null

const scoped = (path) => `/api/workspaces/${session.workspaceId}${path}`
const amount = (micros) => (Number(micros || 0) / 1_000_000).toFixed(4)
const tokens = (usage) => {
  if (!usage) return 0
  return (usage.inputTokens || 0) + (usage.outputTokens || 0)
    + (usage.reasoningTokens || 0) + (usage.cacheReadTokens || 0) + (usage.cacheWriteTokens || 0)
}
const bytes = (value) => {
  const size = Number(value || 0)
  if (size >= 1024 ** 3) return `${(size / 1024 ** 3).toFixed(2)} GiB`
  if (size >= 1024 ** 2) return `${(size / 1024 ** 2).toFixed(1)} MiB`
  if (size >= 1024) return `${(size / 1024).toFixed(0)} KiB`
  return `${size} B`
}
const number = (value) => Number(value || 0).toLocaleString('en-US')

const role = computed(() => session.workspaces.find((workspace) => workspace.id === session.workspaceId)?.role)
const canClean = computed(() => role.value === 'owner' || session.isAdmin)
const totalGranted = computed(() => Number(data.value?.creditMicros || 0) + Number(data.value?.bonusMicros || 0))
const bonusExpiry = computed(() => {
  const value = data.value?.bonusExpiresAt
  if (!value) return ''
  return new Date(value).toLocaleDateString()
})
const balancePercent = computed(() => {
  if (!data.value || data.value.creditMicros === null) return 100
  if (totalGranted.value === 0) return 0
  return Math.max(0, Math.min(100, (Number(data.value.remainingMicros || 0) / totalGranted.value) * 100))
})
const level = computed(() => {
  if (!data.value || data.value.creditMicros === null) return null
  return balanceLevel(balancePercent.value).level
})
const levelClass = computed(() => (level.value ? `usage-balance-${level.value.toLowerCase()}` : ''))
const storagePercent = computed(() => {
  if (!data.value?.storage) return 0
  const limit = Number(data.value.storage.limitBytes || 0)
  if (limit === 0) return 0
  return Math.max(0, Math.min(100, (Number(data.value.storage.usedBytes || 0) / limit) * 100))
})
const storageFull = computed(() => storagePercent.value >= 100)

async function load() {
  if (!session.workspaceId) return
  try {
    data.value = await request('GET', scoped('/usage'))
    error.value = ''
  } catch (failure) {
    error.value = failure.message
  }
}

async function clean() {
  if (!canClean.value || cleaning.value) return
  cleaning.value = true
  cleanMessage.value = ''
  try {
    const report = await request('POST', scoped('/workdirs/clean'), {})
    cleanMessage.value = report.freedBytes > 0
      ? `Freed ${bytes(report.freedBytes)} (${report.archived} archived).`
      : 'Nothing to clean right now.'
    await load()
  } catch (failure) {
    cleanMessage.value = failure.message
  } finally {
    cleaning.value = false
  }
}

onMounted(() => {
  void load()
  timer = setInterval(load, 30000)
})

onUnmounted(() => clearInterval(timer))

watch(() => session.workspaceId, () => {
  cleanMessage.value = ''
  void load()
})
</script>

<template>
  <section id="app-copilot" class="copilot-panel usage-panel">
    <div class="copilot-header">
      <h2>Usage</h2>
    </div>
    <div class="copilot-body">
      <p v-if="error" class="error small">{{ error }}</p>
      <template v-else-if="data">
        <div class="usage-balance" :class="levelClass">
          <div class="usage-balance-top">
            <span class="usage-label">Balance</span>
            <span v-if="level" class="usage-level" :class="levelClass">{{ level }}</span>
            <span class="usage-unit">USDT</span>
          </div>
          <strong v-if="data.creditMicros === null">Unlimited</strong>
          <strong v-else>{{ amount(data.remainingMicros) }}</strong>
          <div v-if="data.creditMicros !== null" class="usage-bar">
            <span :style="{ width: balancePercent + '%' }" />
          </div>
          <p v-if="data.creditMicros !== null" class="usage-caption">
            of {{ amount(totalGranted) }} USDT available
          </p>
          <p v-if="data.bonusRemainingMicros > 0" class="usage-caption">
            includes {{ amount(data.bonusRemainingMicros) }} bonus{{ bonusExpiry ? ` · expires ${bonusExpiry}` : '' }}
          </p>
        </div>

        <div class="usage-metrics">
          <div class="usage-metric">
            <span class="usage-label">Today</span>
            <strong>{{ amount(data.today.chargedMicros) }}</strong>
          </div>
          <div class="usage-metric">
            <span class="usage-label">This month</span>
            <strong>{{ amount(data.month.chargedMicros) }}</strong>
          </div>
          <div class="usage-metric">
            <span class="usage-label">Total charged</span>
            <strong>{{ amount(data.chargedMicros) }}</strong>
          </div>
          <div class="usage-metric">
            <span class="usage-label">Tokens</span>
            <strong>{{ number(tokens(data.all)) }}</strong>
          </div>
          <div class="usage-metric">
            <span class="usage-label">Requests</span>
            <strong>{{ number(data.all.requests) }}</strong>
          </div>
        </div>

        <div v-if="data.storage" class="usage-storage">
          <div class="usage-balance-top">
            <span class="usage-label">Worktree storage</span>
            <span class="usage-unit" :class="{ 'usage-warn': storageFull }">
              {{ bytes(data.storage.usedBytes) }} / {{ bytes(data.storage.limitBytes) }}
            </span>
          </div>
          <div class="usage-bar" :class="{ 'usage-bar-warn': storageFull }">
            <span :style="{ width: storagePercent + '%' }" />
          </div>
          <div class="usage-storage-actions">
            <p v-if="cleanMessage" class="usage-caption">{{ cleanMessage }}</p>
            <button v-if="canClean" type="button" class="button ghost usage-clean" :disabled="cleaning" @click="clean">
              {{ cleaning ? 'Cleaning…' : 'Clean' }}
            </button>
          </div>
        </div>

        <p v-if="data.remainingMicros === 0" class="error small">Balance exhausted — agents paused.</p>
        <p v-else-if="storageFull" class="error small">Storage full — clean worktrees to resume agents.</p>
      </template>
      <p v-else class="muted small">Loading usage…</p>
    </div>
  </section>
</template>
