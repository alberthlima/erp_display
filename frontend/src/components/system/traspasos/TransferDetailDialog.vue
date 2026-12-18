<script setup>
const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  transferId: {
    type: Number,
    default: null,
  },
})

const emit = defineEmits(['update:isDialogVisible', 'transferUpdated'])

const transfer = ref(null)
const isLoading = ref(false)
const isActionLoading = ref(false)
const toast = useMaterializeToast()

const loadTransfer = async () => {
  if (!props.transferId) return
  try {
    isLoading.value = true
    const res = await $api(`/transfers/${props.transferId}`, { method: 'GET' })
    transfer.value = res.data
  } catch (error) {
    console.error('Error cargando traspaso:', error)
  } finally {
    isLoading.value = false
  }
}

watch(() => props.transferId, (val) => {
  if (val && props.isDialogVisible) {
    loadTransfer()
  }
})

watch(() => props.isDialogVisible, (val) => {
  if (val && props.transferId) {
    loadTransfer()
  }
})

const shipTransfer = async () => {
  try {
    isActionLoading.value = true
    await $api(`/transfers/${props.transferId}/ship`, { method: 'POST' })
    toast.showSuccess('Traspaso despachado en tránsito', 'Despachado')
    emit('transferUpdated')
    loadTransfer()
  } catch (error) {
    console.error(error)
  } finally {
    isActionLoading.value = false
  }
}

const userPermissions = computed(() => {
  try {
    const raw = localStorage.getItem('user')
    const parsed = raw ? JSON.parse(raw) : null
    return Array.isArray(parsed?.permissions) ? parsed.permissions : []
  } catch {
    return []
  }
})
const canManageTransfers = computed(() => userPermissions.value.includes('registrar_traspasos'))
const canReceiveTransfers = computed(() => userPermissions.value.includes('recibir_traspasos'))

const receiveTransfer = async () => {
  try {
    isActionLoading.value = true
    await $api(`/transfers/${props.transferId}/receive`, { method: 'POST' })
    toast.showSuccess('Traspaso recibido e ingresado al inventario físico destino', 'Recibido')
    emit('transferUpdated')
    loadTransfer()
  } catch (error) {
    console.error(error)
    toast.showError(error?.data?.message || 'No se pudo confirmar la recepción', 'Error')
  } finally {
    isActionLoading.value = false
  }
}

const cancelTransfer = async () => {
  try {
    isActionLoading.value = true
    await $api(`/transfers/${props.transferId}/cancel`, { method: 'POST' })
    toast.showSuccess('Traspaso cancelado y equipos devueltos al almacén de origen', 'Cancelado')
    emit('transferUpdated')
    loadTransfer()
  } catch (error) {
    console.error(error)
    toast.showError(error?.data?.message || 'No se pudo cancelar el traspaso', 'Error')
  } finally {
    isActionLoading.value = false
  }
}
</script>

