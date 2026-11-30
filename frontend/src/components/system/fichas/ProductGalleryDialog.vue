<script setup>
import { optionalImageValidator } from '@/utils/validators'

const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  productSelected: {
    type: Object,
    required: true,
  },
})

const emit = defineEmits([
  'update:isDialogVisible',
  'updated',
])

const toast = useMaterializeToast()
const isLoading = ref(false)

// Estado de Portada
const currentCoverUrl = ref(null)
const newCoverFile = ref(null)
const newCoverPreview = ref(null)
const removeCover = ref(false)

// Estado de Galería
const existingGalleryUrls = ref([])
const urlsToDelete = ref([])
const newGalleryFiles = ref([])
const newGalleryPreviews = ref([])

watch(
  () => props.productSelected,
  val => {
    if (val) {
      currentCoverUrl.value = val.cover_image_url || null
      newCoverFile.value = null
      newCoverPreview.value = null
      removeCover.value = false

      existingGalleryUrls.value = Array.isArray(val.official_images_urls)
        ? [...val.official_images_urls]
        : []
      urlsToDelete.value = []
      newGalleryFiles.value = []
      newGalleryPreviews.value = []
    }
  },
  { immediate: true },
)

const onCoverSelect = files => {
  if (newCoverPreview.value) {
    URL.revokeObjectURL(newCoverPreview.value)
  }
  const file = Array.isArray(files) ? files[0] : (files instanceof FileList ? files[0] : files)
  if (file instanceof File) {
    newCoverFile.value = file
    newCoverPreview.value = URL.createObjectURL(file)
    removeCover.value = false
  } else {
    newCoverFile.value = null
    newCoverPreview.value = null
  }
}

const markRemoveCover = () => {
  if (newCoverPreview.value) {
    URL.revokeObjectURL(newCoverPreview.value)
    newCoverPreview.value = null
  }
  newCoverFile.value = null
  removeCover.value = true
  currentCoverUrl.value = null
}

const onGallerySelect = files => {
  const fileList = Array.isArray(files)
    ? files
    : (files instanceof FileList ? Array.from(files) : (files ? [files] : []))

  const maxAllowed = 4 - (existingGalleryUrls.value.length - urlsToDelete.value.length) - newGalleryFiles.value.length
  const toAdd = fileList.slice(0, Math.max(0, maxAllowed))

  for (const f of toAdd) {
    if (f instanceof File) {
      newGalleryFiles.value.push(f)
      newGalleryPreviews.value.push(URL.createObjectURL(f))
    }
  }
}

const markDeleteExisting = url => {
  if (!urlsToDelete.value.includes(url)) {
    urlsToDelete.value.push(url)
  }
}

const unmarkDeleteExisting = url => {
  urlsToDelete.value = urlsToDelete.value.filter(u => u !== url)
}

const removeNewGalleryItem = idx => {
  if (newGalleryPreviews.value[idx]) {
    URL.revokeObjectURL(newGalleryPreviews.value[idx])
  }
  newGalleryFiles.value.splice(idx, 1)
  newGalleryPreviews.value.splice(idx, 1)
}

const onSubmit = async () => {
  try {
    isLoading.value = true

    const formData = new FormData()

    if (newCoverFile.value) {
      formData.append('cover_image', newCoverFile.value)
    } else if (removeCover.value) {
      formData.append('remove_cover', '1')
    }

    if (urlsToDelete.value.length) {
      urlsToDelete.value.forEach(u => formData.append('delete_gallery_urls[]', u))
    }

    if (newGalleryFiles.value.length) {
      newGalleryFiles.value.forEach(f => formData.append('gallery[]', f))
    }

    const response = await $api(`/products/${props.productSelected.id}/images`, {
      method: 'POST',
      body: formData,
    })

    toast.showSuccess(response?.message || 'Galería actualizada con éxito', 'Éxito')
    emit('update:isDialogVisible', false)
    emit('updated', response?.data)
  } catch (error) {
    console.error('Error actualizando imágenes:', error)
    toast.showError(error?._data?.message || 'Error al guardar las imágenes', 'Error')
  } finally {
    isLoading.value = false
  }
}

const onCancel = () => {
  emit('update:isDialogVisible', false)
}
</script>

