<script setup>
import SkeletonBlock from './SkeletonBlock.vue'
</script>

<template>
  <span class="visually-hidden" role="status">Loading secrets…</span>
  <div v-for="row in 4" :key="row" class="table-row" aria-hidden="true">
    <span><SkeletonBlock width="58%" height="12px" /></span>
    <span><SkeletonBlock width="42%" height="12px" /></span>
    <span class="actions">
      <SkeletonBlock width="24px" height="24px" />
      <SkeletonBlock width="24px" height="24px" />
    </span>
  </div>
</template>
