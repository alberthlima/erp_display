<script setup>
import { 
  requiredValidator, 
  optionalImageValidator 
} from '@/utils/validators'
import DynamicFieldsForm from '@/components/system/shared/DynamicFieldsForm.vue'

const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  productSelected: {
    type: Object,
    required: true,
  },
  brands: {
    type: Array,
    required: true,
  },
  categories: {
    type: Array,
    required: true,
  },
})

const emit = defineEmits([
  'update:isDialogVisible',
  'editProduct',
])

const id = ref(null)
const brand_id = ref(null)
const category_id = ref(null)
const model_name = ref(null)
const slug = ref(null)
const sku_base = ref(null)
const commercial_tier = ref('Media / Corporativa')
const form_factor = ref('Laptop')
const specs = ref({})
const cover_image = ref(null)
const commercial_description = ref(null)
const warranty_override_months = ref(null)
const is_active = ref(true)
const isLoading = ref(false)
const previewUrl = ref(null)
const toast = useMaterializeToast()

const tiers = ['Entrada / Económica', 'Media / Corporativa', 'Alta / Workstation', 'Gamer']
const formFactors = ['Laptop', 'Tiny / Micro', 'SFF', 'Torre', 'All-in-One', 'Monitor', 'Tablet', 'Celular']

const selectedCategory = computed(() => {
  return props.categories.find(c => c.id === category_id.value) || null
})

const dynamicSchema = computed(() => {
  return Array.isArray(selectedCategory.value?.attributes_schema) 
    ? selectedCategory.value.attributes_schema 
    : []
})

const hasDynamicSchema = computed(() => dynamicSchema.value.length > 0)

watch(
  () => props.productSelected,
  newVal => {
    if (newVal) {
      id.value = newVal.id
      brand_id.value = newVal.brand_id
      category_id.value = newVal.category_id
      model_name.value = newVal.model_name
      slug.value = newVal.slug
      sku_base.value = newVal.sku_base
      commercial_tier.value = newVal.commercial_tier || 'Media / Corporativa'
      form_factor.value = newVal.form_factor || 'Laptop'
      commercial_description.value = newVal.commercial_description
      warranty_override_months.value = newVal.warranty_override_months
      is_active.value = Boolean(newVal.is_active)
      previewUrl.value = newVal.cover_image_url || null
      cover_image.value = null

      // Cargar especificaciones dinámicas
      specs.value = newVal.specs ? { ...newVal.specs } : {}
    }
  },
  { immediate: true },
)

const extractFile = val => {
  if (!val) return null
  if (Array.isArray(val)) return val[0] || null
  if (typeof FileList !== 'undefined' && val instanceof FileList) return val.item(0) || null
  if (typeof File !== 'undefined' && val instanceof File) return val
  return null
}

const onImageSelect = files => {
  if (previewUrl.value && !previewUrl.value.startsWith('http')) {
    URL.revokeObjectURL(previewUrl.value)
  }
  const file = extractFile(files)
  if (file) {
    previewUrl.value = URL.createObjectURL(file)
  } else {
    previewUrl.value = props.productSelected?.cover_image_url || null
  }
}

const clearImage = () => {
  if (previewUrl.value && !previewUrl.value.startsWith('http')) {
    URL.revokeObjectURL(previewUrl.value)
  }
  previewUrl.value = null
  cover_image.value = null
}

const update = async () => {
  if (!brand_id.value || !category_id.value || !model_name.value) {
    toast.showError('Marca, categoría y modelo son obligatorios', 'Validación')
    return
  }

  let formData = new FormData()
  formData.append('brand_id', brand_id.value)
  formData.append('category_id', category_id.value)
  formData.append('model_name', model_name.value.trim())
  if (slug.value) formData.append('slug', slug.value.trim())
  if (sku_base.value) formData.append('sku_base', sku_base.value.trim())
  if (commercial_tier.value) formData.append('commercial_tier', commercial_tier.value)
  if (form_factor.value) formData.append('form_factor', form_factor.value)

  formData.append('specs', JSON.stringify(specs.value))

  if (commercial_description.value !== null) {
    formData.append('commercial_description', commercial_description.value || '')
  }
  if (warranty_override_months.value !== null && warranty_override_months.value !== '') {
    formData.append('warranty_override_months', warranty_override_months.value)
  }
  formData.append('is_active', is_active.value ? '1' : '0')

  const file = extractFile(cover_image.value)
  if (file) {
    formData.append('cover_image', file)
  }

  try {
    isLoading.value = true
    await $api('/products/' + id.value, {
      method: 'POST',
      body: formData,
      onResponse({ response }) {
        if (response.status === 200) {
          toast.showSuccess(response._data.message || 'Ficha técnica actualizada correctamente', 'Éxito')
          emit('update:isDialogVisible', false)
          emit('editProduct', response._data.data)
        } else {
          toast.showError(response._data.message || 'Error al actualizar la ficha técnica', 'Error')
        }
      },
    })
  } catch (error) {
    console.error(error)
    toast.showError('Error de conexión con el servidor', 'Error')
  } finally {
    isLoading.value = false
  }
}

const onFormReset = () => {
  if (previewUrl.value && !previewUrl.value.startsWith('http')) {
    URL.revokeObjectURL(previewUrl.value)
  }
  emit('update:isDialogVisible', false)
}

const dialogVisibleUpdate = val => {
  if (!val && previewUrl.value && !previewUrl.value.startsWith('http')) {
    URL.revokeObjectURL(previewUrl.value)
  }
  emit('update:isDialogVisible', val)
}
</script>

