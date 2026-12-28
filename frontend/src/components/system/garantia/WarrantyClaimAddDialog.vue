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

const emit = defineEmits(['update:isDialogVisible', 'claimCreated'])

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

const claimTypes = [
  { value: 'HARDWARE', title: 'Hardware (Placa / Pantalla / Teclado / etc.)' },
  { value: 'BATERIA', title: 'Batería / Cargador' },
  { value: 'SISTEMA', title: 'Sistema Operativo / Software / BIOS' },
]

const todayDate = ref(getTodayLocalDate())
const searchQuery = ref('')
const isSearching = ref(false)
const hasSearched = ref(false)
const searchResults = ref([])
const selectedUnit = ref(null)
const isSubmitting = ref(false)

const form = ref({
  received_branch_id: null,
  received_date: getTodayLocalDate(),
  claim_type: 'HARDWARE',
  customer_name: '',
  customer_document: '',
  customer_phone: '',
  reported_issue: '',
  accessories_received: '',
  physical_condition: '',
  sale_date: '',
  warranty_months: 12,
})

const resetAll = () => {
  todayDate.value = getTodayLocalDate()
  searchQuery.value = ''
  hasSearched.value = false
  searchResults.value = []
  selectedUnit.value = null
  form.value = {
    received_branch_id: props.branches[0]?.id || null,
    received_date: todayDate.value,
    claim_type: 'HARDWARE',
    customer_name: '',
    customer_document: '',
    customer_phone: '',
    reported_issue: '',
    accessories_received: '',
    physical_condition: '',
    sale_date: '',
    warranty_months: 12,
  }
}

watch(() => props.isDialogVisible, val => {
  if (val) {
    todayDate.value = getTodayLocalDate()
    form.value.received_date = todayDate.value
    if (!form.value.received_branch_id && props.branches.length > 0) {
      form.value.received_branch_id = props.branches[0].id
    }
  } else {
    resetAll()
  }
})

const runLookup = async () => {
  const q = searchQuery.value.trim()
  if (q.length < 2) {
    toast.showWarning('Ingresa al menos 2 caracteres del serial', 'Búsqueda')
    return
  }

  try {
    isSearching.value = true
    hasSearched.value = true
    selectedUnit.value = null
    const res = await $api(`/warranty-claims/lookup?q=${encodeURIComponent(q)}`, { method: 'GET' })
    searchResults.value = Array.isArray(res?.data) ? res.data : []
    if (searchResults.value.length === 1 && searchResults.value[0].eligible) {
      selectUnit(searchResults.value[0])
    }
  } catch (err) {
    toast.showError(err?._data?.message || err?.data?.message || 'Error buscando serial', 'Error')
    searchResults.value = []
  } finally {
    isSearching.value = false
  }
}

const selectUnit = unit => {
  selectedUnit.value = unit
  form.value.received_branch_id = unit.branch_id || props.branches[0]?.id || null
  form.value.customer_name = unit.customer_name || ''
  form.value.customer_document = unit.customer_document || ''
  form.value.customer_phone = unit.customer_phone || ''
  form.value.sale_date = unit.sale_date || ''
  form.value.warranty_months = unit.warranty_months ?? 12
}

const validityBadge = unit => {
  if (!unit) return { text: '', color: 'secondary' }
  if (unit.is_within_warranty === true) {
    const days = unit.days_remaining
    return {
      text: days !== null ? `EN GARANTÍA (${days} días restantes)` : 'EN GARANTÍA',
      color: 'success',
    }
  }
  if (unit.is_within_warranty === false) {
    return {
      text: `GARANTÍA VENCIDA (${formatDateOnly(unit.warranty_expires_at)})`,
      color: 'error',
    }
  }
  return {
    text: 'Sin venta en sistema — Verificar nota física',
    color: 'warning',
  }
}

