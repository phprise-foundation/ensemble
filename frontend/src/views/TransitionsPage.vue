<script setup>
import { useRoute } from 'vue-router'
import CrudPage from '../components/CrudPage.vue'
import { boardStore } from '../store/board.js'

const route = useRoute()
const statuses = () => boardStore.statusesOf(route.params.workflowId)
const fromOptions = () => [
  { value: '*', label: 'Any status' },
  ...statuses().map((status) => ({ value: status.id, label: status.name })),
]
const toOptions = () => statuses().map((status) => ({ value: status.id, label: status.name }))

const schema = {
  collection: 'transitions',
  singular: 'transition',
  title: 'Transitions',
  feature: 'transitions',
  items: () => boardStore.transitionsOf(route.params.workflowId),
  inject: () => ({ workflowId: route.params.workflowId }),
  columns: [
    { key: 'name', label: 'Transition', format: (row) => row.name || '—' },
    { key: 'from', label: 'From', type: 'status' },
    { key: 'to', label: 'To', type: 'status' },
    { key: 'type', label: 'Allowed for' },
    { key: 'collectsBudget', label: 'Buy in', format: (row) => (row.collectsBudget ? 'yes' : 'no') },
  ],
  fields: [
    { key: 'name', label: 'Transition name', type: 'text' },
    {
      key: 'from',
      label: 'From',
      type: 'select',
      required: true,
      options: fromOptions,
    },
    {
      key: 'to',
      label: 'To',
      type: 'select',
      required: true,
      options: toOptions,
    },
    {
      key: 'type',
      label: 'Allowed for',
      type: 'select',
      options: () => [
        { value: 'user', label: 'User transition' },
        { value: 'agent', label: 'Agent transition' },
        { value: 'both', label: 'Both' },
      ],
    },
    {
      key: 'collectsBudget',
      label: 'BUY IN collects an approved budget (USDT)',
      type: 'checkbox',
      hint: 'Shows a budget field when a user fires this transition',
    },
  ],
  prepare: (row) => ({ ...row }),
  defaults: () => ({ name: '', from: '', to: '', type: 'both', collectsBudget: false }),
}
</script>

<template>
  <CrudPage :schema="schema" />
</template>
