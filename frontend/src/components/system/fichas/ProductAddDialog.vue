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
  'addProduct',
])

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

// Detectar categoría seleccionada y su attributes_schema
const selectedCategory = computed(() => {
  return props.categories.find(c => c.id === category_id.value) || null
})

const dynamicSchema = computed(() => {
  return Array.isArray(selectedCategory.value?.attributes_schema) 
    ? selectedCategory.value.attributes_schema 
    : []
})

const hasDynamicSchema = computed(() => dynamicSchema.value.length > 0)

watch(category_id, newCatId => {
  const cat = props.categories.find(c => c.id === newCatId)
  if (cat) {
    specs.value = {}
    if (Array.isArray(cat.attributes_schema)) {
      cat.attributes_schema.forEach(field => {
        if (field.default !== undefined) {
          specs.value[field.key] = field.default
        } else if (field.type === 'boolean') {
          specs.value[field.key] = false
        } else if (field.type === 'multiselect') {
          specs.value[field.key] = []
        }
      })
    }

    if (cat.code === 'LAPTOPS') {
      form_factor.value = 'Laptop'
    } else if (cat.code === 'PCS') {
      form_factor.value = 'Tiny / Micro'
    } else if (cat.code === 'MONITORES') {
      form_factor.value = 'Monitor'
    } else if (cat.code === 'AIO') {
      form_factor.value = 'All-in-One'
    } else if (cat.code === 'TABLETS') {
      form_factor.value = 'Tablet'
    } else if (cat.code === 'CELULARES') {
      form_factor.value = 'Celular'
    }
  }
})

const extractFile = val => {
  if (!val) return null
  if (Array.isArray(val)) return val[0] || null
  if (typeof FileList !== 'undefined' && val instanceof FileList) return val.item(0) || null
  if (typeof File !== 'undefined' && val instanceof File) return val
  return null
}

const onImageSelect = files => {
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value)
  }
  const file = extractFile(files)
  if (file) {
    previewUrl.value = URL.createObjectURL(file)
  } else {
    previewUrl.value = null
  }
}

const clearImage = () => {
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value)
  }
  previewUrl.value = null
  cover_image.value = null
}

const store = async () => {
  if (!brand_id.value || !category_id.value || !model_name.value) {
    toast.showError('Marca, tipo de producto y modelo son obligatorios', 'Validación')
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

  // Enviar especificaciones dinámicas (JSON)
  formData.append('specs', JSON.stringify(specs.value))

  if (commercial_description.value) formData.append('commercial_description', commercial_description.value)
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
    await $api('/products', {
      method: 'POST',
      body: formData,
      onResponse({ response }) {
        if (response.status === 201 || response.status === 200) {
          toast.showSuccess(response._data.message || 'Ficha técnica creada correctamente', 'Éxito')
          resetForm()
          emit('update:isDialogVisible', false)
          emit('addProduct', response._data.data)
        } else {
          toast.showError(response._data.message || 'Error al guardar la ficha técnica', 'Error')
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

const resetForm = () => {
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value)
  }
  brand_id.value = null
  category_id.value = null
  model_name.value = null
  slug.value = null
  sku_base.value = null
  commercial_tier.value = 'Media / Corporativa'
  form_factor.value = 'Laptop'
  specs.value = {}
  cover_image.value = null
  commercial_description.value = null
  warranty_override_months.value = null
  is_active.value = true
  previewUrl.value = null
}

const onFormReset = () => {
  resetForm()
  emit('update:isDialogVisible', false)
}

const dialogVisibleUpdate = val => {
  if (!val) resetForm()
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
          <VIcon icon="ri-file-list-3-line" size="40" class="mb-2 text-primary" />
          <h4 class="text-h4 font-weight-bold mb-1">Nueva Ficha Técnica (Modelo Master)</h4>
          <p class="text-body-1 text-medium-emphasis">
            Registra los atributos de fábrica del chasis con campos dinámicos predefinidos por categoría.
          </p>
        </div>

        <VForm @submit.prevent="store">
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
                placeholder="Selecciona Marca"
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
                placeholder="Selecciona Categoría"
              />
            </VCol>

            <!-- 2. Identificación del Modelo -->
            <VCol cols="12" sm="8">
              <VTextField
                v-model="model_name"
                label="Modelo Oficial / Master *"
                placeholder="Ej: ThinkPad T490, Latitude 5420, OptiPlex 7070"
                density="compact"
                :rules="[requiredValidator]"
              />
            </VCol>

            <VCol cols="12" sm="4">
              <VTextField
                v-model="sku_base"
                label="Código / SKU Base"
                placeholder="Ej: LEN-T490"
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
                    Ficha Técnica Dinámica &mdash; {{ selectedCategory.name }}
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
                Guardar Ficha Técnica
              </VBtn>
            </VCol>
          </VRow>
        </VForm>
      </VCardText>
    </VCard>
  </VDialog>
</template>
