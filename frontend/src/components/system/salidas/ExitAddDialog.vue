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

const emit = defineEmits(['update:isDialogVisible', 'exitCreated'])

const getTodayLocalDate = () => {
  const now = new Date()
  const year = now.getFullYear()
  const month = String(now.getMonth() + 1).padStart(2, '0')
  const day = String(now.getDate()).padStart(2, '0')
  return `${year}-${month}-${day}`
}

const code = ref('')
const todayDate = ref(getTodayLocalDate())
const exitDate = ref(getTodayLocalDate())
const branchId = ref(null)
const type = ref('VENTA')
const clientName = ref('')
const clientDocument = ref('')
const clientPhone = ref('')
const notes = ref('')

const branchUnits = ref([])
const selectedUnits = ref([])
const serialSearch = ref('')
const quickPickerUnitId = ref(null)
const isLoadingUnits = ref(false)
const isLoadingSubmit = ref(false)
const toast = useMaterializeToast()

// Una unidad en estos estados ya no forma parte del inventario operativo.
const terminalStatuses = ['EN_TRANSITO', 'VENDIDO', 'EN_GARANTIA', 'SIN_SOLUCION', 'USO_INTERNO', 'USADO_POR_GARANTIA']

// Las salidas que entregan un equipo al cliente (venta/reposición) exigen
// unidad disponible y aprobada por calidad. Las bajas y donantes admiten
// cualquier unidad que siga en inventario operativo.
const availableUnits = computed(() => {
  if (['VENTA', 'CAMBIO_GARANTIA'].includes(type.value)) {
    return branchUnits.value.filter(u =>
      ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'].includes(u.status) && u.is_approved,
    )
  }

  return branchUnits.value.filter(u => !terminalStatuses.includes(u.status))
})

const selectedBranch = computed(() =>
  props.branches.find(b => b.id === branchId.value) || null,
)
const activeCurrency = computed(() =>
  String(selectedBranch.value?.currency || 'BOB').toUpperCase(),
)
const currencySymbol = computed(() =>
  activeCurrency.value === 'PEN' ? 'S/' : 'Bs.',
)

// Opciones enriquecidas para buscador inteligente (filtra por serial, modelo o marca y excluye ya agregados)
const selectableUnits = computed(() => {
  const selectedIds = new Set(selectedUnits.value.map(u => u.id))

  return availableUnits.value
    .filter(u => !selectedIds.has(u.id))
    .map(u => {
      const model = u.product?.model_name || 'Sin modelo'
      const brand = u.product?.brand?.name ? ` (${u.product.brand.name})` : ''
      const grade = u.condition_grade ? ` • CAT ${u.condition_grade}` : ''
      const cpu = u.variant?.cpu ? ` • ${u.variant.cpu}` : ''
      const price = u.price ? ` • ${currencySymbol.value} ${Number(u.price).toLocaleString('es-BO')}` : ''

      return {
        ...u,
        search_label: `${u.serial} — ${model}${brand}${grade}${cpu}${price}`,
      }
    })
})

const exitTypes = [
  { value: 'VENTA', title: 'Venta Directa a Cliente' },
  { value: 'BAJA_TECNICA', title: 'Baja Técnica / Siniestro' },
  { value: 'USO_DONANTE', title: 'Desmantelamiento / Para Repuesto' },
  { value: 'CAMBIO_GARANTIA', title: 'Reposición por Garantía' },
  { value: 'USO_INTERNO', title: 'Asignación Uso Interno / TI' },
]

const generateCode = () => {
  const date = new Date()
  const year = date.getFullYear()
  const random = Math.floor(1000 + Math.random() * 9000)
  code.value = `SAL-${year}-${random}`
}

const loadAvailableUnits = async () => {
  if (!branchId.value) {
    branchUnits.value = []
    selectedUnits.value = []
    return
  }

  try {
    isLoadingUnits.value = true
    const res = await $api(`/inventory-units?branch_id=${branchId.value}&per_page=1000`, {
      method: 'GET',
    })
    const rawData = res.data
    branchUnits.value = (rawData && Array.isArray(rawData.data)) ? rawData.data : (Array.isArray(rawData) ? rawData : [])
    selectedUnits.value = []
    quickPickerUnitId.value = null
  } catch (error) {
    console.error('Error cargando unidades:', error)
  } finally {
    isLoadingUnits.value = false
  }
}

