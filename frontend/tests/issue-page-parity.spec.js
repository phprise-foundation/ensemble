import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { nextTick } from 'vue'

const ctx = await vi.hoisted(async () => {
  const { reactive } = await import('vue')
  return {
    route: reactive({ params: { issueId: 'KANB-42' } }),
    router: { push: vi.fn() },
    request: vi.fn(),
    session: reactive({
      workspaceId: 'w1',
      login: 'admin',
      displayName: 'Admin',
      avatar: null,
      avatarColor: '#333',
    }),
  }
})

vi.mock('vue-router', () => ({
  useRoute: () => ctx.route,
  useRouter: () => ctx.router,
}))

vi.mock('../src/api/client.js', () => ({
  token: { value: '' },
  request: ctx.request,
}))

vi.mock('../src/store/session.js', () => ({ session: ctx.session }))

import IssuePage from '../src/views/IssuePage.vue'
import IssuePanel from '../src/components/IssuePanel.vue'
import { boardStore } from '../src/store/board.js'

const STATUSES = [
  { id: 'todo', name: 'Todo', type: 'active', color: '#8899aa', workflowId: 'wf1' },
  { id: 'doing', name: 'Doing', type: 'active', color: '#3366ff', workflowId: 'wf1' },
  { id: 'review', name: 'Review', type: 'active', color: '#ffaa00', workflowId: 'wf1' },
  { id: 'done', name: 'Done', type: 'final', color: '#22aa66', workflowId: 'wf1' },
]

const TRANSITIONS = [
  { id: 't1', name: 'Start', fromStatusId: 'todo', toStatusId: 'doing', workflowId: 'wf1', type: 'user' },
  { id: 't2', name: 'Review', fromStatusId: 'doing', toStatusId: 'review', workflowId: 'wf1', type: 'user' },
  { id: 't3', name: 'Finish', fromStatusId: 'review', toStatusId: 'done', workflowId: 'wf1', type: 'user' },
  { id: 't4', name: 'Ship', fromStatusId: 'doing', toStatusId: 'done', workflowId: 'wf1', type: 'user' },
  { id: 't5', name: 'Reopen', fromStatusId: 'doing', toStatusId: 'todo', workflowId: 'wf1', type: 'user' },
]

const FIELDS = [
  { id: 'field-customer', key: 'customer', label: 'Customer', type: 'text', required: false },
  {
    id: 'field-size',
    key: 'size',
    label: 'Size',
    type: 'single_select',
    options: ['S', 'M', 'L'],
    required: false,
  },
]

const AGENTS = [
  { id: 'a1', name: 'Vivy', teamId: 'team1', roleIds: ['r1'], portrait: null, avatarColor: '#123456' },
  { id: 'a2', name: 'Kaio', teamId: 'team1', roleIds: ['r1'], portrait: null, avatarColor: '#654321' },
]

const COLUMNS = [
  { id: 'c1', name: 'Todo', boardId: 'b1', statusIds: ['todo'] },
  { id: 'c2', name: 'Doing', boardId: 'b1', statusIds: ['doing'] },
  { id: 'c3', name: 'Review', boardId: 'b1', statusIds: ['review'] },
  { id: 'c4', name: 'Done', boardId: 'b1', statusIds: ['done'] },
]

const PARENT = {
  key: 'KANB-10',
  summary: 'Parent story',
  statusId: 'doing',
  issueTypeId: 'story',
}

const CHILD = {
  key: 'KANB-43',
  summary: 'Child task',
  statusId: 'todo',
  issueTypeId: 'task',
}

