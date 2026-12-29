<script setup>
const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  batchId: {
    type: Number,
    default: null,
  },
})

const emit = defineEmits(['update:isDialogVisible', 'openAddSerials', 'updated'])

const toast = useMaterializeToast()
const isLoading = ref(false)
const isFinalizing = ref(false)
const isExportingExcel = ref(false)
const batchDetail = ref(null)
const reconciliation = ref(null)
const showDiscrepancies = ref(false)
const serialSearch = ref('')

const unitStatusColor = status => {
  switch (status) {
    case 'DISPONIBLE': return 'success'
    case 'DISPONIBLE_CON_DETALLE': return 'warning'
    case 'EN_TESTEO': return 'info'
    case 'EN_REPARACION': return 'deep-purple'
    case 'FALLA_SISTEMA': return 'cyan'
    case 'EN_TRANSITO': return 'primary'
    case 'VENDIDO': return 'secondary'
    case 'SIN_SOLUCION': return 'error'
    default: return 'secondary'
  }
}

const batchStatusBadge = status => {
  switch (status) {
    case 'RECIBIDO': return { text: 'Recibido', color: 'info' }
    case 'EN_TESTEO': return { text: 'En Testeo', color: 'warning' }
    case 'FINALIZADO': return { text: 'Finalizado', color: 'success' }
    case 'BORRADOR': return { text: 'Borrador', color: 'secondary' }
    default: return { text: status || '-', color: 'secondary' }
  }
}

const filteredUnits = computed(() => {
  const units = batchDetail.value?.units || []
  if (!serialSearch.value.trim()) return units
  const q = serialSearch.value.trim().toLowerCase()
  return units.filter(u =>
    u.serial?.toLowerCase().includes(q)
    || u.product?.model_name?.toLowerCase().includes(q)
    || u.product?.brand?.name?.toLowerCase().includes(q)
    || u.status?.toLowerCase().includes(q),
  )
})

const loadDetail = async () => {
  if (!props.batchId) return
  try {
    isLoading.value = true
    const res = await $api(`/inventory-batches/${props.batchId}`, { method: 'GET' })
    batchDetail.value = res?.data || null
    reconciliation.value = res?.reconciliation || null
  } catch (error) {
    console.error('Error cargando detalle del lote:', error)
    toast.showError(error?._data?.message || 'No se pudo cargar el detalle del lote', 'Error')
  } finally {
    isLoading.value = false
  }
}

watch(
  [() => props.isDialogVisible, () => props.batchId],
  ([visible, id]) => {
    if (visible && id) {
      serialSearch.value = ''
      loadDetail()
    }
  },
  { immediate: true },
)

const finalizeBatch = async () => {
  if (!batchDetail.value) return
  try {
    isFinalizing.value = true
    await $api(`/inventory-batches/${batchDetail.value.id}`, {
      method: 'PUT',
      body: { status: 'FINALIZADO' },
    })
    toast.showSuccess(`Lote ${batchDetail.value.code} marcado como Finalizado`, 'Lote Cerrado')
    await loadDetail()
    emit('updated')
  } catch (error) {
    console.error(error)
    toast.showError(error?._data?.message || 'No se pudo finalizar el lote', 'Error')
  } finally {
    isFinalizing.value = false
  }
}

const exportBatchExcel = async () => {
  if (!batchDetail.value) return
  try {
    isExportingExcel.value = true
    const blob = await $api(`/inventory-batches/${batchDetail.value.id}/export-excel`, {
      method: 'GET',
      responseType: 'blob',
    })
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = `lote_${batchDetail.value.code}_${new Date().toISOString().slice(0, 10)}.xlsx`
    document.body.appendChild(link)
    link.click()
    link.remove()
    URL.revokeObjectURL(url)
    toast.showSuccess(`Excel del lote ${batchDetail.value.code} descargado`, 'Reportes')
  } catch (error) {
    console.error('Error exportando lote a Excel:', error)
    toast.showError(
      error?.data?.message || error?._data?.message || 'No se pudo exportar el detalle del lote a Excel',
      'Error',
    )
  } finally {
    isExportingExcel.value = false
  }
}

const close = () => {
  emit('update:isDialogVisible', false)
}
</script>

