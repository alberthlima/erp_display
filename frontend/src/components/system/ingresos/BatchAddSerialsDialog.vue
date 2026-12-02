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

const formRef = ref(null)
const productId = ref(null)
const rawSerials = ref('')
const isLoading = ref(false)
const isSearchingProducts = ref(false)
const productSearch = ref('')
const remoteProducts = ref([])
const toast = useMaterializeToast()

let searchTimer = null

const availableProducts = computed(() => {
  const map = new Map()
  ;(props.products || []).forEach(p => map.set(p.id, p))
  ;(remoteProducts.value || []).forEach(p => map.set(p.id, p))
  return Array.from(map.values())
})

const fetchProducts = async (query = '') => {
  try {
    isSearchingProducts.value = true
    const params = new URLSearchParams({ per_page: '40' })
    if (query.trim()) params.append('search', query.trim())
    const res = await $api(`/products?${params.toString()}`, { method: 'GET' })
    const raw = res?.data
    remoteProducts.value = Array.isArray(raw?.data) ? raw.data : (Array.isArray(raw) ? raw : [])
  } catch (error) {
    console.error('Error buscando fichas técnicas:', error)
  } finally {
    isSearchingProducts.value = false
  }
}

const onProductSearch = val => {
  productSearch.value = val || ''
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    fetchProducts(productSearch.value)
  }, 250)
}

watch(() => props.isDialogVisible, visible => {
  if (visible && remoteProducts.value.length === 0) {
    fetchProducts('')
  }
})

const parsedSerials = computed(() => {
  if (!rawSerials.value) return []
  return Array.from(new Set(
    rawSerials.value
      .split(/[\r\n,;]+/)
      .map(s => s.trim().toUpperCase())
      .filter(s => s.length > 0),
  ))
})

const onFormReset = () => {
  productId.value = null
  rawSerials.value = ''
  productSearch.value = ''
  emit('update:isDialogVisible', false)
}

const storeSerials = async () => {
  const validation = await formRef.value?.validate()
  if (validation && !validation.valid) {
    toast.showWarning('Selecciona una ficha técnica e ingresa al menos un serial', 'Validación')
    return
  }

  if (!productId.value || parsedSerials.value.length === 0) {
    toast.showError('Seleccione un producto e ingrese al menos un serial', 'Validación')
    return
  }

  try {
    isLoading.value = true
    const payload = {
      product_id: productId.value,
      serials: parsedSerials.value,
    }

    const res = await $api(`/inventory-batches/${props.batch.id}/serials`, {
      method: 'POST',
      body: payload,
    })

    toast.showSuccess(`Se ingresaron ${res.created} seriales al lote`, 'Seriales Cargados')
    if (res.skipped && res.skipped.length > 0) {
      const sample = res.skipped.slice(0, 3).join(', ')
      const extra = res.skipped.length > 3 ? ` (+${res.skipped.length - 3} más)` : ''
      toast.showWarning(`${res.skipped.length} seriales ya existían y fueron omitidos: ${sample}${extra}`, 'Duplicados')
    }

    emit('serialsAdded')
    onFormReset()
  } catch (error) {
    console.error(error)
    toast.showError(error?._data?.message || 'Error al registrar seriales', 'Error')
  } finally {
    isLoading.value = false
  }
}
</script>

<template>
  <VDialog
    :model-value="isDialogVisible"
    max-width="760"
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
          icon="ri-qr-scan-2-line"
          size="48"
          color="primary"
          class="mb-3"
        />
        <h4 class="text-h4 font-weight-bold mb-2">Cargar Seriales al Lote</h4>
        <p class="text-body-1 text-medium-emphasis">
          Lote: <strong class="text-primary">{{ batch?.code }}</strong> &bull; Almacén: {{ batch?.branch?.name }}
        </p>
      </div>

      <VAlert
        v-if="batch?.status === 'FINALIZADO'"
        type="warning"
        variant="tonal"
        class="mb-4"
      >
        Este lote está <strong>Finalizado</strong> y no admite nuevos seriales.
      </VAlert>

      <VForm ref="formRef" @submit.prevent="storeSerials">
        <VRow>
          <!-- Selección de Modelo / Ficha Técnica (con búsqueda remota) -->
          <VCol cols="12">
            <VAutocomplete
              v-model="productId"
              :items="availableProducts"
              :loading="isSearchingProducts"
              item-title="model_name"
              item-value="id"
              label="Modelo / Ficha Técnica *"
              placeholder="Escribe para buscar entre todo el catálogo..."
              density="compact"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-computer-line"
              no-filter
              clearable
              @update:search="onProductSearch"
            >
              <template #item="{ props: itemProps, item }">
                <VListItem v-bind="itemProps" :subtitle="item.raw.brand_name || item.raw.brand?.name">
                  <template #title>
                    <span class="font-weight-bold">{{ item.raw.model_name }}</span>
                    <span v-if="item.raw.sku_base" class="text-caption text-medium-emphasis ms-2">({{ item.raw.sku_base }})</span>
                  </template>
                </VListItem>
              </template>
            </VAutocomplete>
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
              :disabled="isLoading || parsedSerials.length === 0 || batch?.status === 'FINALIZADO'"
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
