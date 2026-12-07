import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const here = dirname(fileURLToPath(import.meta.url))
const css = readFileSync(join(here, '..', 'src', 'styles', 'main.scss'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '')

const MONO = /font-family:\s*var\(--font-mono\)/
const BODY = /font-family:\s*var\(--font\)/

function declarationsBySelector() {
  const rules = new Map()
  for (const match of css.matchAll(/([^{}]+)\{([^{}]*)\}/g)) {
    const declarations = match[2]
    for (const selector of match[1].split(',').map((value) => value.trim())) {
      if (!selector) {
        continue
      }
      const bodies = rules.get(selector) ?? []
      bodies.push(declarations)
      rules.set(selector, bodies)
    }
  }
  return rules
}

const rules = declarationsBySelector()

function declarationsOf(selector) {
  return (rules.get(selector) ?? []).join(';')
}

const IDENTITY_SELECTORS = [
  '.card-id',
  '.flag',
  '.card-running',
  '.column-title',
  '.crud-card-title',
  '.crud-card-meta dd',
  '.search-result strong',
  '.backlog-card strong',
  '.status-badge-name',
  '.agent-name',
  '.agent-role',
  '.agent-profile',
  '.monitor-agent',
  '.monitor-role',
  '.monitor-context',
  '.assignee-name',
  '.assignee-option-name',
  '.comment-author',
  '.mention-name',
  '.leaf .label.mono-label',
]

const PROSE_SELECTORS = [
  '.card-summary',
  '.panel-title',
  '.backlog-group h3',
  '.search-result',
  '.backlog-card',
  '.crud-card-desc',
  '.column-empty',
  '.agent-model',
  '.agent-whoami',
  '.monitor-summary',
]

const PEOPLE_PROSE_SELECTORS = [
  '.agent-model',
  '.agent-whoami',
  '.monitor-summary',
  '.crud-card-desc',
  '.markdown-input',
]

describe('mono labels on the board', () => {
  it.each(IDENTITY_SELECTORS)('renders %s with the mono token', (selector) => {
    expect(declarationsOf(selector)).toMatch(MONO)
  })

  it.each(PROSE_SELECTORS)('keeps %s out of the mono token', (selector) => {
    expect(declarationsOf(selector)).not.toMatch(MONO)
  })

  it.each(PEOPLE_PROSE_SELECTORS)('keeps %s in the body font', (selector) => {
    expect(declarationsOf(selector)).toMatch(BODY)
  })
})
