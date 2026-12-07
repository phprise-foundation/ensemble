import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, expect, it } from 'vitest'

const here = dirname(fileURLToPath(import.meta.url))
const css = readFileSync(join(here, '..', 'src', 'styles', 'main.scss'), 'utf8').replace(/\/\*[\s\S]*?\*\//g, '')

const MONO = /font-family:\s*var\(--font-mono\)/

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
  '.search-result strong',
  '.backlog-card strong',
  '.status-badge-name',
]

const PROSE_SELECTORS = [
  '.card-summary',
  '.panel-title',
  '.backlog-group h3',
  '.search-result',
  '.backlog-card',
  '.crud-card-desc',
  '.column-empty',
]

describe('mono labels on the board', () => {
  it.each(IDENTITY_SELECTORS)('renders %s with the mono token', (selector) => {
    expect(declarationsOf(selector)).toMatch(MONO)
  })

  it.each(PROSE_SELECTORS)('keeps %s out of the mono token', (selector) => {
    expect(declarationsOf(selector)).not.toMatch(MONO)
  })
})
