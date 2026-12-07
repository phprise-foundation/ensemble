import { nextTick, watch } from 'vue'
import { FOCUSABLE_SELECTOR, focusElement } from './useFocusFallback.js'

const PREFERRED_SELECTOR = [
  'input:not([disabled]):not([type="hidden"]):not([type="file"]):not([type="checkbox"]):not([type="radio"])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  FOCUSABLE_SELECTOR,
].join(', ')

function firstTarget(container) {
  return container?.querySelector(PREFERRED_SELECTOR) ?? container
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
