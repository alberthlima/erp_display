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
const isSavingMatrix = ref(false)
const selectedCurrency = ref('BOB')
const currencySymbol = computed(() => (selectedCurrency.value === 'PEN' ? 'S/' : 'Bs'))

const matrix = ref({
  product: null,
  grades: [],
  variants: [],
})

// Matriz local de edición de precios: pricesMap[variantId][grade] = precio
const pricesMap = ref({})

const loadPriceMatrix = async () => {
  if (!props.product?.id) return
  try {
    isLoading.value = true
    const response = await $api(`/products/${props.product.id}/price-matrix?currency=${selectedCurrency.value}`, {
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
  [() => props.product, () => props.isDrawerVisible, selectedCurrency],
  ([, visible]) => {
    if (visible) {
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

    const response = await $api(`/products/${props.product.id}/price-matrix`, {
      method: 'PUT',
      body: {
        currency: selectedCurrency.value,
        prices: priceRows,
      },
    })

    toast.showSuccess(response?.message || 'Precios actualizados en bloque', 'Éxito')
    await loadPriceMatrix()
    emit('variantsUpdated')
  } catch (error) {
    console.error(error)
    toast.showError(error?._data?.message || 'Error al guardar la matriz de precios', 'Error')
  } finally {
    isSavingMatrix.value = false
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
    :fullscreen="$vuetify.display.xs"
    scrollable
    @update:model-value="close"
  >
    <VCard class="pa-4 pa-sm-6">
      <DialogCloseBtn variant="text" size="default" @click="close" />

      <!-- Encabezado del Modelo Master -->
      <VCardTitle class="d-flex flex-wrap align-center justify-space-between gap-3 pb-2 pe-10" style="white-space: normal;">
        <div class="d-flex align-center gap-3">
          <VAvatar
            rounded
            size="52"
            color="primary"
            variant="tonal"
          >
            <VImg v-if="props.product.cover_image_url" :src="props.product.cover_image_url" cover />
            <VIcon v-else icon="ri-price-tag-3-line" size="28" />
          </VAvatar>
          <div>
            <h4 class="text-h6 text-sm-h5 font-weight-bold mb-0">Tarifario: {{ props.product.model_name }}</h4>
            <div class="d-flex flex-wrap gap-2 align-center mt-1">
              <VChip size="x-small" color="primary" variant="flat">{{ props.product.brand?.name }}</VChip>
              <VChip size="x-small" color="secondary" variant="tonal">{{ props.product.category?.name }}</VChip>
              <span v-if="props.product.sku_base" class="text-caption text-medium-emphasis">SKU: {{ props.product.sku_base }}</span>
            </div>
          </div>
        </div>

        <div class="d-flex flex-wrap align-center gap-2">
          <div class="d-flex align-center gap-1">
            <VBtn
              size="small"
              color="primary"
              :variant="selectedCurrency === 'BOB' ? 'flat' : 'outlined'"
              @click="selectedCurrency = 'BOB'"
            >
              Bolivia (Bs.)
              <span v-if="matrix.stock_by_currency" class="ms-1 opacity-75">({{ matrix.stock_by_currency.BOB ?? 0 }})</span>
            </VBtn>
            <VBtn
              size="small"
              color="info"
              :variant="selectedCurrency === 'PEN' ? 'flat' : 'outlined'"
              @click="selectedCurrency = 'PEN'"
            >
              Perú (S/)
              <span v-if="matrix.stock_by_currency" class="ms-1 opacity-75">({{ matrix.stock_by_currency.PEN ?? 0 }})</span>
            </VBtn>
          </div>

          <VBtn
            v-if="(matrix.variants || []).length > 0"
            color="success"
            size="default"
            prepend-icon="ri-save-3-fill"
            :loading="isSavingMatrix"
            :disabled="isSavingMatrix"
            @click="savePriceMatrix"
          >
            Guardar Precios
          </VBtn>
        </div>
      </VCardTitle>

      <VCardSubtitle class="pb-1 text-wrap" style="white-space: normal;">
        Define el precio comercial de venta en {{ selectedCurrency === 'PEN' ? 'Soles Peruanos (S/)' : 'Bolivianos (Bs.)' }} para cada combinación según su condición estética (CAT A, B, C, D). Las sucursales aplicarán automáticamente la moneda de su país.
      </VCardSubtitle>

      <VDivider class="my-3" />

      <!-- Matriz de Variantes y Precios por CAT -->
      <VCardText class="pa-0">
        <div v-if="isLoading" class="text-center py-6">
          <VProgressCircular indeterminate color="primary" />
          <p class="text-caption mt-2">Cargando tarifario de precios...</p>
        </div>

        <div v-else-if="(matrix.variants || []).length === 0" class="text-center py-8">
          <VIcon icon="ri-price-tag-3-line" size="48" color="medium-emphasis" class="mb-2" />
          <h5 class="text-h6 font-weight-bold mb-1">Sin variantes testeadas aún</h5>
          <p class="text-body-2 text-medium-emphasis mb-0" style="max-width: 520px; margin: 0 auto;">
            Las variantes técnicas (CPU, RAM, Disco) se detectan automáticamente al procesar equipos físicos en la Mesa de Testeo. Una vez testeadas las unidades aptas para venta, aquí podrás definir sus precios comerciales de venta por condición (CAT A, B, C, D).
          </p>
        </div>

        <div v-else>
          <VTable hover class="border rounded">
            <thead>
              <tr>
                <th style="min-width: 220px;">Configuración de Hardware</th>
                <th
                  v-for="g in matrix.grades"
                  :key="g.grade"
                  class="text-center"
                  style="min-width: 160px;"
                >
                  <div class="d-flex flex-column align-center justify-center py-2">
                    <div class="d-flex align-center justify-center gap-1">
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
                      {{ g.stock_total ?? 0 }} {{ (g.stock_total ?? 0) === 1 ? 'equipo' : 'equipos' }}
                    </span>
                  </div>
                </th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="v in matrix.variants" :key="v.id">
                <td>
                  <div class="d-flex flex-column py-2 gap-1">
                    <span class="font-weight-bold text-body-2">{{ v.label }}</span>
                    <span class="text-caption text-primary font-weight-medium">SKU: {{ v.sku }}</span>
                    <div>
                      <VChip
                        size="x-small"
                        :color="(v.stock_total ?? 0) > 0 ? 'primary' : 'default'"
                        variant="tonal"
                        prepend-icon="ri-stack-line"
                      >
                        {{ v.stock_total ?? 0 }} {{ (v.stock_total ?? 0) === 1 ? 'ud en stock' : 'uds en stock' }}
                      </VChip>
                    </div>
                  </div>
                </td>

                <!-- Celdas de Precio por CAT -->
                <td v-for="g in matrix.grades" :key="g.grade" class="text-center py-2">
                  <div class="d-flex flex-column align-center gap-1">
                    <VTextField
                      v-if="pricesMap[v.id]"
                      v-model.number="pricesMap[v.id][g.grade]"
                      type="number"
                      min="0"
                      density="compact"
                      :prefix="currencySymbol"
                      placeholder="0.00"
                      hide-details
                      class="font-weight-bold w-100"
                    />
                    <span
                      v-if="(v.stock_by_grade?.[g.grade] ?? 0) > 0 && !(Number(pricesMap[v.id]?.[g.grade]) > 0)"
                      class="text-caption text-warning font-weight-semibold d-flex align-center gap-1"
                    >
                      <VIcon icon="ri-alert-line" size="13" />
                      {{ v.stock_by_grade[g.grade] }} {{ v.stock_by_grade[g.grade] === 1 ? 'ud' : 'uds' }} sin precio
                    </span>
                    <span
                      v-else-if="(v.stock_by_grade?.[g.grade] ?? 0) > 0"
                      class="text-caption text-medium-emphasis font-weight-medium"
                    >
                      {{ v.stock_by_grade[g.grade] }} {{ v.stock_by_grade[g.grade] === 1 ? 'ud' : 'uds' }}
                    </span>
                    <span v-else class="text-caption text-disabled">
                      0 uds
                    </span>
                  </div>
                </td>
              </tr>
            </tbody>
          </VTable>

          <div class="d-flex justify-space-between align-center mt-3 pa-2">
            <span class="text-caption text-medium-emphasis">
              <VIcon icon="ri-information-line" size="14" class="me-1" />
              Al presionar "Guardar Precios", las unidades de stock que coincidan con la variante y el CAT actualizarán su precio de venta al instante.
            </span>
          </div>
        </div>
      </VCardText>
    </VCard>
  </VDialog>
</template>
