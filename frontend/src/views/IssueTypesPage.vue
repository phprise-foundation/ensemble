<script setup>
import { computed, ref } from 'vue'
import { useRoute } from 'vue-router'
import { boardStore } from '../store/board.js'
import { dialog } from '../store/dialog.js'
import { session } from '../store/session.js'
import { toast } from '../store/toast.js'
import AppIcon from './../components/AppIcon.vue'
import IssueIdLabel from './../components/IssueIdLabel.vue'
import ToggleSwitch from './../components/ToggleSwitch.vue'
import { useDialogFocus } from '../composables/useDialogFocus.js'

const route = useRoute()
const types = computed(() => boardStore.issueTypesOf(route.params.workflowId))
const editing = ref(false)
const draft = ref({})
const error = ref('')
const modalCard = ref(null)

useDialogFocus(modalCard, editing)

const slugify = (text) =>
  String(text || '')
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')

const FIELD_TYPES = [
  { value: 'text', label: 'Text' },
  { value: 'textarea', label: 'Textarea' },
  { value: 'number', label: 'Number' },
  { value: 'date', label: 'Date' },
  { value: 'boolean', label: 'Boolean' },
  { value: 'single_select', label: 'Single select' },
  { value: 'multi_select', label: 'Multi select' },
]

const hasOptions = (type) => type === 'single_select' || type === 'multi_select'

const previewName = computed(() => draft.value.name || 'Type preview')
const FALLBACK_COLOR = '#6b7280'
const displayedColor = computed(() => draft.value.color || FALLBACK_COLOR)

function openCreate() {
  draft.value = {
    workflowId: route.params.workflowId,
    name: '',
    level: 1,
    color: '',
    fields: [],
  }
  error.value = ''
  editing.value = true
}

let originalFields = []

function openEdit(type) {
  originalFields = JSON.parse(JSON.stringify(type.fields ?? []))
  draft.value = JSON.parse(JSON.stringify(type))
  draft.value.color = draft.value.color ?? ''
  draft.value.__existing = true
  draft.value.fields = (draft.value.fields ?? []).map((field) => ({
    ...field,
    options: Array.isArray(field.options) ? field.options.join(', ') : (field.options ?? ''),
  }))
  error.value = ''
  editing.value = true
}

function addField() {
  draft.value.fields = draft.value.fields ?? []
  draft.value.fields.push({ key: '', label: '', type: 'text', required: false, options: '' })
}

function removeField(index) {
  draft.value.fields = draft.value.fields ?? []
  draft.value.fields.splice(index, 1)
}

function normalize() {
  (draft.value.fields ?? []).forEach((field) => {
    if (!field.key) {
      field.key = slugify(field.label)
    }
    if (hasOptions(field.type) && typeof field.options === 'string') {
      field.options = field.options.split(',').map((option) => option.trim()).filter(Boolean)
    }
  })
}

async function saveFields(typeId) {
  const original = draft.value.__existing ? originalFields : []
  const keptIds = new Set()
  let position = 0
  for (const field of draft.value.fields ?? []) {
    const payload = {
      issueTypeId: typeId,
      key: field.key,
      label: field.label,
      type: field.type,
      required: Boolean(field.required),
      options: field.options ?? [],
      position: position++,
      __existing: Boolean(field.id),
      id: field.id,
    }
    await boardStore.saveEntity('fields', payload)
    if (field.id) {
      keptIds.add(field.id)
    }
  }
  for (const field of original) {
    if (!keptIds.has(field.id)) {
      await boardStore.removeEntity('fields', field.id)
    }
  }
}

function issueTypePayload() {
  const payload = { ...draft.value }
  if (!session.isAdmin || !draft.value.color) {
    delete payload.color
  }
  return payload
}

async function save() {
  error.value = ''
  if (!draft.value.name) {
    error.value = 'Name is required'
    return
  }
  normalize()
  for (const field of draft.value.fields ?? []) {
    if (!field.label) {
      error.value = 'Every field needs a label'
      return
    }
    if (hasOptions(field.type) && !(field.options ?? []).length) {
      error.value = `The field "${field.label}" needs at least one option`
      return
    }
  }
  try {
    const saved = await boardStore.saveEntity('issueTypes', issueTypePayload())
    await saveFields(saved.id)
    editing.value = false
    toast.success(`${draft.value.name} saved.`)
  } catch (problem) {
    if (problem.field) {
      error.value = problem.message
      return
    }
    toast.error(problem.message)
  }
}

