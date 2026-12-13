import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import EmptyState from '../src/components/EmptyState.vue'

const RouterLinkStub = {
  props: ['to'],
  template: '<a class="button" :data-to="String(to)"><slot /></a>',
}

const render = (props) => mount(EmptyState, {
  props,
  global: { stubs: { RouterLink: RouterLinkStub } },
})

describe('EmptyState', () => {
  it('renders the message and exactly one action', () => {
    const wrapper = render({ message: 'No agents yet', actionLabel: 'Add agent' })

    expect(wrapper.find('.empty-state-message').text()).toBe('No agents yet')
    expect(wrapper.findAll('button')).toHaveLength(1)
    expect(wrapper.find('button').text()).toBe('Add agent')
    expect(wrapper.find('a').exists()).toBe(false)
  })

  it('renders a link instead of a button when to is provided', () => {
    const wrapper = render({ message: 'No agents yet', actionLabel: 'Add agent', to: '/agents' })

    expect(wrapper.find('a').exists()).toBe(true)
    expect(wrapper.find('a').attributes('data-to')).toBe('/agents')
    expect(wrapper.find('button').exists()).toBe(false)
    expect(wrapper.find('a').text()).toBe('Add agent')
  })

  it('renders only the orientation line without an action label', () => {
    const wrapper = render({ message: 'Nothing here yet', to: '/agents' })

    expect(wrapper.find('.empty-state-message').text()).toBe('Nothing here yet')
    expect(wrapper.find('button').exists()).toBe(false)
    expect(wrapper.find('a').exists()).toBe(false)
  })

  it('emits action when the button is clicked', async () => {
    const wrapper = render({ message: 'No agents yet', actionLabel: 'Add agent' })

    await wrapper.find('button').trigger('click')

    expect(wrapper.emitted('action')).toHaveLength(1)
  })

  it('emits action when the link is clicked', async () => {
    const wrapper = render({ message: 'No agents yet', actionLabel: 'Add agent', to: '/agents' })

    await wrapper.find('a').trigger('click')

    expect(wrapper.emitted('action')).toHaveLength(1)
  })

  it('rejects messages over 80 characters and actions over 30', () => {
    expect(EmptyState.props.message.validator('m'.repeat(80))).toBe(true)
    expect(EmptyState.props.message.validator('m'.repeat(81))).toBe(false)
    expect(EmptyState.props.actionLabel.validator('a'.repeat(30))).toBe(true)
    expect(EmptyState.props.actionLabel.validator('a'.repeat(31))).toBe(false)
  })

  it('limits rendered message and action text to the contract', () => {
    const wrapper = render({ message: 'm'.repeat(100), actionLabel: 'a'.repeat(40) })

    expect(wrapper.find('.empty-state-message').text()).toHaveLength(80)
    expect(wrapper.find('button').text()).toHaveLength(30)
  })

  it('keeps the action as the only focusable control', () => {
    const withAction = render({ message: 'No agents yet', actionLabel: 'Add agent' })
    const withoutAction = render({ message: 'Nothing here yet' })

    expect(withAction.findAll('button, a, input, select, textarea, [tabindex]')).toHaveLength(1)
    expect(withoutAction.findAll('button, a, input, select, textarea, [tabindex]')).toHaveLength(0)
  })
})
