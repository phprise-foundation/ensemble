import { describe, it, expect } from 'vitest'
import { balanceLevel } from '../src/utils/balanceLevel.js'

describe('balanceLevel', () => {
  it('maps each boundary to the expected level', () => {
    expect(balanceLevel(100)).toEqual({ level: 'Healthy' })
    expect(balanceLevel(75)).toEqual({ level: 'Healthy' })
    expect(balanceLevel(50.01)).toEqual({ level: 'Healthy' })
    expect(balanceLevel(50)).toEqual({ level: 'Low' })
    expect(balanceLevel(32)).toEqual({ level: 'Low' })
    expect(balanceLevel(10.01)).toEqual({ level: 'Low' })
    expect(balanceLevel(10)).toEqual({ level: 'Critical' })
    expect(balanceLevel(3)).toEqual({ level: 'Critical' })
    expect(balanceLevel(0)).toEqual({ level: 'Critical' })
  })

  it('clamps values outside 0-100', () => {
    expect(balanceLevel(150)).toEqual({ level: 'Healthy' })
    expect(balanceLevel(-20)).toEqual({ level: 'Critical' })
  })

  it('falls back to Critical for non-finite input', () => {
    expect(balanceLevel(undefined)).toEqual({ level: 'Critical' })
    expect(balanceLevel(null)).toEqual({ level: 'Critical' })
    expect(balanceLevel('not-a-number')).toEqual({ level: 'Critical' })
    expect(balanceLevel(Number.POSITIVE_INFINITY)).toEqual({ level: 'Critical' })
    expect(balanceLevel(Number.NaN)).toEqual({ level: 'Critical' })
  })
})