<template>
  <VDialog
    :model-value="props.isDialogVisible"
    max-width="720"
    persistent
    @update:model-value="val => emit('update:isDialogVisible', val)"
  >
    <VCard class="pa-sm-8 pa-4">
      <!-- Botón cerrar superior -->
      <DialogCloseBtn
        variant="text"
        size="default"
        @click="onCancel"
      />

      <!-- Encabezado -->
      <VCardTitle class="text-center pb-2">
        <div class="d-flex justify-center mb-2">
          <VAvatar color="primary" variant="tonal" size="52">
            <VIcon icon="ri-image-edit-line" size="30" />
          </VAvatar>
        </div>
        <h4 class="text-h5 font-weight-bold">
          Galería de Fotos: {{ props.productSelected?.model_name }}
        </h4>
        <p class="text-body-2 text-medium-emphasis mt-1 mb-0">
          Gestiona la foto oficial de portada y las tomas adicionales del chasis.
        </p>
      </VCardTitle>

      <VCardText class="pt-4">
        <!-- 1. FOTO PRINCIPAL (PORTADA) -->
        <div class="mb-6 p-3 border rounded pa-4 bg-var-theme-background">
          <div class="d-flex align-center justify-space-between mb-3">
            <div class="d-flex align-center gap-2">
              <VIcon icon="ri-image-line" color="primary" size="20" />
              <span class="text-subtitle-1 font-weight-bold">Foto Oficial de Portada</span>
            </div>
            <VChip size="x-small" color="primary" variant="tonal">
              Principal para Catálogo
            </VChip>
          </div>

          <div class="d-flex flex-sm-row flex-column align-center gap-4">
            <!-- Preview portada -->
            <VAvatar
              size="110"
              rounded
              color="primary"
              variant="tonal"
              class="border elevation-1"
            >
              <VImg
                v-if="newCoverPreview || currentCoverUrl"
                :src="newCoverPreview || currentCoverUrl"
                cover
              />
              <div v-else class="text-center text-caption text-medium-emphasis">
                <VIcon icon="ri-image-add-line" size="32" class="mb-1" />
                <div>Sin foto</div>
              </div>
            </VAvatar>

            <!-- Acciones portada -->
            <div class="flex-grow-1 w-100">
              <VFileInput
                label="Cambiar foto de portada"
                accept="image/*"
                density="compact"
                variant="outlined"
                prepend-icon=""
                prepend-inner-icon="ri-upload-2-line"
                :rules="[optionalImageValidator]"
                @update:model-value="onCoverSelect"
              />
              <div class="d-flex align-center justify-space-between mt-2">
                <span class="text-caption text-medium-emphasis">
                  Formatos: JPG, PNG, WebP (Máx. 10MB)
                </span>
                <VBtn
                  v-if="currentCoverUrl || newCoverPreview"
                  size="small"
                  color="error"
                  variant="text"
                  prepend-icon="ri-delete-bin-line"
                  @click="markRemoveCover"
                >
                  Quitar portada
                </VBtn>
              </div>
            </div>
          </div>
        </div>

        <!-- 2. GALERÍA ADICIONAL DEL CHASIS -->
        <div class="border rounded pa-4">
          <div class="d-flex align-center justify-space-between mb-3">
            <div class="d-flex align-center gap-2">
              <VIcon icon="ri-gallery-line" color="secondary" size="20" />
              <span class="text-subtitle-1 font-weight-bold">Fotos de Chasis / Ángulos</span>
            </div>
            <span class="text-caption text-medium-emphasis">
              Total: {{ (existingGalleryUrls.length - urlsToDelete.length) + newGalleryFiles.length }}/4
            </span>
          </div>

          <!-- Input para agregar fotos a galería -->
          <VFileInput
            v-if="((existingGalleryUrls.length - urlsToDelete.length) + newGalleryFiles.length) < 4"
            label="Agregar fotos adicionales (Laterales, puertos, base, etc.)"
            accept="image/*"
            density="compact"
            variant="outlined"
            prepend-icon=""
            prepend-inner-icon="ri-camera-lens-line"
            multiple
            class="mb-4"
            @update:model-value="onGallerySelect"
          />

          <!-- Grilla de fotos existentes y nuevas -->
          <div
            v-if="existingGalleryUrls.length || newGalleryPreviews.length"
            class="d-flex flex-wrap gap-3"
          >
            <!-- Fotos existentes en servidor -->
            <div
              v-for="(url, idx) in existingGalleryUrls"
              :key="'exist-' + idx"
              class="position-relative border rounded overflow-hidden"
              style="width: 110px; height: 110px;"
            >
              <VImg :src="url" cover class="w-100 h-100" :style="urlsToDelete.includes(url) ? 'filter: grayscale(100%) opacity(40%);' : ''" />

              <!-- Overlay si está marcada para borrar -->
              <div
                v-if="urlsToDelete.includes(url)"
                class="position-absolute d-flex flex-column align-center justify-center bg-black bg-opacity-50 text-white"
                style="inset: 0;"
              >
                <span class="text-caption font-weight-bold">Para borrar</span>
                <VBtn
                  size="x-small"
                  color="white"
                  variant="text"
                  @click="unmarkDeleteExisting(url)"
                >
                  Restaurar
                </VBtn>
              </div>

              <!-- Botón borrar foto existente -->
              <VBtn
                v-else
                icon
                size="24"
                color="error"
                class="position-absolute"
                style="top: 4px; right: 4px;"
                @click="markDeleteExisting(url)"
              >
                <VIcon icon="ri-delete-bin-line" size="14" />
              </VBtn>
            </div>

            <!-- Nuevas fotos listas para subir -->
            <div
              v-for="(pUrl, pIdx) in newGalleryPreviews"
              :key="'new-' + pIdx"
              class="position-relative border rounded overflow-hidden border-primary"
              style="width: 110px; height: 110px;"
            >
              <VImg :src="pUrl" cover class="w-100 h-100" />
              <VChip
                size="x-small"
                color="success"
                class="position-absolute"
                style="bottom: 4px; left: 4px;"
              >
                Nueva
              </VChip>
              <VBtn
                icon
                size="24"
                color="error"
                class="position-absolute"
                style="top: 4px; right: 4px;"
                @click="removeNewGalleryItem(pIdx)"
              >
                <VIcon icon="ri-close-line" size="14" />
              </VBtn>
            </div>
          </div>

          <div
            v-else
            class="text-center py-4 text-caption text-medium-emphasis border rounded border-dashed"
          >
            No hay fotos adicionales cargadas para este chasis.
          </div>
        </div>
      </VCardText>

      <!-- Botones de Acción (Centrados) -->
      <VCardActions class="d-flex justify-center gap-3 pt-4">
        <VBtn
          color="success"
          size="large"
          prepend-icon="ri-save-3-fill"
          :loading="isLoading"
          :disabled="isLoading"
          @click="onSubmit"
        >
          Guardar Cambios
        </VBtn>

        <VBtn
          color="secondary"
          variant="outlined"
          size="large"
          prepend-icon="ri-arrow-left-line"
          :disabled="isLoading"
          @click="onCancel"
        >
          Cancelar
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
