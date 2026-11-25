<script setup>
import { requiredValidator } from '@/utils/validators'
import { FIELD_TYPES, OPTION_TYPES, newSchemaField, slugifyKey } from '@/utils/schema'

const props = defineProps({
  modelValue: { type: Array, required: true },
  title: { type: String, default: 'Plantilla de campos' },
  description: { type: String, default: '' },
  emptyHint: { type: String, default: 'No has definido campos todavía. Haz clic en "Agregar campo".' },
  icon: { type: String, default: 'ri-list-settings-line' },
})

const emit = defineEmits(['update:modelValue'])

const fields = computed(() => props.modelValue)

const addField = () => emit('update:modelValue', [...fields.value, newSchemaField()])

const removeField = index => emit('update:modelValue', fields.value.filter((_, i) => i !== index))

const moveField = (index, direction) => {
  const target = index + direction
  if (target < 0 || target >= fields.value.length) return
  const copy = [...fields.value]
  ;[copy[index], copy[target]] = [copy[target], copy[index]]
  emit('update:modelValue', copy)
}

const onLabelInput = (field, val) => {
  field.label = val
  if (field._autoKey || !field.key) {
    field.key = slugifyKey(val)
    field._autoKey = true
  }
}

const onKeyInput = (field, val) => {
  field.key = slugifyKey(val)
  field._autoKey = false
}
</script>

<template>
  <VCard variant="outlined" class="pa-4">
    <div class="d-flex flex-wrap align-center justify-space-between gap-2 mb-3">
      <div>
        <div class="d-flex align-center gap-2">
          <VIcon :icon="icon" color="primary" size="22" />
          <span class="text-subtitle-1 font-weight-bold text-primary">{{ title }}</span>
        </div>
        <div v-if="description" class="text-caption text-medium-emphasis">
          {{ description }}
        </div>
      </div>
      <VBtn size="small" color="primary" variant="tonal" prepend-icon="ri-add-line" @click="addField">
        Agregar campo
      </VBtn>
    </div>

    <VAlert v-if="fields.length === 0" type="info" variant="tonal" density="compact" class="mb-0">
      {{ emptyHint }}
    </VAlert>

    <div v-else class="d-flex flex-column gap-3">
      <div
        v-for="(field, index) in fields"
        :key="index"
        class="border rounded pa-3 bg-var-theme-background"
      >
        <VRow dense class="align-center">
          <VCol cols="12" sm="4">
            <VTextField
              :model-value="field.label"
              label="Nombre del campo *"
              density="compact"
              hide-details="auto"
              :rules="[requiredValidator]"
              @update:model-value="val => onLabelInput(field, val)"
            />
          </VCol>
          <VCol cols="12" sm="3">
            <VTextField
              :model-value="field.key"
              label="Clave interna"
              placeholder="processor_model"
              density="compact"
              hide-details="auto"
              @update:model-value="val => onKeyInput(field, val)"
            />
          </VCol>
          <VCol cols="12" sm="3">
            <VSelect
              v-model="field.type"
              :items="FIELD_TYPES"
              item-title="title"
              item-value="value"
              label="Tipo"
              density="compact"
              hide-details="auto"
            />
          </VCol>
          <VCol cols="12" sm="2" class="d-flex align-center justify-end gap-1">
            <VCheckbox
              v-model="field.required"
              label="Req."
              color="primary"
              density="compact"
              hide-details
              title="Campo obligatorio"
            />
            <VBtn icon size="x-small" variant="text" color="secondary" :disabled="index === 0" @click="moveField(index, -1)">
              <VIcon icon="ri-arrow-up-s-line" size="18" />
            </VBtn>
            <VBtn icon size="x-small" variant="text" color="secondary" :disabled="index === fields.length - 1" @click="moveField(index, 1)">
              <VIcon icon="ri-arrow-down-s-line" size="18" />
            </VBtn>
            <VBtn icon size="x-small" variant="text" color="error" @click="removeField(index)">
              <VIcon icon="ri-delete-bin-line" size="18" />
            </VBtn>
          </VCol>

          <VCol cols="12" sm="6">
            <VTextField
              v-model="field.group"
              label="Grupo (opcional)"
              placeholder="Ej: Pantalla, Conectividad"
              density="compact"
              hide-details="auto"
            />
          </VCol>
          <VCol v-if="['number', 'integer'].includes(field.type)" cols="12" sm="6">
            <VTextField
              v-model="field.unit"
              label="Unidad (opcional)"
              placeholder="Ej: kg, GB, Hz"
              density="compact"
              hide-details="auto"
            />
          </VCol>

          <VCol v-if="OPTION_TYPES.includes(field.type)" cols="12">
            <VCombobox
              v-model="field.options"
              label="Opciones (escribe una y presiona Enter)"
              multiple
              chips
              closable-chips
              density="compact"
              hide-details="auto"
            />
          </VCol>
          <VCol v-else-if="['text', 'number', 'integer'].includes(field.type)" cols="12">
            <VTextField
              v-model="field.placeholder"
              label="Texto de ayuda (opcional)"
              density="compact"
              hide-details="auto"
            />
          </VCol>
          <VCol v-else-if="field.type === 'boolean'" cols="12">
            <VSwitch
              v-model="field.default"
              label="Activado por defecto"
              color="primary"
              density="compact"
              hide-details
            />
          </VCol>
        </VRow>
      </div>
    </div>
  </VCard>
</template>
