import { describe, it, expect } from 'vitest'
import { mount } from '@vue/test-utils'
import { defineComponent, nextTick, ref } from 'vue'
import { useFocusFallback } from '../src/composables/useFocusFallback.js'

const Harness = defineComponent({
  setup() {
    const items = ref(['first', 'second', 'third'])
    const root = ref(null)
    useFocusFallback({
      root,
      itemSelector: '[data-item]',
      groupSelector: '[data-group]',
      headerSelector: '[data-group-header]',
      sectionSelector: '[data-section]',
    })
    return { items, root }
  },
  template: `
    <div ref="root" data-section tabindex="-1">
      <section data-group>
        <header data-group-header tabindex="-1">Group</header>
        <div>
          <button v-for="item in items" :key="item" data-item type="button">{{ item }}</button>
        </div>
      </section>
    </div>
  `,
})

const flush = async () => {
  await nextTick()
  await nextTick()
  await new Promise((resolve) => setTimeout(resolve, 0))
  await nextTick()
}

describe('useFocusFallback', () => {
  it('focuses the next item when the focused item is removed', async () => {
    const wrapper = mount(Harness, { attachTo: document.body })
    const buttons = wrapper.findAll('[data-item]')
    buttons[1].element.focus()

    wrapper.vm.items = ['first', 'third']
    await flush()

    expect(document.activeElement).toBe(wrapper.findAll('[data-item]')[1].element)
    wrapper.unmount()
  })

  it('focuses the previous item when the last focused item is removed', async () => {
    const wrapper = mount(Harness, { attachTo: document.body })
    wrapper.findAll('[data-item]')[2].element.focus()

    wrapper.vm.items = ['first', 'second']
    await flush()

    expect(document.activeElement).toBe(wrapper.findAll('[data-item]')[1].element)
    wrapper.unmount()
  })

  it('falls back to the group header when the group empties', async () => {
    const wrapper = mount(Harness, { attachTo: document.body })
    wrapper.findAll('[data-item]')[0].element.focus()

    wrapper.vm.items = []
    await flush()

    expect(document.activeElement).toBe(wrapper.find('[data-group-header]').element)
    wrapper.unmount()
  })

  it('focuses the next group header when a focused group disappears', async () => {
    const Groups = defineComponent({
      setup() {
        const groups = ref([
          { id: 'first', items: ['one'] },
          { id: 'second', items: ['two'] },
          { id: 'third', items: ['three'] },
        ])
        const root = ref(null)
        useFocusFallback({
          root,
          itemSelector: '[data-item]',
          groupSelector: '[data-group]',
          headerSelector: '[data-group-header]',
          sectionSelector: '[data-section]',
        })
        return { groups, root }
      },
      template: `
        <div ref="root" data-section tabindex="-1">
          <section v-for="group in groups" :key="group.id" data-group>
            <header data-group-header tabindex="-1">{{ group.id }}</header>
            <button v-for="item in group.items" :key="item" data-item type="button">{{ item }}</button>
          </section>
        </div>
      `,
    })
    const wrapper = mount(Groups, { attachTo: document.body })
    wrapper.findAll('[data-group-header]')[0].element.focus()

    wrapper.vm.groups = [
      { id: 'second', items: ['two'] },
      { id: 'third', items: ['three'] },
    ]
    await flush()

    expect(document.activeElement).toBe(wrapper.findAll('[data-group-header]')[0].element)
    wrapper.unmount()
  })

  it('accepts a template ref as the observed root', async () => {
    const wrapper = mount(Harness, { attachTo: document.body })
    const item = wrapper.findAll('[data-item]')[0].element
    item.focus()

    wrapper.vm.items = ['second', 'third']
    await flush()

    expect(document.activeElement).toBe(wrapper.findAll('[data-item]')[0].element)
    wrapper.unmount()
  })

  it('observes a root that appears after mount', async () => {
    const Delayed = defineComponent({
      setup() {
        const items = ref(['first', 'second'])
        const visible = ref(false)
        const root = ref(null)
        useFocusFallback({
          root,
          itemSelector: '[data-item]',
          groupSelector: '[data-group]',
          headerSelector: '[data-group-header]',
          sectionSelector: '[data-section]',
        })
        return { items, visible, root }
      },
      template: `
        <div data-section tabindex="-1">
          <section v-if="visible" ref="root" data-group>
            <header data-group-header tabindex="-1">Group</header>
            <div>
              <button v-for="item in items" :key="item" data-item type="button">{{ item }}</button>
            </div>
          </section>
        </div>
      `,
    })
    const wrapper = mount(Delayed, { attachTo: document.body })
    wrapper.vm.visible = true
    await flush()

    wrapper.findAll('[data-item]')[1].element.focus()
    wrapper.vm.items = []
    await flush()

    expect(document.activeElement).toBe(wrapper.find('[data-group-header]').element)
    wrapper.unmount()
  })
})
