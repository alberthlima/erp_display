<script setup>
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

const emit = defineEmits(['update:isDialogVisible', 'returnCreated'])

const toast = useMaterializeToast()

const getTodayLocalDate = () => {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

const formatDateOnly = dateStr => {
  if (typeof dateStr === 'string' && /^\d{4}-\d{2}-\d{2}/.test(dateStr)) {
    const [y, m, d] = dateStr.slice(0, 10).split('-')
    return `${d}/${m}/${y}`
  }
  return '—'
}

const refundMethods = [
  { value: 'EFECTIVO', title: 'Efectivo' },
  { value: 'QR', title: 'QR' },
  { value: 'TRANSFERENCIA', title: 'Transferencia' },
  { value: 'NOTA_CREDITO', title: 'Nota de Crédito / Cambio' },
  { value: 'SIN_REEMBOLSO', title: 'Sin Reembolso Económico' },
]

const reentryStatusOptions = [
  { value: 'EN_TESTEO', title: 'En Testeo / Revisión Técnica (Recomendado)' },
  { value: 'DISPONIBLE', title: 'Listo / Disponible en Tienda' },
  { value: 'DISPONIBLE_CON_DETALLE', title: 'Con Detalle Estético' },
  { value: 'EN_REPARACION', title: 'No Enciende / Diagnóstico Taller' },
  { value: 'FALLA_SISTEMA', title: 'Falla de Sistema / Reinstalar SO' },
]

const todayDate = ref(getTodayLocalDate())
const searchQuery = ref('')
const isSearching = ref(false)
const searchResults = ref([])
const hasSearched = ref(false)
const selectedSource = ref(null)
const returnItems = ref([])

const form = ref({
  return_date: getTodayLocalDate(),
  refund_method: 'EFECTIVO',
  refund_reference: '',
  reason: '',
  notes: '',
})

const isSubmitting = ref(false)

const currencySymbol = computed(() =>
  String(selectedSource.value?.currency || 'BOB').toUpperCase() === 'PEN' ? 'S/' : 'Bs.',
)

const formatMoney = value => {
  const num = Number(value || 0)
  return `${currencySymbol.value} ${num.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

const selectedItems = computed(() => returnItems.value.filter(i => i.selected && i.eligible))

const totalRefund = computed(() => {
  if (form.value.refund_method === 'SIN_REEMBOLSO') return 0
  return selectedItems.value.reduce((acc, i) => acc + Math.max(0, Number(i.refund_amount || 0)), 0)
})

const resetAll = () => {
  todayDate.value = getTodayLocalDate()
  searchQuery.value = ''
  searchResults.value = []
  hasSearched.value = false
  selectedSource.value = null
  returnItems.value = []
  form.value = {
    return_date: todayDate.value,
    refund_method: 'EFECTIVO',
    refund_reference: '',
    reason: '',
    notes: '',
  }
}

watch(() => props.isDialogVisible, val => {
  if (val) {
    todayDate.value = getTodayLocalDate()
    form.value.return_date = todayDate.value
  } else {
    resetAll()
  }
})

const runLookup = async () => {
  const q = searchQuery.value.trim()
  if (q.length < 2) {
    toast.showWarning('Ingresa al menos 2 caracteres (serial, código VTA/SAL o cliente)', 'Búsqueda')
    return
  }

  try {
    isSearching.value = true
    hasSearched.value = true
    selectedSource.value = null
    returnItems.value = []
    const res = await $api(`/sale-returns/lookup?q=${encodeURIComponent(q)}`, { method: 'GET' })
    searchResults.value = Array.isArray(res?.data) ? res.data : []
    if (searchResults.value.length === 1 && searchResults.value[0].eligible_count > 0) {
      selectSource(searchResults.value[0])
    }
  } catch (err) {
    toast.showError(err?._data?.message || err?.data?.message || 'Error al buscar ventas', 'Error')
    searchResults.value = []
  } finally {
    isSearching.value = false
  }
}

const selectSource = src => {
  selectedSource.value = src
  returnItems.value = (src.items || []).map(item => ({
    ...item,
    selected: item.eligible,
    refund_amount: Number(item.sale_price || 0),
    return_branch_id: src.branch_id,
    reentry_status: 'EN_TESTEO',
    notes: '',
  }))
}

const submitReturn = async () => {
  if (!selectedSource.value) {
    toast.showWarning('Selecciona una venta original', 'Validación')
    return
  }
  if (selectedItems.value.length === 0) {
    toast.showWarning('Selecciona al menos un equipo para devolver', 'Validación')
    return
  }
  if (!form.value.return_date || form.value.return_date > todayDate.value) {
    toast.showError('La fecha de devolución no puede ser futura', 'Validación')
    return
  }
  if (!form.value.reason.trim()) {
    toast.showWarning('Ingresa el motivo de la devolución', 'Validación')
    return
  }

  try {
    isSubmitting.value = true
    const payload = {
      source_type: selectedSource.value.source_type,
      sale_id: selectedSource.value.source_type === 'SALE' ? selectedSource.value.source_id : null,
      inventory_exit_id: selectedSource.value.source_type === 'EXIT' ? selectedSource.value.source_id : null,
      return_date: form.value.return_date,
      refund_method: form.value.refund_method,
      refund_reference: form.value.refund_reference.trim() || null,
      reason: form.value.reason.trim(),
      notes: form.value.notes.trim() || null,
      items: selectedItems.value.map(item => ({
        inventory_unit_id: item.inventory_unit_id,
        refund_amount: form.value.refund_method === 'SIN_REEMBOLSO' ? 0 : Math.max(0, Number(item.refund_amount || 0)),
        return_branch_id: item.return_branch_id,
        reentry_status: item.reentry_status,
        notes: item.notes?.trim() || null,
      })),
    }

    const res = await $api('/sale-returns', {
      method: 'POST',
      body: payload,
    })

    toast.showSuccess(res?.message || 'Devolución registrada exitosamente', 'Devolución Registrada')
    emit('returnCreated', res?.data)
    emit('update:isDialogVisible', false)
  } catch (err) {
    toast.showError(err?._data?.message || err?.data?.message || 'No se pudo registrar la devolución', 'Error')
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <VDialog
    :model-value="isDialogVisible"
    max-width="920"
    :fullscreen="$vuetify.display.xs"
    scrollable
    persistent
    @update:model-value="val => emit('update:isDialogVisible', val)"
  >
    <VCard class="d-flex flex-column">
      <VCardTitle class="d-flex align-center justify-space-between pa-4 bg-primary text-white">
        <div class="d-flex align-center gap-2">
          <VIcon icon="ri-refund-2-line" size="22" />
          <span class="text-h6 font-weight-bold text-white">Registrar Devolución de Venta</span>
        </div>
        <VBtn icon="ri-close-line" variant="text" color="white" size="small" @click="emit('update:isDialogVisible', false)" />
      </VCardTitle>

      <VCardText class="pa-4">
        <!-- Paso 1: Buscar venta original (POS o Salida Física) -->
        <div class="text-subtitle-2 font-weight-bold mb-2 d-flex align-center gap-1">
          <VIcon icon="ri-search-line" size="18" color="primary" />
          1. Buscar venta original (POS o Salida Física)
        </div>
        <div class="d-flex flex-wrap gap-2 mb-3">
          <VTextField
            v-model="searchQuery"
            placeholder="Serial, código VTA-... / SAL-..., cliente o CI/NIT..."
            prepend-inner-icon="ri-barcode-line"
            density="compact"
            hide-details
            clearable
            class="flex-grow-1"
            @keyup.enter="runLookup"
          />
          <VBtn color="primary" :loading="isSearching" prepend-icon="ri-search-line" @click="runLookup">
            Buscar
          </VBtn>
        </div>

        <!-- Resultados de búsqueda -->
        <div v-if="hasSearched && !selectedSource && searchResults.length === 0 && !isSearching" class="text-center py-4 text-medium-emphasis">
          No se encontraron ventas activas con "{{ searchQuery }}".
        </div>

        <div v-if="!selectedSource && searchResults.length > 0" class="d-flex flex-column gap-2 mb-4">
          <VCard
            v-for="src in searchResults"
            :key="`${src.source_type}-${src.source_id}`"
            variant="outlined"
            class="pa-3 cursor-pointer"
            :disabled="src.eligible_count === 0"
            @click="src.eligible_count > 0 && selectSource(src)"
          >
            <div class="d-flex flex-wrap justify-space-between align-center gap-2">
              <div>
                <div class="d-flex align-center gap-2">
                  <VChip size="x-small" :color="src.source_type === 'SALE' ? 'primary' : 'info'" variant="tonal">
                    {{ src.source_type === 'SALE' ? 'POS' : 'Salida Física' }}
                  </VChip>
                  <span class="font-weight-bold text-primary">{{ src.code }}</span>
                  <span class="text-caption text-medium-emphasis">{{ formatDateOnly(src.sale_date) }}</span>
                </div>
                <div class="text-body-2 mt-1">
                  {{ src.customer_name || 'Cliente Mostrador' }}
                  <span class="text-caption text-medium-emphasis">• {{ src.branch_name }}</span>
                </div>
              </div>
              <div class="text-right">
                <div class="text-subtitle-2 font-weight-bold">
                  {{ src.currency === 'PEN' ? 'S/' : 'Bs.' }} {{ Number(src.total || 0).toLocaleString('es-BO', { minimumFractionDigits: 2 }) }}
                </div>
                <VChip size="x-small" :color="src.eligible_count > 0 ? 'success' : 'secondary'" variant="tonal">
                  {{ src.eligible_count }} equipo(s) elegible(s)
                </VChip>
              </div>
            </div>
          </VCard>
        </div>

        <!-- Paso 2: Detalle de devolución -->
        <template v-if="selectedSource">
          <VAlert type="info" variant="tonal" density="compact" class="mb-4">
            <div class="d-flex flex-wrap align-center justify-space-between gap-2">
              <div>
                <strong>{{ selectedSource.source_type === 'SALE' ? 'Venta POS' : 'Salida Física' }} {{ selectedSource.code }}</strong>
                — {{ selectedSource.customer_name || 'Cliente Mostrador' }} • {{ selectedSource.branch_name }} ({{ formatDateOnly(selectedSource.sale_date) }})
              </div>
              <VBtn size="x-small" variant="text" color="info" @click="selectedSource = null; returnItems = []">
                Cambiar venta
              </VBtn>
            </div>
          </VAlert>

          <div class="text-subtitle-2 font-weight-bold mb-2 d-flex align-center gap-1">
            <VIcon icon="ri-macbook-line" size="18" color="primary" />
            2. Equipos a devolver y destino de reingreso
          </div>

          <div class="d-flex flex-column gap-3 mb-4">
            <VCard
              v-for="(item, idx) in returnItems"
              :key="item.inventory_unit_id"
              variant="outlined"
              class="pa-3"
              :class="{ 'border-primary': item.selected && item.eligible }"
            >
              <div class="d-flex flex-wrap align-center justify-space-between gap-2">
                <div class="d-flex align-center gap-2">
                  <VCheckbox
                    v-model="item.selected"
                    :disabled="!item.eligible"
                    hide-details
                    density="compact"
                  />
                  <div>
                    <div class="text-body-2 font-weight-bold">
                      {{ item.brand_name }} {{ item.model_name || 'Equipo' }}
                    </div>
                    <div class="d-flex flex-wrap align-center gap-1 mt-1">
                      <VChip size="x-small" color="primary" variant="tonal">
                        S/N: {{ item.serial }}
                      </VChip>
                      <VChip size="x-small" color="secondary" variant="tonal">
                        CAT {{ item.condition_grade || '—' }}
                      </VChip>
                      <VChip v-if="item.already_returned" size="x-small" color="warning" variant="tonal">
                        Ya devuelto
                      </VChip>
                      <VChip v-else-if="!item.eligible" size="x-small" color="error" variant="tonal">
                        Estado actual: {{ item.current_status }}
                      </VChip>
                    </div>
                  </div>
                </div>
                <div class="text-caption text-medium-emphasis">
                  Vendido en: <strong>{{ formatMoney(item.sale_price) }}</strong>
                </div>
              </div>

              <VRow v-if="item.selected && item.eligible" dense class="mt-2">
                <VCol cols="12" sm="3">
                  <VTextField
                    v-model.number="item.refund_amount"
                    type="number"
                    min="0"
                    :prefix="currencySymbol"
                    :disabled="form.refund_method === 'SIN_REEMBOLSO'"
                    label="Monto a devolver"
                    density="compact"
                    hide-details
                  />
                </VCol>
                <VCol cols="12" sm="4">
                  <VSelect
                    v-model="item.return_branch_id"
                    :items="branches"
                    item-title="name"
                    item-value="id"
                    label="Reingresa a (Tienda / Almacén) *"
                    density="compact"
                    hide-details
                  />
                </VCol>
                <VCol cols="12" sm="5">
                  <VSelect
                    v-model="item.reentry_status"
                    :items="reentryStatusOptions"
                    item-title="title"
                    item-value="value"
                    label="Estado de reingreso *"
                    density="compact"
                    hide-details
                  />
                </VCol>
              </VRow>
            </VCard>
          </div>

          <!-- Paso 3: Datos económicos y auditoría -->
          <div class="text-subtitle-2 font-weight-bold mb-2 d-flex align-center gap-1">
            <VIcon icon="ri-money-dollar-circle-line" size="18" color="primary" />
            3. Reembolso económico y motivo
          </div>

          <VRow dense>
            <VCol cols="12" sm="4">
              <VTextField
                v-model="form.return_date"
                type="date"
                :max="todayDate"
                label="Fecha de Devolución *"
                prepend-inner-icon="ri-calendar-line"
                density="compact"
              />
            </VCol>
            <VCol cols="12" sm="4">
              <VSelect
                v-model="form.refund_method"
                :items="refundMethods"
                item-title="title"
                item-value="value"
                label="Método de Reembolso *"
                density="compact"
              />
            </VCol>
            <VCol cols="12" sm="4">
              <VTextField
                v-if="['QR', 'TRANSFERENCIA', 'NOTA_CREDITO'].includes(form.refund_method)"
                v-model="form.refund_reference"
                label="N° Comprobante / Ref."
                density="compact"
              />
            </VCol>
            <VCol cols="12">
              <VTextField
                v-model="form.reason"
                label="Motivo de la Devolución *"
                placeholder="Ej: Cliente desistió de la compra / Falla reportada / Cambio de modelo"
                density="compact"
              />
            </VCol>
            <VCol cols="12">
              <VTextarea
                v-model="form.notes"
                label="Observaciones adicionales (opcional)"
                rows="2"
                density="compact"
              />
            </VCol>
          </VRow>

          <VSheet class="pa-3 rounded-lg mt-2 bg-var-theme-background d-flex justify-space-between align-center" border>
            <span class="text-body-2 font-weight-medium">
              Total a devolver ({{ selectedItems.length }} equipo(s))
            </span>
            <span class="text-h6 font-weight-bold text-error">
              {{ formatMoney(totalRefund) }}
            </span>
          </VSheet>
        </template>
      </VCardText>

      <VDivider />
      <VCardActions class="pa-4 d-flex justify-end gap-2">
        <VBtn variant="text" :disabled="isSubmitting" @click="emit('update:isDialogVisible', false)">
          Cancelar
        </VBtn>
        <VBtn
          color="primary"
          variant="elevated"
          :loading="isSubmitting"
          :disabled="!selectedSource || selectedItems.length === 0 || !form.reason.trim()"
          prepend-icon="ri-check-double-line"
          @click="submitReturn"
        >
          Confirmar Devolución
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
