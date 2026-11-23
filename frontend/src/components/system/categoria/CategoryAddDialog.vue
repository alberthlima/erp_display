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
  'addCategory',
])

const code = ref(null)
const name = ref(null)
const slug = ref(null)
const description = ref(null)
const image = ref(null)
const requires_specs = ref(true)
const warranty_a_months = ref(24)
const warranty_b_months = ref(12)
const warranty_c_months = ref(6)
const warranty_d_months = ref(3)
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
  image.value = null
}

const store = async () => {
  if (!name.value || !code.value) {
    toast.showError('El código y el nombre de la categoría son obligatorios', 'Validación')
    return
  }

  let formData = new FormData()
  formData.append('code', code.value.toUpperCase().trim())
  formData.append('name', name.value.trim())
  if (slug.value) {
    formData.append('slug', slug.value.trim())
  }
  if (description.value) {
    formData.append('description', description.value.trim())
  }
  formData.append('requires_specs', requires_specs.value ? '1' : '0')
  formData.append('warranty_a_months', warranty_a_months.value ?? 0)
  formData.append('warranty_b_months', warranty_b_months.value ?? 0)
  formData.append('warranty_c_months', warranty_c_months.value ?? 0)
  formData.append('warranty_d_months', warranty_d_months.value ?? 0)
  formData.append('is_active', is_active.value ? '1' : '0')

  if (image.value) {
    formData.append('image', Array.isArray(image.value) ? image.value[0] : image.value)
  }

  try {
    isLoading.value = true
    await $api('/categories', {
      method: 'POST',
      body: formData,
      onResponse({ response }) {
        if (response.status === 201 || response.status === 200) {
          toast.showSuccess(response._data.message || 'Categoría creada correctamente', 'Éxito')
          resetForm()
          emit('update:isDialogVisible', false)
          emit('addCategory', response._data.data)
        } else {
          toast.showError(response._data.message || 'Error al guardar la categoría', 'Error')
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
  code.value = null
  name.value = null
  slug.value = null
  description.value = null
  image.value = null
  requires_specs.value = true
  warranty_a_months.value = 24
  warranty_b_months.value = 12
  warranty_c_months.value = 6
  warranty_d_months.value = 3
  is_active.value = true
  previewUrl.value = null
}

const onFormReset = () => {
  resetForm()
  emit('update:isDialogVisible', false)
}

const dialogVisibleUpdate = val => {
  if (!val) {
    resetForm()
  }
  emit('update:isDialogVisible', val)
}
</script>

<template>
  <VDialog
    :width="$vuetify.display.smAndDown ? 'auto' : 720"
    :model-value="props.isDialogVisible"
    @update:model-value="dialogVisibleUpdate"
  >
    <VCard class="pa-sm-8 pa-4">
      <DialogCloseBtn variant="text" size="default" @click="onFormReset" />
      <VCardText class="pt-5">
        <div class="text-center pb-6">
          <VIcon icon="ri-apps-2-line" size="40" class="mb-2 text-primary" />
          <h4 class="text-h4 font-weight-bold mb-1">Nueva Categoría / Tipo de Producto</h4>
          <p class="text-body-1 text-medium-emphasis">
            Define la clasificación técnica y la política de garantías por grado físico (CAT A, B, C, D).
          </p>
        </div>

        <VForm @submit.prevent="store">
          <VRow>
            <!-- Código -->
            <VCol cols="12" sm="5">
              <VTextField
                v-model="code"
                label="Código *"
                placeholder="Ej: LAPTOP, MONITOR"
                density="compact"
                :rules="[requiredValidator]"
                @input="code = code ? code.toUpperCase() : ''"
              />
            </VCol>

            <!-- Nombre -->
            <VCol cols="12" sm="7">
              <VTextField
                v-model="name"
                label="Nombre de Categoría *"
                placeholder="Ej: Laptops / Portátiles"
                density="compact"
                :rules="[requiredValidator]"
              />
            </VCol>

            <!-- Slug Opcional -->
            <VCol cols="12">
              <VTextField
                v-model="slug"
                label="Slug (Opcional)"
                placeholder="Se genera automáticamente si se deja vacío"
                density="compact"
              />
            </VCol>

            <!-- Descripción -->
            <VCol cols="12">
              <VTextarea
                v-model="description"
                label="Descripción / Alcance"
                placeholder="Detalle de los equipos incluidos en este tipo de producto..."
                rows="2"
                density="compact"
              />
            </VCol>

            <!-- Imagen / Icono de la categoría -->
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
                      v-model="image"
                      label="Imagen / Icono de Categoría"
                      accept="image/*"
                      density="compact"
                      prepend-icon=""
                      prepend-inner-icon="ri-upload-2-line"
                      clearable
                      :rules="[optionalImageValidator]"
                      @update:model-value="onImageSelect"
                      @click:clear="clearImage"
                    />
                    <span class="text-caption text-medium-emphasis">Formatos permitidos: JPG, PNG, WebP (Máx. 2MB)</span>
                  </div>
                </div>
              </div>
            </VCol>

            <!-- Configuración de Hardware / Variantes -->
            <VCol cols="12">
              <div class="border rounded pa-3 d-flex align-center justify-space-between">
                <div>
                  <div class="text-subtitle-2 font-weight-bold">¿Maneja Especificaciones de Hardware?</div>
                  <div class="text-caption text-medium-emphasis">
                    Habilita CPU, Memoria RAM, Almacenamiento y GPU (como en Laptops y PCs). Desactivar para Monitores o Accesorios.
                  </div>
                </div>
                <VSwitch v-model="requires_specs" color="primary" hide-details />
              </div>
            </VCol>

            <!-- Política de Garantía por Grado (CAT) -->
            <VCol cols="12">
              <VCard variant="outlined" class="pa-4 bg-var-theme-background">
                <div class="d-flex align-center gap-2 mb-3">
                  <VIcon icon="ri-shield-check-line" size="20" color="primary" />
                  <span class="text-subtitle-2 font-weight-bold">Política de Garantía por Grado Físico (en meses)</span>
                </div>
                <VRow>
                  <VCol cols="6" sm="3">
                    <VTextField
                      v-model.number="warranty_a_months"
                      label="CAT A"
                      type="number"
                      min="0"
                      max="120"
                      density="compact"
                      suffix="meses"
                      color="success"
                      persistent-hint
                      hint="Excelente / Como nuevo"
                    />
                  </VCol>
                  <VCol cols="6" sm="3">
                    <VTextField
                      v-model.number="warranty_b_months"
                      label="CAT B"
                      type="number"
                      min="0"
                      max="120"
                      density="compact"
                      suffix="meses"
                      color="info"
                      persistent-hint
                      hint="Detalles leves de uso"
                    />
                  </VCol>
                  <VCol cols="6" sm="3">
                    <VTextField
                      v-model.number="warranty_c_months"
                      label="CAT C"
                      type="number"
                      min="0"
                      max="120"
                      density="compact"
                      suffix="meses"
                      color="warning"
                      persistent-hint
                      hint="Detalles evidentes"
                    />
                  </VCol>
                  <VCol cols="6" sm="3">
                    <VTextField
                      v-model.number="warranty_d_months"
                      label="CAT D"
                      type="number"
                      min="0"
                      max="120"
                      density="compact"
                      suffix="meses"
                      color="secondary"
                      persistent-hint
                      hint="Fallas / Masillado"
                    />
                  </VCol>
                </VRow>
              </VCard>
            </VCol>

            <!-- Estado -->
            <VCol cols="12">
              <VSwitch
                v-model="is_active"
                label="Categoría Activa en el Catálogo"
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
                Guardar Categoría
              </VBtn>
            </VCol>
          </VRow>
        </VForm>
      </VCardText>
    </VCard>
  </VDialog>
</template>
