<script setup>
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
const variants = ref([])

// Formulario para nueva variante
const showAddForm = ref(false)
const selectedGrade = ref('A')
const cpu = ref(null)
const ram_gb = ref(16)
const storage_capacity = ref('256GB')
const storage_type = ref('SSD NVMe')
const gpu = ref('Integrada')
const price = ref(null)
const warranty_months = ref(null)

const grades = [
  { value: 'A', title: 'CAT A (Excelente / 2 años)', color: 'success' },
  { value: 'B', title: 'CAT B (Muy Bueno / 1 año)', color: 'info' },
  { value: 'C', title: 'CAT C (Detalles / 6 meses)', color: 'warning' },
  { value: 'D', title: 'CAT D (Outlet / 3 meses)', color: 'secondary' },
]

const storageTypes = ['SSD NVMe', 'SSD SATA', 'HDD', 'eMMC']

// Cargar variantes completas desde el endpoint show
const loadProductVariants = async () => {
  if (!props.product?.id) return
  try {
    isLoading.value = true
    const response = await $api('/products/' + props.product.id, {
      method: 'GET',
    })
    variants.value = response.data?.variants || []
    calculateDefaultWarranty()
  } catch (error) {
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

// Auto-calcular garantía según la categoría del producto o override
const calculateDefaultWarranty = () => {
  if (props.product.warranty_override_months) {
    warranty_months.value = props.product.warranty_override_months
    return
  }

  const categoryWarranties = props.product.category?.warranties
  if (categoryWarranties && categoryWarranties[selectedGrade.value]) {
    warranty_months.value = categoryWarranties[selectedGrade.value]
  } else {
    warranty_months.value = selectedGrade.value === 'A' ? 24 : (selectedGrade.value === 'B' ? 12 : (selectedGrade.value === 'C' ? 6 : 3))
  }
}

watch(() => props.product, () => {
  if (props.isDrawerVisible) {
    loadProductVariants()
  }
}, { immediate: true })

watch(selectedGrade, () => {
  calculateDefaultWarranty()
})

const storeVariant = async () => {
  if (!price.value || price.value <= 0) {
    toast.showError('El precio de venta en Bs es obligatorio', 'Validación')
    return
  }

  try {
    isSubmitting.value = true
    await $api('/variants', {
      method: 'POST',
      body: {
        product_id: props.product.id,
        condition_grade: selectedGrade.value,
        cpu: cpu.value ? cpu.value.trim() : null,
        ram_gb: ram_gb.value ? Number(ram_gb.value) : null,
        storage_capacity: storage_capacity.value ? storage_capacity.value.trim() : null,
        storage_type: storage_type.value,
        gpu: gpu.value ? gpu.value.trim() : 'Integrada',
        price: Number(price.value),
        warranty_months: Number(warranty_months.value),
        is_active: true,
      },
      onResponse({ response }) {
        if (response.status === 201 || response.status === 200) {
          toast.showSuccess('Variante creada correctamente', 'Éxito')
          showAddForm.value = false
          loadProductVariants()
          emit('variantsUpdated')
        } else {
          toast.showError(response._data.message || 'Error al crear variante', 'Error')
        }
      },
    })
  } catch (error) {
    console.error(error)
    toast.showError('Error al guardar variante', 'Error')
  } finally {
    isSubmitting.value = false
  }
}

const deleteVariant = async variantId => {
  try {
    await $api('/variants/' + variantId, {
      method: 'DELETE',
      onResponse({ response }) {
        if (response.status === 200) {
          toast.showSuccess('Variante eliminada', 'Éxito')
          loadProductVariants()
          emit('variantsUpdated')
        }
      },
    })
  } catch (error) {
    console.error(error)
  }
}

const formatPrice = value => {
  if (!value) return 'Bs 0.00'
  return 'Bs ' + Number(value).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}

const gradeColor = grade => {
  switch (grade) {
    case 'A': return 'success'
    case 'B': return 'info'
    case 'C': return 'warning'
    case 'D': return 'secondary'
    default: return 'primary'
  }
}

const close = () => {
  emit('update:isDrawerVisible', false)
}
</script>

<template>
  <VDialog
    :model-value="props.isDrawerVisible"
    max-width="950"
    @update:model-value="close"
  >
    <VCard class="pa-4 pa-sm-6">
      <DialogCloseBtn variant="text" size="default" @click="close" />

      <!-- Encabezado del Modelo Master -->
      <VCardTitle class="d-flex align-center justify-space-between pb-2">
        <div class="d-flex align-center gap-3">
          <VAvatar
            rounded
            size="48"
            color="primary"
            variant="tonal"
          >
            <VImg v-if="props.product.cover_image_url" :src="props.product.cover_image_url" cover />
            <VIcon v-else icon="ri-computer-line" size="28" />
          </VAvatar>
          <div>
            <h4 class="text-h5 font-weight-bold mb-0">{{ props.product.model_name }}</h4>
            <div class="d-flex gap-2 align-center mt-1">
              <VChip size="x-small" color="primary" variant="flat">{{ props.product.brand?.name }}</VChip>
              <VChip size="x-small" color="secondary" variant="tonal">{{ props.product.category?.name }}</VChip>
              <span v-if="props.product.sku_base" class="text-caption text-medium-emphasis">SKU: {{ props.product.sku_base }}</span>
            </div>
          </div>
        </div>

        <VBtn
          v-if="!showAddForm"
          color="primary"
          size="small"
          prepend-icon="ri-add-line"
          @click="showAddForm = true; calculateDefaultWarranty()"
        >
          Nueva Variante
        </VBtn>
      </VCardTitle>

      <VDivider class="my-3" />

      <!-- Formulario para Agregar Variante (Hardware + Grado + Precio) -->
      <VExpandTransition>
        <div v-if="showAddForm" class="mb-5 border rounded pa-4 bg-var-theme-background">
          <div class="d-flex align-center justify-space-between mb-3">
            <span class="text-subtitle-1 font-weight-bold d-flex align-center gap-1">
              <VIcon icon="ri-cpu-line" size="18" color="primary" />
              Nueva Combinación de Hardware & Precio
            </span>
            <VBtn icon size="x-small" variant="text" @click="showAddForm = false">
              <VIcon icon="ri-close-line" />
            </VBtn>
          </div>

          <VRow>
            <!-- Selector de Grado Físico (CAT A/B/C/D) -->
            <VCol cols="12" sm="6">
              <VSelect
                v-model="selectedGrade"
                :items="grades"
                item-title="title"
                item-value="value"
                label="Condición Cosmética (Grado) *"
                density="compact"
              >
                <template #selection="{ item }">
                  <VChip size="small" :color="gradeColor(item.value)" variant="flat">
                    CAT {{ item.value }}
                  </VChip>
                  <span class="ms-2 text-body-2">{{ item.title.split('(')[1]?.replace(')', '') }}</span>
                </template>
              </VSelect>
            </VCol>

            <!-- Precio en Bolivianos -->
            <VCol cols="12" sm="3">
              <VTextField
                v-model.number="price"
                label="Precio Oficial (Bs) *"
                placeholder="Ej: 3800"
                type="number"
                min="0"
                density="compact"
                prefix="Bs"
              />
            </VCol>

            <!-- Meses de Garantía Calculados -->
            <VCol cols="12" sm="3">
              <VTextField
                v-model.number="warranty_months"
                label="Garantía"
                type="number"
                min="0"
                density="compact"
                suffix="meses"
                hint="Autocalculado según Grado"
                persistent-hint
              />
            </VCol>

            <!-- Hardware (Solo si la categoría requiere specs o es Laptop/PC) -->
            <template v-if="props.product.category?.requires_specs">
              <VCol cols="12" sm="4">
                <VTextField
                  v-model="cpu"
                  label="Procesador (CPU)"
                  placeholder="Ej: Core i5-8365U"
                  density="compact"
                />
              </VCol>

              <VCol cols="6" sm="2">
                <VTextField
                  v-model.number="ram_gb"
                  label="RAM (GB)"
                  placeholder="16"
                  type="number"
                  density="compact"
                  suffix="GB"
                />
              </VCol>

              <VCol cols="6" sm="3">
                <VTextField
                  v-model="storage_capacity"
                  label="Almacenamiento"
                  placeholder="Ej: 256GB, 512GB"
                  density="compact"
                />
              </VCol>

              <VCol cols="12" sm="3">
                <VSelect
                  v-model="storage_type"
                  :items="storageTypes"
                  label="Tipo Disco"
                  density="compact"
                />
              </VCol>

              <VCol cols="12" sm="6">
                <VTextField
                  v-model="gpu"
                  label="Tarjeta de Video (GPU)"
                  placeholder="Ej: Intel UHD, NVIDIA Quadro"
                  density="compact"
                />
              </VCol>
            </template>

            <VCol cols="12" class="d-flex justify-end gap-2 mt-2">
              <VBtn size="small" variant="outlined" color="secondary" @click="showAddForm = false">
                Cancelar
              </VBtn>
              <VBtn size="small" color="primary" :loading="isSubmitting" :disabled="isSubmitting" @click="storeVariant">
                Guardar Variante
              </VBtn>
            </VCol>
          </VRow>
        </div>
      </VExpandTransition>

      <!-- Tabla de Variantes Existentes -->
      <VCardText class="pa-0">
        <div v-if="isLoading" class="text-center py-6">
          <VProgressCircular indeterminate color="primary" />
          <p class="text-caption mt-2">Cargando variantes...</p>
        </div>

        <div v-else-if="variants.length === 0" class="text-center py-8">
          <VIcon icon="ri-price-tag-3-line" size="48" color="medium-emphasis" class="mb-2" />
          <h5 class="text-h6 font-weight-bold mb-1">Sin variantes registradas</h5>
          <p class="text-body-2 text-medium-emphasis mb-3">
            Este modelo aún no tiene configuraciones de hardware o precios por grado CAT.
          </p>
          <VBtn size="small" color="primary" @click="showAddForm = true; calculateDefaultWarranty()">
            Agregar Primera Variante
          </VBtn>
        </div>

        <VTable v-else hover class="border rounded">
          <thead>
            <tr>
              <th>SKU</th>
              <th v-if="props.product.category?.requires_specs">Hardware (CPU / RAM / Disco)</th>
              <th>Grado (CAT)</th>
              <th>Precio Oficial</th>
              <th>Garantía</th>
              <th class="text-center">Acciones</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in variants" :key="item.id">
              <td>
                <span class="font-weight-medium text-body-2">{{ item.sku }}</span>
              </td>
              <td v-if="props.product.category?.requires_specs">
                <div class="d-flex flex-column text-body-2">
                  <span class="font-weight-bold">{{ item.cpu || 'CPU no especificado' }}</span>
                  <span class="text-caption text-medium-emphasis">
                    {{ item.ram_gb ? item.ram_gb + 'GB RAM' : '' }}
                    {{ item.storage_capacity ? '• ' + item.storage_capacity + ' ' + (item.storage_type || '') : '' }}
                    {{ item.gpu && item.gpu !== 'Integrada' ? '• ' + item.gpu : '' }}
                  </span>
                </div>
              </td>
              <td>
                <VChip size="small" :color="gradeColor(item.condition_grade)" variant="flat" class="font-weight-bold">
                  CAT {{ item.condition_grade }}
                </VChip>
              </td>
              <td>
                <span class="font-weight-bold text-success text-body-1">{{ formatPrice(item.price) }}</span>
              </td>
              <td>
                <VChip size="x-small" color="primary" variant="tonal">
                  {{ item.warranty_months }} meses
                </VChip>
              </td>
              <td class="text-center">
                <VBtn
                  icon
                  size="x-small"
                  color="error"
                  variant="text"
                  @click="deleteVariant(item.id)"
                >
                  <VIcon icon="ri-delete-bin-line" size="18" />
                </VBtn>
              </td>
            </tr>
          </tbody>
        </VTable>
      </VCardText>
    </VCard>
  </VDialog>
</template>
