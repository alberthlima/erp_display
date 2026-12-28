<script setup>
const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  exitId: {
    type: Number,
    default: null,
  },
})

const emit = defineEmits(['update:isDialogVisible'])

const toast = useMaterializeToast()
const exitData = ref(null)
const isLoading = ref(false)

const getTypeBadge = (tp) => {
  switch (tp) {
    case 'VENTA': return { text: 'Venta Directa', color: 'success', icon: 'ri-shopping-cart-2-line' }
    case 'BAJA_TECNICA': return { text: 'Baja Técnica', color: 'error', icon: 'ri-close-circle-line' }
    case 'USO_DONANTE': return { text: 'Para Repuesto', color: 'pink', icon: 'ri-cpu-line' }
    case 'CAMBIO_GARANTIA': return { text: 'Garantía', color: 'info', icon: 'ri-shield-user-line' }
    case 'USO_INTERNO': return { text: 'Uso Interno / TI', color: 'teal', icon: 'ri-user-settings-line' }
    default: return { text: tp || '—', color: 'secondary', icon: 'ri-information-line' }
  }
}

const getStatusColor = (st) => {
  switch (st) {
    case 'COMPLETADO': return 'success'
    case 'DEVOLUCION_PARCIAL': return 'warning'
    case 'DEVUELTO': return 'info'
    default: return 'error'
  }
}

const getGradeColor = (grade) => {
  switch (grade) {
    case 'A': return 'success'
    case 'B': return 'info'
    case 'C+': return 'amber-darken-2'
    case 'C': return 'warning'
    case 'D': return 'secondary'
    default: return 'primary'
  }
}

const formatDateOnly = (dateStr, fallbackIso) => {
  if (typeof dateStr === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(dateStr)) {
    const [year, month, day] = dateStr.split('-')
    return `${day}/${month}/${year}`
  }
  return fallbackIso ? new Date(fallbackIso).toLocaleDateString('es-BO') : '—'
}

