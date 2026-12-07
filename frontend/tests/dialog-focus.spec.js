import { describe, it, expect, afterEach } from 'vitest'
import { mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import EntityModal from '../src/components/EntityModal.vue'
import BoardEditor from '../src/components/BoardEditor.vue'
import CrudPage from '../src/components/CrudPage.vue'

const flush = async () => {
  await nextTick()
  await nextTick()
}

const schema = {
  collection: 'roles',
  singular: 'role',
  title: 'Roles',
  items: () => [],
  columns: [{ key: 'name', label: 'Name' }],
  fields: [{ key: 'name', label: 'Name', type: 'text' }],
  defaults: () => ({ name: '' }),
}

let wrapper = null

const mountComponent = (component, options = {}) => {
  wrapper = mount(component, { attachTo: document.body, ...options })
  return wrapper
}

describe('dialog focus', () => {
  afterEach(() => {
    wrapper?.unmount()
    wrapper = null
  })

  it('focuses the first field when EntityModal opens', async () => {
    mountComponent(EntityModal, {
      props: { title: 'New role', fields: schema.fields, draft: { name: '' } },
    })
    await flush()

    expect(document.activeElement).toBe(wrapper.find('.modal-card input[type="text"]').element)
  })

  it('focuses the name field when BoardEditor opens', async () => {
    mountComponent(BoardEditor, {
      props: { draft: { id: '', name: '', workspaceId: 'ws', workflowId: '' } },
    })
    await flush()

    expect(document.activeElement).toBe(wrapper.find('.modal-card input[type="text"]').element)
  })

  it('focuses the first field when the CrudPage editor opens', async () => {
    mountComponent(CrudPage, { props: { schema } })
    await wrapper.find('.crud-header button').trigger('click')
    await flush()

    expect(document.activeElement).toBe(wrapper.find('.modal-card input[type="text"]').element)
  })
})
