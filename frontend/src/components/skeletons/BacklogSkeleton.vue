<script setup>
import SkeletonBlock from './SkeletonBlock.vue'
</script>

<template>
  <div class="backlog" aria-busy="true">
    <span class="visually-hidden" role="status">Loading backlog…</span>
    <div v-for="group in 3" :key="group" class="backlog-group" aria-hidden="true">
      <h3><SkeletonBlock width="130px" height="14px" /></h3>
      <div v-for="card in 3" :key="card" class="backlog-card">
        <SkeletonBlock width="60px" height="11px" />
        <SkeletonBlock width="100%" height="13px" />
      </div>
    </div>
  </div>
</template>
