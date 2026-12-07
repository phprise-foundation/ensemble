import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'
import AssigneePicker from '../src/components/AssigneePicker.vue'
import AgentMonitor from '../src/components/AgentMonitor.vue'
import AppSidebar from '../src/components/AppSidebar.vue'
import Comment from '../src/components/Comment.vue'
import AgentsPage from '../src/views/AgentsPage.vue'
import { boardStore } from '../src/store/board.js'

const route = vi.hoisted(() => ({
  current: { name: 'agents', params: { teamId: 't1' }, query: {} },
}))

vi.mock('vue-router', () => ({
  useRoute: () => route.current,
  useRouter: () => ({ afterEach: () => {}, push: () => {} }),
}))

const agent = {
  id: 'a1',
  name: 'Ken Kaneki',
  teamId: 't1',
  active: true,
  roleIds: ['r1'],
  profileId: 'p1',
  modelId: 'm1',
  whoAmI: 'I think before I move.',
  avatarColor: '#4c9aff',
}

const inactiveAgent = {
  id: 'a2',
  name: 'Touka Kirishima',
  teamId: 't1',
  active: false,
  roleIds: [],
  avatarColor: '#e5484d',
}

beforeEach(() => {
  boardStore.state.workspaces = [{ id: 'ws', name: 'Workspace' }]
  boardStore.state.boards = []
  boardStore.state.workflows = []
  boardStore.state.teams = [{ id: 't1', name: 'Team', workspaceId: 'ws' }]
  boardStore.state.roles = [{ id: 'r1', name: 'Coder', teamId: 't1' }]
  boardStore.state.profiles = [{ id: 'p1', name: 'Surgical', teamId: 't1' }]
  boardStore.state.agents = [agent, inactiveAgent]
  boardStore.state.models = [{ id: 'm1', name: 'Model X' }]
  boardStore.state.statuses = [{ id: 's1', name: 'Coding', color: '#4c9aff' }]
  boardStore.state.activityAgents = [agent, inactiveAgent]
  boardStore.state.activityRuns = [
    { id: 'run1', agentId: 'a1', statusId: 's1', issueKey: 'EWS-32', issueSummary: 'Render labels' },
  ]
})

describe('people labels use the mono class', () => {
  it('labels the agent name, role, profile and keeps the model in prose', () => {
    const wrapper = mount(AgentsPage)

    expect(wrapper.find('.agent-name').text()).toBe('Ken Kaneki')
    expect(wrapper.find('.agent-role').text()).toBe('Coder')
    expect(wrapper.find('.agent-profile').text()).toBe('Surgical')
    expect(wrapper.find('.agent-model').text()).toBe('Model X')
    expect(wrapper.find('.agent-whoami').text()).toContain('I think before I move.')
  })

  it('labels the monitor agent, role and issue context but not the summary', () => {
    const wrapper = mount(AgentMonitor)
    const running = wrapper.find('[data-agent-state="running"]')

    expect(running.find('.monitor-agent').text()).toBe('Ken Kaneki')
    expect(running.find('.monitor-context').text()).toContain('EWS-32')
    expect(running.find('.monitor-summary').text()).toBe('Render labels')
    expect(wrapper.find('[data-agent-state="inactive"] .monitor-role').text()).toBe('No role')
  })

  it('labels the assignee trigger and the option agent names', async () => {
    const wrapper = mount(AssigneePicker, {
      props: { assignee: agent, agents: [agent, inactiveAgent] },
    })

    expect(wrapper.find('.assignee-name').text()).toBe('Ken Kaneki')
    await wrapper.find('.assignee-trigger').trigger('click')
    expect(wrapper.findAll('.assignee-option-name').map((name) => name.text())).toEqual([
      'Ken Kaneki',
      'Touka Kirishima',
    ])
  })

  it('labels the comment author', () => {
    const wrapper = mount(Comment, {
      props: {
        comment: { id: 'c1', author: 'a1', at: '2026-12-07T12:00:00Z', body: 'Hi' },
        authors: { a1: { name: 'Ken Kaneki', avatar: null, avatarColor: '#4c9aff', isUser: false } },
      },
    })

    expect(wrapper.find('.comment-author').text()).toBe('Ken Kaneki')
  })

  it('labels only the team page leaves in the sidebar', () => {
    const wrapper = mount(AppSidebar, {
      props: { open: false },
      global: { components: { RouterLink: { template: '<a><slot /></a>' } } },
    })

    expect(wrapper.findAll('.leaf .label.mono-label').map((label) => label.text())).toEqual([
      'Agents',
      'Roles',
      'Profiles',
    ])
  })
})
