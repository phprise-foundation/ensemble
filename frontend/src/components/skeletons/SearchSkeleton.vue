<script setup>
import SkeletonBlock from './SkeletonBlock.vue'
</script>

<template>
  <div class="board-search-results" aria-busy="true">
    <span class="visually-hidden" role="status">Searching…</span>
    <div v-for="result in 3" :key="result" class="search-result" aria-hidden="true">
      <SkeletonBlock width="64px" height="11px" />
      <SkeletonBlock width="100%" height="13px" />
      <SkeletonBlock width="76px" height="20px" radius="999px" />
    </div>
  </div>
</template>
