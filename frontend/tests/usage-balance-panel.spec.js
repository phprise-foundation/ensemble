import { describe, it, expect, vi, beforeEach } from 'vitest'
import { mount, flushPromises } from '@vue/test-utils'
import UsagePanel from '../src/components/UsagePanel.vue'

const client = vi.hoisted(() => ({ request: vi.fn() }))

vi.mock('../src/api/client.js', () => ({
  request: (...args) => client.request(...args),
}))

vi.mock('../src/store/session.js', () => ({
  session: {
    workspaceId: 'ws',
    workspaces: [],
    isAdmin: false,
  },
}))

function usage(creditMicros, remainingMicros) {
  return {
    creditMicros,
    remainingMicros,
    today: { chargedMicros: 0 },
    month: { chargedMicros: 0 },
    chargedMicros: 0,
    all: { requests: 0 },
    storage: null,
  }
}

async function renderAt(creditMicros, remainingMicros) {
  client.request.mockResolvedValue(usage(creditMicros, remainingMicros))
  const wrapper = mount(UsagePanel)
  await flushPromises()
  return wrapper
}

const boundary = [
  { percent: 75, level: 'Healthy' },
  { percent: 50, level: 'Low' },
  { percent: 32, level: 'Low' },
  { percent: 10, level: 'Critical' },
  { percent: 3, level: 'Critical' },
  { percent: 0, level: 'Critical' },
]

beforeEach(() => {
  client.request.mockReset()
})

describe('UsagePanel balance level', () => {
  it.each(boundary)('shows $level at $percent%', async ({ percent, level }) => {
    const wrapper = await renderAt(1_000_000_000, percent * 10_000_000)

    expect(wrapper.find('.usage-level').text()).toBe(level)
    expect(wrapper.find('.usage-balance').classes()).toContain(`usage-balance-${level.toLowerCase()}`)
    wrapper.unmount()
  })

  it('hides the level for the Unlimited state', async () => {
    const wrapper = await renderAt(null, 0)

    expect(wrapper.find('.usage-level').exists()).toBe(false)
    expect(wrapper.find('.usage-balance').text()).toContain('Unlimited')
    wrapper.unmount()
  })
})

describe('UsagePanel bonus line', () => {
  it('shows the bonus included in the balance while it remains', async () => {
    client.request.mockResolvedValue({
      ...usage(1_000_000_000, 500_000_000),
      bonusMicros: 500_000,
      bonusRemainingMicros: 400_000,
    })
    const wrapper = mount(UsagePanel)
    await flushPromises()

    const captions = wrapper.findAll('.usage-caption').map((caption) => caption.text())
    expect(captions.some((text) => text.includes('includes 0.4000 bonus'))).toBe(true)
    wrapper.unmount()
  })

  it('hides the bonus line when no bonus remains', async () => {
    client.request.mockResolvedValue({
      ...usage(1_000_000_000, 500_000_000),
      bonusMicros: 500_000_000,
      bonusRemainingMicros: 0,
    })
    const wrapper = mount(UsagePanel)
    await flushPromises()

    const captions = wrapper.findAll('.usage-caption').map((caption) => caption.text())
    expect(captions.some((text) => text.includes('bonus'))).toBe(false)
    wrapper.unmount()
  })
})
