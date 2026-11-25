<script setup>
import { formatBs, GRADE_COLORS } from '@/utils/schema'

const props = defineProps({
  isDrawerVisible: {
    type: Boolean,
    required: true,
  },
  product: {
    type: Object,
    required: true,
  },
})

const emit = defineEmits([
  'update:isDrawerVisible',
  'variantsUpdated',
])

const toast = useMaterializeToast()
const isLoading = ref(false)
const isSubmitting = ref(false)
const isSavingMatrix = ref(false)

const matrix = ref({
  product: null,
  grades: [],
  variants: [],
})

// Matriz local de edición de precios: pricesMap[variantId][grade] = precio
const pricesMap = ref({})

// Formulario para crear una nueva combinación técnica de hardware
const showAddForm = ref(false)
const newVariant = ref({
  cpu: '',
  ram_gb: null,
  storage_capacity: '',
  storage_type: 'SSD NVMe',
  gpu: 'Integrada',
  prices: { A: null, B: null, C: null, D: null },
})

const commonRams = [4, 8, 16, 32, 64]
const commonStorages = ['128GB', '256GB', '512GB', '1TB', '2TB']
const storageTypes = ['SSD NVMe', 'SSD SATA', 'HDD', 'eMMC']

const loadPriceMatrix = async () => {
  if (!props.product?.id) return
  try {
    isLoading.value = true
    const response = await $api(`/products/${props.product.id}/price-matrix`, {
      method: 'GET',
    })

    matrix.value = response.data || { product: null, grades: [], variants: [] }

    // Inicializar mapa de edición reactiva
    const map = {}
    ;(matrix.value.variants || []).forEach(v => {
      map[v.id] = { ...(v.prices || {}) }
    })
    pricesMap.value = map
  } catch (error) {
    console.error(error)
    toast.showError('Error al cargar la matriz de precios', 'Error')
  } finally {
    isLoading.value = false
  }
}

watch(
  () => props.product,
  () => {
    if (props.isDrawerVisible) {
      loadPriceMatrix()
    }
  },
  { immediate: true },
)

const savePriceMatrix = async () => {
  try {
    isSavingMatrix.value = true

    const priceRows = []
    Object.entries(pricesMap.value).forEach(([variantId, gradesObj]) => {
      Object.entries(gradesObj || {}).forEach(([grade, priceVal]) => {
        if (priceVal !== null && priceVal !== undefined && priceVal !== '') {
          priceRows.push({
            variant_id: Number(variantId),
            grade: grade,
            price: Number(priceVal),
          })
        }
      })
    })

    if (priceRows.length === 0) {
      toast.showWarning('No hay precios válidos para actualizar', 'Atención')
      return
    }

    await $api(`/products/${props.product.id}/price-matrix`, {
      method: 'PUT',
      body: { prices: priceRows },
      onResponse({ response }) {
        if (response.status === 200) {
          toast.showSuccess(response._data.message || 'Precios actualizados en bloque', 'Éxito')
          loadPriceMatrix()
          emit('variantsUpdated')
        } else {
          toast.showError(response._data.message || 'Error al actualizar precios', 'Error')
        }
      },
    })
  } catch (error) {
    console.error(error)
    toast.showError('Error al guardar la matriz de precios', 'Error')
  } finally {
    isSavingMatrix.value = false
  }
}

const storeVariant = async () => {
  try {
    isSubmitting.value = true

    // Extraer precios definidos en el formulario
    const pricesArray = []
    Object.entries(newVariant.value.prices || {}).forEach(([grade, p]) => {
      if (p !== null && p !== undefined && p !== '') {
        pricesArray.push({ grade, price: Number(p) })
      }
    })

    await $api('/variants', {
      method: 'POST',
      body: {
        product_id: props.product.id,
        cpu: newVariant.value.cpu ? newVariant.value.cpu.trim() : null,
        ram_gb: newVariant.value.ram_gb ? Number(newVariant.value.ram_gb) : null,
        storage_capacity: newVariant.value.storage_capacity ? newVariant.value.storage_capacity.trim() : null,
        storage_type: newVariant.value.storage_type || null,
        gpu: newVariant.value.gpu ? newVariant.value.gpu.trim() : null,
        prices: pricesArray,
      },
      onResponse({ response }) {
        if (response.status === 201 || response.status === 200) {
          toast.showSuccess('Variante técnica registrada', 'Éxito')
          showAddForm.value = false
          resetNewVariant()
          loadPriceMatrix()
          emit('variantsUpdated')
        } else {
          toast.showError(response._data.message || 'Error al registrar variante', 'Error')
        }
      },
    })
  } catch (error) {
    console.error(error)
    toast.showError('Error de conexión al registrar variante', 'Error')
  } finally {
    isSubmitting.value = false
  }
}

