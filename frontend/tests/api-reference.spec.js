import { describe, it, expect, vi, beforeEach } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'

const client = vi.hoisted(() => ({ request: vi.fn() }))
const sessionState = vi.hoisted(() => ({ isAdmin: true }))
const themeState = vi.hoisted(() => ({ mode: 'light' }))

vi.mock('../src/api/client.js', () => ({ request: client.request }))
vi.mock('../src/store/session.js', () => ({ session: sessionState }))
vi.mock('../src/theme.js', () => ({ theme: themeState }))
vi.mock('@scalar/api-reference', () => ({
  ApiReference: {
    name: 'ApiReference',
    props: ['configuration'],
    template: '<div data-testid="scalar">{{ configuration.defaultHttpClient }}</div>',
  },
}))

import ApiReferencePage from '../src/views/ApiReferencePage.vue'

describe('ApiReferencePage', () => {
  beforeEach(() => {
    client.request.mockReset()
    sessionState.isAdmin = true
  })

  it('loads the admin OpenAPI document and keeps only HTTP examples', async () => {
    client.request.mockResolvedValue({ openapi: '3.1.0', paths: {} })

    const wrapper = mount(ApiReferencePage, {
      global: { stubs: {} },
    })
    await flushPromises()

    expect(client.request).toHaveBeenCalledWith('GET', '/api/docs/openapi.json')
    const scalar = wrapper.findComponent({ name: 'ApiReference' })
    const configuration = scalar.props('configuration')
    expect(configuration.defaultHttpClient).toBe('http/http1.1')
    expect(configuration.hiddenClients.shell).toBe(true)
    expect(configuration.hiddenClients.python).toBe(true)
    expect(configuration.hiddenClients.http).toBeUndefined()
    expect(JSON.parse(configuration.content).openapi).toBe('3.1.0')
  })

  it('does not fetch the document for non-admins', async () => {
    sessionState.isAdmin = false

    const wrapper = mount(ApiReferencePage)
    await flushPromises()

    expect(client.request).not.toHaveBeenCalled()
    expect(wrapper.text()).toContain('Admin access required.')
    expect(wrapper.findComponent({ name: 'ApiReference' }).exists()).toBe(false)
  })
})
