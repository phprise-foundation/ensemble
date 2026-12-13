import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import { describe, it, expect } from 'vitest'
import {
  compositeOver,
  contrastRatio,
  extractThemeTokens,
  isHexColor,
  parseHexColor,
  relativeLuminance,
  resolveLayers,
} from './support/contrast.js'

const here = dirname(fileURLToPath(import.meta.url))
const css = readFileSync(join(here, '..', 'src', 'styles', 'main.scss'), 'utf8')
const MIN_AA = 4.5

const TEXT_TOKENS = [
  '--text',
  '--muted',
  '--accent',
  '--danger',
  '--warn',
  '--ok',
  '--success',
  '--warning',
  '--syntax-string',
  '--syntax-keyword',
  '--syntax-function',
  '--syntax-type',
  '--syntax-comment',
  '--syntax-number',
]

const REQUIRED_TEXT_TOKENS = [
  '--text',
  '--muted',
  '--accent',
  '--danger',
  '--warn',
  '--ok',
  '--success',
  '--warning',
]

const NON_SURFACE_TEXT_TOKENS = [
  '--bg',
  '--surface',
  '--surface-2',
  '--surface-3',
  '--border',
  '--accent-contrast',
  '--selection',
  '--button-bg',
]

const SURFACE_TIERS = [
  { name: '--bg', layers: ['--bg'] },
  { name: '--surface on --bg', layers: ['--bg', '--surface'] },
  { name: '--surface-2 on --surface on --bg', layers: ['--bg', '--surface', '--surface-2'] },
  {
    name: '--surface-3 on --surface-2 on --surface on --bg',
    layers: ['--bg', '--surface', '--surface-2', '--surface-3'],
  },
]

const THEMES = {
  dark: ":root[data-theme='dark']",
  light: ":root[data-theme='light']",
}

const MUTED_BY_THEME = {
  dark: '#a0a0a0',
  light: '#5c6a80',
}

function tokenValue(tokens, name) {
  const value = tokens.get(name)
  if (value === undefined) {
    throw new Error(`missing token ${name}`)
  }
  return value
}

function surfaceColor(tokens, tier) {
  return resolveLayers(tier.layers.map((name) => tokenValue(tokens, name)))
}

function failingPairs(tokens) {
  return TEXT_TOKENS.flatMap((token) => failuresForToken(tokens, token))
}

function failuresForToken(tokens, token) {
  if (!tokens.has(token)) {
    return []
  }
  const foreground = tokenValue(tokens, token)
  if (!isHexColor(foreground)) {
    return [`${token}: ${foreground} is not a hex color`]
  }
  return SURFACE_TIERS.map((tier) => failureFor(tokens, token, foreground, tier)).filter(Boolean)
}

function failureFor(tokens, token, foreground, tier) {
  const ratio = contrastRatio(foreground, surfaceColor(tokens, tier))
  if (ratio >= MIN_AA) {
    return null
  }
  return `${token} over ${tier.name} = ${ratio.toFixed(2)}:1 (minimum ${MIN_AA}:1)`
}

function unclassifiedTokens(tokens) {
  return [...tokens.keys()].filter(
    (name) => !TEXT_TOKENS.includes(name) && !NON_SURFACE_TEXT_TOKENS.includes(name),
  )
}

function failingInkOver(tokens, tier) {
  return relativeLuminance(surfaceColor(tokens, tier)) < 0.5 ? '#000000' : '#ffffff'
}

function regressionPairs(tokens) {
  return TEXT_TOKENS.filter((token) => tokens.has(token)).flatMap((token) =>
    SURFACE_TIERS.map((tier) => ({ token, tier })),
  )
}

function undetectedRegressions(tokens) {
  return regressionPairs(tokens).filter(({ token, tier }) => {
    const regressed = new Map(tokens)
    regressed.set(token, failingInkOver(tokens, tier))
    return !failingPairs(regressed).some((failure) =>
      failure.startsWith(`${token} over ${tier.name} =`),
    )
  })
}

function regressionLabel({ token, tier }) {
  return `${token} over ${tier.name}`
}

function mutedFailures(tokens) {
  return SURFACE_TIERS.map((tier) =>
    failureFor(tokens, '--muted', tokenValue(tokens, '--muted'), tier),
  ).filter(Boolean)
}

