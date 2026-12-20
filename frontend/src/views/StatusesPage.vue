<script setup>
import { useRoute } from 'vue-router'
import CrudPage from '../components/CrudPage.vue'
import { boardStore } from '../store/board.js'

const route = useRoute()

const schema = {
  collection: 'statuses',
  singular: 'status',
  title: 'Statuses',
  feature: 'statuses',
  items: () => boardStore.statusesOf(route.params.workflowId),
  inject: () => ({ workflowId: route.params.workflowId }),
  titleBadge: (row) => row,
  columns: [
    { key: 'type', label: 'Type' },
    { key: 'decomposes', label: 'Decomposes', format: (row) => (row.decomposes ? 'yes' : 'no') },
    {
      key: 'childIssueTypeId',
      label: 'Child type',
      format: (row) => (boardStore.state.issueTypes || []).find((type) => type.id === row.childIssueTypeId)?.name || '—',
    },
    { key: 'archivesOnEntry', label: 'Archives', format: (row) => (row.archivesOnEntry ? 'yes' : 'no') },
    { key: 'wipLimit', label: 'WIP', format: (row) => row.wipLimit ?? '—' },
    {
      key: 'roleIds',
      label: 'Roles',
      format: (row) => (row.roleIds || []).map((id) => boardStore.role(id)?.name).filter(Boolean).join(', ') || '—',
    },
  ],
  fields: [
    { key: 'name', label: 'Name', type: 'text', required: true },
    {
      key: 'type',
      label: 'Type',
      type: 'select',
      options: () => [
        { value: 'initial', label: 'Initial' },
        { value: 'transitional', label: 'Transitional' },
        { value: 'final', label: 'Final' },
      ],
    },
    { key: 'color', label: 'Color', type: 'color' },
    {
      key: 'decomposes',
      label: 'Decomposes into children',
      type: 'checkbox',
      hint: 'The agent at this stage must create child issues of the next level',
    },
    {
      key: 'childIssueTypeId',
      label: 'Child issue type',
      type: 'select',
      options: () => (boardStore.state.issueTypes || []).map((type) => ({ value: type.id, label: type.name })),
      hint: 'Issue type created when this status decomposes or receives a rejection',
    },
    {
      key: 'archivesOnEntry',
      label: 'Archive on entry',
      type: 'checkbox',
      hint: 'Final status only: archives the issue and its tree when it enters',
    },
    {
      key: 'wipLimit',
      label: 'WIP limit (blank = none)',
      type: 'number',
      hint: 'Maximum issues in this status; applies when a card enters it',
    },
    {
      key: 'roleIds',
      label: 'Roles that can pull from this status',
      type: 'multiselect',
      options: () => boardStore.state.roles.map((role) => ({ value: role.id, label: role.name })),
    },
  ],
  defaults: () => ({ name: '', type: 'transitional', color: '#4c9aff', roleIds: [], decomposes: false, childIssueTypeId: null, archivesOnEntry: false, wipLimit: null }),
}
</script>

<template>
  <CrudPage :schema="schema" />
</template>