function makeIssue(overrides = {}) {
  const { pullRequestUrl = 'https://example.test/pr/42', ...rest } = overrides
  return {
    key: 'KANB-42',
    id: 'KANB-42',
    summary: 'Preserve the page parity',
    description: 'Rich **description** with repository and runs.',
    statusId: 'doing',
    issueTypeId: 'task',
    parentId: 'KANB-10',
    assigneeId: 'a1',
    repositoryId: 'repo1',
    workdirState: 'clean',
    fields: { customer: 'Acme', size: 'M' },
    readyToMerge: true,
    canMerge: true,
    blocked: false,
    archivedAt: null,
    updatedAt: '2020-01-01T00:00:00Z',
    comments: [
      { id: 'c1', body: 'First comment', author: 'Vivy', createdAt: '2026-01-01T10:00:00Z' },
    ],
    runs: [
      {
        id: 'run1',
        state: 'succeeded',
        agentId: 'a1',
        createdAt: '2026-01-01T09:00:00Z',
        pullRequestUrl,
      },
    ],
    history: [],
    ...rest,
  }
}

function snapshotFor(issue) {
  return {
    workspaces: [{ id: 'w1', name: 'Workspace' }],
    workflows: [{ id: 'wf1', name: 'Delivery', workspaceId: 'w1' }],
    statuses: STATUSES,
    transitions: TRANSITIONS,
    issueTypes: [{ id: 'task', name: 'Task', workflowId: 'wf1', fields: FIELDS }],
    boards: [{ id: 'b1', name: 'Board', workspaceId: 'w1', workflowId: 'wf1' }],
    teams: [{ id: 'team1', name: 'Team', workspaceId: 'w1' }],
    roles: [{ id: 'r1', name: 'Engineer', teamId: 'team1' }],
    profiles: [],
    agents: AGENTS,
    sources: [{ id: 'repo1', name: 'ensemble', path: '/src/ensemble', workspaceId: 'w1' }],
    columns: COLUMNS,
    issues: [issue],
    boardId: 'b1',
    activityRuns: [],
    activityAgents: [],
  }
}

let current

async function handle(method, path, body) {
  const key = current.key
  if (method === 'GET' && path.endsWith(`/issues/${key}`)) {
    return { issue: current, parent: PARENT, children: [CHILD] }
  }
  if (method === 'GET' && path.includes(`/issues/${key}/comments`)) {
    return { comments: current.comments }
  }
  if (method === 'GET' && path.includes(`/issues/${key}/events`)) {
    return { events: current.history }
  }
  if (method === 'GET' && path.includes(`/issues/${key}/runs`)) {
    return { runs: current.runs }
  }
  if (method === 'PATCH' && path.endsWith(`/issues/${key}`)) {
    current = { ...current, ...body }
    return { issue: current }
  }
  if (method === 'POST' && path.includes(`/issues/${key}/move`)) {
    current = { ...current, statusId: body.statusId }
    return { issue: current }
  }
  if (method === 'POST' && path.includes(`/issues/${key}/comments`)) {
    current = {
      ...current,
      comments: [
        ...current.comments,
        {
          id: `comment-${current.comments.length + 1}`,
          body: body.body,
          author: ctx.session.login,
          createdAt: '2026-02-01T10:00:00Z',
        },
      ],
    }
    return { issue: current }
  }
  if (method === 'POST' && path.includes(`/issues/${key}/archive`)) {
    current = { ...current, archivedAt: '2026-02-01T10:00:00Z' }
    return { issue: current }
  }
  if (method === 'POST' && path.includes(`/issues/${key}/restore`)) {
    current = { ...current, archivedAt: null }
    return { issue: current }
  }
  if (method === 'GET' && path.endsWith('/snapshot')) {
    return snapshotFor(current)
  }
  return Promise.reject(Object.assign(new Error(`Unexpected ${method} ${path}`), { status: 404 }))
}

