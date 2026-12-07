<script setup>
import SkeletonBlock from './SkeletonBlock.vue'
</script>

<template>
  <div class="columns" aria-busy="true">
    <span class="visually-hidden" role="status">Loading board…</span>
    <section v-for="column in 4" :key="column" class="column" aria-hidden="true">
      <header class="column-header">
        <SkeletonBlock width="45%" height="13px" />
        <SkeletonBlock width="20%" height="12px" />
      </header>
      <div class="column-body">
        <article v-for="card in 3" :key="card" class="card">
          <div class="card-top">
            <SkeletonBlock width="20px" height="20px" radius="50%" />
            <SkeletonBlock width="52px" height="11px" />
          </div>
          <p class="card-summary">
            <SkeletonBlock width="100%" height="13px" />
            <SkeletonBlock width="70%" height="13px" />
          </p>
          <div class="card-flags">
            <SkeletonBlock width="68px" height="18px" radius="999px" />
          </div>
        </article>
      </div>
    </section>
  </div>
</template>