watch(branchId, () => {
  loadAvailableUnits()
})

// Si cambia el tipo de salida, quitar unidades que ya no cumplen la regla.
watch(type, () => {
  selectedUnits.value = selectedUnits.value.filter(u =>
    availableUnits.value.some(unit => unit.id === u.id),
  )
})

watch(() => props.isDialogVisible, (val) => {
  if (val) {
    generateCode()
    todayDate.value = getTodayLocalDate()
    exitDate.value = todayDate.value
    if (!branchId.value && props.branches.length > 0) {
      branchId.value = props.branches[0].id
    }
  }
})

const addUnitToExit = match => {
  if (!match) return
  if (!selectedUnits.value.some(u => u.id === match.id)) {
    selectedUnits.value.push({
      id: match.id,
      serial: match.serial,
      model_name: match.product?.model_name,
      condition_grade: match.condition_grade,
      sale_price: match.price || 0,
      warranty_months: match.warranty?.hardware_months || 12,
    })
    toast.showSuccess(`Serial ${match.serial} añadido a la salida`, 'Añadido')
  } else {
    toast.showWarning(`El serial ${match.serial} ya está agregado`, 'Ya agregado')
  }
}

const onSelectUnitFromPicker = unitId => {
  if (!unitId) return
  const match = availableUnits.value.find(u => u.id === unitId)
  if (match) addUnitToExit(match)
  nextTick(() => {
    quickPickerUnitId.value = null
  })
}

const onScanSerial = async () => {
  if (!serialSearch.value) return
  const clean = serialSearch.value.trim().toUpperCase()
  let match = availableUnits.value.find(
    u => u.serial?.toUpperCase() === clean || u.serial_tapa?.toUpperCase() === clean || u.serial_alias?.toUpperCase() === clean,
  )

  if (!match && branchId.value) {
    try {
      const resp = await $api(`/inventory-units?branch_id=${branchId.value}&search=${encodeURIComponent(clean)}&per_page=20`, { method: 'GET' })
      const remoteList = resp.data?.data || []
      const eligible = remoteList.find(u => {
        const matchesSerial = u.serial?.toUpperCase() === clean || u.serial_tapa?.toUpperCase() === clean || u.serial_alias?.toUpperCase() === clean
        if (!matchesSerial) return false
        if (['VENTA', 'CAMBIO_GARANTIA'].includes(type.value))
          return ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'].includes(u.status) && u.is_approved
        return !['EN_TRANSITO', 'VENDIDO', 'EN_GARANTIA', 'SIN_SOLUCION', 'USO_INTERNO', 'USADO_POR_GARANTIA'].includes(u.status)
      })
      if (eligible) match = eligible
    } catch (e) {
      console.error('Error buscando serial remoto:', e)
    }
  }

  if (match) {
    addUnitToExit(match)
    serialSearch.value = ''
  } else {
    toast.showError(`El serial ${clean} no se encuentra disponible en esta sucursal`, 'No disponible')
  }
}

const removeUnit = (index) => {
  selectedUnits.value.splice(index, 1)
}

const totalSaleAmount = computed(() => {
  return selectedUnits.value.reduce((acc, u) => acc + (Number(u.sale_price) || 0), 0)
})

const onFormReset = () => {
  code.value = ''
  todayDate.value = getTodayLocalDate()
  exitDate.value = todayDate.value
  clientName.value = ''
  clientDocument.value = ''
  clientPhone.value = ''
  notes.value = ''
  selectedUnits.value = []
  emit('update:isDialogVisible', false)
}

