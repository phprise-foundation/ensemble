import { describe, it, expect, vi, afterEach } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'

vi.mock('../src/store/board.js', async () => {
  const { computed, reactive, ref } = await import('vue')
  const selectedIssue = ref(null)
  const statuses = [
    { id: 'to-develop', name: 'To Develop', color: '#4c9aff' },
    { id: 'in-development', name: 'In Development', color: '#2fbf71' },
  ]
  const transitions = [
    { id: 'start', name: 'Start work', toStatusId: 'in-development' },
    { id: 'back', toStatusId: 'to-develop' },
  ]
  const agents = [
    { id: 'vivy', name: 'Vivy', roleIds: ['po'] },
    { id: 'kaio', name: 'Kaio', roleIds: ['coder'] },
  ]
  const roles = [{ id: 'coder', name: 'Coder' }]
  return {
    boardStore: {
      selectedIssue,
      state: reactive({ agents }),
      status: (id) => statuses.find((status) => status.id === id),
      issueType: () => ({ fields: [] }),
      agent: (id) => agents.find((agent) => agent.id === id),
      role: (id) => roles.find((role) => role.id === id),
      userTargets: () => statuses,
      userTransitions: () => transitions,
      isOverdue: () => false,
      columnOf: () => null,
      clearSelection: vi.fn(),
      moveIssue: vi.fn(),
      updateIssue: vi.fn(),
      addComment: vi.fn(),
    },
  }
})

import { boardStore } from '../src/store/board.js'
import IssuePanel from '../src/components/IssuePanel.vue'
import IssueHistory from '../src/components/IssueHistory.vue'
import StatusBadge from '../src/components/StatusBadge.vue'

const ISO_OLD = '2024-01-01T10:00:00.000Z'
const ISO_MID = '2024-01-02T10:00:00.000Z'
const ISO_NEW = '2024-01-03T10:00:00.000Z'

function makeIssue(overrides = {}) {
  return {
    id: 'KANB-1',
    summary: 'Frame the onboarding intent',
    description: 'The client wants a smoother onboarding.',
    statusId: 'to-develop',
    assigneeId: 'vivy',
    comments: [],
    history: [],
    ...overrides,
  }
}

const richHistory = () => [
  { type: 'created', actor: 'user', at: ISO_OLD, summary: 'Issue created' },
  { type: 'status', actor: 'user', at: ISO_MID, from: 'to-develop', to: 'in-development', summary: 'Issue moved' },
  { type: 'assignee', actor: 'Vivy', at: ISO_NEW, from: null, to: 'kaio' },
  { type: 'summary', actor: 'user', at: ISO_OLD, from: 'Old', to: 'Frame the onboarding intent', summary: 'Summary narrowed' },
  { type: 'description', actor: 'user', at: ISO_MID, summary: 'Description updated' },
]

const Blank = { template: '<div />' }
let router

function mountWithRouter(component, options = {}) {
  router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: Blank },
      { path: '/issues/:issueId', name: 'issue', component: Blank },
    ],
  })
  return mount(component, {
    ...options,
    global: { ...options.global, plugins: [router] },
  })
}

function mountPanel() {
  return mountWithRouter(IssuePanel, { attachTo: document.body })
}

function mountHistory(options) {
  return mountWithRouter(IssueHistory, options)
}

async function openHistoryTab(wrapper) {
  await wrapper.find('#issue-tab-history').trigger('click')
  await nextTick()
}

