<script setup>
import SkeletonBlock from './SkeletonBlock.vue'
</script>

<template>
  <span class="visually-hidden" role="status">Loading models…</span>
  <article v-for="card in 6" :key="card" class="crud-card" aria-hidden="true">
    <header class="crud-card-head">
      <h3 class="crud-card-title"><SkeletonBlock width="62%" height="14px" /></h3>
    </header>
    <p class="muted small"><SkeletonBlock width="80%" height="12px" /></p>
    <dl class="crud-card-meta">
      <template v-for="line in 3" :key="line">
        <dt><SkeletonBlock width="72px" height="11px" /></dt>
        <dd><SkeletonBlock width="48px" height="11px" /></dd>
      </template>
    </dl>
  </article>
</template>