async function remove(type) {
  const ok = await dialog.confirm({
    title: 'Delete?',
    message: `"${type.name}" will be removed.`,
    confirmLabel: 'Delete',
    danger: true,
  })
  if (!ok) return
  try {
    await boardStore.removeEntity('issueTypes', type.id)
    toast.success(`"${type.name}" deleted.`)
  } catch (problem) {
    toast.error(problem.message)
  }
}
</script>

<template>
  <div class="crud">
    <header class="crud-header">
      <h2>Issue types</h2>
      <div class="spacer"></div>
      <button class="button" @click="openCreate"><AppIcon name="plus" size="16" /> New type</button>
    </header>

    <div class="crud-cards">
      <article v-for="type in types" :key="type.id" class="crud-card table-row">
        <header class="crud-card-head">
          <h3 class="crud-card-title">
            <span v-if="type.color" class="swatch" :style="{ background: type.color }" aria-hidden="true"></span>
            {{ type.name }}
          </h3>
          <span class="actions">
            <button class="icon-btn" title="Edit" aria-label="Edit" @click="openEdit(type)"><AppIcon name="edit" size="14" /></button>
            <button class="icon-btn" title="Delete" aria-label="Delete" @click="remove(type)"><AppIcon name="delete" size="14" /></button>
          </span>
        </header>
        <dl class="crud-card-meta">
          <dt>Level</dt>
          <dd>{{ type.level }}</dd>
          <dt>Fields</dt>
          <dd>{{ (type.fields ?? []).length }}</dd>
        </dl>
      </article>
    </div>

    <div v-if="editing" class="modal" @click.self="editing = false">
      <div ref="modalCard" class="modal-card">
        <header class="modal-header">
          <h3>{{ draft.id ? 'Edit issue type' : 'New issue type' }}</h3>
          <button class="icon-btn" title="Close" aria-label="Close" @click="editing = false"><AppIcon name="close" size="20" /></button>
        </header>

        <div class="modal-body">
          <label class="field"><span>Name</span><input type="text" v-model="draft.name" /></label>
          <label class="field">
            <span>Level (0 = epic, 1 = task, 2 = subtask)</span>
            <select v-model.number="draft.level"><option :value="0">0</option><option :value="1">1</option><option :value="2">2</option></select>
          </label>

          <label v-if="session.isAdmin" class="field color-field" data-color-field>
            <span>Color</span>
            <div class="color-controls">
              <input type="color" :value="displayedColor" aria-label="Color" @input="draft.color = $event.target.value" />
              <input
                type="text"
                class="color-hex"
                :value="displayedColor"
                readonly
                aria-label="Color hex"
                data-color-hex
              />
              <IssueIdLabel
                :issue-key="previewName"
                :issue-type-name="draft.name || previewName"
                :color="displayedColor"
              />
            </div>
          </label>

          <h4 class="field-label">Fields</h4>
          <div class="field-row" v-for="(field, index) in draft.fields" :key="index">
            <input type="text" placeholder="Label" v-model="field.label" :disabled="field.system" />
            <select v-model="field.type" :disabled="field.system">
              <option v-for="type in FIELD_TYPES" :key="type.value" :value="type.value">{{ type.label }}</option>
            </select>
            <input v-if="hasOptions(field.type)" type="text" placeholder="a, b, c" v-model="field.options" />
            <span class="toggle-field">
              <span>required</span>
              <ToggleSwitch v-model="field.required" label="required" />
            </span>
            <button class="icon-btn" title="Remove" :disabled="field.system" aria-label="Remove" @click="removeField(index)">
              <AppIcon name="delete" size="14" />
            </button>
          </div>
          <button class="button ghost" @click="addField"><AppIcon name="plus" size="16" /> Add field</button>

          <p v-if="error" class="error">{{ error }}</p>
        </div>

        <footer class="modal-footer">
          <button class="button ghost" @click="editing = false">Cancel</button>
          <button class="button" @click="save"><AppIcon name="check" size="16" /> Save</button>
        </footer>
      </div>
    </div>
  </div>
</template>

<style scoped>
.color-controls {
  display: flex;
  align-items: center;
  gap: 8px;
}

.color-hex {
  width: 9ch;
  font-family: var(--font-mono);
}

.crud-card-title .swatch {
  margin-right: 6px;
}
</style>
