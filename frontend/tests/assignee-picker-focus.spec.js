import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import AssigneePicker from '../src/components/AssigneePicker.vue'

const AGENTS = [
  { id: 'a1', name: 'Ana' },
  { id: 'a2', name: 'Bia' },
  { id: 'a3', name: 'Caio' },
]

const flush = async () => {
  await nextTick()
  await nextTick()
  await new Promise((resolve) => setTimeout(resolve, 0))
  await nextTick()
}

function mountPicker(agents = AGENTS) {
  return mount(AssigneePicker, {
    attachTo: document.body,
    props: { assignee: null, agents },
  })
}

async function openMenu(wrapper) {
  await wrapper.find('.assignee-trigger').trigger('click')
  await flush()
}

describe('AssigneePicker focus', () => {
  it('returns focus to the trigger when the menu closes with Escape', async () => {
    const wrapper = mountPicker()
    const trigger = wrapper.find('.assignee-trigger')

    await openMenu(wrapper)
    wrapper.findAll('[role="option"]')[1].element.focus()
    await wrapper.find('.assignee-picker').trigger('keydown', { key: 'Escape' })
    await flush()

    expect(document.activeElement).toBe(trigger.element)
    wrapper.unmount()
  })

  it('returns focus to the trigger after choosing an option', async () => {
    const wrapper = mountPicker()
    const trigger = wrapper.find('.assignee-trigger')

    await openMenu(wrapper)
    const option = wrapper.findAll('[role="option"]')[1]
    option.element.focus()
    await option.trigger('click')
    await flush()

    expect(wrapper.emitted('select')).toEqual([['a1']])
    expect(document.activeElement).toBe(trigger.element)
    wrapper.unmount()
  })

  it('focuses the next option when the focused item disappears', async () => {
    const wrapper = mountPicker()

    await openMenu(wrapper)
    wrapper.findAll('[role="option"]')[2].element.focus()
    await wrapper.setProps({ agents: [AGENTS[0], AGENTS[2]] })
    await flush()

    const options = wrapper.findAll('[role="option"]')
    expect(options).toHaveLength(3)
    expect(document.activeElement).toBe(options[2].element)
    wrapper.unmount()
  })
})
