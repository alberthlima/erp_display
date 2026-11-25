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
  products: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['update:isDialogVisible', 'serialsAdded'])

const productId = ref(null)
const rawSerials = ref('')
const costPerUnit = ref(null)
const isLoading = ref(false)
const toast = useMaterializeToast()

const parsedSerials = computed(() => {
  if (!rawSerials.value) return []
  return Array.from(new Set(
    rawSerials.value
      .split(/[\r\n,]+/)
      .map(s => s.trim().toUpperCase())
      .filter(s => s.length > 0)
  ))
})

const onFormReset = () => {
  productId.value = null
  rawSerials.value = ''
  costPerUnit.value = null
  emit('update:isDialogVisible', false)
}

const storeSerials = async () => {
  if (!productId.value || parsedSerials.value.length === 0) {
    toast.showError('Seleccione un producto e ingrese al menos un serial', 'Validación')
    return
  }

  try {
    isLoading.value = true
    const payload = {
      product_id: productId.value,
      serials: parsedSerials.value,
      cost: costPerUnit.value ? Number(costPerUnit.value) : null,
    }

    const res = await $api(`/inventory-batches/${props.batch.id}/serials`, {
      method: 'POST',
      body: payload,
      onResponseError({ response }) {
        toast.showError(response._data?.message || 'Error al registrar seriales', 'Error')
      },
    })

    toast.showSuccess(`Se ingresaron ${res.created} seriales al lote`, 'Seriales Cargados')
    if (res.skipped && res.skipped.length > 0) {
      toast.showWarning(`${res.skipped.length} seriales ya existían y fueron omitidos`, 'Duplicados')
    }

    emit('serialsAdded')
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
    max-width="800"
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
          icon="ri-qr-scan-2-line"
          size="48"
          color="primary"
          class="mb-3"
        />
        <h4 class="text-h4 font-weight-bold mb-2">Pre-carga de Seriales al Lote</h4>
        <p class="text-body-1 text-medium-emphasis">
          Lote: <strong class="text-primary">{{ batch?.code }}</strong> &bull; Almacén: {{ batch?.branch?.name }}
        </p>
      </div>

      <VForm @submit.prevent="storeSerials">
        <VRow>
          <!-- Selección de Modelo / Ficha Técnica -->
          <VCol cols="12" sm="8">
            <VAutocomplete
              v-model="productId"
              :items="products"
              item-title="model_name"
              item-value="id"
              label="Modelo / Ficha Técnica *"
              placeholder="Buscar por modelo (ej: ThinkPad T480, Dell Latitude...)"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-computer-line"
            >
              <template #item="{ props: itemProps, item }">
                <VListItem v-bind="itemProps" :subtitle="item.raw.brand_name || item.raw.brand?.name">
                  <template #title>
                    <span class="font-weight-bold">{{ item.raw.model_name }}</span>
                    <span class="text-caption text-medium-emphasis ms-2">({{ item.raw.sku_base }})</span>
                  </template>
                </VListItem>
              </template>
            </VAutocomplete>
          </VCol>

          <!-- Costo Landed Unitario (Opcional) -->
          <VCol cols="12" sm="4">
            <VTextField
              v-model="costPerUnit"
              type="number"
              min="0"
              step="0.01"
              label="Costo Unitario (Bs.)"
              placeholder="Ej: 1450"
              prepend-inner-icon="ri-money-dollar-circle-line"
            />
          </VCol>

          <!-- Área de Texto para Pistolear o Pegar Seriales -->
          <VCol cols="12">
            <div class="d-flex align-center justify-space-between mb-1">
              <label class="text-caption font-weight-bold">Seriales Pistoleados / Pegados:</label>
              <VChip size="small" color="primary" variant="tonal">
                {{ parsedSerials.length }} seriales detectados
              </VChip>
            </div>
            <VTextarea
              v-model="rawSerials"
              rows="6"
              placeholder="Pegue o pistolee aquí los seriales (uno por línea o separados por coma)...&#10;Ej:&#10;PF1XXXX1&#10;PF1XXXX2&#10;PF1XXXX3"
              prepend-inner-icon="ri-barcode-box-line"
              hint="Los seriales entrarán en estado 'EN_TESTEO' para ser procesados en la mesa técnica."
              persistent-hint
            />
          </VCol>

          <!-- Botones de Acción -->
          <VCol cols="12" class="d-flex flex-wrap justify-center gap-4 mt-6">
            <VBtn
              type="submit"
              color="success"
              class="px-8"
              :loading="isLoading"
              :disabled="isLoading || parsedSerials.length === 0"
            >
              <VIcon start icon="ri-check-line" />
              <span class="font-weight-bold">
                {{ isLoading ? 'Registrando...' : `Cargar ${parsedSerials.length} Seriales` }}
              </span>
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