function seed(overrides = {}) {
  current = makeIssue(overrides)
  boardStore.state.issues = [current]
  boardStore.state.selectedIssueId = null
  boardStore.state.loading = false
  boardStore.state.boardId = 'b1'
  boardStore.state.boards = [{ id: 'b1', name: 'Board', workspaceId: 'w1', workflowId: 'wf1' }]
  boardStore.state.statuses = STATUSES
  boardStore.state.transitions = TRANSITIONS
  boardStore.state.issueTypes = [{ id: 'task', name: 'Task', workflowId: 'wf1', fields: FIELDS }]
  boardStore.state.fields = FIELDS.map((field) => ({ ...field, issueTypeId: 'task' }))
  boardStore.state.agents = AGENTS
  boardStore.state.roles = [{ id: 'r1', name: 'Engineer', teamId: 'team1' }]
  boardStore.state.sources = [{ id: 'repo1', name: 'ensemble', path: '/src/ensemble', workspaceId: 'w1' }]
  boardStore.state.columns = COLUMNS
  boardStore.state.workspaces = [{ id: 'w1', name: 'Workspace' }]
  boardStore.state.teams = [{ id: 'team1', name: 'Team', workspaceId: 'w1' }]
  boardStore.state.workflows = [{ id: 'wf1', name: 'Delivery', workspaceId: 'w1' }]
  ctx.route.params.issueId = current.key
  ctx.request.mockReset()
  ctx.request.mockImplementation(handle)
  return current
}

const settle = async () => {
  await flushPromises()
  await nextTick()
  await nextTick()
}

async function renderPage(overrides = {}) {
  seed(overrides)
  const page = mount(IssuePage, { global: { stubs: { AppIcon: true } } })
  await settle()
  return page
}

async function renderBoardPanel() {
  boardStore.state.selectedIssueId = current.id
  const panel = mount(IssuePanel, {
    props: { standalone: false },
    global: { stubs: { AppIcon: true } },
  })
  await settle()
  return panel
}

function normalized(wrapper) {
  const node = wrapper.find('.issue-panel').element.cloneNode(true)
  node.querySelector('[aria-label="Close"]')?.remove()
  node.querySelectorAll('.panel-header').forEach((header) =>
    [...header.childNodes]
      .filter((child) => child.nodeType === Node.COMMENT_NODE)
      .forEach((child) => child.remove()),
  )
  node.classList.remove('standalone')
  return node.outerHTML
}

function capabilities(wrapper) {
  const panel = wrapper.find('.issue-panel')
  const statusSelect = panel
    .findAll('select')
    .find((select) => select.element.closest('label')?.textContent.includes('Status'))
  return {
    summary: panel.find('.panel-title').text(),
    description: panel.find('[aria-label="Edit description"]').text(),
    status: panel.find('.field-status .status-badge').text(),
    statusOptions: statusSelect
      ? statusSelect.findAll('option').map((option) => option.text())
      : panel.findAll('.status-actions .status-action').map((button) => button.text()),
    assignee: panel.find('.assignee-name').text(),
    role: panel.find('.panel-meta .muted.small').text(),
    fieldCount: panel.findAll('.panel-fields .field-value').length,
    runCount: panel.findAll('.run-entry').length,
    archive: panel.find('.panel-archive button').text(),
    merge: panel.find('.panel-ready button').exists()
      ? panel.find('.panel-ready button').text()
      : '',
    unblock: panel.find('.panel-blocked button').exists()
      ? panel.find('.panel-blocked button').text()
      : '',
    blocked: panel.find('.panel-blocked').exists(),
    overdue: panel.find('.panel-flag').exists(),
    comments: panel.find('#issue-tab-comments').text(),
    history: panel.find('#issue-tab-history').exists(),
  }
}

beforeEach(() => {
  ctx.session.workspaceId = 'w1'
  ctx.route.params.issueId = 'KANB-42'
  ctx.router.push.mockReset()
  vi.clearAllMocks()
})

