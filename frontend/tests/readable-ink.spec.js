import { describe, it, expect } from 'vitest'
import { readableInk } from '../src/lib/readable-ink.js'

describe('readableInk', () => {
  it('returns dark ink for light backgrounds', () => {
    expect(readableInk('#ffffff')).toBe('#000000')
    expect(readableInk('#4c9aff')).toBe('#000000')
    expect(readableInk('#ffab00')).toBe('#000000')
  })

  it('returns light ink for dark backgrounds', () => {
    expect(readableInk('#000000')).toBe('#ffffff')
    expect(readableInk('#6b7280')).toBe('#ffffff')
    expect(readableInk('#6554c0')).toBe('#ffffff')
  })

  it('falls back to light ink for values it cannot parse', () => {
    expect(readableInk(undefined)).toBe('#ffffff')
    expect(readableInk('var(--text)')).toBe('#ffffff')
    expect(readableInk('#fff')).toBe('#ffffff')
  })
})
