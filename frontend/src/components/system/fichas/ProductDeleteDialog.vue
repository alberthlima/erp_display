<script setup>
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
  'deleteProduct',
])

const isLoading = ref(false)
const toast = useMaterializeToast()

const deleteProduct = async () => {
  try {
    isLoading.value = true
    await $api('/products/' + props.productSelected.id, {
      method: 'DELETE',
      onResponse({ response }) {
        if (response.status === 200) {
          toast.showSuccess(response._data.message || 'Ficha técnica eliminada correctamente', 'Éxito')
          emit('update:isDialogVisible', false)
          emit('deleteProduct', props.productSelected.id)
        } else {
          toast.showError(response._data.message || 'Error al eliminar la ficha técnica', 'Error')
        }
      },
    })
  } catch (error) {
    console.error(error)
    toast.showError('Error al conectar con el servidor', 'Error')
  } finally {
    isLoading.value = false
  }
}

const onFormReset = () => {
  emit('update:isDialogVisible', false)
}

const dialogVisibleUpdate = val => {
  emit('update:isDialogVisible', val)
}
</script>

<template>
  <VDialog
    :width="$vuetify.display.smAndDown ? 'auto' : 520"
    :model-value="props.isDialogVisible"
    @update:model-value="dialogVisibleUpdate"
  >
    <VCard class="pa-sm-8 pa-4">
      <DialogCloseBtn variant="text" size="default" @click="onFormReset" />
      <VCardText class="pt-5">
        <div class="text-center pb-6">
          <VIcon icon="ri-delete-bin-line" size="64" color="error" class="mb-4" />
          <h4 class="text-h4 font-weight-bold mb-3">¿Eliminar Ficha Técnica?</h4>
          <p class="text-h6 mb-2">{{ props.productSelected.model_name }}</p>
          <p class="text-body-1 text-medium-emphasis">
            Esta acción eliminará el modelo master y todas sus variantes de hardware asociadas. ¿Deseas continuar?
          </p>
        </div>

        <VRow class="justify-center mt-4">
          <VCol cols="12" class="d-flex gap-3 justify-center">
            <VBtn color="error" class="px-8" :loading="isLoading" :disabled="isLoading" @click="deleteProduct">
              <VIcon start icon="ri-delete-bin-line" />
              <span class="font-weight-bold">{{ isLoading ? 'Eliminando...' : 'Sí, Eliminar' }}</span>
            </VBtn>

            <VBtn color="secondary" class="px-8" :disabled="isLoading" @click="onFormReset">
              <VIcon start icon="ri-arrow-left-line" />
              <span>Cancelar</span>
            </VBtn>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>
  </VDialog>
</template>
