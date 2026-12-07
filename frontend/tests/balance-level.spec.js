import { describe, it, expect } from 'vitest'
import { balanceLevel } from '../src/utils/balanceLevel.js'

describe('balanceLevel', () => {
  it('maps each boundary to the expected level', () => {
    expect(balanceLevel(100)).toBe('Healthy')
    expect(balanceLevel(75)).toBe('Healthy')
    expect(balanceLevel(50)).toBe('Low')
    expect(balanceLevel(32)).toBe('Low')
    expect(balanceLevel(10.01)).toBe('Low')
    expect(balanceLevel(10)).toBe('Critical')
    expect(balanceLevel(3)).toBe('Critical')
    expect(balanceLevel(0)).toBe('Critical')
  })

  it('clamps values outside 0-100', () => {
    expect(balanceLevel(150)).toBe('Healthy')
    expect(balanceLevel(-20)).toBe('Critical')
  })

  it('falls back to Critical for non-finite input', () => {
    expect(balanceLevel(undefined)).toBe('Critical')
    expect(balanceLevel(null)).toBe('Critical')
    expect(balanceLevel('not-a-number')).toBe('Critical')
    expect(balanceLevel(Number.POSITIVE_INFINITY)).toBe('Critical')
    expect(balanceLevel(Number.NaN)).toBe('Critical')
  })
})
