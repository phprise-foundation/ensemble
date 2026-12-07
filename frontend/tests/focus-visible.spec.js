import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'

const select = vi.hoisted(() => vi.fn())

vi.mock('../src/store/board.js', () => ({
  boardStore: {
    select,
    status: () => null,
    agent: () => null,
    isOverdue: () => false,
    activityRunFor: () => null,
    activityAgent: () => null,
  },
}))

import IssueCard from '../src/components/IssueCard.vue'

const here = dirname(fileURLToPath(import.meta.url))
const css = readFileSync(join(here, '..', 'src', 'styles', 'main.scss'), 'utf8')

const issue = { id: 'EWS-24', summary: 'Focus indicator', statusId: 'todo' }

describe('IssueCard keyboard access', () => {
  it('is a Tab stop and activates with Enter, Space and click', async () => {
    select.mockClear()
    const wrapper = mount(IssueCard, { props: { issue } })
    const card = wrapper.find('.card')

    expect(card.attributes('tabindex')).toBe('0')
    expect(card.attributes('role')).toBe('button')
    expect(card.attributes('aria-label')).toBe(issue.summary)

    await card.trigger('keydown', { key: 'Enter' })
    await card.trigger('keydown', { key: ' ' })
    await card.trigger('click')

    expect(select).toHaveBeenCalledTimes(3)
    expect(select).toHaveBeenCalledWith(issue.id)
  })
})

describe('focus-visible baseline', () => {
  it('applies one global 2px accent outline to interactive elements', () => {
    expect(css).toMatch(
      /button:focus-visible,[\s\S]*?\[tabindex\]:not\(\[tabindex='-1'\]\):focus-visible\s*\{[^}]*outline:\s*2px solid var\(--accent\)[^}]*outline-offset:\s*2px/,
    )
  })

  it('gives the profile menu item an outline instead of a background-only cue', () => {
    expect(css).toMatch(
      /\.profile-item:focus-visible\s*\{[^}]*outline:\s*2px solid var\(--accent\)/,
    )
  })

  it('marks the view container and the issue panel when they receive focus', () => {
    expect(css).toMatch(/\.main:focus\s*\{[^}]*outline:\s*2px solid var\(--accent\)/)
    expect(css).toMatch(/\.issue-panel:focus\s*\{[^}]*outline:\s*2px solid var\(--accent\)/)
  })
})