function mutedDimmerFailures(tokens) {
  const text = tokenValue(tokens, '--text')
  const muted = tokenValue(tokens, '--muted')
  return SURFACE_TIERS.filter((tier) => {
    const surface = surfaceColor(tokens, tier)
    return contrastRatio(muted, surface) >= contrastRatio(text, surface)
  }).map((tier) => `--muted is not dimmer than --text over ${tier.name}`)
}

function dimmedTextDeclarations(source) {
  return source
    .split('}')
    .map((chunk) => chunk.slice(chunk.lastIndexOf('{') + 1))
    .filter((declarations) => /color\s*:\s*var\(--(?:text|muted)\)/.test(declarations))
    .filter((declarations) => /opacity\s*:\s*(?:0?\.\d+|0)\s*;/.test(declarations))
}

describe.each(Object.entries(THEMES))('%s theme contrast guard', (theme, selector) => {
  const tokens = extractThemeTokens(css, selector)

  it('declares every token as text-bound or explicitly non-text', () => {
    expect(unclassifiedTokens(tokens), `${theme} has unclassified theme tokens`).toEqual([])
  })

  it('declares the required surface text tokens', () => {
    const missing = REQUIRED_TEXT_TOKENS.filter((token) => !tokens.has(token))
    expect(missing, `${theme} is missing ${missing.join(', ')}`).toEqual([])
  })

  it('keeps every text token at or above WCAG AA on every surface tier', () => {
    const failures = failingPairs(tokens)
    expect(failures, failures.join('\n')).toEqual([])
  })

  it('flags every text token when it drops below WCAG AA on any tier', () => {
    const undetected = undetectedRegressions(tokens).map(regressionLabel)
    expect(undetected, undetected.join('\n')).toEqual([])
  })
})

describe.each(Object.entries(THEMES))('%s muted token guard', (theme, selector) => {
  const tokens = extractThemeTokens(css, selector)

  it('keeps the committed token value in main.scss', () => {
    expect(tokenValue(tokens, '--muted')).toBe(MUTED_BY_THEME[theme])
  })

  it('reaches WCAG AA on every surface tier', () => {
    const failures = mutedFailures(tokens)
    expect(failures, failures.join('\n')).toEqual([])
  })

  it('stays dimmer than --text on every surface tier', () => {
    const failures = mutedDimmerFailures(tokens)
    expect(failures, failures.join('\n')).toEqual([])
  })
})

describe('secondary text dimming', () => {
  it('never lowers text tokens through opacity', () => {
    const dimmed = dimmedTextDeclarations(css)
    expect(dimmed, dimmed.join('\n')).toEqual([])
  })
})

describe('contrast utility', () => {
  it('computes the WCAG extremes', () => {
    expect(contrastRatio('#000000', '#ffffff')).toBeCloseTo(21, 5)
    expect(contrastRatio('#ffffff', '#000000')).toBeCloseTo(21, 5)
    expect(contrastRatio('#ffffff', '#ffffff')).toBeCloseTo(1, 5)
  })

  it('parses short hex with alpha', () => {
    expect(parseHexColor('#fff')).toEqual({ red: 255, green: 255, blue: 255, alpha: 1 })
    expect(parseHexColor('#0008')).toEqual({ red: 0, green: 0, blue: 0, alpha: 136 / 255 })
  })

  it('composites alpha over a background', () => {
    const halfBlack = compositeOver('#00000080', '#ffffff')
    expect(halfBlack.red).toBeCloseTo(127, 5)
    expect(contrastRatio('#00000080', '#ffffff')).toBeCloseTo(4, 2)
  })

  it('layers translucent surfaces over lower tiers', () => {
    const layered = resolveLayers(['#ffffff', '#00000080'])
    expect(layered.red).toBeCloseTo(127, 5)
    expect(layered.alpha).toBeCloseTo(1, 5)
  })
})

function statusBadgeRule() {
  return css.match(/\.status-badge\s*\{([^}]*)\}/)?.[1] ?? ''
}

describe.each(Object.entries(THEMES))('%s status badge contrast guard', (theme, selector) => {
  const tokens = extractThemeTokens(css, selector)

  it('keeps the badge ink and surface on the AA tokens', () => {
    const rule = statusBadgeRule()
    const tier = SURFACE_TIERS.find((entry) => entry.name === '--surface-2 on --surface on --bg')

    expect(rule).toContain('color: var(--text)')
    expect(rule).toContain('background: var(--surface-2)')
    expect(contrastRatio(tokenValue(tokens, '--text'), surfaceColor(tokens, tier))).toBeGreaterThanOrEqual(
      MIN_AA,
    )
  })
})
