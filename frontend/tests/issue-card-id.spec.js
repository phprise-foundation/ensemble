import { beforeEach, describe, expect, it, vi } from 'vitest'
import { mount } from '@vue/test-utils'

const board = vi.hoisted(() => ({ select: vi.fn() }))

vi.mock('../src/store/board.js', () => ({
  boardStore: {
    select: board.select,
    status: () => null,
    agent: () => null,
    isOverdue: () => false,
    activityRunFor: () => null,
    activityAgent: () => null,
  },
}))

import IssueCard from '../src/components/IssueCard.vue'

const ISSUE = {
  id: 'KANB-42',
  key: 'KANB-42',
  summary: 'Card body',
  statusId: 'todo',
  assigneeId: null,
}

function render() {
  return mount(IssueCard, {
    props: { issue: ISSUE },
    global: {
      stubs: {
        RouterLink: { props: ['to'], template: '<a :href="to" v-bind="$attrs"><slot /></a>' },
      },
    },
  })
}

beforeEach(() => {
  board.select.mockReset()
})

describe('IssueCard displayed id', () => {
  it('links the id to the dedicated page without selecting the card', async () => {
    const card = render()
    const link = card.find('a.card-id')

    expect(link.attributes('href')).toBe('/issues/KANB-42')
    expect(link.attributes('aria-label')).toBe('KANB-42: Card body')

    await link.trigger('click')

    expect(board.select).not.toHaveBeenCalled()
    card.unmount()
  })

  it('keeps the card body selecting the issue for the board panel', async () => {
    const card = render()

    await card.find('.card-summary').trigger('click')

    expect(board.select).toHaveBeenCalledWith('KANB-42')
    card.unmount()
  })
})
