<script setup>
import { ref, onMounted, onUnmounted, nextTick } from 'vue'
import { useRouter } from 'vue-router'
import { session } from '../store/session.js'
import { useFocusFallback } from '../composables/useFocusFallback.js'
import Avatar from './Avatar.vue'

const router = useRouter()
const open = ref(false)
const root = ref(null)
const trigger = ref(null)
const focusFallback = useFocusFallback()

useFocusFallback({
  root,
  itemSelector: '[role="menuitem"]',
  fallback: trigger,
})

function closeMenu(restore = true) {
  if (!open.value) {
    return
  }
  open.value = false
  if (restore) {
    nextTick(() => focusFallback.restore())
  }
}

function handleClickOutside(event) {
  if (!open.value || !root.value || root.value.contains(event.target)) {
    return
  }
  const active = document.activeElement
  closeMenu(active === document.body || root.value.contains(active))
}

function handleKeydown(event) {
  if (event.key === 'Escape' && open.value) {
    closeMenu()
  }
}

function goProfile() {
  closeMenu()
  router.push('/profile')
}

function logout() {
  closeMenu()
  session.signOut()
}

async function toggle() {
  if (open.value) {
    closeMenu()
    return
  }
  focusFallback.remember(trigger.value)
  open.value = true
  await nextTick()
  root.value?.querySelector('[role="menuitem"]')?.focus()
}

onMounted(() => {
  document.addEventListener('click', handleClickOutside)
  document.addEventListener('keydown', handleKeydown)
})

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside)
  document.removeEventListener('keydown', handleKeydown)
})
</script>

<template>
  <div ref="root" class="profile-menu">
    <button
      ref="trigger"
      class="profile-trigger"
      aria-haspopup="menu"
      :aria-expanded="open"
      :aria-label="`Usuário ${session.label} (${session.login})`"
      :title="`${session.label} (${session.login})`"
      @click="toggle"
    >
      <Avatar
        class="profile-avatar"
        :name="session.label"
        :image="session.avatar"
        :color="session.avatarColor"
        size="sm"
        decorative
      />
      <span class="profile-name" :title="session.label">{{ session.label }}</span>
    </button>
    <div v-if="open" class="profile-dropdown" role="menu">
      <button class="profile-item" role="menuitem" @click="goProfile">profile</button>
      <button class="profile-item" role="menuitem" @click="logout">logout</button>
    </div>
  </div>
</template>