describe('issue page parity with the board panel', () => {
  it('renders the same rich issue values and capabilities', async () => {
    const page = await renderPage()
    const boardPanel = await renderBoardPanel()

    expect(normalized(page)).toBe(normalized(boardPanel))
    expect(capabilities(page)).toEqual({
      summary: 'Preserve the page parity',
      description: 'Rich description with repository and runs.',
      status: 'Doing',
      statusOptions: ['Todo', 'Doing', 'Review', 'Done'],
      assignee: 'Vivy',
      role: 'Engineer',
      fieldCount: 2,
      runCount: 1,
      archive: 'Archive issue',
      merge: 'Merge PR',
      unblock: '',
      blocked: false,
      overdue: true,
      comments: 'Comments (1)',
      history: true,
    })
    expect(page.find('.panel-repository').text()).toContain('ensemble')
    expect(page.find('.panel-repository').text()).toContain('clean')
    expect(page.find('.panel-runs').text()).toContain('Pull request')
  })

  it('keeps the issue type, parent and children in the shared store', async () => {
    seed()
    const result = await boardStore.readIssue('KANB-42')

    expect(result.issue.issueTypeId).toBe('task')
    expect(result.parent.key).toBe('KANB-10')
    expect(result.children.map((child) => child.key)).toEqual(['KANB-43'])
    expect(boardStore.state.fields.map((field) => field.key)).toEqual(['customer', 'size'])
  })

  it('shows the type and the hierarchy on the page and keeps them off the board panel', async () => {
    const page = await renderPage()
    const boardPanel = await renderBoardPanel()

    expect(page.find('[data-issue-type]').text()).toContain('Task')
    expect(page.find('[data-issue-parent]').text()).toContain('KANB-10')
    expect(page.find('[data-issue-parent] a').attributes('href')).toBe('#/issues/KANB-10')
    expect(page.find('[data-issue-children]').text()).toContain('KANB-43')
    expect(page.find('[data-issue-children] a').attributes('href')).toBe('#/issues/KANB-43')
    expect(boardPanel.find('[data-issue-type]').exists()).toBe(false)
    expect(boardPanel.find('[data-issue-parent]').exists()).toBe(false)
    expect(boardPanel.find('[data-issue-children]').exists()).toBe(false)
  })

  it('renders the status actions instead of the select when the workflow has few transitions', async () => {
    const page = await renderPage({ statusId: 'todo' })
    boardStore.state.transitions = [TRANSITIONS[0]]
    await settle()
    const boardPanel = await renderBoardPanel()

    expect(normalized(page)).toBe(normalized(boardPanel))
    expect(capabilities(page).statusOptions).toEqual(['Start'])
    expect(page.find('.status-actions .status-action').text()).toBe('Start')
  })

  it('archives and restores on the page and the board panel follows the shared store', async () => {
    const page = await renderPage()
    const boardPanel = await renderBoardPanel()

    await page.find('.panel-archive button').trigger('click')
    await settle()
    expect(page.find('.panel-archived').exists()).toBe(true)
    expect(page.find('.panel-archive button').text()).toBe('Restore issue')
    expect(boardPanel.find('.panel-archive button').text()).toBe('Restore issue')

    await page.find('.panel-archive button').trigger('click')
    await settle()
    expect(page.find('.panel-archived').exists()).toBe(false)
    expect(page.find('.panel-archive button').text()).toBe('Archive issue')
    expect(boardPanel.find('.panel-archive button').text()).toBe('Archive issue')
  })

  it('unblocks on the page and the board panel follows the shared store', async () => {
    const page = await renderPage({ blocked: true })
    const boardPanel = await renderBoardPanel()

    expect(capabilities(page).unblock).toBe('Unblock')

    await page.find('.panel-blocked button').trigger('click')
    await settle()

    expect(page.find('.panel-blocked').exists()).toBe(false)
    expect(boardPanel.find('.panel-blocked').exists()).toBe(false)
    expect(boardStore.state.issues[0].blocked).toBe(false)
  })

  it.each([
    {
      name: 'owned work branch with a pull request',
      overrides: { readyToMerge: true, canMerge: true },
      mergeButton: true,
      copy: 'Merge the PR to move the issue to Done.',
    },
    {
      name: 'shared work branch without ownership',
      overrides: { readyToMerge: true, canMerge: false },
      mergeButton: false,
      copy: 'shares the work branch of its Story',
    },
    {
      name: 'pull request still opening',
      overrides: { readyToMerge: true, canMerge: true, pullRequestUrl: null },
      mergeButton: false,
      copy: 'pull request is being opened',
    },
    {
      name: 'not ready to merge',
      overrides: { readyToMerge: false, canMerge: true },
      mergeButton: false,
      copy: null,
    },
  ])('gates merge exactly like the panel: $name', async ({ overrides, mergeButton, copy }) => {
    const page = await renderPage(overrides)
    const boardPanel = await renderBoardPanel()

    expect(normalized(page)).toBe(normalized(boardPanel))
    expect(page.find('.panel-ready button').exists()).toBe(mergeButton)
    expect(boardPanel.find('.panel-ready button').exists()).toBe(mergeButton)
    if (copy) {
      expect(page.find('.panel-ready').text()).toContain(copy)
    }
  })

  it.each([
    { name: 'archived issue', overrides: { archivedAt: '2026-01-01T00:00:00Z' }, archive: 'Restore issue', blocked: false, merge: 'Merge PR', unblock: '' },
    { name: 'blocked issue', overrides: { blocked: true }, archive: 'Archive issue', blocked: true, merge: '', unblock: 'Unblock' },
  ])('mirrors the panel for a $name', async ({ overrides, archive, blocked, merge, unblock }) => {
    const page = await renderPage(overrides)
    const boardPanel = await renderBoardPanel()

    expect(normalized(page)).toBe(normalized(boardPanel))
    expect(capabilities(page)).toMatchObject({ archive, blocked, merge, unblock })
    if (blocked) {
      expect(page.find('.panel-ready').exists()).toBe(false)
    }
  })
})