describe('IssuePanel abas Comments e History', () => {
  afterEach(() => {
    boardStore.selectedIssue.value = null
    document.body.innerHTML = ''
  })

  it('Comments é a aba padrão, contador só nela, History oculta', async () => {
    boardStore.selectedIssue.value = makeIssue({ comments: [{ id: 'c1', author: 'user', body: 'oi', at: ISO_OLD }] })
    const wrapper = mountPanel()
    await nextTick()

    const commentsTab = wrapper.find('#issue-tab-comments')
    const historyTab = wrapper.find('#issue-tab-history')
    expect(commentsTab.attributes('aria-selected')).toBe('true')
    expect(historyTab.attributes('aria-selected')).toBe('false')
    expect(commentsTab.text()).toContain('Comments (1)')
    expect(historyTab.text()).not.toMatch(/Comments? \(\d\)/)
    expect(wrapper.find('#issue-panel-comments').isVisible()).toBe(true)
    expect(wrapper.find('#issue-panel-history').isVisible()).toBe(false)
    wrapper.unmount()
  })

  it('clique em History seleciona a aba, mostra a timeline e volta ao clicar em Comments', async () => {
    boardStore.selectedIssue.value = makeIssue({ history: richHistory() })
    const wrapper = mountPanel()
    await nextTick()

    await openHistoryTab(wrapper)
    expect(wrapper.find('#issue-tab-history').attributes('aria-selected')).toBe('true')
    expect(wrapper.find('#issue-panel-history').isVisible()).toBe(true)
    expect(wrapper.find('#issue-panel-comments').isVisible()).toBe(false)

    await wrapper.find('#issue-tab-comments').trigger('click')
    await nextTick()
    expect(wrapper.find('#issue-tab-comments').attributes('aria-selected')).toBe('true')
    wrapper.unmount()
  })

  it('tabindex roving: 0 na aba selecionada e -1 na outra', async () => {
    boardStore.selectedIssue.value = makeIssue()
    const wrapper = mountPanel()
    await nextTick()

    expect(wrapper.find('#issue-tab-comments').attributes('tabindex')).toBe('0')
    expect(wrapper.find('#issue-tab-history').attributes('tabindex')).toBe('-1')
    wrapper.unmount()
  })

  it('cada aba declara aria-controls e cada painel declara aria-labelledby', async () => {
    boardStore.selectedIssue.value = makeIssue()
    const wrapper = mountPanel()
    await nextTick()

    expect(wrapper.find('#issue-tab-comments').attributes('aria-controls')).toBe('issue-panel-comments')
    expect(wrapper.find('#issue-tab-history').attributes('aria-controls')).toBe('issue-panel-history')
    expect(wrapper.find('#issue-panel-comments').attributes('aria-labelledby')).toBe('issue-tab-comments')
    expect(wrapper.find('#issue-panel-history').attributes('aria-labelledby')).toBe('issue-tab-history')
    wrapper.unmount()
  })

  it('setas com wrap, Home e End selecionam a aba correta com foco', async () => {
    boardStore.selectedIssue.value = makeIssue()
    const wrapper = mountPanel()
    await nextTick()

    const commentsTab = wrapper.find('#issue-tab-comments')
    const historyTab = wrapper.find('#issue-tab-history')

    await commentsTab.trigger('keydown', { key: 'ArrowRight' })
    await nextTick()
    expect(wrapper.find('#issue-tab-history').attributes('aria-selected')).toBe('true')
    expect(document.activeElement?.id).toBe('issue-tab-history')

    await wrapper.find('#issue-tab-history').trigger('keydown', { key: 'ArrowRight' })
    await nextTick()
    expect(wrapper.find('#issue-tab-comments').attributes('aria-selected')).toBe('true')
    expect(document.activeElement?.id).toBe('issue-tab-comments')

    await wrapper.find('#issue-tab-comments').trigger('keydown', { key: 'ArrowLeft' })
    await nextTick()
    expect(wrapper.find('#issue-tab-history').attributes('aria-selected')).toBe('true')

    await historyTab.trigger('keydown', { key: 'Home' })
    await nextTick()
    expect(wrapper.find('#issue-tab-comments').attributes('aria-selected')).toBe('true')

    await commentsTab.trigger('keydown', { key: 'End' })
    await nextTick()
    expect(wrapper.find('#issue-tab-history').attributes('aria-selected')).toBe('true')

    wrapper.unmount()
  })

  it('Enter e Espaço acionam a aba focada', async () => {
    boardStore.selectedIssue.value = makeIssue()
    const wrapper = mountPanel()
    await nextTick()

    await wrapper.find('#issue-tab-history').trigger('keydown', { key: 'Enter' })
    await nextTick()
    expect(wrapper.find('#issue-tab-history').attributes('aria-selected')).toBe('true')

    await wrapper.find('#issue-tab-history').trigger('keydown', { key: 'ArrowLeft' })
    await nextTick()
    await wrapper.find('#issue-tab-comments').trigger('keydown', { key: 'ArrowLeft' })
    await nextTick()
    await wrapper.find('#issue-tab-history').trigger('keydown', { key: ' ' })
    await nextTick()
    expect(wrapper.find('#issue-tab-history').attributes('aria-selected')).toBe('true')

    wrapper.unmount()
  })

  it('trocar de issue reseta a aba ativa para Comments', async () => {
    boardStore.selectedIssue.value = makeIssue({ id: 'KANB-1', history: richHistory() })
    const wrapper = mountPanel()
    await nextTick()
    await openHistoryTab(wrapper)
    expect(wrapper.find('#issue-tab-history').attributes('aria-selected')).toBe('true')

    boardStore.selectedIssue.value = makeIssue({ id: 'KANB-2' })
    await nextTick()
    expect(wrapper.find('#issue-tab-comments').attributes('aria-selected')).toBe('true')
    expect(wrapper.find('#issue-panel-comments').isVisible()).toBe(true)
    wrapper.unmount()
  })

  it('issue com history vazia mostra o empty state na History', async () => {
    boardStore.selectedIssue.value = makeIssue({ history: [] })
    const wrapper = mountPanel()
    await nextTick()
    await openHistoryTab(wrapper)

    const historyPanel = wrapper.find('#issue-panel-history')
    expect(historyPanel.text()).toContain('No history yet')
    expect(historyPanel.find('.history-list').exists()).toBe(false)
    wrapper.unmount()
  })

  it('mostra o status atual como StatusBadge no campo Status', async () => {
    boardStore.selectedIssue.value = makeIssue()
    const wrapper = mountPanel()
    await nextTick()

    const badge = wrapper.find('.field-status .status-badge')
    expect(badge.exists()).toBe(true)
    expect(badge.find('.status-badge-dot').exists()).toBe(true)
    expect(badge.find('.status-badge-name').text()).toBe('To Develop')
    expect(badge.attributes('style')).toContain('--status-color: #4c9aff')
    expect(badge.html()).toBe(
      mount(StatusBadge, {
        props: { status: { id: 'to-develop', name: 'To Develop', color: '#4c9aff' } },
      }).html(),
    )
    wrapper.unmount()
  })

  it('mostra o nome da transição e colore a borda com o status alvo', async () => {
    boardStore.selectedIssue.value = makeIssue()
    const wrapper = mountPanel()
    await nextTick()

    const actions = wrapper.findAll('.status-action')
    expect(actions).toHaveLength(2)
    expect(actions[0].text()).toBe('Start work')
    expect(actions[1].text()).toBe('To Develop')
    expect(actions[0].attributes('style')).toContain('border-left-color: rgb(47, 191, 113)')
    expect(actions[1].attributes('style')).toContain('border-left-color: rgb(76, 154, 255)')
    expect(actions[0].find('.status-badge').exists()).toBe(false)
    wrapper.unmount()
  })

})

