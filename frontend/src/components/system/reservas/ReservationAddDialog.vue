<script setup>
const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  branches: {
    type: Array,
    default: () => [],
  },
  sellers: {
    type: Array,
    default: () => [],
  },
  defaultBranchId: {
    type: [Number, String],
    default: null,
  },
  isBranchLocked: {
    type: Boolean,
    default: false,
  },
  preselectedUnits: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const toast = useMaterializeToast()
const { user: currentUser } = usePermissions()

const isOpen = computed({
  get: () => props.modelValue,
  set: val => emit('update:modelValue', val),
})

const formatLocalYmd = dateObj => {
  const y = dateObj.getFullYear()
  const m = String(dateObj.getMonth() + 1).padStart(2, '0')
  const d = String(dateObj.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}

const addDaysYmd = (ymd, days) => {
  const [y, m, d] = String(ymd).split('-').map(Number)
  const dt = new Date(y, (m || 1) - 1, d || 1)
  dt.setDate(dt.getDate() + days)
  return formatLocalYmd(dt)
}

const todayDate = formatLocalYmd(new Date())
const isSaving = ref(false)
const isSearchingUnits = ref(false)
const availableUnits = ref([])
const unitSearch = ref('')

const customerLookupItems = ref([])
const customerLookupSearch = ref('')
const isSearchingCustomers = ref(false)
let custTimer = null
let unitTimer = null

const form = ref({
  branch_id: null,
  seller_id: null,
  customer_id: null,
  customer_name: '',
  customer_document: '',
  customer_phone: '',
  reserved_date: todayDate,
  expires_at: addDaysYmd(todayDate, 15),
  deposit_amount: 50,
  deposit_method: 'EFECTIVO',
  deposit_reference: '',
  notes: '',
  items: [],
})

const depositMethods = [
  { value: 'EFECTIVO', title: 'Efectivo' },
  { value: 'QR', title: 'Pago QR' },
  { value: 'TRANSFERENCIA', title: 'Transferencia' },
  { value: 'TARJETA', title: 'Tarjeta' },
]

const activeBranch = computed(() =>
  props.branches.find(b => Number(b.id) === Number(form.value.branch_id)) || null,
)
const currencySymbol = computed(() =>
  String(activeBranch.value?.currency || 'BOB').toUpperCase() === 'PEN' ? 'S/' : 'Bs.',
)

const totalAgreed = computed(() =>
  form.value.items.reduce((acc, it) => acc + Math.max(0, Number(it.agreed_price || 0)), 0),
)
const balanceDue = computed(() =>
  Math.max(0, Math.round((totalAgreed.value - Number(form.value.deposit_amount || 0)) * 100) / 100),
)

const formatMoney = value =>
  `${currencySymbol.value} ${Number(value || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`

const fetchBranchUnits = async (term = '') => {
  if (!form.value.branch_id) return
  try {
    isSearchingUnits.value = true
    const params = new URLSearchParams({
      branch_id: form.value.branch_id,
      per_page: 40,
    })
    if (term.trim()) params.append('search', term.trim())
    const res = await $api(`/sales/catalog?${params.toString()}`, { method: 'GET' })
    const rows = Array.isArray(res.data?.data) ? res.data.data : []
    availableUnits.value = rows.map(u => ({
      ...u,
      label: `${u.serial} — ${u.product?.brand || ''} ${u.product?.model_name || ''} (CAT ${u.condition_grade || '—'}) • ${formatMoney(u.effective_price)}`,
    }))
  } catch (err) {
    console.error('Error buscando equipos disponibles:', err)
  } finally {
    isSearchingUnits.value = false
  }
}

watch(unitSearch, val => {
  clearTimeout(unitTimer)
  unitTimer = setTimeout(() => fetchBranchUnits(val || ''), 280)
})

watch(customerLookupSearch, val => {
  clearTimeout(custTimer)
  const q = String(val || '').trim()
  if (q.length < 2) {
    customerLookupItems.value = []
    return
  }
  custTimer = setTimeout(async () => {
    try {
      isSearchingCustomers.value = true
      const res = await $api(`/customers/lookup?q=${encodeURIComponent(q)}`, { method: 'GET' })
      customerLookupItems.value = (Array.isArray(res.data) ? res.data : []).map(c => ({
        ...c,
        lookupLabel: `${c.formatted_document || c.document_number} — ${c.full_name}`,
      }))
    } finally {
      isSearchingCustomers.value = false
    }
  }, 280)
})

const onSelectCustomer = id => {
  form.value.customer_id = id || null
  const c = customerLookupItems.value.find(item => item.id === id)
  if (!c) return
  form.value.customer_name = c.full_name || ''
  form.value.customer_document = c.formatted_document || c.document_number || ''
  form.value.customer_phone = c.phone || ''
}

const addUnitToReservation = unitId => {
  if (!unitId) return
  if (form.value.items.some(i => i.inventory_unit_id === unitId)) return
  const u = availableUnits.value.find(item => item.id === unitId)
  if (!u) return
  form.value.items.push({
    inventory_unit_id: u.id,
    serial: u.serial,
    title: `${u.product?.brand || ''} ${u.product?.model_name || 'Equipo'}`.trim(),
    grade: u.condition_grade,
    agreed_price: Number(u.effective_price || 0),
  })
}

const removeUnit = id => {
  form.value.items = form.value.items.filter(i => i.inventory_unit_id !== id)
}

watch(
  () => form.value.reserved_date,
  newDate => {
    if (newDate && /^\d{4}-\d{2}-\d{2}$/.test(newDate)) {
      form.value.expires_at = addDaysYmd(newDate, 15)
    }
  },
)

watch(isOpen, open => {
  if (!open) return
  const initialBranch = props.defaultBranchId || currentUser.value?.branch_id || props.branches[0]?.id || null
  form.value = {
    branch_id: initialBranch ? Number(initialBranch) : null,
    seller_id: currentUser.value?.id ? Number(currentUser.value.id) : null,
    customer_id: null,
    customer_name: '',
    customer_document: '',
    customer_phone: '',
    reserved_date: todayDate,
    expires_at: addDaysYmd(todayDate, 15),
    deposit_amount: 50,
    deposit_method: 'EFECTIVO',
    deposit_reference: '',
    notes: '',
    items: (props.preselectedUnits || []).map(u => ({
      inventory_unit_id: u.id,
      serial: u.serial,
      title: `${u.product?.brand || ''} ${u.product?.model_name || 'Equipo'}`.trim(),
      grade: u.condition_grade,
      agreed_price: Number(u.sale_price ?? u.effective_price ?? 0),
    })),
  }
  if (form.value.branch_id) {
    fetchBranchUnits('')
  }
})

watch(
  () => form.value.branch_id,
  (newB, oldB) => {
    if (isOpen.value && newB && newB !== oldB) {
      if (!props.preselectedUnits?.length) form.value.items = []
      fetchBranchUnits('')
    }
  },
)

const submit = async () => {
  if (!form.value.branch_id) {
    toast.warning('Selecciona una sucursal')
    return
  }
  if (form.value.items.length === 0) {
    toast.warning('Agrega al menos un equipo a reservar')
    return
  }
  if (!form.value.customer_name.trim()) {
    toast.warning('Ingresa el nombre completo del cliente')
    return
  }
  const dep = Number(form.value.deposit_amount || 0)
  if (dep < 50) {
    toast.warning(`El adelanto mínimo de reserva es ${currencySymbol.value} 50`)
    return
  }
  if (dep >= totalAgreed.value) {
    toast.error('El adelanto debe ser menor al precio total. Si paga el 100%, regístralo como venta directa en POS.')
    return
  }

  try {
    isSaving.value = true
    const res = await $api('/reservations', {
      method: 'POST',
      body: {
        branch_id: form.value.branch_id,
        seller_id: form.value.seller_id || null,
        customer_id: form.value.customer_id || null,
        customer_name: form.value.customer_name.trim(),
        customer_document: form.value.customer_document.trim() || null,
        customer_phone: form.value.customer_phone.trim() || null,
        reserved_date: form.value.reserved_date,
        expires_at: form.value.expires_at,
        deposit_amount: dep,
        deposit_method: form.value.deposit_method,
        deposit_reference: form.value.deposit_reference.trim() || null,
        notes: form.value.notes.trim() || null,
        items: form.value.items.map(i => ({
          inventory_unit_id: i.inventory_unit_id,
          agreed_price: Number(i.agreed_price || 0),
        })),
      },
    })
    toast.success(res.message || 'Reserva registrada correctamente')
    emit('saved', res.data)
    isOpen.value = false
  } catch (err) {
    const errors = Object.values(err?._data?.errors || err?.data?.errors || {}).flat().join(' • ')
    toast.error(errors || err?._data?.message || err?.data?.message || 'Error al registrar reserva')
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <VDialog v-model="isOpen" max-width="760" :fullscreen="$vuetify.display.xs" scrollable>
    <VCard>
      <VCardTitle class="d-flex align-center justify-space-between pa-4 bg-primary text-white">
        <div class="d-flex align-center gap-2">
          <VIcon icon="ri-bookmark-3-line" size="22" />
          <span class="text-subtitle-1 font-weight-bold text-white">Nueva Reserva de Equipos</span>
        </div>
        <VBtn icon="ri-close-line" variant="text" color="white" size="small" @click="isOpen = false" />
      </VCardTitle>

      <VCardText class="pa-4">
        <VRow dense class="mb-3">
          <VCol cols="12" sm="6">
            <VSelect
              v-model="form.branch_id"
              :items="branches"
              item-title="name"
              item-value="id"
              label="Sucursal *"
              :disabled="isBranchLocked"
              density="compact"
            />
          </VCol>
          <VCol cols="12" sm="6">
            <VSelect
              v-model="form.seller_id"
              :items="sellers"
              item-title="full_name"
              item-value="id"
              label="Vendedor (Seguimiento / Comisión)"
              density="compact"
            />
          </VCol>
        </VRow>

        <!-- Equipos a reservar -->
        <div class="text-subtitle-2 font-weight-bold text-primary mb-2">
          Equipos a Reservar ({{ form.items.length }})
        </div>
        <VAutocomplete
          v-model:search="unitSearch"
          :items="availableUnits"
          :loading="isSearchingUnits"
          item-title="label"
          item-value="id"
          no-filter
          label="Buscar y agregar equipo por serial o modelo..."
          prepend-inner-icon="ri-barcode-line"
          density="compact"
          class="mb-2"
          @update:model-value="addUnitToReservation"
        />

        <div v-if="form.items.length > 0" class="d-flex flex-column gap-2 mb-3">
          <VSheet v-for="item in form.items" :key="item.inventory_unit_id" class="pa-2 rounded-lg" border>
            <div class="d-flex align-center justify-space-between gap-2 flex-wrap">
              <div>
                <div class="text-body-2 font-weight-bold">{{ item.title }}</div>
                <div class="text-caption text-medium-emphasis">S/N: {{ item.serial }} • CAT {{ item.grade || '—' }}</div>
              </div>
              <div class="d-flex align-center gap-2">
                <VTextField
                  v-model.number="item.agreed_price"
                  type="number"
                  min="0"
                  :prefix="currencySymbol"
                  label="Precio acordado"
                  density="compact"
                  hide-details
                  style="width: 150px;"
                />
                <VBtn icon="ri-delete-bin-line" size="small" variant="text" color="error" @click="removeUnit(item.inventory_unit_id)" />
              </div>
            </div>
          </VSheet>
        </div>

        <VDivider class="my-3" />

        <!-- Datos del cliente -->
        <div class="text-subtitle-2 font-weight-bold text-primary mb-2">Datos del Cliente</div>
        <VAutocomplete
          :model-value="form.customer_id"
          v-model:search="customerLookupSearch"
          :items="customerLookupItems"
          :loading="isSearchingCustomers"
          item-title="lookupLabel"
          item-value="id"
          no-filter
          clearable
          label="Buscar cliente registrado por CI / NIT / Nombre"
          prepend-inner-icon="ri-user-search-line"
          density="compact"
          class="mb-2"
          @update:model-value="onSelectCustomer"
        />
        <VRow dense class="mb-3">
          <VCol cols="12" sm="5">
            <VTextField v-model="form.customer_name" label="Nombre completo *" density="compact" />
          </VCol>
          <VCol cols="6" sm="4">
            <VTextField v-model="form.customer_document" label="CI / Documento" density="compact" />
          </VCol>
          <VCol cols="6" sm="3">
            <VTextField v-model="form.customer_phone" label="WhatsApp" placeholder="591..." density="compact" />
          </VCol>
        </VRow>

        <!-- Adelanto y Plazo (15 días por defecto) -->
        <div class="text-subtitle-2 font-weight-bold text-primary mb-2">Adelanto (mín. {{ currencySymbol }} 50) y Plazo</div>
        <VRow dense>
          <VCol cols="6" sm="4">
            <VTextField
              v-model.number="form.deposit_amount"
              type="number"
              min="50"
              :prefix="currencySymbol"
              label="Adelanto recibido *"
              density="compact"
            />
          </VCol>
          <VCol cols="6" sm="4">
            <VSelect
              v-model="form.deposit_method"
              :items="depositMethods"
              label="Método adelanto *"
              density="compact"
            />
          </VCol>
          <VCol cols="12" sm="4">
            <VTextField
              v-model="form.deposit_reference"
              label="N° Operación / Ref."
              density="compact"
            />
          </VCol>
          <VCol cols="6" sm="6">
            <VTextField
              v-model="form.reserved_date"
              type="date"
              :max="todayDate"
              label="Fecha de Reserva"
              density="compact"
            />
          </VCol>
          <VCol cols="6" sm="6">
            <VTextField
              v-model="form.expires_at"
              type="date"
              :min="form.reserved_date"
              label="Fecha Límite (15 días)"
              density="compact"
            />
          </VCol>
          <VCol cols="12">
            <VTextarea v-model="form.notes" label="Observaciones (opcional)" rows="2" density="compact" hide-details />
          </VCol>
        </VRow>

        <!-- Resumen -->
        <VSheet class="pa-3 rounded-lg mt-3 bg-var-theme-background" border>
          <div class="d-flex justify-space-between text-body-2 mb-1">
            <span>Precio Total Acordado</span>
            <strong>{{ formatMoney(totalAgreed) }}</strong>
          </div>
          <div class="d-flex justify-space-between text-body-2 text-success mb-1">
            <span>Adelanto Recibido</span>
            <strong>- {{ formatMoney(form.deposit_amount) }}</strong>
          </div>
          <VDivider class="my-2" />
          <div class="d-flex justify-space-between text-subtitle-1 font-weight-bold">
            <span>SALDO PENDIENTE</span>
            <span class="text-primary">{{ formatMoney(balanceDue) }}</span>
          </div>
        </VSheet>
      </VCardText>

      <VDivider />
      <VCardActions class="pa-4 d-flex justify-end gap-2">
        <VBtn variant="tonal" color="default" @click="isOpen = false">Cancelar</VBtn>
        <VBtn color="primary" variant="elevated" :loading="isSaving" prepend-icon="ri-bookmark-3-line" @click="submit">
          Confirmar Reserva
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