const formatDateTime = (val) => {
  if (!val) return '—'
  return new Date(val).toLocaleString('es-BO', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

const formatMoney = (amount, currency) => {
  const numeric = Number(amount || 0)
  if (currency === 'PEN') {
    return `S/ ${numeric.toLocaleString('es-PE')}`
  }
  return `Bs. ${numeric.toLocaleString('es-BO')}`
}

const formatHardware = (variant) => {
  if (!variant) return '—'
  const storage = [variant.storage_capacity, variant.storage_type].filter(Boolean).join(' ')
  const parts = [
    variant.cpu,
    variant.ram_gb ? `${variant.ram_gb}GB` : null,
    storage || null,
    variant.gpu,
  ].filter(Boolean)

  return parts.length ? parts.join(' • ') : '—'
}

const getUserFullName = (user) => {
  const fullName = [user?.name, user?.surname].filter(Boolean).join(' ').trim()
  return fullName || 'Administración'
}

const copySerial = (serial) => {
  if (!serial) return
  navigator.clipboard.writeText(serial)
  toast.showSuccess(`Serial ${serial} copiado`, 'Portapapeles')
}

const loadExit = async () => {
  if (!props.exitId) return
  try {
    isLoading.value = true
    exitData.value = null
    const res = await $api(`/inventory-exits/${props.exitId}`, { method: 'GET' })
    exitData.value = res.data
  } catch (error) {
    console.error('Error cargando detalle de salida:', error)
    toast.showError(
      error?.data?.message || 'No se pudo cargar el detalle de la salida',
      'Error',
    )
  } finally {
    isLoading.value = false
  }
}

watch(() => props.exitId, (val) => {
  if (val && props.isDialogVisible) {
    loadExit()
  }
})

watch(() => props.isDialogVisible, (val) => {
  if (val && props.exitId) {
    loadExit()
  }
})
</script>

<template>
  <VDialog
    :model-value="isDialogVisible"
    max-width="900"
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
      <div class="text-body-2 text-medium-emphasis">Cargando detalle de la salida...</div>
    </VCard>

    <VCard v-else-if="exitData" class="pa-sm-8 pa-4">
      <div v-if="$vuetify.display.xs" class="d-flex justify-end mb-2">
        <VBtn icon="ri-close-line" variant="text" size="small" @click="emit('update:isDialogVisible', false)" />
      </div>

      <!-- Encabezado -->
      <div class="text-center mb-6">
        <VIcon
          icon="ri-logout-box-r-line"
          size="48"
          color="primary"
          class="mb-3"
        />
        <h4 class="text-h4 font-weight-bold mb-2">
          Salida {{ exitData.code }}
        </h4>

        <div class="d-flex flex-wrap justify-center gap-2">
          <VChip
            :color="getTypeBadge(exitData.type).color"
            size="small"
            variant="tonal"
            class="font-weight-bold"
          >
            <VIcon start :icon="getTypeBadge(exitData.type).icon" size="14" />
            {{ getTypeBadge(exitData.type).text }}
          </VChip>

          <VChip
            :color="getStatusColor(exitData.status)"
            size="small"
            class="font-weight-bold"
          >
            {{ exitData.status === 'DEVOLUCION_PARCIAL' ? 'DEV. PARCIAL' : exitData.status }}
          </VChip>
        </div>
      </div>

      <VDivider class="mb-4" />

      <!-- Metadatos de la Salida -->
      <VRow dense class="mb-4">
        <VCol cols="12" sm="6" md="4" class="mb-2">
          <div class="text-caption text-medium-emphasis">Sucursal / Almacén</div>
          <div class="text-body-2 font-weight-bold">
            {{ exitData.branch?.name || '—' }}
            <span v-if="exitData.branch?.code" class="text-caption text-medium-emphasis font-weight-regular">
              ({{ exitData.branch.code }})
            </span>
          </div>
        </VCol>

        <VCol cols="12" sm="6" md="4" class="mb-2">
          <div class="text-caption text-medium-emphasis">Fecha de Salida</div>
          <div class="text-body-2 font-weight-bold">
            {{ formatDateOnly(exitData.exit_date, exitData.created_at) }}
          </div>
          <div class="text-caption text-medium-emphasis">
            Registrado: {{ formatDateTime(exitData.created_at) }}
          </div>
        </VCol>

        <VCol cols="12" sm="6" md="4" class="mb-2">
          <div class="text-caption text-medium-emphasis">Registrado por</div>
          <div class="text-body-2 font-weight-bold">
            {{ getUserFullName(exitData.user) }}
          </div>
        </VCol>

        <VCol cols="12" sm="6" md="8" class="mb-2">
          <div class="text-caption text-medium-emphasis">Cliente / Destino</div>
          <div class="text-body-2 font-weight-bold">
            {{ exitData.client_name || 'N/A (Baja / Taller)' }}
          </div>
          <div
            v-if="exitData.client_document || exitData.client_phone"
            class="text-caption text-medium-emphasis d-flex flex-wrap gap-3"
          >
            <span v-if="exitData.client_document">CI/NIT: {{ exitData.client_document }}</span>
            <span v-if="exitData.client_phone">Tel: {{ exitData.client_phone }}</span>
          </div>
        </VCol>

        <VCol cols="12" sm="6" md="4" class="mb-2">
          <div class="text-caption text-medium-emphasis">Monto Total</div>
          <div class="text-h6 font-weight-bold text-primary">
            {{ formatMoney(exitData.total_amount, exitData.branch?.currency) }}
          </div>
        </VCol>

        <VCol v-if="exitData.notes" cols="12" class="mt-1">
          <div class="text-caption text-medium-emphasis mb-1">Observaciones</div>
          <div class="text-body-2 pa-3 rounded border">
            {{ exitData.notes }}
          </div>
        </VCol>
      </VRow>

      <!-- Lista de Equipos en esta Salida -->
      <div class="text-subtitle-2 font-weight-bold mb-2">
        Equipos en esta Salida ({{ exitData.items?.length || 0 }} unidades)
      </div>

      <div style="overflow-x: auto;" class="mb-6">
        <VTable density="compact" class="border rounded text-no-wrap">
          <thead>
            <tr>
              <th>Serial / S/N</th>
              <th>Equipo / Modelo</th>
              <th>Hardware</th>
              <th class="text-center">CAT</th>
              <th>Garantía</th>
              <th class="text-end">Precio</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in (exitData.items || [])" :key="item.id">
              <td>
                <div class="d-flex align-center gap-1">
                  <span class="font-weight-bold font-family-monospace text-primary">
                    {{ item.inventory_unit?.serial || '—' }}
                  </span>
                  <VBtn
                    v-if="item.inventory_unit?.serial"
                    icon="ri-file-copy-line"
                    size="x-small"
                    variant="text"
                    color="secondary"
                    title="Copiar serial"
                    @click="copySerial(item.inventory_unit.serial)"
                  />
                </div>
                <div
                  v-if="item.inventory_unit?.serial_tapa && item.inventory_unit.serial_tapa !== item.inventory_unit.serial"
                  class="text-caption text-medium-emphasis"
                >
                  Tapa: {{ item.inventory_unit.serial_tapa }}
                </div>
              </td>

              <td>
                <div class="font-weight-medium">
                  {{ [item.inventory_unit?.product?.brand?.name, item.inventory_unit?.product?.model_name].filter(Boolean).join(' ') || 'Sin Modelo' }}
                </div>
                <div v-if="item.notes" class="text-caption text-medium-emphasis text-wrap">
                  {{ item.notes }}
                </div>
              </td>

              <td class="text-caption">
                {{ formatHardware(item.inventory_unit?.variant) }}
              </td>

              <td class="text-center">
                <VChip
                  size="x-small"
                  :color="getGradeColor(item.inventory_unit?.condition_grade)"
                  class="font-weight-bold"
                >
                  CAT {{ item.inventory_unit?.condition_grade || '—' }}
                </VChip>
              </td>

              <td class="text-caption">
                {{ item.warranty_months > 0 ? `${item.warranty_months} meses` : 'Sin garantía' }}
              </td>

              <td class="text-end font-weight-bold text-primary">
                {{ formatMoney(item.sale_price, exitData.branch?.currency) }}
              </td>
            </tr>
            <tr v-if="!exitData.items?.length">
              <td colspan="6" class="text-center text-caption text-medium-emphasis py-4">
                No hay equipos registrados en esta salida.
              </td>
            </tr>
          </tbody>
        </VTable>
      </div>

      <!-- Pie -->
      <div class="d-flex justify-end">
        <VBtn
          color="secondary"
          variant="outlined"
          @click="emit('update:isDialogVisible', false)"
        >
          Cerrar
        </VBtn>
      </div>
    </VCard>

    <VCard v-else class="pa-8 text-center">
      <div class="text-body-2 text-medium-emphasis mb-4">
        No se encontró información para esta salida.
      </div>
      <VBtn color="secondary" variant="outlined" @click="emit('update:isDialogVisible', false)">
        Cerrar
      </VBtn>
    </VCard>
  </VDialog>
</template>
