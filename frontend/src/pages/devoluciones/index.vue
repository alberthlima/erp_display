<script setup>
import SaleReturnAddDialog from '@/components/system/devoluciones/SaleReturnAddDialog.vue'
import SaleReturnDetailDialog from '@/components/system/devoluciones/SaleReturnDetailDialog.vue'

definePage({
  meta: {
    permission: 'listar_devoluciones',
  },
})

const toast = useMaterializeToast()
const { hasPermission } = usePermissions()
const canRegister = computed(() => hasPermission('registrar_devoluciones'))

const isLoading = ref(false)
const listReturns = ref([])
const totalRecords = ref(0)
const currentPage = ref(1)
const perPage = ref(20)
const branches = ref([])

const stats = ref({
  today_count: 0,
  today_units: 0,
  today_refund_bob: 0,
  today_refund_pen: 0,
  month_count: 0,
  month_refund_bob: 0,
  month_refund_pen: 0,
})

const search = ref('')
const branchId = ref(null)
const refundMethod = ref(null)
const dateFrom = ref('')
const dateTo = ref('')

const isAddOpen = ref(false)
const isDetailOpen = ref(false)
const activeReturn = ref(null)

const refundMethods = [
  { value: 'EFECTIVO', title: 'Efectivo' },
  { value: 'QR', title: 'QR' },
  { value: 'TRANSFERENCIA', title: 'Transferencia' },
  { value: 'NOTA_CREDITO', title: 'Nota de Crédito / Cambio' },
  { value: 'SIN_REEMBOLSO', title: 'Sin Reembolso Económico' },
]

const headers = [
  { title: 'Código', key: 'code', width: '145px' },
  { title: 'Venta Origen', key: 'origin', width: '165px' },
  { title: 'Cliente', key: 'customer_name', width: '180px' },
  { title: 'Equipos', key: 'items_count', width: '90px', align: 'center' },
  { title: 'Reembolso', key: 'refund_method', width: '150px' },
  { title: 'Monto Devuelto', key: 'refund_amount', width: '140px', align: 'end' },
  { title: 'Fecha', key: 'return_date', width: '125px' },
  { title: 'Acciones', key: 'actions', sortable: false, width: '90px', align: 'center' },
]

const formatDateOnly = (dateStr, fallbackIso = null) => {
  if (typeof dateStr === 'string' && /^\d{4}-\d{2}-\d{2}/.test(dateStr)) {
    const [y, m, d] = dateStr.slice(0, 10).split('-')
    return `${d}/${m}/${y}`
  }
  return fallbackIso ? new Date(fallbackIso).toLocaleDateString('es-BO') : '—'
}

