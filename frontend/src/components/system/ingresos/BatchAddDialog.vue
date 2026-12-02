<script setup>
import { requiredValidator } from '@/utils/validators'

const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  branches: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['update:isDialogVisible', 'addBatch'])

const formRef = ref(null)
const code = ref('')
const reference = ref('')
const branchId = ref(null)
const notes = ref('')
const status = ref('RECIBIDO')
const isLoading = ref(false)
const toast = useMaterializeToast()

// Priorizar almacenes (warehouse) primero, luego taller y tiendas claramente etiquetadas
const sortedBranches = computed(() => {
  const order = { warehouse: 1, workshop: 2, store: 3 }
  return [...(props.branches || [])].sort((a, b) => {
    const pA = order[a.type] ?? 9
    const pB = order[b.type] ?? 9
    if (pA !== pB) return pA - pB
    return String(a.name || '').localeCompare(String(b.name || ''))
  })
})

const branchTypeLabel = type => {
  if (type === 'warehouse') return 'Almacén'
  if (type === 'workshop') return 'Taller'
  if (type === 'store') return 'Tienda'
  return ''
}

const pickDefaultBranchId = () => {
  const list = sortedBranches.value
  if (!list.length) return null
  const depC = list.find(b => b.code === 'DEP-C')
  if (depC) return depC.id
  const firstWarehouse = list.find(b => b.type === 'warehouse')
  return firstWarehouse ? firstWarehouse.id : list[0].id
}

const generateCode = () => {
  const date = new Date()
  const year = date.getFullYear()
  const random = Math.floor(1000 + Math.random() * 9000)
  code.value = `LOT-${year}-${random}`
}

watch(() => props.isDialogVisible, val => {
  if (val) {
    if (!code.value) generateCode()
    if (!branchId.value) {
      branchId.value = pickDefaultBranchId()
    }
  }
})

watch(() => props.branches, () => {
  if (props.isDialogVisible && !branchId.value) {
    branchId.value = pickDefaultBranchId()
  }
})

const onFormReset = () => {
  code.value = ''
  reference.value = ''
  branchId.value = null
  status.value = 'RECIBIDO'
  notes.value = ''
  emit('update:isDialogVisible', false)
}

const store = async () => {
  const validation = await formRef.value?.validate()
  if (validation && !validation.valid) {
    toast.showWarning('Completa los campos obligatorios marcados en el formulario', 'Validación')
    return
  }

  if (!code.value || !branchId.value) {
    toast.showError('El código y el almacén de recepción son obligatorios', 'Validación')
    return
  }

  try {
    isLoading.value = true
    const payload = {
      code: code.value.trim().toUpperCase(),
      supplier: reference.value ? reference.value.trim() : null,
      branch_id: branchId.value,
      status: status.value,
      notes: notes.value ? notes.value.trim() : null,
    }

    const res = await $api('/inventory-batches', {
      method: 'POST',
      body: payload,
    })

    toast.showSuccess(`Lote ${payload.code} registrado exitosamente`, 'Lote Creado')
    emit('addBatch', res.data)
    onFormReset()
  } catch (error) {
    console.error(error)
    toast.showError(error?._data?.message || 'Error al crear lote', 'Error')
  } finally {
    isLoading.value = false
  }
}
</script>

<template>
  <VDialog
    :model-value="isDialogVisible"
    max-width="700"
    persistent
    @update:model-value="val => { if (!val) onFormReset() }"
  >
    <VCard class="pa-sm-10 pa-4">
      <DialogCloseBtn
        variant="text"
        size="default"
        @click="onFormReset"
      />

      <div class="text-center mb-6">
        <VIcon
          icon="ri-inbox-archive-line"
          size="48"
          color="primary"
          class="mb-3"
        />
        <h4 class="text-h4 font-weight-bold mb-2">Nuevo Lote Manual</h4>
        <p class="text-body-2 text-medium-emphasis mb-0">
          Crea el lote para cargar seriales manualmente. La cantidad se calculará automáticamente al registrar equipos (o usa <strong>Importar Excel</strong> para subir un manifiesto completo).
        </p>
      </div>

      <VForm ref="formRef" @submit.prevent="store">
        <VRow>
          <!-- Código de Lote -->
          <VCol cols="12" sm="6">
            <VTextField
              v-model="code"
              label="Código de Lote *"
              placeholder="Ej: LOT-2026-001"
              density="compact"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-barcode-line"
            >
              <template #append-inner>
                <VTooltip text="Generar código automático">
                  <template #activator="{ props: tProps }">
                    <VIcon
                      v-bind="tProps"
                      icon="ri-magic-line"
                      class="cursor-pointer text-primary"
                      @click="generateCode"
                    />
                  </template>
                </VTooltip>
              </template>
            </VTextField>
          </VCol>

          <!-- Almacén de Recepción -->
          <VCol cols="12" sm="6">
            <VSelect
              v-model="branchId"
              :items="sortedBranches"
              item-title="name"
              item-value="id"
              label="Almacén de Recepción Física *"
              density="compact"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-building-line"
            >
              <template #item="{ props: itemProps, item }">
                <VListItem v-bind="itemProps">
                  <template #append>
                    <VChip
                      size="x-small"
                      :color="item.raw.type === 'warehouse' ? 'primary' : 'secondary'"
                      variant="tonal"
                    >
                      {{ branchTypeLabel(item.raw.type) }}
                    </VChip>
                  </template>
                </VListItem>
              </template>
            </VSelect>
          </VCol>

          <!-- Referencia / Nombre del Manifiesto (Opcional) -->
          <VCol cols="12" sm="6">
            <VTextField
              v-model="reference"
              label="Referencia / Nombre de Manifiesto (Opcional)"
              placeholder="Ej: HP 650 G9 - 16 Mayo LP"
              density="compact"
              prepend-inner-icon="ri-file-list-2-line"
            />
          </VCol>

          <!-- Estado Inicial -->
          <VCol cols="12" sm="6">
            <VSelect
              v-model="status"
              :items="[
                { value: 'RECIBIDO', title: 'Recibido en Depósito' },
                { value: 'EN_TESTEO', title: 'Pasa a Mesa de Testeo' },
                { value: 'BORRADOR', title: 'Borrador / Pre-embarque' },
              ]"
              label="Estado del Lote"
              density="compact"
              prepend-inner-icon="ri-flag-line"
            />
          </VCol>

          <!-- Observaciones -->
          <VCol cols="12">
            <VTextarea
              v-model="notes"
              rows="3"
              label="Observaciones y Notas de Recepción (Opcional)"
              placeholder="Detalles sobre bultos, estado físico externo de cajas, faltantes..."
              density="compact"
              prepend-inner-icon="ri-file-text-line"
            />
          </VCol>

          <!-- Botones de Acción -->
          <VCol cols="12" class="d-flex flex-wrap justify-center gap-4 mt-4">
            <VBtn
              type="submit"
              color="success"
              class="px-8"
              :loading="isLoading"
              :disabled="isLoading"
            >
              <VIcon start icon="ri-save-3-fill" />
              <span class="font-weight-bold">{{ isLoading ? 'Guardando...' : 'Crear Lote' }}</span>
            </VBtn>

            <VBtn
              color="secondary"
              class="px-8"
              :disabled="isLoading"
              @click="onFormReset"
            >
              <VIcon start icon="ri-arrow-left-line" />
              <span class="font-weight-bold">Cancelar</span>
            </VBtn>
          </VCol>
        </VRow>
      </VForm>
    </VCard>
  </VDialog>
</template>