const storeExit = async () => {
  if (!code.value || !branchId.value || !exitDate.value) {
    toast.showError('Complete los campos obligatorios', 'Validación')
    return
  }

  if (exitDate.value > todayDate.value) {
    toast.showError('La fecha de salida no puede ser futura', 'Validación')
    return
  }

  if (['VENTA', 'CAMBIO_GARANTIA'].includes(type.value) && !clientName.value?.trim()) {
    toast.showError('Ingrese el nombre o razón social del cliente', 'Validación')
    return
  }

  if (selectedUnits.value.length === 0) {
    toast.showError('Agregue al menos un equipo serializado a la salida', 'Validación')
    return
  }

  try {
    isLoadingSubmit.value = true
    const payload = {
      code: code.value.trim().toUpperCase(),
      branch_id: branchId.value,
      type: type.value,
      exit_date: exitDate.value,
      client_name: clientName.value ? clientName.value.trim() : null,
      client_document: clientDocument.value ? clientDocument.value.trim() : null,
      client_phone: clientPhone.value ? clientPhone.value.trim() : null,
      notes: notes.value ? notes.value.trim() : null,
      items: selectedUnits.value.map(u => ({
        inventory_unit_id: u.id,
        sale_price: Number(u.sale_price) || 0,
        warranty_months: Number(u.warranty_months) || 0,
      })),
    }

    const res = await $api('/inventory-exits', {
      method: 'POST',
      body: payload,
      onResponseError({ response }) {
        toast.showError(response._data?.message || 'Error al procesar salida', 'Error')
      },
    })

    toast.showSuccess(`Salida ${payload.code} registrada exitosamente`, 'Éxito')
    emit('exitCreated', res.data)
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
    max-width="900"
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
          icon="ri-logout-box-r-line"
          size="48"
          color="primary"
          class="mb-3"
        />
        <h4 class="text-h4 font-weight-bold mb-2">Registro de Salida Física de Inventario</h4>
        <p class="text-body-1 text-medium-emphasis">
          Descargue equipos por venta, donante de piezas, baja técnica o cobertura de garantía.
        </p>
      </div>

      <VForm @submit.prevent="storeExit">
        <VRow>
          <!-- Código, Fecha y Tipo de Salida -->
          <VCol cols="12" sm="3">
            <VTextField
              v-model="code"
              label="Código de Salida *"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-barcode-line"
            />
          </VCol>

          <VCol cols="12" sm="3">
            <VTextField
              v-model="exitDate"
              type="date"
              :max="todayDate"
              label="Fecha de Salida *"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-calendar-line"
            />
          </VCol>

          <VCol cols="12" sm="3">
            <VSelect
              v-model="branchId"
              :items="branches"
              item-title="name"
              item-value="id"
              label="Sucursal / Almacén de Salida *"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-store-2-line"
            />
          </VCol>

          <VCol cols="12" sm="3">
            <VSelect
              v-model="type"
              :items="exitTypes"
              label="Tipo de Salida *"
              prepend-inner-icon="ri-shape-line"
            />
          </VCol>

          <!-- Datos de Cliente (Visible si es Venta o Garantía) -->
          <template v-if="['VENTA', 'CAMBIO_GARANTIA'].includes(type)">
            <VCol cols="12" sm="5">
              <VTextField
                v-model="clientName"
                label="Nombre / Razón Social del Cliente *"
                :rules="[requiredValidator]"
                placeholder="Ej: Carlos Mendoza"
                prepend-inner-icon="ri-user-line"
              />
            </VCol>

            <VCol cols="12" sm="4">
              <VTextField
                v-model="clientDocument"
                label="CI / NIT"
                placeholder="Ej: 6842145 LP"
                prepend-inner-icon="ri-id-card-line"
              />
            </VCol>

            <VCol cols="12" sm="3">
              <VTextField
                v-model="clientPhone"
                label="Teléfono / WhatsApp"
                placeholder="Ej: 78945612"
                prepend-inner-icon="ri-phone-line"
              />
            </VCol>
          </template>

          <!-- Pistoleo de Seriales -->
          <VCol cols="12">
            <VCard variant="outlined" class="pa-3">
              <div class="d-flex flex-wrap align-center justify-space-between gap-2 mb-2">
                <span class="text-subtitle-2 font-weight-bold d-flex align-center">
                  <VIcon icon="ri-qr-scan-2-line" class="me-1 text-primary" />
                  Pistolear Equipos a Egresar ({{ availableUnits.length }} disponibles en sucursal)
                </span>
                <div v-if="type === 'VENTA'" class="d-flex align-center gap-2">
                  <VChip
                    size="x-small"
                    :color="activeCurrency === 'PEN' ? 'warning' : 'success'"
                    variant="tonal"
                    class="font-weight-bold"
                  >
                    {{ activeCurrency === 'PEN' ? 'Perú (S/)' : 'Bolivia (Bs.)' }}
                  </VChip>
                  <span class="text-subtitle-2 font-weight-bold text-primary">
                    Total Venta: {{ currencySymbol }} {{ totalSaleAmount.toLocaleString('es-BO') }}
                  </span>
                </div>
              </div>

              <VTextField
                v-model="serialSearch"
                placeholder="Pistolee el serial exacto con la lectora y presione Enter..."
                density="compact"
                prepend-inner-icon="ri-barcode-line"
                class="mb-2"
                hide-details
                @keyup.enter="onScanSerial"
              >
                <template #append-inner>
                  <VBtn size="small" variant="text" color="primary" @click="onScanSerial">
                    Añadir
                  </VBtn>
                </template>
              </VTextField>

              <!-- Buscador inteligente por serial parcial, modelo o marca -->
              <VAutocomplete
                v-model="quickPickerUnitId"
                :items="selectableUnits"
                item-title="search_label"
                item-value="id"
                :loading="isLoadingUnits"
                label="Buscar y seleccionar equipo de esta sucursal..."
                placeholder="Escribe parte del serial, modelo (ej. Latitude 7420) o marca..."
                density="compact"
                prepend-inner-icon="ri-search-line"
                clearable
                hide-details
                :menu-props="{ maxHeight: 280 }"
                class="mb-3"
                @update:model-value="onSelectUnitFromPicker"
              />

              <!-- Tabla de Items Agregados -->
              <VTable v-if="selectedUnits.length > 0" density="compact" class="border rounded">
                <thead>
                  <tr>
                    <th>Serial</th>
                    <th>Modelo</th>
                    <th>CAT</th>
                    <th v-if="type === 'VENTA'" style="width: 155px;">Precio ({{ currencySymbol }})</th>
                    <th v-if="type === 'VENTA'" style="width: 130px;">Garantía</th>
                    <th style="width: 50px;"></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(u, idx) in selectedUnits" :key="u.id">
                    <td class="font-weight-bold font-family-monospace text-primary">{{ u.serial }}</td>
                    <td>{{ u.model_name }}</td>
                    <td><VChip size="x-small" color="primary">CAT {{ u.condition_grade }}</VChip></td>
                    <td v-if="type === 'VENTA'">
                      <VTextField
                        v-model.number="u.sale_price"
                        type="number"
                        :prefix="currencySymbol"
                        density="compact"
                        hide-details
                      />
                    </td>
                    <td v-if="type === 'VENTA'">
                      <VTextField
                        v-model.number="u.warranty_months"
                        type="number"
                        density="compact"
                        hide-details
                        suffix="m"
                      />
                    </td>
                    <td>
                      <VBtn icon="ri-delete-bin-line" size="x-small" variant="text" color="error" @click="removeUnit(idx)" />
                    </td>
                  </tr>
                </tbody>
              </VTable>
              <div v-else class="text-caption text-medium-emphasis text-center py-2">
                Pistolee o ingrese los seriales que saldrán del inventario.
              </div>
            </VCard>
          </VCol>

          <!-- Observaciones -->
          <VCol cols="12">
            <VTextarea
              v-model="notes"
              rows="2"
              label="Observaciones y Motivo de Salida"
              placeholder="Detalle o justificación..."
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
              :disabled="isLoadingSubmit || selectedUnits.length === 0"
            >
              <VIcon start icon="ri-check-line" />
              <span class="font-weight-bold">{{ isLoadingSubmit ? 'Procesando...' : 'Confirmar Salida' }}</span>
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
