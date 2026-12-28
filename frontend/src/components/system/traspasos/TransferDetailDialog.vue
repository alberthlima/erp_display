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

const getTodayLocalDate = () => {
  const now = new Date()
  const year = now.getFullYear()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

const formatDateDisplay = (val) => {
  if (!val) return ''
  return new Date(val).toLocaleString('es-BO', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

const transfer = ref(null)
const isLoading = ref(false)
const isActionLoading = ref(false)
const isSavingShipping = ref(false)
const todayDate = ref(getTodayLocalDate())
const shipDate = ref(getTodayLocalDate())
const receiveDate = ref(getTodayLocalDate())
const minReceiveDate = computed(() => {
  if (!transfer.value?.shipped_at) return ''
  const d = new Date(transfer.value.shipped_at)
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
})
const shippingForm = ref({
  carrier_name: '',
  tracking_number: '',
  packages_count: null,
  shipping_notes: '',
})
const toast = useMaterializeToast()

const loadTransfer = async () => {
  if (!props.transferId) return
  try {
    isLoading.value = true
    const res = await $api(`/transfers/${props.transferId}`, { method: 'GET' })
    transfer.value = res.data
    todayDate.value = getTodayLocalDate()
    shipDate.value = todayDate.value
    receiveDate.value = todayDate.value
    shippingForm.value = {
      carrier_name: res.data?.carrier_name || '',
      tracking_number: res.data?.tracking_number || '',
      packages_count: res.data?.packages_count || null,
      shipping_notes: res.data?.shipping_notes || '',
    }
  } catch (error) {
    console.error('Error cargando traspaso:', error)
  } finally {
    isLoading.value = false
  }
}

const saveShipping = async () => {
  if (!props.transferId) return
  try {
    isSavingShipping.value = true
    const res = await $api(`/transfers/${props.transferId}/shipping`, {
      method: 'PATCH',
      body: {
        carrier_name: shippingForm.value.carrier_name?.trim() || null,
        tracking_number: shippingForm.value.tracking_number?.trim() || null,
        packages_count: shippingForm.value.packages_count ? Number(shippingForm.value.packages_count) : null,
        shipping_notes: shippingForm.value.shipping_notes?.trim() || null,
      },
    })
    transfer.value = res.data
    toast.showSuccess('Datos de transporte y guía guardados', 'Guía Actualizada')
    emit('transferUpdated')
  } catch (error) {
    toast.showError(error?.data?.message || 'No se pudieron guardar los datos de guía', 'Error')
  } finally {
    isSavingShipping.value = false
  }
}

const printDispatchGuide = () => {
  if (!transfer.value) return
  const t = transfer.value
  const rowsHtml = (t.items || []).map((item, idx) => `
    <tr>
      <td>${idx + 1}</td>
      <td><strong>${item.inventory_unit?.serial || '—'}</strong></td>
      <td>${item.inventory_unit?.product?.brand?.name || ''} ${item.inventory_unit?.product?.model_name || ''}</td>
      <td>${item.inventory_unit?.variant?.cpu || ''} ${item.inventory_unit?.variant?.ram_gb ? item.inventory_unit.variant.ram_gb + 'GB' : ''} ${item.inventory_unit?.variant?.storage_capacity || ''}</td>
      <td>CAT ${item.inventory_unit?.condition_grade || '—'}</td>
    </tr>
  `).join('')

  const win = window.open('', '_blank', 'width=900,height=700')
  if (!win) return
  win.document.write(`
    <!DOCTYPE html>
    <html><head><title>Guía de Despacho ${t.code}</title>
    <style>
      body { font-family: Arial, sans-serif; padding: 28px; color: #111; }
      h1 { margin: 0 0 4px; font-size: 20px; }
      .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; border: 1px solid #cbd5e1; padding: 12px; border-radius: 6px; margin: 14px 0; font-size: 13px; }
      table { width: 100%; border-collapse: collapse; margin-top: 12px; font-size: 12.5px; }
      th, td { border: 1px solid #cbd5e1; padding: 7px 8px; text-align: left; }
      th { background: #0f172a; color: #fff; }
      .signs { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 60px; text-align: center; font-size: 13px; }
      .line { border-top: 1px solid #334155; padding-top: 6px; }
    </style></head><body>
      <h1>RGM DISPLAY S.R.L. — GUÍA DE DESPACHO Y TRASPASO</h1>
      <div><strong>Código:</strong> ${t.code} &nbsp;|&nbsp; <strong>Estado:</strong> ${t.status} &nbsp;|&nbsp; <strong>Fecha:</strong> ${formatDateDisplay(t.shipped_at || t.created_at) || ''}</div>
      <div class="meta">
        <div><strong>Origen:</strong> ${t.from_branch?.name || '—'}</div>
        <div><strong>Destino:</strong> ${t.to_branch?.name || '—'}</div>
        <div><strong>Despachado por:</strong> ${t.creator?.name || '—'}</div>
        <div><strong>Transportista / Flota:</strong> ${t.carrier_name || 'Por asignar'}</div>
        <div><strong>N° de Guía:</strong> ${t.tracking_number || 'Por asignar'}</div>
        <div><strong>Cantidad de Bultos:</strong> ${t.packages_count || '—'} &nbsp;|&nbsp; <strong>Equipos:</strong> ${(t.items || []).length}</div>
      </div>
      ${t.shipping_notes ? `<p style="font-size:12.5px;"><strong>Notas de envío:</strong> ${t.shipping_notes}</p>` : ''}
      <table>
        <thead><tr><th>#</th><th>Número de Serie</th><th>Equipo / Modelo</th><th>Hardware</th><th>CAT</th></tr></thead>
        <tbody>${rowsHtml}</tbody>
      </table>
      <div class="signs">
        <div class="line">Entregado por (Depósito / Logística)</div>
        <div class="line">Recibido conforme (Sucursal / Destino)</div>
      </div>
      <script>window.onload = () => window.print();<\/script>
    </body></html>
  `)
  win.document.close()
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
  if (shipDate.value && shipDate.value > todayDate.value) {
    toast.showError('La fecha de despacho no puede ser futura', 'Validación')
    return
  }
  try {
    isActionLoading.value = true
    await $api(`/transfers/${props.transferId}/ship`, {
      method: 'POST',
      body: { shipped_at: shipDate.value },
    })
    toast.showSuccess('Traspaso despachado en tránsito', 'Despachado')
    emit('transferUpdated')
    loadTransfer()
  } catch (error) {
    console.error(error)
    toast.showError(error?._data?.message || error?.data?.message || 'Error al despachar el traspaso', 'Error')
  } finally {
    isActionLoading.value = false
  }
}

const { hasPermission } = usePermissions()
const canManageTransfers = computed(() => hasPermission('registrar_traspasos'))
const canReceiveTransfers = computed(() => hasPermission('recibir_traspasos'))

const receiveTransfer = async () => {
  if (receiveDate.value && receiveDate.value > todayDate.value) {
    toast.showError('La fecha de recepción no puede ser futura', 'Validación')
    return
  }
  if (receiveDate.value && minReceiveDate.value && receiveDate.value < minReceiveDate.value) {
    toast.showError('La fecha de recepción no puede ser anterior a la fecha de despacho', 'Validación')
    return
  }
  try {
    isActionLoading.value = true
    await $api(`/transfers/${props.transferId}/receive`, {
      method: 'POST',
      body: { received_at: receiveDate.value },
    })
    toast.showSuccess('Traspaso recibido e ingresado al inventario físico destino', 'Recibido')
    emit('transferUpdated')
    loadTransfer()
  } catch (error) {
    console.error(error)
    toast.showError(error?._data?.message || error?.data?.message || 'No se pudo confirmar la recepción', 'Error')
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
    :fullscreen="$vuetify.display.xs"
    scrollable
    @update:model-value="val => emit('update:isDialogVisible', val)"
  >
    <DialogCloseBtn
      v-if="!$vuetify.display.xs"
      variant="text"
      size="default"
      @click="emit('update:isDialogVisible', false)"
    />

    <VCard v-if="isLoading" class="pa-8 text-center">
      <VProgressCircular indeterminate color="primary" class="mb-3" />
      <div class="text-body-2 text-medium-emphasis">Cargando detalle del traspaso...</div>
    </VCard>

    <VCard v-else-if="transfer" class="pa-sm-8 pa-4">
      <div v-if="$vuetify.display.xs" class="d-flex justify-end mb-2">
        <VBtn icon="ri-close-line" variant="text" size="small" @click="emit('update:isDialogVisible', false)" />
      </div>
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
          <div class="text-caption">{{ formatDateDisplay(transfer.shipped_at) || 'Pendiente de despacho' }}</div>
        </VCol>

        <VCol cols="12" sm="6">
          <div class="text-caption text-medium-emphasis">Recibido Por:</div>
          <div class="text-body-2 font-weight-bold">{{ transfer.receiver?.name || 'Pendiente de entrega' }}</div>
          <div class="text-caption">{{ formatDateDisplay(transfer.received_at) || 'En tránsito...' }}</div>
        </VCol>

        <VCol v-if="transfer.notes" cols="12">
          <div class="text-caption text-medium-emphasis">Observaciones:</div>
          <div class="text-body-2 bg-grey-lighten-4 pa-2 rounded">{{ transfer.notes }}</div>
        </VCol>
      </VRow>

      <!-- Datos de Transporte y Guía de Despacho (Vania / Isabel) -->
      <VCard variant="outlined" class="pa-3 mb-4">
        <div class="d-flex flex-wrap align-center justify-space-between gap-2 mb-3">
          <span class="text-subtitle-2 font-weight-bold d-flex align-center">
            <VIcon icon="ri-map-pin-time-line" size="18" class="me-2 text-primary" />
            Datos de Transporte y Guía de Despacho
          </span>
          <VBtn
            size="x-small"
            variant="tonal"
            color="primary"
            prepend-icon="ri-printer-line"
            @click="printDispatchGuide"
          >
            Imprimir Guía
          </VBtn>
        </div>
        <VRow dense>
          <VCol cols="12" sm="5">
            <VTextField
              v-model="shippingForm.carrier_name"
              label="Transportista / Flota / Courier"
              placeholder="Ej: Trans Copacabana / BOA Cargo"
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="8" sm="4">
            <VTextField
              v-model="shippingForm.tracking_number"
              label="N° de Guía"
              placeholder="Ej: GUIA-88421"
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="4" sm="3">
            <VTextField
              v-model.number="shippingForm.packages_count"
              type="number"
              min="1"
              label="Bultos"
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="12" class="mt-2 d-flex flex-wrap align-center gap-2">
            <VTextField
              v-model="shippingForm.shipping_notes"
              label="Seguimiento / Incidencias de envío"
              density="compact"
              hide-details
              class="flex-grow-1"
            />
            <VBtn
              size="small"
              color="info"
              variant="tonal"
              :loading="isSavingShipping"
              @click="saveShipping"
            >
              Guardar Guía
            </VBtn>
          </VCol>
        </VRow>
      </VCard>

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
        <div class="d-flex flex-wrap align-center gap-2">
          <template v-if="canManageTransfers && transfer.status === 'BORRADOR'">
            <VTextField
              v-model="shipDate"
              type="date"
              :max="todayDate"
              label="Fecha despacho"
              density="compact"
              hide-details
              style="max-width: 175px;"
            />
            <VBtn
              color="purple"
              :loading="isActionLoading"
              @click="shipTransfer"
            >
              <VIcon start icon="ri-truck-line" />
              Despachar en Tránsito
            </VBtn>
          </template>

          <template v-if="canReceiveTransfers && transfer.status === 'EN_TRANSITO'">
            <VTextField
              v-model="receiveDate"
              type="date"
              :min="minReceiveDate || undefined"
              :max="todayDate"
              label="Fecha recepción"
              density="compact"
              hide-details
              style="max-width: 175px;"
            />
            <VBtn
              color="success"
              :loading="isActionLoading"
              @click="receiveTransfer"
            >
              <VIcon start icon="ri-checkbox-circle-line" />
              Confirmar Recepción en Destino
            </VBtn>
          </template>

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