const submitClaim = async () => {
  if (!selectedUnit.value) return
  if (!form.value.received_branch_id || !form.value.customer_name.trim() || !form.value.reported_issue.trim()) {
    toast.showWarning('Completa sucursal, cliente y falla reportada', 'Validación')
    return
  }
  if (form.value.received_date > todayDate.value) {
    toast.showError('La fecha de ingreso no puede ser futura', 'Validación')
    return
  }

  try {
    isSubmitting.value = true
    const payload = {
      inventory_unit_id: selectedUnit.value.inventory_unit_id,
      received_branch_id: form.value.received_branch_id,
      received_date: form.value.received_date,
      claim_type: form.value.claim_type,
      customer_name: form.value.customer_name.trim(),
      customer_document: form.value.customer_document.trim() || null,
      customer_phone: form.value.customer_phone.trim() || null,
      reported_issue: form.value.reported_issue.trim(),
      accessories_received: form.value.accessories_received.trim() || null,
      physical_condition: form.value.physical_condition.trim() || null,
      sale_date: selectedUnit.value.source_type === 'MANUAL' && form.value.sale_date ? form.value.sale_date : null,
      warranty_months: selectedUnit.value.source_type === 'MANUAL' ? Number(form.value.warranty_months || 0) : null,
    }

    const res = await $api('/warranty-claims', {
      method: 'POST',
      body: payload,
    })

    toast.showSuccess(res?.message || 'Caso de garantía registrado', 'Ingreso Confirmado')
    emit('claimCreated', res?.data)
    emit('update:isDialogVisible', false)
  } catch (err) {
    toast.showError(err?._data?.message || err?.data?.message || 'No se pudo registrar el caso', 'Error')
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <VDialog
    :model-value="isDialogVisible"
    max-width="860"
    :fullscreen="$vuetify.display.xs"
    scrollable
    persistent
    @update:model-value="val => emit('update:isDialogVisible', val)"
  >
    <VCard class="d-flex flex-column">
      <VCardTitle class="d-flex align-center justify-space-between pa-4 bg-primary text-white">
        <div class="d-flex align-center gap-2">
          <VIcon icon="ri-shield-check-line" size="22" />
          <span class="text-h6 font-weight-bold text-white">Ingreso de Equipo por Garantía</span>
        </div>
        <VBtn icon="ri-close-line" variant="text" color="white" size="small" @click="emit('update:isDialogVisible', false)" />
      </VCardTitle>

      <VCardText class="pa-4">
        <!-- Paso 1: Buscar Serial -->
        <div class="text-subtitle-2 font-weight-bold mb-2">
          1. Buscar serial del equipo y verificar vigencia de garantía
        </div>
        <div class="d-flex flex-wrap gap-2 mb-3">
          <VTextField
            v-model="searchQuery"
            placeholder="Escanea o escribe el número de serie..."
            prepend-inner-icon="ri-barcode-line"
            density="compact"
            hide-details
            clearable
            class="flex-grow-1"
            @keyup.enter="runLookup"
          />
          <VBtn color="primary" :loading="isSearching" prepend-icon="ri-search-line" @click="runLookup">
            Verificar Serial
          </VBtn>
        </div>

        <div v-if="hasSearched && !selectedUnit && searchResults.length === 0 && !isSearching" class="text-center py-4 text-medium-emphasis">
          No se encontró ningún equipo con "{{ searchQuery }}".
        </div>

        <div v-if="!selectedUnit && searchResults.length > 0" class="d-flex flex-column gap-2 mb-4">
          <VCard
            v-for="u in searchResults"
            :key="u.inventory_unit_id"
            variant="outlined"
            class="pa-3"
            :class="u.eligible ? 'cursor-pointer' : 'opacity-70'"
            @click="u.eligible && selectUnit(u)"
          >
            <div class="d-flex flex-wrap justify-space-between align-start gap-2">
              <div>
                <div class="d-flex flex-wrap align-center gap-2">
                  <span class="font-weight-bold text-primary">{{ u.serial }}</span>
                  <span class="text-body-2 font-weight-medium">{{ u.brand_name }} {{ u.model_name }}</span>
                  <VChip size="x-small" color="secondary" variant="tonal">CAT {{ u.condition_grade }}</VChip>
                </div>
                <div v-if="u.variant_summary" class="text-caption text-medium-emphasis mt-1">
                  {{ u.variant_summary }}
                </div>
                <div class="text-caption text-medium-emphasis mt-1">
                  Estado: <strong>{{ u.current_status }}</strong>
                  <span v-if="u.source_code"> • Venta: <strong>{{ u.source_code }}</strong> ({{ formatDateOnly(u.sale_date) }})</span>
                  <span v-if="u.customer_name"> • Cliente: {{ u.customer_name }}</span>
                </div>
              </div>
              <div class="d-flex flex-column align-end gap-1">
                <VChip size="x-small" :color="validityBadge(u).color" variant="flat">
                  {{ validityBadge(u).text }}
                </VChip>
                <VChip v-if="u.active_claim_code" size="x-small" color="error" variant="tonal">
                  Caso abierto: {{ u.active_claim_code }}
                </VChip>
                <VChip v-else-if="!u.eligible" size="x-small" color="warning" variant="tonal">
                  No elegible (no vendido)
                </VChip>
              </div>
            </div>
          </VCard>
        </div>

        <!-- Paso 2: Datos de Recepción -->
        <template v-if="selectedUnit">
          <VAlert :type="validityBadge(selectedUnit).color === 'success' ? 'success' : (validityBadge(selectedUnit).color === 'error' ? 'error' : 'warning')" variant="tonal" density="compact" class="mb-4">
            <div class="d-flex flex-wrap align-center justify-space-between gap-2">
              <div>
                <strong>{{ selectedUnit.serial }} — {{ selectedUnit.brand_name }} {{ selectedUnit.model_name }}</strong><br>
                <span>{{ validityBadge(selectedUnit).text }}</span>
                <span v-if="selectedUnit.warranty_expires_at"> • Vence: {{ formatDateOnly(selectedUnit.warranty_expires_at) }}</span>
                <span v-if="selectedUnit.battery_warranty_months > 0"> • Batería: {{ selectedUnit.battery_warranty_months }}m</span>
              </div>
              <VBtn size="x-small" variant="text" @click="selectedUnit = null">Cambiar serial</VBtn>
            </div>
          </VAlert>

          <div class="text-subtitle-2 font-weight-bold mb-2">
            2. Datos de recepción y falla reportada
          </div>

          <VRow dense>
            <VCol cols="12" sm="4">
              <VSelect
                v-model="form.received_branch_id"
                :items="branches"
                item-title="name"
                item-value="id"
                label="Sucursal / Almacén Receptor *"
                density="compact"
              />
            </VCol>
            <VCol cols="12" sm="4">
              <VTextField
                v-model="form.received_date"
                type="date"
                :max="todayDate"
                label="Fecha de Ingreso *"
                prepend-inner-icon="ri-calendar-line"
                density="compact"
              />
            </VCol>
            <VCol cols="12" sm="4">
              <VSelect
                v-model="form.claim_type"
                :items="claimTypes"
                item-title="title"
                item-value="value"
                label="Tipo de Reclamo *"
                density="compact"
              />
            </VCol>

            <template v-if="selectedUnit.source_type === 'MANUAL'">
              <VCol cols="12" sm="6">
                <VTextField
                  v-model="form.sale_date"
                  type="date"
                  :max="todayDate"
                  label="Fecha de venta según nota física (opcional)"
                  density="compact"
                />
              </VCol>
              <VCol cols="12" sm="6">
                <VTextField
                  v-model.number="form.warranty_months"
                  type="number"
                  min="0"
                  max="60"
                  label="Meses de garantía (Hardware)"
                  density="compact"
                />
              </VCol>
            </template>

            <VCol cols="12" sm="5">
              <VTextField
                v-model="form.customer_name"
                label="Nombre del Cliente *"
                density="compact"
              />
            </VCol>
            <VCol cols="6" sm="3">
              <VTextField
                v-model="form.customer_document"
                label="CI / NIT"
                density="compact"
              />
            </VCol>
            <VCol cols="6" sm="4">
              <VTextField
                v-model="form.customer_phone"
                label="Teléfono / WhatsApp"
                density="compact"
              />
            </VCol>

            <VCol cols="12">
              <VTextarea
                v-model="form.reported_issue"
                label="Falla reportada por el cliente *"
                placeholder="Describe el problema presentado..."
                rows="2"
                density="compact"
              />
            </VCol>
            <VCol cols="12" sm="6">
              <VTextField
                v-model="form.accessories_received"
                label="Accesorios entregados"
                placeholder="Ej: Cargador original 65W, maletín"
                density="compact"
              />
            </VCol>
            <VCol cols="12" sm="6">
              <VTextField
                v-model="form.physical_condition"
                label="Estado físico al recibir"
                placeholder="Ej: Sin golpes, rayón leve en tapa"
                density="compact"
              />
            </VCol>
          </VRow>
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
          :disabled="!selectedUnit || !form.customer_name.trim() || !form.reported_issue.trim()"
          prepend-icon="ri-check-double-line"
          @click="submitClaim"
        >
          Registrar Ingreso (EN_GARANTIA)
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
