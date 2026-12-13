import { afterEach, beforeEach, describe, expect, it } from 'vitest'
import { mount } from '@vue/test-utils'
import IssueIdLabel from '../src/components/IssueIdLabel.vue'
import { boardStore } from '../src/store/board.js'
import { readableInk } from '../src/lib/readable-ink.js'
import { contrastRatio } from './support/contrast.js'

const PALETTE = ['#4c9aff', '#00b8d9', '#8777d9', '#ff991f', '#e5484d', '#46a758', '#c95dd8', '#8a7249']
const FALLBACK_COLOR = '#6b7280'
const TYPE = { id: 'task', workflowId: 'wf1', name: 'Task', color: '#4c9aff' }

function rgb(hex) {
  const value = hex.replace('#', '')
  const [red, green, blue] = [0, 2, 4].map((offset) => Number.parseInt(value.slice(offset, offset + 2), 16))
  return `rgb(${red}, ${green}, ${blue})`
}

function render(props = {}) {
  return mount(IssueIdLabel, {
    props: { issueKey: 'KANB-1', issueTypeId: 'task', ...props },
  })
}

beforeEach(() => {
  boardStore.state.issueTypes = [TYPE]
  document.documentElement.dataset.theme = 'dark'
})

afterEach(() => {
  delete document.documentElement.dataset.theme
})

describe('IssueIdLabel', () => {
  it('renders exactly the normalized key, never the type name', () => {
    const label = render({ issueTypeName: 'Task' })

    expect(label.text()).toBe('KANB-1')
    expect(label.text()).not.toContain('Task')
  })

  it('announces the key and the issue type name', () => {
    const label = render()

    expect(label.attributes('aria-label')).toBe('KANB-1, Task')
  })

  it('uses the explicit type name when one is provided', () => {
    const label = render({ issueTypeName: 'Feature' })

    expect(label.attributes('aria-label')).toBe('KANB-1, Feature')
  })

  it('paints the type color and the ink chosen for that color', () => {
    const label = render()

    expect(label.element.style.backgroundColor).toBe(rgb(TYPE.color))
    expect(label.element.style.color).toBe(rgb(readableInk(TYPE.color)))
  })

  it('uses an explicit color instead of the stored type color', () => {
    const label = render({ color: '#e5484d' })

    expect(label.element.style.backgroundColor).toBe(rgb('#e5484d'))
    expect(label.element.style.color).toBe(rgb(readableInk('#e5484d')))
  })

  it('keeps an unknown type visible with the neutral fallback color', () => {
    const label = render({ issueTypeId: 'ghost' })

    expect(label.text()).toBe('KANB-1')
    expect(label.element.style.backgroundColor).toBe(rgb(FALLBACK_COLOR))
    expect(label.element.style.color).toBe(rgb(readableInk(FALLBACK_COLOR)))
    expect(label.attributes('aria-label')).toBe('KANB-1, Unknown')
  })

  it.each(PALETTE)('keeps %s above the AA contrast ratio in both themes', (color) => {
    boardStore.state.issueTypes = [{ ...TYPE, color }]
    const ink = readableInk(color)

    for (const theme of ['dark', 'light']) {
      document.documentElement.dataset.theme = theme
      const label = render()

      expect(label.element.style.backgroundColor).toBe(rgb(color))
      expect(label.element.style.color).toBe(rgb(ink))
      expect(label.attributes('style')).not.toContain('var(')
      expect(contrastRatio(ink, color)).toBeGreaterThanOrEqual(4.5)
      label.unmount()
    }
  })
})