<template>
  <VDialog
    :model-value="isDialogVisible"
    max-width="960"
    :fullscreen="$vuetify.display.xs"
    scrollable
    @update:model-value="val => { if (!val) close() }"
  >
    <VCard class="pa-sm-8 pa-4">
      <DialogCloseBtn v-if="!$vuetify.display.xs" variant="text" size="default" @click="close" />
      <div v-if="$vuetify.display.xs" class="d-flex justify-end mb-2">
        <VBtn icon="ri-close-line" variant="text" size="small" @click="close" />
      </div>

      <div v-if="isLoading" class="text-center py-10">
        <VProgressCircular indeterminate color="primary" />
        <p class="text-caption mt-2">Cargando detalle del lote...</p>
      </div>

      <template v-else-if="batchDetail">
        <!-- Encabezado -->
        <div class="d-flex flex-wrap align-center justify-space-between gap-3 mb-4 pe-sm-10">
          <div class="d-flex align-center gap-3">
            <VAvatar size="48" color="primary" variant="tonal" rounded>
              <VIcon icon="ri-inbox-archive-line" size="26" />
            </VAvatar>
            <div>
              <div class="d-flex align-center gap-2 flex-wrap">
                <h4 class="text-h5 font-weight-bold mb-0 font-family-monospace">
                  {{ batchDetail.code }}
                </h4>
                <VChip
                  size="small"
                  :color="batchStatusBadge(batchDetail.status).color"
                  variant="tonal"
                  class="font-weight-bold"
                >
                  {{ batchStatusBadge(batchDetail.status).text }}
                </VChip>
              </div>
              <p class="text-body-2 text-medium-emphasis mb-0">
                {{ batchDetail.supplier || 'Sin referencia de manifiesto' }} &bull;
                Almacén: <strong>{{ batchDetail.branch?.name }}</strong>
              </p>
            </div>
          </div>

          <div class="d-flex gap-2 flex-wrap">
            <VBtn
              v-if="batchDetail.status !== 'FINALIZADO'"
              size="small"
              color="primary"
              variant="tonal"
              prepend-icon="ri-barcode-box-line"
              @click="emit('openAddSerials', batchDetail); close()"
            >
              Cargar Seriales
            </VBtn>
            <VBtn
              v-if="batchDetail.status !== 'FINALIZADO'"
              size="small"
              color="success"
              variant="flat"
              prepend-icon="ri-checkbox-circle-line"
              :loading="isFinalizing"
              @click="finalizeBatch"
            >
              Finalizar Lote
            </VBtn>
          </div>
        </div>

        <!-- Resumen KPI + Conciliación del Lote -->
        <VRow dense class="mb-4">
          <VCol cols="6" sm="2">
            <VCard variant="tonal" color="primary" class="pa-2 text-center">
              <div class="text-caption">Esperados</div>
              <div class="text-h6 font-weight-bold">{{ reconciliation?.expected ?? batchDetail.expected_quantity ?? batchDetail.units?.length ?? 0 }}</div>
            </VCard>
          </VCol>
          <VCol cols="6" sm="2">
            <VCard variant="tonal" color="success" class="pa-2 text-center">
              <div class="text-caption">Testeados</div>
              <div class="text-h6 font-weight-bold">{{ reconciliation?.tested_ok ?? 0 }}</div>
            </VCard>
          </VCol>
          <VCol cols="6" sm="2">
            <VCard variant="tonal" color="warning" class="pa-2 text-center">
              <div class="text-caption">Pendientes</div>
              <div class="text-h6 font-weight-bold">
                {{ reconciliation?.pending_testing ?? (batchDetail.units || []).filter(u => u.status === 'EN_TESTEO').length }}
              </div>
            </VCard>
          </VCol>
          <VCol cols="6" sm="3">
            <VCard
              variant="tonal"
              :color="(reconciliation?.model_corrections_count || 0) > 0 ? 'info' : 'secondary'"
              class="pa-2 text-center cursor-pointer"
              @click="showDiscrepancies = !showDiscrepancies"
            >
              <div class="text-caption">Modelos Corregidos</div>
              <div class="text-h6 font-weight-bold">{{ reconciliation?.model_corrections_count ?? 0 }}</div>
            </VCard>
          </VCol>
          <VCol cols="12" sm="3">
            <VCard
              variant="tonal"
              :color="(reconciliation?.serial_corrections_count || 0) > 0 ? 'error' : 'secondary'"
              class="pa-2 text-center cursor-pointer"
              @click="showDiscrepancies = !showDiscrepancies"
            >
              <div class="text-caption">Seriales Corregidos</div>
              <div class="text-h6 font-weight-bold">{{ reconciliation?.serial_corrections_count ?? 0 }}</div>
            </VCard>
          </VCol>
        </VRow>

        <!-- Panel de Discrepancias de Conciliación -->
        <VCard
          v-if="reconciliation && (reconciliation.model_corrections_count > 0 || reconciliation.serial_corrections_count > 0)"
          variant="outlined"
          color="warning"
          class="mb-4 pa-3"
        >
          <div class="d-flex flex-wrap align-center justify-space-between gap-2">
            <div class="text-subtitle-2 font-weight-bold d-flex align-center">
              <VIcon icon="ri-error-warning-line" class="me-1 text-warning" />
              Discrepancias detectadas en testeo ({{ reconciliation.model_corrections_count + reconciliation.serial_corrections_count }})
            </div>
            <VBtn size="x-small" variant="tonal" color="warning" @click="showDiscrepancies = !showDiscrepancies">
              {{ showDiscrepancies ? 'Ocultar' : 'Ver Detalle' }}
            </VBtn>
          </div>
          <VExpandTransition>
            <div v-if="showDiscrepancies" class="mt-2">
              <VTable density="compact" class="text-caption">
                <thead>
                  <tr>
                    <th>Tipo</th>
                    <th>Serial Actual</th>
                    <th>Detalle</th>
                    <th>Tester</th>
                    <th>Fecha</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(d, idx) in reconciliation.serial_corrections" :key="'s-' + idx">
                    <td><VChip size="x-small" color="error" variant="tonal">Serial</VChip></td>
                    <td class="font-weight-bold">{{ d.serial }}</td>
                    <td>{{ d.notes }}</td>
                    <td>{{ d.user }}</td>
                    <td>{{ d.created_at }}</td>
                  </tr>
                  <tr v-for="(d, idx) in reconciliation.model_corrections" :key="'m-' + idx">
                    <td><VChip size="x-small" color="info" variant="tonal">Modelo</VChip></td>
                    <td class="font-weight-bold">{{ d.serial }}</td>
                    <td>{{ d.notes }}</td>
                    <td>{{ d.user }}</td>
                    <td>{{ d.created_at }}</td>
                  </tr>
                </tbody>
              </VTable>
            </div>
          </VExpandTransition>
        </VCard>

        <VAlert
          v-if="batchDetail.notes"
          variant="tonal"
          color="secondary"
          density="compact"
          icon="ri-file-text-line"
          class="mb-4"
        >
          {{ batchDetail.notes }}
        </VAlert>

        <!-- Lista de Seriales -->
        <div class="d-flex flex-wrap align-center justify-space-between gap-2 mb-2">
          <span class="text-subtitle-2 font-weight-bold">
            Unidades Físicas en este Lote ({{ filteredUnits.length }})
          </span>
          <VTextField
            v-model="serialSearch"
            placeholder="Filtrar por serial o modelo..."
            density="compact"
            prepend-inner-icon="ri-search-line"
            clearable
            hide-details
            style="max-width: 280px;"
          />
        </div>

        <VCard variant="outlined">
          <VTable density="compact" height="340px" fixed-header class="text-no-wrap">
            <thead>
              <tr>
                <th>SERIAL</th>
                <th>MODELO / MARCA</th>
                <th>VARIANTE HARDWARE</th>
                <th class="text-center">CAT</th>
                <th class="text-center">ESTADO</th>
                <th>REFERENCIA EXCEL / NOTAS</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="u in filteredUnits" :key="u.id">
                <td class="font-weight-bold font-family-monospace text-primary">
                  {{ u.serial }}
                </td>
                <td>
                  <div class="font-weight-medium">{{ u.product?.model_name || '-' }}</div>
                  <div class="text-caption text-medium-emphasis">{{ u.product?.brand?.name || '' }}</div>
                </td>
                <td>
                  <span v-if="u.variant" class="text-caption">
                    {{ [u.variant.cpu, u.variant.ram_gb ? `${u.variant.ram_gb}GB` : null, u.variant.storage_capacity].filter(Boolean).join(' / ') || u.variant.sku }}
                  </span>
                  <span v-else class="text-caption text-disabled">Pendiente de testeo</span>
                </td>
                <td class="text-center">
                  <VChip size="x-small" variant="tonal" color="primary">
                    CAT {{ u.condition_grade || '-' }}
                  </VChip>
                </td>
                <td class="text-center">
                  <VChip size="x-small" variant="tonal" :color="unitStatusColor(u.status)">
                    {{ u.status }}
                  </VChip>
                </td>
                <td class="text-caption text-medium-emphasis" style="max-width: 240px;">
                  <span class="d-block text-truncate" :title="u.details || ''">{{ u.details || '-' }}</span>
                </td>
              </tr>

              <tr v-if="filteredUnits.length === 0">
                <td colspan="6" class="text-center py-6 text-medium-emphasis">
                  No hay seriales registrados en este lote aún.
                </td>
              </tr>
            </tbody>
          </VTable>
        </VCard>

        <div class="d-flex flex-wrap justify-space-between align-center gap-2 mt-4">
          <VBtn
            color="success"
            variant="tonal"
            prepend-icon="ri-file-excel-2-line"
            :loading="isExportingExcel"
            @click="exportBatchExcel"
          >
            Descargar Excel
          </VBtn>

          <VBtn color="secondary" variant="outlined" @click="close">
            Cerrar
          </VBtn>
        </div>
      </template>
    </VCard>
  </VDialog>
</template>