describe('IssueHistory timeline', () => {
  afterEach(() => {
    document.body.innerHTML = ''
  })

  it('ordena em cronologia inversa pelo datetime, não pelo texto localizado', () => {
    const wrapper = mountHistory( {
      props: { events: [
        { type: 'created', actor: 'user', at: ISO_MID, summary: 'meio' },
        { type: 'created', actor: 'user', at: ISO_NEW, summary: 'novo' },
        { type: 'created', actor: 'user', at: ISO_OLD, summary: 'velho' },
      ] },
    })
    const summaries = wrapper.findAll('.history-text').map((node) => node.text())
    expect(summaries[0]).toContain('novo')
    expect(summaries[1]).toContain('meio')
    expect(summaries[2]).toContain('velho')
    wrapper.unmount()
  })

  it('cada datahora renderiza um <time datetime> com o ISO original', () => {
    const wrapper = mountHistory( {
      props: { events: [{ type: 'created', actor: 'user', at: ISO_MID, summary: 'x' }] },
    })
    const time = wrapper.find('time')
    expect(time.attributes('datetime')).toBe(ISO_MID)
    wrapper.unmount()
  })

  it('os cinco tipos usam o ícone e a data-history-type corretos', () => {
    const wrapper = mountHistory( { props: { events: richHistory() } })
    const types = wrapper.findAll('.history-entry').map((node) => node.attributes('data-history-type'))
    for (const type of ['created', 'status', 'assignee', 'summary', 'description']) {
      expect(types).toContain(type)
    }
    expect(wrapper.find('.history-icon svg').exists()).toBe(true)
    wrapper.unmount()
  })

  it('resolve nomes de status e agente e cai para o valor bruto em id desconhecido', () => {
    const wrapper = mountHistory( {
      props: { events: [
        { type: 'status', actor: 'user', at: ISO_NEW, from: 'to-develop', to: 'in-development' },
        { type: 'status', actor: 'Kaio', at: ISO_MID, from: 'ghost', to: 'phantom' },
        { type: 'assignee', actor: 'Vivy', at: ISO_OLD, from: null, to: 'kaio' },
        { type: 'assignee', actor: 'user', at: ISO_OLD, from: 'kaio', to: null },
      ] },
    })
    const texts = wrapper.findAll('.history-text').map((node) => node.text())
    expect(texts[0]).toContain('To Develop → In Development')
    expect(texts[1]).toContain('ghost → phantom')
    expect(texts[2]).toContain('Unassigned → Kaio')
    expect(texts[3]).toContain('Kaio → Unassigned')
    wrapper.unmount()
  })

  it('evento sem type mas com from/to vira transição de status', () => {
    const wrapper = mountHistory( {
      props: { events: [{ from: 'to-develop', to: 'in-development', actor: 'user', at: ISO_NEW }] },
    })
    const entry = wrapper.find('.history-entry')
    expect(entry.attributes('data-history-type')).toBe('status')
    expect(entry.text()).toContain('To Develop → In Development')
    wrapper.unmount()
  })

  it('renderiza from/to como dois StatusBadge na linha de Status', () => {
    const wrapper = mountHistory( {
      props: { events: [{ type: 'status', actor: 'user', at: ISO_NEW, from: 'to-develop', to: 'in-development' }] },
    })
    const entry = wrapper.find('.history-entry')
    const badges = entry.findAll('.history-text .status-badge')

    expect(badges).toHaveLength(2)
    expect(badges[0].find('.status-badge-dot').exists()).toBe(true)
    expect(badges[1].find('.status-badge-dot').exists()).toBe(true)
    expect(badges[0].find('.status-badge-name').text()).toBe('To Develop')
    expect(badges[1].find('.status-badge-name').text()).toBe('In Development')
    expect(badges[0].attributes('style')).toContain('--status-color: #4c9aff')
    expect(badges[1].attributes('style')).toContain('--status-color: #2fbf71')
    expect(badges[0].html()).toBe(
      mount(StatusBadge, {
        props: { status: { id: 'to-develop', name: 'To Develop', color: '#4c9aff' } },
      }).html(),
    )
    expect(badges[1].html()).toBe(
      mount(StatusBadge, {
        props: { status: { id: 'in-development', name: 'In Development', color: '#2fbf71' } },
      }).html(),
    )
    expect(entry.find('.history-text').text()).toContain('Status To Develop → In Development')
    wrapper.unmount()
  })

  it('mantém o id bruto dentro do StatusBadge quando o status é desconhecido', () => {
    const wrapper = mountHistory( {
      props: { events: [{ type: 'status', actor: 'Kaio', at: ISO_MID, from: 'ghost', to: 'phantom' }] },
    })
    const badges = wrapper.findAll('.history-text .status-badge')

    expect(badges).toHaveLength(2)
    expect(badges.map((badge) => badge.find('.status-badge-name').text())).toEqual(['ghost', 'phantom'])
    expect(badges.map((badge) => badge.attributes('data-status-id'))).toEqual(['ghost', 'phantom'])
    expect(badges[0].html()).toBe(
      mount(StatusBadge, { props: { status: { id: 'ghost', name: 'ghost' } } }).html(),
    )
    expect(badges[1].html()).toBe(
      mount(StatusBadge, { props: { status: { id: 'phantom', name: 'phantom' } } }).html(),
    )
    wrapper.unmount()
  })

  it('nenhum comentário é renderizado dentro da History', () => {
    const wrapper = mountHistory({
      props: { events: [
        { type: 'created', actor: 'user', at: ISO_NEW, summary: 'comentário que é evento' },
      ] },
    })
    expect(wrapper.find('.comment').exists()).toBe(false)
    expect(wrapper.find('textarea').exists()).toBe(false)
    wrapper.unmount()
  })

  it('links an isolated issue key but leaves prose untouched', async () => {
    const wrapper = mountHistory({
      props: { events: [
        { type: 'created', actor: 'user', at: ISO_MID, summary: 'KANB-2' },
        { type: 'created', actor: 'user', at: ISO_NEW, summary: 'Moved KANB-2 to Done' },
      ] },
    })
    await router.isReady()
    const links = wrapper.findAll('.history-text a')

    expect(links).toHaveLength(1)
    expect(links[0].text()).toBe('KANB-2')
    expect(links[0].attributes('href')).toBe('/issues/KANB-2')
    expect(wrapper.text()).toContain('Moved KANB-2 to Done')

    await links[0].trigger('click')
    await flushPromises()
    expect(router.currentRoute.value.params.issueId).toBe('KANB-2')
    wrapper.unmount()
  })

  it('autores com id de agente aparecem como texto do actor, e actor vazio cai para —', async () => {
    const wrapper = mountHistory( {
      props: { events: [
        { type: 'created', actor: 'kaio', at: ISO_MID, summary: 'a' },
        { type: 'created', actor: '', at: ISO_OLD, summary: 'b' },
      ] },
    })
    const actors = wrapper.findAll('.history-actor').map((node) => node.text())
    expect(actors[0]).toBe('kaio')
    expect(actors[1]).toBe('—')
    wrapper.unmount()
  })
})
