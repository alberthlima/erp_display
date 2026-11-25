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

const code = ref('')
const supplier = ref('')
const branchId = ref(null)
const expectedQuantity = ref(0)
const totalCost = ref(null)
const notes = ref('')
const status = ref('RECIBIDO')
const isLoading = ref(false)
const toast = useMaterializeToast()

const generateCode = () => {
  const date = new Date()
  const year = date.getFullYear()
  const random = Math.floor(1000 + Math.random() * 9000)
  code.value = `LOT-${year}-${random}`
}

watch(() => props.isDialogVisible, (val) => {
  if (val) {
    if (!code.value) generateCode()
    if (!branchId.value && props.branches.length > 0) {
      const depC = props.branches.find(b => b.code === 'DEP-C')
      branchId.value = depC ? depC.id : props.branches[0].id
    }
  }
})

const onFormReset = () => {
  code.value = ''
  supplier.value = ''
  expectedQuantity.value = 0
  totalCost.value = null
  notes.value = ''
  emit('update:isDialogVisible', false)
}

const store = async () => {
  if (!code.value || !branchId.value) {
    toast.showError('El código y el almacén de recepción son obligatorios', 'Validación')
    return
  }

  try {
    isLoading.value = true
    const payload = {
      code: code.value.trim().toUpperCase(),
      supplier: supplier.value ? supplier.value.trim() : null,
      branch_id: branchId.value,
      expected_quantity: Number(expectedQuantity.value) || 0,
      total_cost: totalCost.value ? Number(totalCost.value) : null,
      status: status.value,
      notes: notes.value ? notes.value.trim() : null,
    }

    const res = await $api('/inventory-batches', {
      method: 'POST',
      body: payload,
      onResponseError({ response }) {
        toast.showError(response._data?.message || 'Error al crear lote', 'Error')
      },
    })

    toast.showSuccess(`Lote ${payload.code} registrado exitosamente`, 'Lote Creado')
    emit('addBatch', res.data)
    onFormReset()
  } catch (error) {
    console.error(error)
  } finally {
    isLoading.value = false
  }
}
</script>

<template>
  <VDialog
    :model-value="isDialogVisible"
    max-width="750"
    persistent
    @update:model-value="val => emit('update:isDialogVisible', val)"
  >
    <DialogCloseBtn
      variant="text"
      size="default"
      @click="onFormReset"
    />

    <VCard class="pa-sm-11 pa-3">
      <div class="text-center mb-6">
        <VIcon
          icon="ri-inbox-archive-line"
          size="48"
          color="primary"
          class="mb-3"
        />
        <h4 class="text-h4 font-weight-bold mb-2">Recepción de Lote / Manifiesto</h4>
        <p class="text-body-1 text-medium-emphasis">
          Registre la llegada de un lote de importación o manifiesto de equipos para su testeo.
        </p>
      </div>

      <VForm @submit.prevent="store">
        <VRow>
          <!-- Código de Lote -->
          <VCol cols="12" sm="6">
            <VTextField
              v-model="code"
              label="Código de Lote *"
              placeholder="Ej: LOT-2026-001"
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

          <!-- Proveedor / Origen -->
          <VCol cols="12" sm="6">
            <VTextField
              v-model="supplier"
              label="Proveedor / Procedencia / Manifiesto"
              placeholder="Ej: Alison Import Miami / Subasta Lote 4"
              prepend-inner-icon="ri-truck-line"
            />
          </VCol>

          <!-- Almacén de Recepción -->
          <VCol cols="12" sm="6">
            <VSelect
              v-model="branchId"
              :items="branches"
              item-title="name"
              item-value="id"
              label="Almacén de Recepción Física *"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-building-line"
            />
          </VCol>

          <!-- Cantidad Declarada -->
          <VCol cols="12" sm="6">
            <VTextField
              v-model="expectedQuantity"
              type="number"
              min="0"
              label="Cantidad de Equipos Declarados"
              placeholder="Ej: 50"
              prepend-inner-icon="ri-hashtag"
            />
          </VCol>

          <!-- Costo Total Landed (Opcional) -->
          <VCol cols="12" sm="6">
            <VTextField
              v-model="totalCost"
              type="number"
              min="0"
              step="0.01"
              label="Costo Total Landed (Bs. / USD)"
              placeholder="Ej: 15000"
              prepend-inner-icon="ri-money-dollar-circle-line"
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
              prepend-inner-icon="ri-flag-line"
            />
          </VCol>

          <!-- Observaciones -->
          <VCol cols="12">
            <VTextarea
              v-model="notes"
              rows="3"
              label="Observaciones y Notas de Recepción"
              placeholder="Detalles sobre bultos, transportista, estado físico externo de cajas..."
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
