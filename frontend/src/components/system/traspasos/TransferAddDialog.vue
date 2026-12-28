<script setup>
import { requiredValidator } from '@/utils/validators'

const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  branches: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['update:isDialogVisible', 'transferCreated'])

const getTodayLocalDate = () => {
  const now = new Date()
  const year = now.getFullYear()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

const code = ref('')
const todayDate = ref(getTodayLocalDate())
const shippedDate = ref(getTodayLocalDate())
const fromBranchId = ref(null)
const toBranchId = ref(null)
const dispatchNow = ref(true)
const notes = ref('')

// Unidades disponibles en el almacén origen
const availableUnits = ref([])
const selectedUnitIds = ref([])
const serialSearch = ref('')
const isLoadingUnits = ref(false)
const isLoadingSubmit = ref(false)
const availableBatches = ref([])
const selectedBatchId = ref(null)
const isLoadingBatchUnits = ref(false)
const toast = useMaterializeToast()

const loadBatchesForOrigin = async () => {
  if (!fromBranchId.value) {
    availableBatches.value = []
    selectedBatchId.value = null
    return
  }
  try {
    const res = await $api(`/inventory-batches?branch_id=${fromBranchId.value}&per_page=50`, { method: 'GET' })
    const raw = res?.data
    availableBatches.value = Array.isArray(raw?.data) ? raw.data : (Array.isArray(raw) ? raw : [])
  } catch (error) {
    console.error('Error cargando lotes del origen:', error)
    availableBatches.value = []
  }
}

const loadUnitsFromBatch = async () => {
  if (!fromBranchId.value || !selectedBatchId.value) return
  try {
    isLoadingBatchUnits.value = true
    const res = await $api(`/inventory-units?branch_id=${fromBranchId.value}&batch_id=${selectedBatchId.value}&per_page=500`, {
      method: 'GET',
    })
    const rawData = res.data
    const list = (rawData && Array.isArray(rawData.data)) ? rawData.data : (Array.isArray(rawData) ? rawData : [])
    const eligible = list.filter(u => ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE', 'EN_TESTEO'].includes(u.status))
    let added = 0
    eligible.forEach(u => {
      if (!availableUnits.value.some(a => a.id === u.id)) {
        availableUnits.value.push(u)
      }
      if (!selectedUnitIds.value.includes(u.id)) {
        selectedUnitIds.value.push(u.id)
        added++
      }
    })
    if (added > 0) {
      toast.showSuccess(`Se cargaron ${added} equipo(s) del lote al traspaso`, 'Lote Cargado')
    } else {
      toast.showWarning('No hay equipos nuevos disponibles/en testeo en ese lote para el almacén origen', 'Sin equipos')
    }
  } catch (error) {
    console.error('Error cargando unidades del lote:', error)
    toast.showError('Error al cargar los equipos del lote', 'Error')
  } finally {
    isLoadingBatchUnits.value = false
  }
}

const generateCode = () => {
  const date = new Date()
  const year = date.getFullYear()
  const random = Math.floor(1000 + Math.random() * 9000)
  code.value = `TRASP-${year}-${random}`
}

const loadAvailableUnits = async () => {
  if (!fromBranchId.value) {
    availableUnits.value = []
    selectedUnitIds.value = []
    return
  }

  try {
    isLoadingUnits.value = true
    const res = await $api(`/inventory-units?branch_id=${fromBranchId.value}&per_page=100`, {
      method: 'GET',
    })
    const rawData = res.data
    const all = (rawData && Array.isArray(rawData.data)) ? rawData.data : (Array.isArray(rawData) ? rawData : [])
    // Filtrar unidades habilitadas para traspaso (incluye EN_TESTEO para despachos a testeo en SCZ/CBBA)
    availableUnits.value = all.filter(u => ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE', 'EN_TESTEO'].includes(u.status))
    // Limpiar selecciones no válidas
    selectedUnitIds.value = selectedUnitIds.value.filter(id => availableUnits.value.some(u => u.id === id))
  } catch (error) {
    console.error('Error cargando unidades para traspaso:', error)
  } finally {
    isLoadingUnits.value = false
  }
}

watch(fromBranchId, () => {
  selectedBatchId.value = null
  loadAvailableUnits()
  loadBatchesForOrigin()
})

watch(() => props.isDialogVisible, (val) => {
  if (val) {
    generateCode()
    todayDate.value = getTodayLocalDate()
    shippedDate.value = todayDate.value
    if (!fromBranchId.value && props.branches.length > 0) {
      const depC = props.branches.find(b => b.code === 'DEP-C')
      fromBranchId.value = depC ? depC.id : props.branches[0].id
    }
  }
})

// Pistoleo directo de serial en traspasos (busca en memoria y si no está en los primeros 100, consulta al servidor)
const onScanSerial = async () => {
  if (!serialSearch.value || !fromBranchId.value) return
  const clean = serialSearch.value.trim().toUpperCase()
  let match = availableUnits.value.find(
    u => u.serial?.toUpperCase() === clean || u.serial_tapa?.toUpperCase() === clean || u.serial_alias?.toUpperCase() === clean,
  )

  if (!match) {
    try {
      const res = await $api(`/inventory-units?branch_id=${fromBranchId.value}&search=${encodeURIComponent(clean)}&per_page=15`, {
        method: 'GET',
      })
      const rawData = res.data
      const foundList = (rawData && Array.isArray(rawData.data)) ? rawData.data : (Array.isArray(rawData) ? rawData : [])
      match = foundList.find(
        u => ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE', 'EN_TESTEO'].includes(u.status)
          && (u.serial?.toUpperCase() === clean || u.serial_tapa?.toUpperCase() === clean || u.serial_alias?.toUpperCase() === clean),
      )
      if (match && !availableUnits.value.some(u => u.id === match.id)) {
        availableUnits.value.unshift(match)
      }
    } catch (error) {
      console.error('Error buscando serial remoto para traspaso:', error)
    }
  }

  if (match) {
    if (!selectedUnitIds.value.includes(match.id)) {
      selectedUnitIds.value.push(match.id)
      const tag = match.status === 'EN_TESTEO' ? ' (EN TESTEO)' : ''
      toast.showSuccess(`Serial ${match.serial}${tag} añadido al traspaso`, 'Añadido')
    } else {
      toast.showWarning(`El serial ${match.serial} ya está seleccionado`, 'Ya agregado')
    }
    serialSearch.value = ''
  } else {
    toast.showError(`El serial ${clean} no se encuentra disponible ni en testeo en el almacén origen`, 'No disponible')
  }
}

const onFormReset = () => {
  code.value = ''
  todayDate.value = getTodayLocalDate()
  shippedDate.value = todayDate.value
  fromBranchId.value = null
  toBranchId.value = null
  selectedUnitIds.value = []
  notes.value = ''
  emit('update:isDialogVisible', false)
}

const storeTransfer = async () => {
  if (!code.value || !fromBranchId.value || !toBranchId.value) {
    toast.showError('Complete los campos obligatorios del traspaso', 'Validación')
    return
  }

  if (fromBranchId.value === toBranchId.value) {
    toast.showError('El almacén origen y destino no pueden ser el mismo', 'Validación')
    return
  }

  if (dispatchNow.value && shippedDate.value && shippedDate.value > todayDate.value) {
    toast.showError('La fecha de despacho no puede ser futura', 'Validación')
    return
  }

  if (selectedUnitIds.value.length === 0) {
    toast.showError('Seleccione al menos una unidad física para traspasar', 'Validación')
    return
  }

  try {
    isLoadingSubmit.value = true
    const payload = {
      code: code.value.trim().toUpperCase(),
      from_branch_id: fromBranchId.value,
      to_branch_id: toBranchId.value,
      unit_ids: selectedUnitIds.value,
      dispatch_now: dispatchNow.value,
      shipped_at: dispatchNow.value ? shippedDate.value : null,
      notes: notes.value ? notes.value.trim() : null,
    }

    const res = await $api('/transfers', {
      method: 'POST',
      body: payload,
      onResponseError({ response }) {
        toast.showError(response._data?.message || 'Error al crear traspaso', 'Error')
      },
    })

    toast.showSuccess(`Traspaso ${payload.code} registrado exitosamente`, 'Éxito')
    emit('transferCreated', res.data)
    onFormReset()
  } catch (error) {
    console.error(error)
  } finally {
    isLoadingSubmit.value = false
  }
}
</script>

<template>
  <VDialog
    :model-value="isDialogVisible"
    max-width="850"
    :fullscreen="$vuetify.display.xs"
    scrollable
    persistent
    @update:model-value="val => emit('update:isDialogVisible', val)"
  >
    <DialogCloseBtn
      v-if="!$vuetify.display.xs"
      variant="text"
      size="default"
      @click="onFormReset"
    />

    <VCard class="pa-sm-11 pa-4">
      <div v-if="$vuetify.display.xs" class="d-flex justify-end mb-2">
        <VBtn icon="ri-close-line" variant="text" size="small" @click="onFormReset" />
      </div>
      <div class="text-center mb-6">
        <VIcon
          icon="ri-truck-line"
          size="48"
          color="primary"
          class="mb-3"
        />
        <h4 class="text-h4 font-weight-bold mb-2">Nuevo Traspaso entre Almacenes / Tiendas</h4>
        <p class="text-body-1 text-medium-emphasis">
          Despache equipos físicos serializados entre depósitos centrales y tiendas comerciales.
        </p>
      </div>

      <VForm @submit.prevent="storeTransfer">
        <VRow>
          <!-- Código de Traspaso -->
          <VCol cols="12" sm="3">
            <VTextField
              v-model="code"
              label="Código de Traspaso *"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-barcode-line"
            />
          </VCol>

          <!-- Fecha de Despacho -->
          <VCol cols="12" sm="3">
            <VTextField
              v-model="shippedDate"
              type="date"
              :max="todayDate"
              :disabled="!dispatchNow"
              label="Fecha de Despacho *"
              :rules="dispatchNow ? [requiredValidator] : []"
              prepend-inner-icon="ri-calendar-line"
            />
          </VCol>

          <!-- Almacén Origen -->
          <VCol cols="12" sm="3">
            <VSelect
              v-model="fromBranchId"
              :items="branches"
              item-title="name"
              item-value="id"
              label="Almacén Origen *"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-building-line"
            />
          </VCol>

          <!-- Almacén Destino -->
          <VCol cols="12" sm="3">
            <VSelect
              v-model="toBranchId"
              :items="branches"
              item-title="name"
              item-value="id"
              label="Sucursal Destino *"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-store-2-line"
            />
          </VCol>

          <!-- Escaneo Rápido de Serial para añadir al traspaso -->
          <VCol cols="12">
            <VCard variant="outlined" class="pa-3">
              <div class="d-flex flex-wrap align-center justify-space-between gap-2 mb-2">
                <span class="text-subtitle-2 font-weight-bold d-flex align-center">
                  <VIcon icon="ri-qr-scan-2-line" class="me-1 text-primary" />
                  Pistolear, Cargar Lote o Seleccionar ({{ availableUnits.length }} en origen)
                </span>
                <VChip size="small" color="primary">
                  {{ selectedUnitIds.length }} seleccionados
                </VChip>
              </div>

              <!-- Carga masiva desde Lote (1 clic) -->
              <div v-if="availableBatches.length > 0" class="d-flex flex-wrap align-center gap-2 mb-3">
                <VSelect
                  v-model="selectedBatchId"
                  :items="availableBatches"
                  :item-title="b => `${b.code}${b.supplier ? ' — ' + b.supplier : ''} (${b.units_count ?? b.received_quantity ?? 0} u.)`"
                  item-value="id"
                  label="Cargar desde Lote (1 clic)"
                  density="compact"
                  clearable
                  hide-details
                  prepend-inner-icon="ri-inbox-archive-line"
                  class="flex-grow-1"
                  style="min-width: 220px;"
                />
                <VBtn
                  color="info"
                  variant="tonal"
                  prepend-icon="ri-download-line"
                  :loading="isLoadingBatchUnits"
                  :disabled="!selectedBatchId"
                  @click="loadUnitsFromBatch"
                >
                  Cargar Lote
                </VBtn>
              </div>

              <VTextField
                v-model="serialSearch"
                placeholder="Pistolee el serial con la lectora y presione Enter para añadir..."
                density="compact"
                prepend-inner-icon="ri-barcode-line"
                class="mb-3"
                @keyup.enter="onScanSerial"
              >
                <template #append-inner>
                  <VBtn size="small" variant="text" color="primary" @click="onScanSerial">
                    Añadir
                  </VBtn>
                </template>
              </VTextField>

              <!-- Lista con Selección Múltiple -->
              <VAutocomplete
                v-model="selectedUnitIds"
                :items="availableUnits"
                item-title="serial"
                item-value="id"
                multiple
                chips
                closable-chips
                label="Equipos Seleccionados para el Traspaso *"
                placeholder="Seleccione de la lista o pistolee arriba..."
                :loading="isLoadingUnits"
              >
                <template #item="{ props: itemProps, item }">
                  <VListItem v-bind="itemProps" :subtitle="`${item.raw.product?.model_name || ''} • CAT ${item.raw.condition_grade} • ${item.raw.variant?.cpu || 'Sin testear'}`">
                    <template #title>
                      <div class="d-flex align-center gap-2">
                        <span class="font-weight-bold font-family-monospace text-primary">{{ item.raw.serial }}</span>
                        <VChip
                          v-if="item.raw.status === 'EN_TESTEO'"
                          size="x-small"
                          color="warning"
                          variant="tonal"
                        >
                          EN TESTEO
                        </VChip>
                      </div>
                    </template>
                  </VListItem>
                </template>
              </VAutocomplete>
            </VCard>
          </VCol>

          <!-- Despachar ahora -->
          <VCol cols="12">
            <VSwitch
              v-model="dispatchNow"
              label="Despachar inmediatamente en tránsito (Unidades cambian a EN_TRANSITO)"
              color="primary"
              inset
            />
          </VCol>

          <!-- Observaciones -->
          <VCol cols="12">
            <VTextarea
              v-model="notes"
              rows="2"
              label="Observaciones del Despacho"
              placeholder="Nombre del chofer, placas del vehículo o instrucciones especiales de recepción..."
              prepend-inner-icon="ri-file-text-line"
            />
          </VCol>

          <!-- Botones de Acción -->
          <VCol cols="12" class="d-flex flex-wrap justify-center gap-4 mt-4">
            <VBtn
              type="submit"
              color="success"
              class="px-8"
              :loading="isLoadingSubmit"
              :disabled="isLoadingSubmit || selectedUnitIds.length === 0"
            >
              <VIcon start icon="ri-truck-fill" />
              <span class="font-weight-bold">{{ isLoadingSubmit ? 'Procesando...' : 'Crear y Despachar Traspaso' }}</span>
            </VBtn>

            <VBtn
              color="secondary"
              class="px-8"
              :disabled="isLoadingSubmit"
              @click="onFormReset"
            >
              <VIcon start icon="ri-arrow-left-line" />
              <span class="font-weight-bold">Cancelar</span>
            </VBtn>
          </VCol>
        </VRow>
      </VForm>
    </VCard>
  </VDialog>
</template>
