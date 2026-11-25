<script setup>
const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  ruleSelected: {
    type: Object,
    required: true,
  },
})

const emit = defineEmits([
  'update:isDialogVisible',
  'deleteRule',
])

const toast = useMaterializeToast()
const isLoading = ref(false)

const destroy = async () => {
  try {
    isLoading.value = true
    await $api('/warranty-rules/' + props.ruleSelected.id, {
      method: 'DELETE',
      onResponse({ response }) {
        if (response.status === 200) {
          toast.showSuccess(response._data.message || 'Regla eliminada correctamente', 'Éxito')
          emit('update:isDialogVisible', false)
          emit('deleteRule', props.ruleSelected.id)
        } else {
          toast.showError(response._data.message || 'Error al eliminar regla', 'Error')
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

const close = () => {
  emit('update:isDialogVisible', false)
}
</script>

<template>
  <VDialog
    :model-value="props.isDialogVisible"
    max-width="500"
    @update:model-value="close"
  >
    <VCard class="pa-4 text-center">
      <VCardText class="pt-5">
        <VIcon icon="ri-error-warning-line" size="64" color="warning" class="mb-4" />
        <h4 class="text-h5 font-weight-bold mb-2">¿Eliminar Regla de Garantía?</h4>
        <p class="text-body-1 text-medium-emphasis mb-4">
          Esta acción quitará esta regla del cálculo automático de garantías.
        </p>

        <div class="d-flex justify-center gap-3">
          <VBtn color="secondary" variant="outlined" @click="close">
            Cancelar
          </VBtn>
          <VBtn color="error" :loading="isLoading" :disabled="isLoading" @click="destroy">
            Eliminar
          </VBtn>
        </div>
      </VCardText>
    </VCard>
  </VDialog>
</template>
