import { nextTick, watch } from 'vue'
import { FOCUSABLE_SELECTOR, focusElement } from './useFocusFallback.js'

const PREFERRED_SELECTORS = [
  'input:not([disabled]):not([type="hidden"]):not([type="file"]):not([type="checkbox"]):not([type="radio"])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  FOCUSABLE_SELECTOR,
]

function firstTarget(container) {
  if (!container) {
    return null
  }
  const preferred = PREFERRED_SELECTORS
    .map((selector) => container.querySelector(selector))
    .find(Boolean)
  return preferred ?? container
}

export function useDialogFocus(container, isOpen = () => true) {
  watch(
    isOpen,
    (open) => {
      if (!open) {
        return
      }
      nextTick(() => focusElement(firstTarget(container.value)))
    },
    { immediate: true },
  )
}
