import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'

const select = vi.hoisted(() => vi.fn())

vi.mock('../src/store/board.js', () => ({
  boardStore: {
    select,
    status: () => null,
    agent: () => null,
    isOverdue: () => false,
    activityRunFor: () => null,
    activityAgent: () => null,
    issuesForColumn: () => [],
  },
}))

import BoardColumn from '../src/components/BoardColumn.vue'
import IssueCard from '../src/components/IssueCard.vue'

const here = dirname(fileURLToPath(import.meta.url))
const css = readFileSync(join(here, '..', 'src', 'styles', 'main.scss'), 'utf8')

const issue = { id: 'EWS-24', summary: 'Focus indicator', statusId: 'todo' }
const Blank = { template: '<div />' }
const router = createRouter({
  history: createMemoryHistory(),
  routes: [
    { path: '/', name: 'home', component: Blank },
    { path: '/issues/:issueId', name: 'issue', component: Blank },
  ],
})

describe('IssueCard keyboard access', () => {
  it('exposes one keyboard target and activates it with click', async () => {
    select.mockClear()
    const wrapper = mount(IssueCard, { props: { issue }, global: { plugins: [router] } })
    const card = wrapper.find('.card')
    const target = wrapper.find('.card-open')

    expect(target.attributes('type')).toBe('button')
    expect(target.attributes('aria-label')).toBe(issue.summary)
    expect(card.find('.card-open .issue-key-link').exists()).toBe(false)

    await target.trigger('click')

    expect(select).toHaveBeenCalledExactlyOnceWith(issue.id)
  })
})

describe('focus-visible baseline', () => {
  it('applies one global 2px accent outline to interactive elements', () => {
    expect(css).toMatch(
      /button:focus-visible,[\s\S]*?\[tabindex\]:not\(\[tabindex='-1'\]\):focus-visible\s*\{[^}]*outline:\s*2px solid var\(--accent\)[^}]*outline-offset:\s*2px/,
    )
  })

  it('names every interactive surface in the shared baseline', () => {
    const surfaces = [
      '.button:focus-visible',
      '.link-button:focus-visible',
      '.markdown a:focus-visible',
      '.assignee-menu button:focus-visible',
      '.mention-menu button:focus-visible',
      '.nav-entry:focus-visible',
      '.leaf:focus-visible',
      '.profile-item:focus-visible',
      '.card:focus-visible',
      '.column-header:focus-visible',
      '.console-tab:focus-visible',
      '.markdown-tab:focus-visible',
    ]

    for (const surface of surfaces) {
      expect(css).toContain(surface)
    }
  })

  it('gives the profile menu item an outline instead of a background-only cue', () => {
    expect(css).toMatch(
      /\.profile-item:focus-visible\s*\{[^}]*outline:\s*2px solid var\(--accent\)/,
    )
  })

  it('keeps the editable text and console resize background cues', () => {
    expect(css).toMatch(
      /\.editable:hover,\s*\.editable:focus-visible\s*\{[^}]*background:[^}]*outline:\s*none/,
    )
    expect(css).toMatch(
      /\.console-resize\s*\{[\s\S]*?&:hover,\s*&:focus-visible\s*\{[^}]*background:/,
    )
  })

  it('marks the view container and the issue panel when they receive focus', () => {
    expect(css).toMatch(/\.main:focus\s*\{[^}]*outline:\s*2px solid var\(--accent\)/)
    expect(css).toMatch(/\.issue-panel:focus\s*\{[^}]*outline:\s*2px solid var\(--accent\)/)
  })
})

describe('BoardColumn header focus', () => {
  it('stays programmatically focusable without adding a dead Tab stop', () => {
    const wrapper = mount(BoardColumn, {
      props: { column: { id: 'todo', name: 'Todo' } },
    })
    const header = wrapper.find('.column-header')

    expect(header.attributes('tabindex')).toBe('-1')
    expect(header.attributes('data-column-header')).toBeDefined()
  })
})