const formatMoney = (value, currency = 'BOB') => {
  const sym = String(currency).toUpperCase() === 'PEN' ? 'S/' : 'Bs.'
  return `${sym} ${Number(value || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

const methodLabel = m => refundMethods.find(x => x.value === m)?.title || m

const loadBranches = async () => {
  try {
    const res = await $api('/branches?per_page=100', { method: 'GET' })
    const raw = res?.data
    branches.value = Array.isArray(raw?.data) ? raw.data : (Array.isArray(raw) ? raw : [])
  } catch (err) {
    console.error('Error cargando sucursales:', err)
  }
}

const fetchStats = async () => {
  try {
    const params = new URLSearchParams()
    if (branchId.value) params.append('branch_id', branchId.value)
    const res = await $api(`/sale-returns/stats?${params.toString()}`, { method: 'GET' })
    if (res?.data) stats.value = res.data
  } catch (err) {
    console.error('Error cargando stats devoluciones:', err)
  }
}

const fetchReturns = async (page = currentPage.value) => {
  try {
    isLoading.value = true
    currentPage.value = page
    const params = new URLSearchParams()
    params.append('page', page)
    params.append('per_page', perPage.value)
    if (search.value.trim()) params.append('search', search.value.trim())
    if (branchId.value) params.append('branch_id', branchId.value)
    if (refundMethod.value) params.append('refund_method', refundMethod.value)
    if (dateFrom.value) params.append('date_from', dateFrom.value)
    if (dateTo.value) params.append('date_to', dateTo.value)

    const res = await $api(`/sale-returns?${params.toString()}`, { method: 'GET' })
    const payload = res?.data || {}
    listReturns.value = Array.isArray(payload.data) ? payload.data : []
    totalRecords.value = payload.total || 0
  } catch (err) {
    toast.showError(err?._data?.message || err?.data?.message || 'Error al cargar devoluciones', 'Error')
  } finally {
    isLoading.value = false
  }
}

const openDetail = async item => {
  try {
    const res = await $api(`/sale-returns/${item.id}`, { method: 'GET' })
    activeReturn.value = res?.data || item
  } catch {
    activeReturn.value = item
  }
  isDetailOpen.value = true
}

const onReturnCreated = async created => {
  await Promise.all([fetchReturns(1), fetchStats()])
  if (created) {
    activeReturn.value = created
    isDetailOpen.value = true
  }
}

watch([branchId, refundMethod, dateFrom, dateTo], () => {
  fetchReturns(1)
  fetchStats()
})

onMounted(async () => {
  await loadBranches()
  await Promise.all([fetchReturns(1), fetchStats()])
})
</script>

<template>
  <div class="pa-4">
    <VRow class="mb-3">
      <VCol cols="12" class="d-flex align-center justify-space-between flex-wrap gap-3">
        <div>
          <h4 class="text-h5 text-sm-h4 font-weight-bold d-flex align-center">
            <VIcon icon="ri-refund-2-line" size="30" class="me-2 text-primary" />
            Devoluciones de Ventas
          </h4>
          <p class="text-body-2 text-medium-emphasis mb-0">
            Reembolsos económicos (parciales o totales) y reingreso controlado de equipos a tienda o almacén.
          </p>
        </div>

        <VBtn
          v-if="canRegister"
          color="primary"
          prepend-icon="ri-add-line"
          @click="isAddOpen = true"
        >
          Nueva Devolución
        </VBtn>
      </VCol>
    </VRow>

    <!-- KPIs -->
    <VRow dense class="mb-3">
      <VCol cols="6" sm="3">
        <VCard variant="tonal" color="primary">
          <VCardText class="pa-3">
            <div class="text-caption">Devoluciones Hoy</div>
            <div class="text-h5 font-weight-bold">{{ stats.today_count }}</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard variant="tonal" color="info">
          <VCardText class="pa-3">
            <div class="text-caption">Equipos Reingresados Hoy</div>
            <div class="text-h5 font-weight-bold">{{ stats.today_units }}</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard variant="tonal" color="error">
          <VCardText class="pa-3">
            <div class="text-caption">Reembolsado Hoy (Bs.)</div>
            <div class="text-h6 font-weight-bold">{{ formatMoney(stats.today_refund_bob, 'BOB') }}</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard variant="tonal" color="warning">
          <VCardText class="pa-3">
            <div class="text-caption">Devoluciones del Mes</div>
            <div class="text-h6 font-weight-bold">{{ stats.month_count }} ({{ formatMoney(stats.month_refund_bob, 'BOB') }})</div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Filtros -->
    <VCard class="mb-3 pa-3">
      <VRow dense>
        <VCol cols="12" sm="4">
          <VTextField
            v-model="search"
            placeholder="Buscar código, serial, cliente o motivo..."
            prepend-inner-icon="ri-search-line"
            density="compact"
            clearable
            hide-details
            @keyup.enter="fetchReturns(1)"
            @click:clear="search = ''; fetchReturns(1)"
          />
        </VCol>
        <VCol cols="6" sm="2">
          <VSelect
            v-model="branchId"
            :items="branches"
            item-title="name"
            item-value="id"
            label="Sucursal"
            density="compact"
            clearable
            hide-details
          />
        </VCol>
        <VCol cols="6" sm="2">
          <VSelect
            v-model="refundMethod"
            :items="refundMethods"
            item-title="title"
            item-value="value"
            label="Método"
            density="compact"
            clearable
            hide-details
          />
        </VCol>
        <VCol cols="6" sm="2">
          <VTextField v-model="dateFrom" type="date" label="Desde" density="compact" hide-details />
        </VCol>
        <VCol cols="6" sm="2">
          <VTextField v-model="dateTo" type="date" label="Hasta" density="compact" hide-details />
        </VCol>
      </VRow>
    </VCard>

    <!-- Tabla -->
    <VCard>
      <VDataTable
        :headers="headers"
        :items="listReturns"
        :loading="isLoading"
        no-data-text="Aún no hay devoluciones registradas."
        class="text-no-wrap"
        hide-default-footer
      >
        <template #item.code="{ item }">
          <span class="font-weight-bold text-primary cursor-pointer" @click="openDetail(item)">
            {{ item.code }}
          </span>
        </template>

        <template #item.origin="{ item }">
          <div class="d-flex align-center gap-1">
            <VChip size="x-small" :color="item.source_type === 'SALE' ? 'primary' : 'info'" variant="tonal">
              {{ item.source_type === 'SALE' ? 'POS' : 'Salida' }}
            </VChip>
            <span class="text-caption font-weight-medium">
              {{ item.source_type === 'SALE' ? item.sale?.code : item.inventory_exit?.code }}
            </span>
          </div>
        </template>

        <template #item.customer_name="{ item }">
          <span class="text-body-2">{{ item.customer_name || 'Cliente Mostrador' }}</span>
        </template>

        <template #item.items_count="{ item }">
          <VChip size="small" color="secondary" variant="tonal">{{ item.items_count }} u.</VChip>
        </template>

        <template #item.refund_method="{ item }">
          <VChip size="small" variant="outlined">{{ methodLabel(item.refund_method) }}</VChip>
        </template>

        <template #item.refund_amount="{ item }">
          <span class="font-weight-bold text-error">{{ formatMoney(item.refund_amount, item.currency) }}</span>
        </template>

        <template #item.return_date="{ item }">
          <span class="text-caption">{{ formatDateOnly(item.return_date, item.created_at) }}</span>
        </template>

        <template #item.actions="{ item }">
          <VBtn icon="ri-eye-line" size="small" variant="text" color="primary" @click="openDetail(item)" />
        </template>
      </VDataTable>

      <VDivider />
      <div class="d-flex flex-wrap align-center justify-center justify-sm-space-between gap-2 px-4 py-3">
        <span class="text-caption text-medium-emphasis">Total: {{ totalRecords }} devoluciones</span>
        <VPagination
          v-model="currentPage"
          :length="Math.ceil(totalRecords / perPage) || 1"
          :total-visible="$vuetify.display.xs ? 3 : 5"
          density="compact"
          @update:model-value="fetchReturns"
        />
      </div>
    </VCard>

    <SaleReturnAddDialog
      v-model:is-dialog-visible="isAddOpen"
      :branches="branches"
      @return-created="onReturnCreated"
    />

    <SaleReturnDetailDialog
      v-model="isDetailOpen"
      :sale-return="activeReturn"
    />
  </div>
</template>
