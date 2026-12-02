<script setup>
const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  batch: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['update:isDialogVisible', 'deleted'])

const isLoading = ref(false)
const toast = useMaterializeToast()

const hasUnits = computed(() => Number(props.batch?.units_count ?? props.batch?.received_quantity ?? 0) > 0)

const close = () => {
  emit('update:isDialogVisible', false)
}

const confirmDelete = async () => {
  if (!props.batch?.id || hasUnits.value) return
  try {
    isLoading.value = true
    const res = await $api(`/inventory-batches/${props.batch.id}`, {
      method: 'DELETE',
    })
    toast.showSuccess(res?.message || 'Lote eliminado correctamente', 'Éxito')
    emit('deleted', props.batch.id)
    close()
  } catch (error) {
    console.error(error)
    toast.showError(error?._data?.message || 'No se pudo eliminar el lote', 'Error')
  } finally {
    isLoading.value = false
  }
}
</script>

<template>
  <VDialog
    :model-value="isDialogVisible"
    max-width="500"
    @update:model-value="val => { if (!val) close() }"
  >
    <VCard class="pa-sm-8 pa-4">
      <DialogCloseBtn variant="text" size="default" @click="close" />

      <VCardText class="text-center pt-5">
        <VIcon icon="ri-delete-bin-line" size="60" color="error" class="mb-3" />
        <h4 class="text-h5 font-weight-bold mb-2">¿Eliminar Lote?</h4>
        <p class="text-subtitle-1 font-weight-bold text-primary mb-2">{{ batch?.code }}</p>

        <VAlert v-if="hasUnits" type="warning" variant="tonal" class="text-start mb-4">
          Este lote ya contiene <strong>{{ batch?.units_count ?? batch?.received_quantity }}</strong> unidades físicas registradas y no puede eliminarse.
        </VAlert>
        <p v-else class="text-body-2 text-medium-emphasis mb-6">
          Esta acción eliminará el lote vacío del registro de ingresos. ¿Deseas continuar?
        </p>

        <div class="d-flex justify-center gap-3">
          <VBtn
            v-if="!hasUnits"
            color="error"
            class="px-6"
            :loading="isLoading"
            :disabled="isLoading"
            @click="confirmDelete"
          >
            <VIcon start icon="ri-delete-bin-line" />
            Sí, Eliminar
          </VBtn>
          <VBtn color="secondary" variant="outlined" class="px-6" :disabled="isLoading" @click="close">
            Cancelar
          </VBtn>
        </div>
      </VCardText>
    </VCard>
  </VDialog>
</template>
