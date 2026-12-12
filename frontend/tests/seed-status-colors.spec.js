import { describe, expect, it } from 'vitest'
import { createSeed } from '../src/data/seed.js'

const statuses = createSeed().statuses
const status = (id) => statuses.find((candidate) => candidate.id === id)

describe('createSeed status colors', () => {
  it('paints the canceled status red', () => {
    expect(status('canceled').color).toBe('#e5484d')
  })

  it('keeps the done status unchanged', () => {
    expect(status('done').color).toBe('#57d9a3')
  })
})