const deleteVariant = async variantId => {
  try {
    await $api(`/variants/${variantId}`, {
      method: 'DELETE',
      onResponse({ response }) {
        if (response.status === 200) {
          toast.showSuccess('Variante técnica eliminada', 'Éxito')
          loadPriceMatrix()
          emit('variantsUpdated')
        }
      },
    })
  } catch (error) {
    console.error(error)
  }
}

const resetNewVariant = () => {
  newVariant.value = {
    cpu: '',
    ram_gb: null,
    storage_capacity: '',
    storage_type: 'SSD NVMe',
    gpu: 'Integrada',
    prices: { A: null, B: null, C: null, D: null },
  }
}

const close = () => {
  emit('update:isDrawerVisible', false)
}
</script>

<template>
  <VDialog
    :model-value="props.isDrawerVisible"
    max-width="1050"
    @update:model-value="close"
  >
    <VCard class="pa-4 pa-sm-6">
      <DialogCloseBtn variant="text" size="default" @click="close" />

      <!-- Encabezado del Modelo Master -->
      <VCardTitle class="d-flex flex-wrap align-center justify-space-between gap-3 pb-2">
        <div class="d-flex align-center gap-3">
          <VAvatar
            rounded
            size="52"
            color="primary"
            variant="tonal"
          >
            <VImg v-if="props.product.cover_image_url" :src="props.product.cover_image_url" cover />
            <VIcon v-else icon="ri-computer-line" size="28" />
          </VAvatar>
          <div>
            <h4 class="text-h5 font-weight-bold mb-0">{{ props.product.model_name }}</h4>
            <div class="d-flex flex-wrap gap-2 align-center mt-1">
              <VChip size="x-small" color="primary" variant="flat">{{ props.product.brand?.name }}</VChip>
              <VChip size="x-small" color="secondary" variant="tonal">{{ props.product.category?.name }}</VChip>
              <span v-if="props.product.sku_base" class="text-caption text-medium-emphasis">SKU: {{ props.product.sku_base }}</span>
            </div>
          </div>
        </div>

        <div class="d-flex gap-2">
          <VBtn
            v-if="!showAddForm"
            color="primary"
            variant="tonal"
            size="small"
            prepend-icon="ri-add-line"
            @click="showAddForm = true"
          >
            Nueva Configuración
          </VBtn>
          <VBtn
            v-if="(matrix.variants || []).length > 0"
            color="primary"
            size="small"
            prepend-icon="ri-save-3-line"
            :loading="isSavingMatrix"
            :disabled="isSavingMatrix"
            @click="savePriceMatrix"
          >
            Guardar Precios
          </VBtn>
        </div>
      </VCardTitle>

      <VCardSubtitle class="pb-1">
        Matriz de Precios Nacional (Variante de Hardware &times; Condición CAT A, B, C, D). Las unidades físicas heredan automáticamente estos valores.
      </VCardSubtitle>

      <VDivider class="my-3" />

      <!-- Formulario para Agregar Nueva Configuración de Hardware -->
      <VExpandTransition>
        <div v-if="showAddForm" class="mb-5 border rounded pa-4 bg-var-theme-background">
          <div class="d-flex align-center justify-space-between mb-3">
            <span class="text-subtitle-1 font-weight-bold d-flex align-center gap-1">
              <VIcon icon="ri-cpu-line" size="18" color="primary" />
              Nueva Combinación de Hardware (Variante Técnica)
            </span>
            <VBtn icon size="x-small" variant="text" @click="showAddForm = false">
              <VIcon icon="ri-close-line" />
            </VBtn>
          </div>

          <VRow>
            <VCol cols="12" sm="4">
              <VTextField
                v-model="newVariant.cpu"
                label="Procesador (CPU)"
                placeholder="Ej: Core i5-8365U"
                density="compact"
              />
            </VCol>

            <VCol cols="6" sm="2">
              <VSelect
                v-model.number="newVariant.ram_gb"
                :items="commonRams"
                label="RAM (GB)"
                density="compact"
                clearable
              />
            </VCol>

            <VCol cols="6" sm="3">
              <VCombobox
                v-model="newVariant.storage_capacity"
                :items="commonStorages"
                label="Almacenamiento"
                placeholder="256GB"
                density="compact"
                clearable
              />
            </VCol>

            <VCol cols="6" sm="3">
              <VSelect
                v-model="newVariant.storage_type"
                :items="storageTypes"
                label="Tipo Disco"
                density="compact"
              />
            </VCol>

            <VCol cols="6" sm="4">
              <VTextField
                v-model="newVariant.gpu"
                label="Tarjeta de Video (GPU)"
                placeholder="Integrada"
                density="compact"
              />
            </VCol>

            <!-- Precios sugeridos iniciales por CAT -->
            <VCol cols="12">
              <div class="text-caption font-weight-bold text-medium-emphasis mb-2">Precios iniciales por Grado (Bs - Opcional):</div>
              <div class="d-flex flex-wrap gap-2">
                <div v-for="g in ['A', 'B', 'C', 'D']" :key="g" style="width: 140px;">
                  <VTextField
                    v-model.number="newVariant.prices[g]"
                    :label="`Precio CAT ${g}`"
                    type="number"
                    min="0"
                    density="compact"
                    prefix="Bs"
                    hide-details
                  />
                </div>
              </div>
            </VCol>

            <VCol cols="12" class="d-flex justify-end gap-2 mt-2">
              <VBtn size="small" variant="outlined" color="secondary" @click="showAddForm = false">
                Cancelar
              </VBtn>
              <VBtn size="small" color="primary" :loading="isSubmitting" :disabled="isSubmitting" @click="storeVariant">
                Crear Variante Técnica
              </VBtn>
            </VCol>
          </VRow>
        </div>
      </VExpandTransition>

      <!-- Matriz de Variantes y Precios por CAT -->
      <VCardText class="pa-0">
        <div v-if="isLoading" class="text-center py-6">
          <VProgressCircular indeterminate color="primary" />
          <p class="text-caption mt-2">Cargando matriz de precios...</p>
        </div>

        <div v-else-if="(matrix.variants || []).length === 0" class="text-center py-8">
          <VIcon icon="ri-price-tag-3-line" size="48" color="medium-emphasis" class="mb-2" />
          <h5 class="text-h6 font-weight-bold mb-1">Sin combinaciones registradas</h5>
          <p class="text-body-2 text-medium-emphasis mb-3">
            Este modelo aún no tiene variantes técnicas. Registra la primera para fijar precios por CAT.
          </p>
          <VBtn size="small" color="primary" @click="showAddForm = true">
            Crear Primera Variante
          </VBtn>
        </div>

        <div v-else>
          <VTable hover class="border rounded">
            <thead>
              <tr>
                <th style="min-width: 220px;">Variante Técnica (Hardware)</th>
                <th
                  v-for="g in matrix.grades"
                  :key="g.grade"
                  class="text-center"
                  style="min-width: 160px;"
                >
                  <div class="d-flex flex-column align-center py-1">
                    <div class="d-flex align-center gap-1">
                      <VChip size="small" :color="GRADE_COLORS[g.grade]" variant="flat" class="font-weight-bold">
                        CAT {{ g.grade }}
                      </VChip>
                      <VIcon
                        v-if="g.publish_web"
                        icon="ri-global-line"
                        size="14"
                        color="success"
                        title="Publicado en Web e IA"
                      />
                    </div>
                    <span class="text-caption text-medium-emphasis mt-1">
                      Garantía: {{ g.warranty_months }}m
                    </span>
                  </div>
                </th>
                <th class="text-center" style="width: 70px;">Acciones</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="v in matrix.variants" :key="v.id">
                <td>
                  <div class="d-flex flex-column py-2">
                    <span class="font-weight-bold text-body-2">{{ v.label }}</span>
                    <span class="text-caption text-primary font-weight-medium">SKU: {{ v.sku }}</span>
                  </div>
                </td>

                <!-- Celdas de Precio por CAT -->
                <td v-for="g in matrix.grades" :key="g.grade" class="text-center">
                  <VTextField
                    v-if="pricesMap[v.id]"
                    v-model.number="pricesMap[v.id][g.grade]"
                    type="number"
                    min="0"
                    density="compact"
                    prefix="Bs"
                    placeholder="0.00"
                    hide-details
                    class="font-weight-bold"
                  />
                </td>

                <td class="text-center">
                  <VBtn
                    icon
                    size="x-small"
                    color="error"
                    variant="text"
                    title="Eliminar variante"
                    @click="deleteVariant(v.id)"
                  >
                    <VIcon icon="ri-delete-bin-line" size="18" />
                  </VBtn>
                </td>
              </tr>
            </tbody>
          </VTable>

          <div class="d-flex justify-space-between align-center mt-3">
            <span class="text-caption text-medium-emphasis">
              <VIcon icon="ri-information-line" size="14" class="me-1" />
              Al presionar "Guardar Precios", las unidades de stock que coincidan con la variante y el CAT actualizarán su precio al instante.
            </span>
            <VBtn
              color="primary"
              size="small"
              prepend-icon="ri-save-3-line"
              :loading="isSavingMatrix"
              :disabled="isSavingMatrix"
              @click="savePriceMatrix"
            >
              Guardar Precios
            </VBtn>
          </div>
        </div>
      </VCardText>
    </VCard>
  </VDialog>
</template>