<template>
  <VDialog
    :width="$vuetify.display.smAndDown ? 'auto' : 880"
    :model-value="props.isDialogVisible"
    @update:model-value="dialogVisibleUpdate"
  >
    <VCard class="pa-sm-8 pa-4">
      <DialogCloseBtn variant="text" size="default" @click="onFormReset" />
      <VCardText class="pt-5">
        <div class="text-center pb-6">
          <VIcon icon="ri-edit-box-line" size="40" class="mb-2 text-primary" />
          <h4 class="text-h4 font-weight-bold mb-1">Editar Ficha Técnica (Modelo Master)</h4>
          <p class="text-body-1 text-medium-emphasis">
            Modifica la ficha base y atributos de chasis para <strong>{{ props.productSelected?.model_name }}</strong>.
          </p>
        </div>

        <VForm @submit.prevent="update">
          <VRow>
            <!-- 1. Clasificación Principal -->
            <VCol cols="12" sm="6">
              <VSelect
                v-model="brand_id"
                :items="props.brands"
                item-title="name"
                item-value="id"
                label="Marca *"
                density="compact"
                :rules="[requiredValidator]"
              />
            </VCol>

            <VCol cols="12" sm="6">
              <VSelect
                v-model="category_id"
                :items="props.categories"
                item-title="name"
                item-value="id"
                label="Tipo de Producto (Categoría) *"
                density="compact"
                :rules="[requiredValidator]"
              />
            </VCol>

            <!-- 2. Identificación del Modelo -->
            <VCol cols="12" sm="8">
              <VTextField
                v-model="model_name"
                label="Modelo Oficial / Master *"
                density="compact"
                :rules="[requiredValidator]"
              />
            </VCol>

            <VCol cols="12" sm="4">
              <VTextField
                v-model="sku_base"
                label="Código / SKU Base"
                density="compact"
              />
            </VCol>

            <VCol cols="12" sm="6">
              <VSelect
                v-model="commercial_tier"
                :items="tiers"
                label="Gama Comercial"
                density="compact"
              />
            </VCol>

            <VCol cols="12" sm="6">
              <VSelect
                v-model="form_factor"
                :items="formFactors"
                label="Factor de Forma"
                density="compact"
              />
            </VCol>

            <!-- 3. Atributos Dinámicos CMS por Categoría -->
            <template v-if="hasDynamicSchema">
              <VCol cols="12">
                <div class="d-flex align-center gap-2 my-2">
                  <VIcon icon="ri-cpu-line" color="primary" size="20" />
                  <span class="text-subtitle-2 font-weight-bold text-primary text-uppercase">
                    Ficha Técnica Dinámica &mdash; {{ selectedCategory?.name }}
                  </span>
                  <VDivider class="flex-grow-1" />
                </div>
              </VCol>

              <VCol cols="12">
                <DynamicFieldsForm
                  :schema="dynamicSchema"
                  v-model="specs"
                />
              </VCol>
            </template>

            <!-- 4. Imagen Oficial y Descripción -->
            <VCol cols="12">
              <div class="border rounded pa-4 bg-var-theme-background">
                <div class="d-flex align-center gap-4 mb-2">
                  <VAvatar
                    rounded
                    size="60"
                    color="secondary"
                    variant="tonal"
                  >
                    <VImg v-if="previewUrl" :src="previewUrl" cover />
                    <VIcon v-else icon="ri-image-line" size="32" />
                  </VAvatar>
                  <div class="flex-grow-1">
                    <VFileInput
                      v-model="cover_image"
                      label="Foto Oficial del Chasis"
                      accept="image/*"
                      density="compact"
                      prepend-icon=""
                      prepend-inner-icon="ri-upload-2-line"
                      clearable
                      :rules="[optionalImageValidator]"
                      @update:model-value="onImageSelect"
                      @click:clear="clearImage"
                    />
                    <span class="text-caption text-medium-emphasis">Foto de catálogo oficial para Web/IA (Máx. 2MB)</span>
                  </div>
                </div>
              </div>
            </VCol>

            <VCol cols="12">
              <VTextarea
                v-model="commercial_description"
                label="Descripción Comercial Enriquecida"
                placeholder="Párrafo comercial destacando materiales, rendimiento y portabilidad..."
                rows="2"
                density="compact"
              />
            </VCol>

            <!-- Excepción de Garantía Opcional -->
            <VCol cols="12" sm="6">
              <VTextField
                v-model.number="warranty_override_months"
                label="Garantía Excepcional (Opcional)"
                type="number"
                min="0"
                max="120"
                density="compact"
                suffix="meses"
                persistent-hint
                hint="Dejar vacío para heredar los meses por grado de su categoría"
              />
            </VCol>

            <!-- Estado -->
            <VCol cols="12" sm="6" class="d-flex align-center">
              <VSwitch
                v-model="is_active"
                label="Modelo Activo en Catálogo"
                color="success"
                hide-details
              />
            </VCol>

            <!-- Botones -->
            <VCol cols="12" class="d-flex justify-end gap-3 mt-4">
              <VBtn color="secondary" variant="outlined" @click="onFormReset">
                Cancelar
              </VBtn>
              <VBtn color="primary" type="submit" :loading="isLoading" :disabled="isLoading">
                Guardar Cambios
              </VBtn>
            </VCol>
          </VRow>
        </VForm>
      </VCardText>
    </VCard>
  </VDialog>
</template>
