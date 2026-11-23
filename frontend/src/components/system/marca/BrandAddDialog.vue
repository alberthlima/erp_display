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
})

const emit = defineEmits([
  'update:isDialogVisible',
  'addBrand',
])

const name = ref(null)
const slug = ref(null)
const logo = ref(null)
const is_active = ref(true)
const isLoading = ref(false)
const previewUrl = ref(null)
const toast = useMaterializeToast()

// Manejo reactivo de selección de imagen
const onImageSelect = files => {
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value)
  }
  const file = Array.isArray(files) ? files[0] : files
  if (file) {
    previewUrl.value = URL.createObjectURL(file)
  } else {
    previewUrl.value = null
  }
}

// Limpiar imagen seleccionada
const clearImage = () => {
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value)
  }
  previewUrl.value = null
  logo.value = null
}

const store = async () => {
  if (!name.value) {
    toast.showError('El nombre de la marca es obligatorio', 'Validación')
    return
  }

  let formData = new FormData()
  formData.append('name', name.value)
  if (slug.value) {
    formData.append('slug', slug.value)
  }
  formData.append('is_active', is_active.value ? '1' : '0')
  if (logo.value) {
    formData.append('logo', Array.isArray(logo.value) ? logo.value[0] : logo.value)
  }

  try {
    isLoading.value = true
    const response = await $api('/brands', {
      method: 'POST',
      body: formData,
      onResponse({ response }) {
        if (response.status === 201 || response.status === 200) {
          toast.showSuccess(response._data.message || 'Marca creada correctamente', 'Éxito')
          resetForm()
          emit('update:isDialogVisible', false)
          emit('addBrand', response._data.data)
        } else {
          toast.showError(response._data.message || 'Error al guardar la marca', 'Error')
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
  name.value = null
  slug.value = null
  logo.value = null
  is_active.value = true
  previewUrl.value = null
}

const onFormReset = () => {
  resetForm()
  emit('update:isDialogVisible', false)
}

const dialogVisibleUpdate = val => {
  emit('update:isDialogVisible', val)
}

onUnmounted(() => {
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value)
  }
})
</script>

<template>
  <VDialog
    :width="$vuetify.display.smAndDown ? 'auto' : 650"
    :model-value="props.isDialogVisible"
    @update:model-value="dialogVisibleUpdate"
  >
    <VCard class="pa-sm-8 pa-4">
      <DialogCloseBtn variant="text" size="default" @click="onFormReset" />
      <VCardItem class="text-center pb-2">
        <VCardTitle class="text-h4 font-weight-bold mb-2">
          Nueva Marca
        </VCardTitle>
        <p class="text-body-1 text-medium-emphasis">
          Registra una marca fabricante o comercial en el catálogo
        </p>
      </VCardItem>

      <VCardText class="pt-2">
        <VForm @submit.prevent="store">
          <VRow>
            <!-- Nombre -->
            <VCol cols="12">
              <VTextField
                v-model="name"
                label="Nombre de la Marca *"
                placeholder="Ej: DELL, HP, LENOVO, APPLE"
                :rules="[requiredValidator]"
                prepend-inner-icon="ri-price-tag-3-line"
              />
            </VCol>

            <!-- Slug -->
            <VCol cols="12">
              <VTextField
                v-model="slug"
                label="Slug (Opcional)"
                placeholder="Se genera automáticamente si se deja vacío"
                prepend-inner-icon="ri-link"
              />
            </VCol>

            <!-- File Input para Logo -->
            <VCol cols="12" md="7">
              <VFileInput
                v-model="logo"
                label="Logo de la Marca"
                placeholder="Seleccionar imagen"
                accept="image/*"
                prepend-icon=""
                prepend-inner-icon="ri-image-line"
                :rules="[optionalImageValidator]"
                show-size
                clearable
                @update:model-value="onImageSelect"
                @click:clear="clearImage"
              />
              <p class="text-caption text-medium-emphasis mt-2 mb-0">
                Formatos permitidos: JPG, PNG, WebP o SVG. Máx. 2MB.
              </p>
            </VCol>

            <!-- Previsualizador de Logo -->
            <VCol cols="12" md="5" class="d-flex flex-column align-center justify-center">
              <div
                class="d-flex flex-column align-center justify-center border border-dashed rounded pa-3 w-100"
                style="min-height: 140px; background-color: rgba(var(--v-theme-on-surface), 0.02);"
              >
                <div v-if="previewUrl" class="text-center w-100">
                  <VImg
                    :src="previewUrl"
                    height="100"
                    class="mx-auto"
                    style="object-fit: contain; max-width: 100%;"
                  />
                  <div class="mt-2 d-flex justify-center">
                    <VBtn
                      size="x-small"
                      color="error"
                      variant="text"
                      @click="clearImage"
                    >
                      <VIcon start icon="ri-close-circle-line" />
                      Quitar logo
                    </VBtn>
                  </div>
                </div>
                <div v-else class="text-center pa-2 text-medium-emphasis">
                  <VIcon icon="ri-image-line" size="42" class="mb-1 text-disabled" />
                  <div class="text-caption">Vista previa del logo</div>
                </div>
              </div>
            </VCol>

            <!-- Estado -->
            <VCol cols="12">
              <VSwitch
                v-model="is_active"
                label="Marca Activa"
                color="primary"
                inset
              />
            </VCol>

            <!-- Botones -->
            <VCol cols="12" class="d-flex gap-3 justify-end mt-4">
              <VBtn color="secondary" variant="outlined" :disabled="isLoading" @click="onFormReset">
                Cancelar
              </VBtn>
              <VBtn type="submit" color="success" :loading="isLoading" :disabled="isLoading">
                <VIcon start icon="ri-save-line" />
                Guardar Marca
              </VBtn>
            </VCol>
          </VRow>
        </VForm>
      </VCardText>
    </VCard>
  </VDialog>
</template>