<template>
  <VDialog
    :model-value="isDialogVisible"
    max-width="850"
    @update:model-value="val => emit('update:isDialogVisible', val)"
  >
    <DialogCloseBtn
      variant="text"
      size="default"
      @click="emit('update:isDialogVisible', false)"
    />

    <VCard v-if="transfer" class="pa-sm-8 pa-4">
      <div class="text-center mb-6">
        <VIcon
          icon="ri-truck-line"
          size="48"
          color="primary"
          class="mb-3"
        />
        <h4 class="text-h4 font-weight-bold mb-1">
          Traspaso {{ transfer.code }}
        </h4>
        <p class="text-body-2 text-medium-emphasis mb-2">
          De: <strong>{{ transfer.from_branch?.name }}</strong> &rarr; A: <strong>{{ transfer.to_branch?.name }}</strong>
        </p>

        <VChip
          :color="transfer.status === 'RECIBIDO' ? 'success' : (transfer.status === 'EN_TRANSITO' ? 'purple' : 'warning')"
          variant="tonal"
          class="font-weight-bold"
        >
          {{ transfer.status }}
        </VChip>
      </div>

      <VDivider class="mb-4" />

      <!-- Detalle de Fechas y Responsables -->
      <VRow class="mb-4">
        <VCol cols="12" sm="6">
          <div class="text-caption text-medium-emphasis">Despachado Por:</div>
          <div class="text-body-2 font-weight-bold">{{ transfer.creator?.name || 'Administración' }}</div>
          <div class="text-caption">{{ transfer.shipped_at || 'Pendiente de despacho' }}</div>
        </VCol>

        <VCol cols="12" sm="6">
          <div class="text-caption text-medium-emphasis">Recibido Por:</div>
          <div class="text-body-2 font-weight-bold">{{ transfer.receiver?.name || 'Pendiente de entrega' }}</div>
          <div class="text-caption">{{ transfer.received_at || 'En tránsito...' }}</div>
        </VCol>

        <VCol v-if="transfer.notes" cols="12">
          <div class="text-caption text-medium-emphasis">Observaciones:</div>
          <div class="text-body-2 bg-grey-lighten-4 pa-2 rounded">{{ transfer.notes }}</div>
        </VCol>
      </VRow>

      <!-- Lista de Equipos Traspasados -->
      <div class="text-subtitle-2 font-weight-bold mb-2 d-flex align-center justify-space-between">
        <span>Equipos en este Traspaso ({{ transfer.items?.length || 0 }} unidades)</span>
      </div>

      <VTable density="compact" class="border rounded mb-6">
        <thead>
          <tr>
            <th>Serial</th>
            <th>Modelo</th>
            <th>Hardware</th>
            <th>CAT</th>
            <th>Estado Ítem</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="item in transfer.items" :key="item.id">
            <td class="font-weight-bold font-family-monospace text-primary">
              {{ item.inventory_unit?.serial }}
            </td>
            <td>{{ item.inventory_unit?.product?.model_name }}</td>
            <td class="text-caption">
              {{ item.inventory_unit?.variant?.cpu }} &bull; {{ item.inventory_unit?.variant?.ram_gb }}GB &bull; {{ item.inventory_unit?.variant?.storage_capacity }}
            </td>
            <td>
              <VChip size="x-small" color="primary">CAT {{ item.inventory_unit?.condition_grade }}</VChip>
            </td>
            <td>
              <VChip size="x-small" :color="item.status === 'RECIBIDO' ? 'success' : 'purple'">
                {{ item.status }}
              </VChip>
            </td>
          </tr>
        </tbody>
      </VTable>

      <!-- Botones de Acción de Flujo -->
      <div class="d-flex flex-wrap justify-space-between align-center">
        <div class="d-flex flex-wrap gap-2">
          <VBtn
            v-if="canManageTransfers && transfer.status === 'BORRADOR'"
            color="purple"
            :loading="isActionLoading"
            @click="shipTransfer"
          >
            <VIcon start icon="ri-truck-line" />
            Despachar en Tránsito
          </VBtn>

          <VBtn
            v-if="canReceiveTransfers && transfer.status === 'EN_TRANSITO'"
            color="success"
            :loading="isActionLoading"
            @click="receiveTransfer"
          >
            <VIcon start icon="ri-checkbox-circle-line" />
            Confirmar Recepción en Destino
          </VBtn>

          <VBtn
            v-if="canManageTransfers && (transfer.status === 'BORRADOR' || transfer.status === 'EN_TRANSITO')"
            color="error"
            variant="tonal"
            :loading="isActionLoading"
            @click="cancelTransfer"
          >
            <VIcon start icon="ri-close-circle-line" />
            Cancelar Traspaso
          </VBtn>
        </div>

        <VBtn
          color="secondary"
          variant="outlined"
          @click="emit('update:isDialogVisible', false)"
        >
          Cerrar
        </VBtn>
      </div>
    </VCard>
  </VDialog>
</template>
