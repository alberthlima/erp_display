<script setup>
import { 
  requiredValidator, 
  optionalImageValidator 
} from '@/utils/validators'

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
const screen_size = ref(null)
const screen_resolution = ref(null)
const screen_type = ref('IPS')
const is_touch = ref(false)
const keyboard_type = ref('Retroiluminado')
const has_webcam = ref(true)
const connectivity_ports = ref(null)
const cover_image = ref(null)
const commercial_description = ref(null)
const warranty_override_months = ref(null)
const is_active = ref(true)
const isLoading = ref(false)
const previewUrl = ref(null)
const toast = useMaterializeToast()

const tiers = ['Entrada / Económica', 'Media / Corporativa', 'Alta / Workstation', 'Gamer']
const formFactors = ['Laptop', 'Tiny / Micro', 'SFF', 'Torre', 'All-in-One', 'Monitor', 'Tablet', 'Celular']
const keyboardTypes = ['Retroiluminado', 'Estándar', 'Teclado Numérico', 'No Aplica']

const selectedCategory = computed(() => {
  return props.categories.find(c => c.id === category_id.value) || null
})

const isLaptop = computed(() => {
  return selectedCategory.value?.code === 'LAPTOP' || form_factor.value === 'Laptop'
})

const isDesktop = computed(() => {
  return selectedCategory.value?.code === 'DESKTOP' || ['Tiny / Micro', 'SFF', 'Torre'].includes(form_factor.value)
})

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
      screen_size.value = newVal.screen_size
      screen_resolution.value = newVal.screen_resolution
      screen_type.value = newVal.screen_type || 'IPS'
      is_touch.value = Boolean(newVal.is_touch)
      keyboard_type.value = newVal.keyboard_type || 'Retroiluminado'
      has_webcam.value = Boolean(newVal.has_webcam)
      connectivity_ports.value = newVal.connectivity_ports
      commercial_description.value = newVal.commercial_description
      warranty_override_months.value = newVal.warranty_override_months
      is_active.value = Boolean(newVal.is_active)
      previewUrl.value = newVal.cover_image_url || null
      cover_image.value = null
    }
  },
  { immediate: true },
)

const onImageSelect = files => {
  if (previewUrl.value && !previewUrl.value.startsWith('http')) {
    URL.revokeObjectURL(previewUrl.value)
  }
  const file = Array.isArray(files) ? files[0] : files
  if (file) {
    previewUrl.value = URL.createObjectURL(file)
  } else {
    previewUrl.value = props.productSelected.cover_image_url || null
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
  if (screen_size.value !== null) formData.append('screen_size', screen_size.value || '')
  if (screen_resolution.value !== null) formData.append('screen_resolution', screen_resolution.value || '')
  if (screen_type.value !== null) formData.append('screen_type', screen_type.value || '')
  formData.append('is_touch', is_touch.value ? '1' : '0')
  if (keyboard_type.value !== null) formData.append('keyboard_type', keyboard_type.value || '')
  formData.append('has_webcam', has_webcam.value ? '1' : '0')
  if (connectivity_ports.value !== null) formData.append('connectivity_ports', connectivity_ports.value || '')
  if (commercial_description.value !== null) formData.append('commercial_description', commercial_description.value || '')
  if (warranty_override_months.value !== null && warranty_override_months.value !== '') {
    formData.append('warranty_override_months', warranty_override_months.value)
  }
  formData.append('is_active', is_active.value ? '1' : '0')

  if (cover_image.value) {
    formData.append('cover_image', Array.isArray(cover_image.value) ? cover_image.value[0] : cover_image.value)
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
    :width="$vuetify.display.smAndDown ? 'auto' : 850"
    :model-value="props.isDialogVisible"
    @update:model-value="dialogVisibleUpdate"
  >
    <VCard class="pa-sm-8 pa-4">
      <DialogCloseBtn variant="text" size="default" @click="onFormReset" />
      <VCardText class="pt-5">
        <div class="text-center pb-6">
          <VIcon icon="ri-edit-box-line" size="40" class="mb-2 text-primary" />
          <h4 class="text-h4 font-weight-bold mb-1">Editar Ficha Técnica</h4>
          <p class="text-body-1 text-medium-emphasis">
            Actualiza los atributos de fábrica del chasis {{ props.productSelected?.model_name }}.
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

            <!-- 3. Atributos Dinámicos de Chasis -->
            <VCol v-if="!isDesktop" cols="12" sm="4">
              <VTextField
                v-model="screen_size"
                label="Pulgadas de Pantalla"
                density="compact"
              />
            </VCol>

            <VCol v-if="!isDesktop" cols="12" sm="4">
              <VTextField
                v-model="screen_resolution"
                label="Resolución"
                density="compact"
              />
            </VCol>

            <VCol v-if="!isDesktop" cols="12" sm="4">
              <VTextField
                v-model="screen_type"
                label="Tipo de Panel"
                density="compact"
              />
            </VCol>

            <VCol v-if="isLaptop" cols="12" sm="6">
              <VSelect
                v-model="keyboard_type"
                :items="keyboardTypes"
                label="Tipo de Teclado"
                density="compact"
              />
            </VCol>

            <VCol v-if="isLaptop" cols="12" sm="3" class="d-flex align-center">
              <VSwitch
                v-model="is_touch"
                label="Pantalla Táctil"
                color="primary"
                hide-details
              />
            </VCol>

            <VCol v-if="isLaptop" cols="12" sm="3" class="d-flex align-center">
              <VSwitch
                v-model="has_webcam"
                label="Cámara Web"
                color="primary"
                hide-details
              />
            </VCol>

            <VCol cols="12">
              <VTextField
                v-model="connectivity_ports"
                label="Puertos y Conectividad Base"
                density="compact"
              />
            </VCol>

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
                      label="Actualizar Foto Oficial del Chasis"
                      accept="image/*"
                      density="compact"
                      prepend-icon=""
                      prepend-inner-icon="ri-upload-2-line"
                      clearable
                      :rules="[optionalImageValidator]"
                      @update:model-value="onImageSelect"
                      @click:clear="clearImage"
                    />
                    <span class="text-caption text-medium-emphasis">Selecciona un archivo si deseas cambiar la foto actual</span>
                  </div>
                </div>
              </div>
            </VCol>

            <VCol cols="12">
              <VTextarea
                v-model="commercial_description"
                label="Descripción Comercial Enriquecida"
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
                Actualizar Ficha Técnica
              </VBtn>
            </VCol>
          </VRow>
        </VForm>
      </VCardText>
    </VCard>
  </VDialog>
</template>
