import { describe, expect, it } from 'vitest'
import { versionLabel } from '../src/version.js'

describe('versionLabel', () => {
  it('falls back to dev when the build did not receive a tag', () => {
    expect(versionLabel('')).toBe('dev')
    expect(versionLabel('   ')).toBe('dev')
    expect(versionLabel(null)).toBe('dev')
    expect(versionLabel(undefined)).toBe('dev')
  })

  it('keeps the release tag', () => {
    expect(versionLabel(' v0.48.0 ')).toBe('v0.48.0')
  })
})