describe('issue page edits reach the board', () => {
  it('updates summary, description, assignee, fields, comment and status on the board', async () => {
    const page = await renderPage()
    const boardPanel = await renderBoardPanel()

    await page.find('[aria-label="Edit summary"]').trigger('click')
    await page.find('input[aria-label="Summary"]').setValue('Edited on the page')
    await page.find('.panel-summary-edit').trigger('submit')
    await settle()
    expect(boardPanel.find('.panel-title').text()).toBe('Edited on the page')

    await page.find('[aria-label="Edit description"]').trigger('click')
    await page.find('textarea[aria-label="Description"]').setValue('Description edited on the page')
    await page
      .findAll('.section-actions button')
      .find((button) => button.text() === 'Save')
      .trigger('click')
    await settle()
    expect(boardPanel.find('[aria-label="Edit description"]').text()).toBe(
      'Description edited on the page',
    )

    await page.find('.assignee-trigger').trigger('click')
    await page.findAll('[role="option"]')[2].trigger('click')
    await settle()
    expect(boardPanel.find('.assignee-name').text()).toBe('Kaio')

    await page.find('.panel-fields input').setValue('Globex')
    await page
      .findAll('.panel-fields button')
      .find((button) => button.text() === 'Save fields')
      .trigger('click')
    await settle()
    expect(boardStore.state.issues[0].fields.customer).toBe('Globex')

    await page.find('textarea[aria-label="Comment"]').setValue('Comment from the page')
    await page.find('.comments-body > button.button').trigger('click')
    await settle()
    expect(boardPanel.find('#issue-tab-comments').text()).toBe('Comments (2)')

    const statusSelect = page.findAll('select').find((select) => select.element.closest('label')?.textContent.includes('Status'))
    await statusSelect.setValue('done')
    await settle()
    expect(boardPanel.find('.field-status .status-badge').text()).toBe('Done')
    expect(boardStore.state.issues.find((issue) => issue.id === 'KANB-42').statusId).toBe('done')
  })

  it('keeps the status badge markup used by the board', async () => {
    const page = await renderPage()
    const boardPanel = await renderBoardPanel()

    const pageBadge = page.findAll('.field-status .status-badge').at(0)
    expect(pageBadge.html()).toBe(boardPanel.find('.field-status .status-badge').html())
    expect(pageBadge.find('.status-badge-dot').exists()).toBe(true)
  })
})
