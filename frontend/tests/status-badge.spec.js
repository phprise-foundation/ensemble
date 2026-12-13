import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import StatusBadge from '../src/components/StatusBadge.vue'

const render = (status) => mount(StatusBadge, { props: { status } })

describe('StatusBadge', () => {
  it('renders the status name', () => {
    const wrapper = render({ id: 'active', name: 'Active', color: '#2fbf71' })

    expect(wrapper.find('.status-badge-name').text()).toBe('Active')
  })

  it('exposes the full name as the title', () => {
    const wrapper = render({ id: 'review', name: 'In review', color: '#f0b429' })

    expect(wrapper.attributes('title')).toBe('In review')
  })

  it('exposes the status color as a CSS variable', () => {
    const wrapper = render({ id: 'active', name: 'Active', color: '#2fbf71' })

    expect(wrapper.attributes('style')).toContain('--status-color: #2fbf71')
    expect(wrapper.find('.status-badge-dot').exists()).toBe(true)
  })

  it('falls back to Unknown and the border color', () => {
    const wrapper = render({ id: 'orphan' })

    expect(wrapper.text()).toBe('Unknown')
    expect(wrapper.attributes('title')).toBe('Unknown')
    expect(wrapper.attributes('style')).toContain('--status-color: var(--border)')
  })

  it('keeps the raw id of an unknown status', () => {
    const wrapper = render({ id: 'custom_state', name: 'Custom', color: '#123456' })

    expect(wrapper.attributes('data-status-id')).toBe('custom_state')
  })

  it('always renders visible text', () => {
    const wrapper = render({ id: 'empty' })

    expect(wrapper.text().trim()).not.toBe('')
  })
})
