import { nextTick, onBeforeUnmount, onMounted, ref, unref, watch } from 'vue'

export const FOCUSABLE_SELECTOR = [
  'a[href]',
  'button:not([disabled])',
  'input:not([disabled])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  '[tabindex]:not([tabindex="-1"])',
].join(', ')

const NATIVE_FOCUSABLE = ['A', 'BUTTON', 'INPUT', 'SELECT', 'TEXTAREA']

function isElement(node) {
  return typeof Element !== 'undefined' && node instanceof Element
}

function isAvailable(element) {
  return isElement(element)
    && element.isConnected
    && !element.hidden
    && !element.closest('[hidden], [aria-hidden="true"]')
}

function makeFocusable(element) {
  if (element.hasAttribute('tabindex') || NATIVE_FOCUSABLE.includes(element.tagName)) {
    return
  }
  element.setAttribute('tabindex', '-1')
}

export function focusElement(element) {
  if (!isAvailable(element) || typeof element.focus !== 'function') {
    return false
  }
  makeFocusable(element)
  element.focus()
  return document.activeElement === element
}

function findIn(node, selector) {
  if (!isElement(node)) {
    return null
  }
  if (node.matches(selector) && isAvailable(node)) {
    return node
  }
  return Array.from(node.querySelectorAll(selector)).find(isAvailable) ?? null
}

function siblingElement(node, step) {
  let current = node
  while (current && !isElement(current)) {
    current = step > 0 ? current.nextSibling : current.previousSibling
  }
  return current
}

function findSibling(node, selector, step) {
  let current = siblingElement(node, step)
  while (current) {
    const candidate = findIn(current, selector)
    if (candidate) {
      return candidate
    }
    current = step > 0 ? current.nextElementSibling : current.previousElementSibling
  }
  return null
}

function resolveElement(value) {
  return unref(typeof value === 'function' ? value() : value)
}

function findRemoval(records, lastFocused) {
  return records
    .flatMap((record) => Array.from(record.removedNodes).map((node) => ({ record, node })))
    .find(({ node }) => node === lastFocused || (isElement(node) && node.contains(lastFocused))) ?? null
}

function fallbackSelector(options) {
  return [options.itemSelector ?? FOCUSABLE_SELECTOR, options.headerSelector]
    .filter(Boolean)
    .join(', ')
}

function focusRemovalFallback({ record }, options) {
  const siblingSelector = fallbackSelector(options)
  const next = findSibling(record.nextSibling, siblingSelector, 1)
  const previous = findSibling(record.previousSibling, siblingSelector, -1)
  if (focusElement(next ?? previous)) {
    return true
  }
  if (focusElement(resolveElement(options.fallback))) {
    return true
  }
  const group = options.groupSelector ? record.target?.closest?.(options.groupSelector) : null
  const header = options.headerSelector ? group?.querySelector(options.headerSelector) : null
  if (focusElement(header)) {
    return true
  }
  const section = options.sectionSelector
    ? record.target?.closest?.(options.sectionSelector) ?? document.querySelector(options.sectionSelector)
    : document.querySelector('[data-view-focus]')
  return focusElement(section)
}

export function useFocusFallback(options = {}) {
  const lastFocused = ref(null)
  let stopObserving = null
  let stopWatchingRoot = null
  let observedRoot = null

  function remember(element = document.activeElement) {
    if (!isElement(element) || element === document.body || element === document.documentElement) {
      return
    }
    lastFocused.value = element
  }

  function restore() {
    const target = lastFocused.value
    lastFocused.value = null
    return focusElement(target)
  }

  function focus(container, selector = FOCUSABLE_SELECTOR) {
    return focusElement(findIn(resolveElement(container), selector))
  }

  function handleFocusIn(event) {
    remember(event.target)
  }

  function handleMutations(records) {
    const removal = findRemoval(records, lastFocused.value)
    if (!removal) {
      return
    }
    lastFocused.value = null
    nextTick(() => {
      if (document.activeElement && document.activeElement !== document.body) {
        return
      }
      focusRemovalFallback(removal, options)
    })
  }

  function observe(root) {
    const element = resolveElement(root)
    if (!isElement(element)) {
      return () => {}
    }
    remember(document.activeElement)
    element.addEventListener('focusin', handleFocusIn, true)
    const observer = new MutationObserver(handleMutations)
    observer.observe(element, { childList: true, subtree: true })
    return () => {
      element.removeEventListener('focusin', handleFocusIn, true)
      observer.disconnect()
    }
  }

  function syncRoot() {
    const element = resolveElement(options.root)
    if (element === observedRoot) {
      return
    }
    stopObserving?.()
    observedRoot = element
    stopObserving = observe(element)
  }

  if (options.root) {
    onMounted(() => {
      syncRoot()
      stopWatchingRoot = watch(() => resolveElement(options.root), syncRoot)
    })
    onBeforeUnmount(() => {
      stopWatchingRoot?.()
      stopObserving?.()
    })
  }

  return { lastFocused, remember, restore, focus, focusElement, observe }
}
