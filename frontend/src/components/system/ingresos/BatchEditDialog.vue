<script setup>
import { requiredValidator } from '@/utils/validators'

const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  batch: {
    type: Object,
    default: null,
  },
  branches: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['update:isDialogVisible', 'editBatch'])

const formRef = ref(null)
const id = ref(null)
const code = ref('')
const reference = ref('')
const branchId = ref(null)
const status = ref('RECIBIDO')
const notes = ref('')
const hasUnits = ref(false)
const isLoading = ref(false)
const toast = useMaterializeToast()

const sortedBranches = computed(() => {
  const order = { warehouse: 1, workshop: 2, store: 3 }
  return [...(props.branches || [])].sort((a, b) => {
    const pA = order[a.type] ?? 9
    const pB = order[b.type] ?? 9
    if (pA !== pB) return pA - pB
    return String(a.name || '').localeCompare(String(b.name || ''))
  })
})

watch(
  () => props.batch,
  val => {
    if (val) {
      id.value = val.id
      code.value = val.code || ''
      reference.value = val.supplier || ''
      branchId.value = val.branch_id
      status.value = val.status || 'RECIBIDO'
      notes.value = val.notes || ''
      hasUnits.value = Number(val.units_count ?? val.received_quantity ?? 0) > 0
    }
  },
  { immediate: true },
)

const close = () => {
  emit('update:isDialogVisible', false)
}

const update = async () => {
  const validation = await formRef.value?.validate()
  if (validation && !validation.valid) {
    toast.showWarning('Completa los campos obligatorios marcados', 'Validación')
    return
  }

  try {
    isLoading.value = true
    const payload = {
      code: code.value.trim().toUpperCase(),
      supplier: reference.value ? reference.value.trim() : null,
      status: status.value,
      notes: notes.value ? notes.value.trim() : null,
    }

    if (!hasUnits.value) {
      payload.branch_id = branchId.value
    }

    const res = await $api(`/inventory-batches/${id.value}`, {
      method: 'PUT',
      body: payload,
    })

    toast.showSuccess(res?.message || 'Lote actualizado correctamente', 'Éxito')
    emit('editBatch', res?.data)
    close()
  } catch (error) {
    console.error(error)
    toast.showError(error?._data?.message || 'Error al actualizar el lote', 'Error')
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
    @update:model-value="val => { if (!val) close() }"
  >
    <VCard class="pa-sm-10 pa-4">
      <DialogCloseBtn variant="text" size="default" @click="close" />

      <div class="text-center mb-6">
        <VIcon icon="ri-edit-box-line" size="48" color="primary" class="mb-3" />
        <h4 class="text-h4 font-weight-bold mb-2">Editar Lote / Manifiesto</h4>
        <p class="text-body-2 text-medium-emphasis mb-0">
          Actualiza la referencia, notas o estado de <strong>{{ batch?.code }}</strong>.
        </p>
      </div>

      <VForm ref="formRef" @submit.prevent="update">
        <VRow>
          <VCol cols="12" sm="6">
            <VTextField
              v-model="code"
              label="Código de Lote *"
              density="compact"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-barcode-line"
            />
          </VCol>

          <VCol cols="12" sm="6">
            <VSelect
              v-model="branchId"
              :items="sortedBranches"
              item-title="name"
              item-value="id"
              label="Almacén de Recepción Física *"
              density="compact"
              :disabled="hasUnits"
              :hint="hasUnits ? 'No editable porque el lote ya tiene seriales registrados' : ''"
              :persistent-hint="hasUnits"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-building-line"
            />
          </VCol>

          <VCol cols="12" sm="6">
            <VTextField
              v-model="reference"
              label="Referencia / Nombre de Manifiesto"
              density="compact"
              prepend-inner-icon="ri-file-list-2-line"
            />
          </VCol>

          <VCol cols="12" sm="6">
            <VSelect
              v-model="status"
              :items="[
                { value: 'BORRADOR', title: 'Borrador / Pre-embarque' },
                { value: 'RECIBIDO', title: 'Recibido en Depósito' },
                { value: 'EN_TESTEO', title: 'En Mesa de Testeo' },
                { value: 'FINALIZADO', title: 'Finalizado (Cerrado)' },
              ]"
              label="Estado del Lote"
              density="compact"
              prepend-inner-icon="ri-flag-line"
            />
          </VCol>

          <VCol cols="12">
            <VTextarea
              v-model="notes"
              rows="3"
              label="Observaciones y Notas de Recepción"
              density="compact"
              prepend-inner-icon="ri-file-text-line"
            />
          </VCol>

          <VCol cols="12" class="d-flex flex-wrap justify-center gap-4 mt-4">
            <VBtn
              type="submit"
              color="success"
              class="px-8"
              :loading="isLoading"
              :disabled="isLoading"
            >
              <VIcon start icon="ri-save-3-fill" />
              <span class="font-weight-bold">{{ isLoading ? 'Guardando...' : 'Guardar Cambios' }}</span>
            </VBtn>

            <VBtn color="secondary" class="px-8" :disabled="isLoading" @click="close">
              <VIcon start icon="ri-arrow-left-line" />
              <span class="font-weight-bold">Cancelar</span>
            </VBtn>
          </VCol>
        </VRow>
      </VForm>
    </VCard>
  </VDialog>
</template>
