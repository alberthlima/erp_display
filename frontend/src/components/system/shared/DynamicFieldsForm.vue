<script setup>
import { requiredValidator } from '@/utils/validators'

/**
 * Renderiza un formulario a partir de una plantilla (attributes_schema / variant_schema).
 * v-model: objeto { [key]: valor }
 */
const props = defineProps({
  schema: { type: Array, default: () => [] },
  modelValue: { type: Object, default: () => ({}) },
  density: { type: String, default: 'compact' },
})

const emit = defineEmits(['update:modelValue'])

const fields = computed(() => (Array.isArray(props.schema) ? props.schema : []))

// Agrupa conservando el orden de aparición
const groups = computed(() => {
  const map = new Map()

  fields.value.forEach(f => {
    const g = f.group || ''
    if (!map.has(g)) map.set(g, [])
    map.get(g).push(f)
  })

  return [...map.entries()].map(([name, items]) => ({ name, items }))
})

const setValue = (field, val) => {
  emit('update:modelValue', { ...props.modelValue, [field.key]: val })
}

const setNumber = (field, val) => {
  setValue(field, val === '' || val === null || val === undefined ? null : Number(val))
}

const label = f => f.label + (f.unit ? ` (${f.unit})` : '') + (f.required ? ' *' : '')
const rules = f => (f.required ? [requiredValidator] : [])

const colSize = f => {
  if (f.type === 'boolean') return 4
  if (f.type === 'multiselect') return 12
  if (f.type === 'text' && f.key.includes('port')) return 12

  return 6
}
</script>

<template>
  <VRow v-if="fields.length">
    <template v-for="group in groups" :key="group.name">
      <VCol v-if="group.name" cols="12" class="pb-0">
        <div class="d-flex align-center gap-2">
          <span class="text-caption font-weight-bold text-primary text-uppercase">{{ group.name }}</span>
          <VDivider class="flex-grow-1" />
        </div>
      </VCol>

      <VCol
        v-for="field in group.items"
        :key="field.key"
        cols="12"
        :sm="colSize(field)"
      >
        <VSelect
          v-if="field.type === 'select'"
          :model-value="modelValue[field.key]"
          :items="field.options || []"
          :label="label(field)"
          :density="density"
          clearable
          :rules="rules(field)"
          @update:model-value="val => setValue(field, val)"
        />

        <VCombobox
          v-else-if="field.type === 'combobox'"
          :model-value="modelValue[field.key]"
          :items="field.options || []"
          :label="label(field)"
          :density="density"
          clearable
          placeholder="Selecciona o escribe uno nuevo..."
          :rules="rules(field)"
          @update:model-value="val => setValue(field, val)"
        />

        <VSelect
          v-else-if="field.type === 'multiselect'"
          :model-value="modelValue[field.key] || []"
          :items="field.options || []"
          :label="label(field)"
          :density="density"
          multiple
          chips
          closable-chips
          :rules="rules(field)"
          @update:model-value="val => setValue(field, val)"
        />

        <div v-else-if="field.type === 'boolean'" class="d-flex align-center h-100">
          <VSwitch
            :model-value="Boolean(modelValue[field.key])"
            :label="field.label"
            color="primary"
            hide-details
            @update:model-value="val => setValue(field, Boolean(val))"
          />
        </div>

        <VTextField
          v-else-if="['number', 'integer'].includes(field.type)"
          :model-value="modelValue[field.key]"
          type="number"
          :step="field.type === 'integer' ? 1 : 'any'"
          :label="label(field)"
          :placeholder="field.placeholder || ''"
          :density="density"
          :rules="rules(field)"
          @update:model-value="val => setNumber(field, val)"
        />

        <VTextField
          v-else
          :model-value="modelValue[field.key]"
          :label="label(field)"
          :placeholder="field.placeholder || ''"
          :density="density"
          :rules="rules(field)"
          @update:model-value="val => setValue(field, val)"
        />
      </VCol>
    </template>
  </VRow>
</template>
