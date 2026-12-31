<script setup>
import SaleReceiptDialog from '@/components/system/ventas/SaleReceiptDialog.vue'

definePage({
  meta: {
    permission: 'listar_ventas',
  },
})

const toast = useMaterializeToast()
const { hasPermission, user: currentUser } = usePermissions()

const canSell = computed(() => hasPermission('registrar_ventas'))
const canCancel = computed(() => hasPermission('anular_ventas'))

const getTodayLocalDate = () => {
  const now = new Date()
  const y = now.getFullYear()
  const m = String(now.getMonth() + 1).padStart(2, '0')
  const d = String(now.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}

const todayDate = ref(getTodayLocalDate())
const statsDate = ref(getTodayLocalDate())

// Restricción de sucursal
const multiBranchRoles = ['Super-Admin', 'Gerencia General', 'Jefe de Inventario']
const userRoleName = computed(() => currentUser.value?.role?.name || '')
const isBranchLocked = computed(() =>
  Boolean(currentUser.value?.branch_id) && !multiBranchRoles.includes(userRoleName.value),
)

// Catálogos de filtro
const branches = ref([])
const sellers = ref([])

// Filtros del listado
const search = ref('')
const branchId = ref(null)
const sellerId = ref(null)
const paymentMethod = ref(null)
const status = ref(null)
const requiresInvoice = ref(null)
const dateFrom = ref('')
const dateTo = ref('')

// Listado paginado
const sales = ref([])
const total = ref(0)
const page = ref(1)
const lastPage = ref(1)
const isLoading = ref(false)
const isExporting = ref(false)

// Modal Boleta PDF
const isReceiptOpen = ref(false)
const activeReceiptSale = ref(null)

// KPIs y Arqueo
const stats = ref({
  today_count: 0,
  today_units: 0,
  today_total_bob: 0,
  today_total_pen: 0,
  today_credit_note_bob: 0,
  today_credit_note_pen: 0,
  today_refund_bob: 0,
  today_refund_pen: 0,
  today_net_bob: 0,
  today_net_pen: 0,
  today_warranty_service_bob: 0,
  today_warranty_service_pen: 0,
  today_warranty_by_method: {
    EFECTIVO: { bob: 0, pen: 0 },
    QR: { bob: 0, pen: 0 },
    TRANSFERENCIA: { bob: 0, pen: 0 },
    TARJETA: { bob: 0, pen: 0 },
  },
  today_cash_grand_total_bob: 0,
  today_cash_grand_total_pen: 0,
  today_by_method: {
    EFECTIVO: { bob: 0, pen: 0 },
    QR: { bob: 0, pen: 0 },
    TRANSFERENCIA: { bob: 0, pen: 0 },
    TARJETA: { bob: 0, pen: 0 },
    NOTA_CREDITO: { bob: 0, pen: 0 },
  },
  month_count: 0,
  month_net_bob: 0,
  month_net_pen: 0,
  month_total_bob: 0,
  month_total_pen: 0,
  month_warranty_service_bob: 0,
  month_warranty_service_pen: 0,
})

const paymentOptions = [
  { value: 'EFECTIVO', title: 'Efectivo' },
  { value: 'QR', title: 'QR' },
  { value: 'TRANSFERENCIA', title: 'Transferencia' },
  { value: 'TARJETA', title: 'Tarjeta' },
  { value: 'MIXTO', title: 'Pago Mixto' },
  { value: 'NOTA_CREDITO', title: 'Nota de Crédito' },
]

const statusOptions = [
  { value: 'COMPLETADO', title: 'Completado' },
  { value: 'DEVOLUCION_PARCIAL', title: 'Devolución Parcial' },
  { value: 'DEVUELTO', title: 'Devuelto' },
  { value: 'ANULADO', title: 'Anulado' },
]

const invoiceOptions = [
  { value: '1', title: 'Con factura' },
  { value: '0', title: 'Sin factura' },
]

const activeCurrency = computed(() => {
  const b = branches.value.find(br => br.id === branchId.value)
  return String(b?.currency || 'BOB').toUpperCase()
})

const activeTodayWarrantyService = computed(() =>
  Number(activeCurrency.value === 'PEN' ? stats.value.today_warranty_service_pen : stats.value.today_warranty_service_bob) || 0,
)
const activeTodayCashGrandTotal = computed(() =>
  Number(activeCurrency.value === 'PEN' ? stats.value.today_cash_grand_total_pen : stats.value.today_cash_grand_total_bob) || 0,
)
const activeTodayWarrantyMethods = computed(() => {
  const currKey = activeCurrency.value === 'PEN' ? 'pen' : 'bob'
  const map = stats.value.today_warranty_by_method || {}
  return [
    { key: 'EFECTIVO', label: 'Efectivo', amount: Number(map.EFECTIVO?.[currKey] || 0) },
    { key: 'QR', label: 'QR', amount: Number(map.QR?.[currKey] || 0) },
    { key: 'TRANSFERENCIA', label: 'Transferencia', amount: Number(map.TRANSFERENCIA?.[currKey] || 0) },
    { key: 'TARJETA', label: 'Tarjeta', amount: Number(map.TARJETA?.[currKey] || 0) },
  ].filter(m => m.amount !== 0)
})

const formatMoney = (value, currency = activeCurrency.value) => {
  const sym = String(currency).toUpperCase() === 'PEN' ? 'S/' : 'Bs.'
  return `${sym} ${Number(value || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

const formatSaleDate = (saleDate, createdAt) => {
  if (typeof saleDate === 'string' && /^\d{4}-\d{2}-\d{2}/.test(saleDate)) {
    const [y, m, d] = saleDate.slice(0, 10).split('-')
    return `${d}/${m}/${y}`
  }
  if (!createdAt) return '—'
  return new Date(createdAt).toLocaleDateString('es-BO')
}

const paymentLabel = method => {
  const map = {
    EFECTIVO: 'Efectivo',
    QR: 'QR',
    TRANSFERENCIA: 'Transferencia',
    TARJETA: 'Tarjeta',
    MIXTO: 'Mixto',
    NOTA_CREDITO: 'Nota de Crédito',
  }
  return map[method] || method
}

const statusColor = st => {
  const map = {
    COMPLETADO: 'success',
    DEVOLUCION_PARCIAL: 'warning',
    DEVUELTO: 'info',
    ANULADO: 'error',
  }
  return map[st] || 'default'
}

const sellerDisplay = sale => {
  const u = sale?.seller || sale?.user
  return u ? `${u.name} ${u.surname || ''}`.trim() : '—'
}

const buildFilterParams = (extra = {}) => {
  const params = new URLSearchParams()
  if (search.value.trim()) params.append('search', search.value.trim())
  if (branchId.value) params.append('branch_id', branchId.value)
  if (sellerId.value) params.append('seller_id', sellerId.value)
  if (paymentMethod.value) params.append('payment_method', paymentMethod.value)
  if (status.value) params.append('status', status.value)
  if (requiresInvoice.value !== null && requiresInvoice.value !== '') params.append('requires_invoice', requiresInvoice.value)
  if (dateFrom.value) params.append('date_from', dateFrom.value)
  if (dateTo.value) params.append('date_to', dateTo.value)
  Object.entries(extra).forEach(([k, v]) => {
    if (v !== null && v !== undefined && v !== '') params.append(k, v)
  })
  return params
}

const fetchBranchesAndSellers = async () => {
  try {
    const [bRes, sRes] = await Promise.all([
      $api('/public/branches', { method: 'GET' }).catch(() => ({ data: [] })),
      $api('/sales/sellers', { method: 'GET' }).catch(() => ({ data: [] })),
    ])
    const bList = Array.isArray(bRes.data) ? bRes.data : (Array.isArray(bRes) ? bRes : [])
    branches.value = bList
    sellers.value = Array.isArray(sRes.data) ? sRes.data : []

    if (isBranchLocked.value && currentUser.value?.branch_id) {
      branchId.value = Number(currentUser.value.branch_id)
    }
  } catch (err) {
    console.error('Error cargando filtros de historial:', err)
  }
}

const fetchStats = async () => {
  try {
    const params = new URLSearchParams()
    if (branchId.value) params.append('branch_id', branchId.value)
    if (statsDate.value) params.append('date', statsDate.value)
    const res = await $api(`/sales/stats?${params.toString()}`, { method: 'GET' })
    if (res.data) stats.value = { ...stats.value, ...res.data }
  } catch (err) {
    console.error('Error cargando estadísticas de ventas:', err)
  }
}

const fetchSales = async (targetPage = 1) => {
  try {
    isLoading.value = true
    page.value = targetPage
    const params = buildFilterParams({ page: targetPage, per_page: 20 })
    const res = await $api(`/sales?${params.toString()}`, { method: 'GET' })
    const payload = res.data || {}
    sales.value = Array.isArray(payload.data) ? payload.data : []
    total.value = payload.total || 0
    page.value = payload.current_page || 1
    lastPage.value = payload.last_page || 1
  } catch (err) {
    console.error('Error cargando historial de ventas:', err)
    toast.error('Error al cargar el historial de ventas')
  } finally {
    isLoading.value = false
  }
}

const exportExcel = async () => {
  try {
    isExporting.value = true
    const params = buildFilterParams()
    const blob = await $api(`/sales/export-excel?${params.toString()}`, {
      method: 'GET',
      responseType: 'blob',
    })
    const url = URL.createObjectURL(blob)
    const a = document.createElement('a')
    a.href = url
    a.download = `Historial-Ventas-POS-${todayDate.value}.xlsx`
    document.body.appendChild(a)
    a.click()
    document.body.removeChild(a)
    URL.revokeObjectURL(url)
    toast.success('Excel exportado correctamente')
  } catch (err) {
    toast.error('No se pudo exportar el historial a Excel')
  } finally {
    isExporting.value = false
  }
}

const clearFilters = () => {
  search.value = ''
  if (!isBranchLocked.value) branchId.value = null
  sellerId.value = null
  paymentMethod.value = null
  status.value = null
  requiresInvoice.value = null
  dateFrom.value = ''
  dateTo.value = ''
  fetchSales(1)
  fetchStats()
}

const openReceipt = async sale => {
  try {
    const res = await $api(`/sales/${sale.id}`, { method: 'GET' })
    activeReceiptSale.value = res.data
    isReceiptOpen.value = true
  } catch {
    activeReceiptSale.value = sale
    isReceiptOpen.value = true
  }
}

const onSaleCancelled = async () => {
  await Promise.all([fetchSales(page.value), fetchStats()])
}

let searchTimer = null
watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => fetchSales(1), 320)
})

watch([branchId, sellerId, paymentMethod, status, requiresInvoice, dateFrom, dateTo], () => {
  fetchSales(1)
})

watch([branchId, statsDate], () => {
  fetchStats()
})

onMounted(async () => {
  await fetchBranchesAndSellers()
  await Promise.all([fetchSales(1), fetchStats()])
})
</script>

<template>
  <div>
    <!-- Cabecera -->
    <VCard class="mb-4">
      <VCardText class="pa-4">
        <div class="d-flex flex-wrap align-center justify-space-between gap-3">
          <div>
            <h2 class="text-h5 font-weight-bold d-flex align-center gap-2">
              <VIcon icon="ri-bill-line" color="primary" />
              Historial de Ventas
            </h2>
            <div class="text-caption text-medium-emphasis">
              Listado completo de ventas POS, boletas de garantía PDF, facturación y arqueo de caja ({{ total }} registros)
            </div>
          </div>
          <div class="d-flex flex-wrap gap-2">
            <VBtn
              color="success"
              variant="tonal"
              prepend-icon="ri-file-excel-2-line"
              :loading="isExporting"
              @click="exportExcel"
            >
              Exportar Excel
            </VBtn>
            <VBtn
              v-if="canSell"
              color="primary"
              prepend-icon="ri-shopping-bag-3-line"
              :to="{ name: 'ventas' }"
            >
              Nueva Venta (POS)
            </VBtn>
          </div>
        </div>
      </VCardText>
    </VCard>

    <!-- KPIs -->
    <VRow dense class="mb-3">
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="pa-3">
            <div class="text-caption text-medium-emphasis">Ventas ({{ formatSaleDate(statsDate) }})</div>
            <div class="text-h6 font-weight-bold">{{ stats.today_count }}</div>
            <div class="text-caption text-medium-emphasis">{{ stats.today_units }} equipo(s)</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="pa-3">
            <div class="text-caption text-medium-emphasis">Neto Día (Bs.)</div>
            <div class="text-h6 font-weight-bold text-success">
              {{ formatMoney(stats.today_net_bob, 'BOB') }}
            </div>
            <div v-if="stats.today_total_bob !== stats.today_net_bob" class="text-caption text-medium-emphasis">
              Bruto: {{ formatMoney(stats.today_total_bob, 'BOB') }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="pa-3">
            <div class="text-caption text-medium-emphasis">Neto Día (S/)</div>
            <div class="text-h6 font-weight-bold text-warning">
              {{ formatMoney(stats.today_net_pen, 'PEN') }}
            </div>
            <div v-if="stats.today_total_pen !== stats.today_net_pen" class="text-caption text-medium-emphasis">
              Bruto: {{ formatMoney(stats.today_total_pen, 'PEN') }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="pa-3">
            <div class="text-caption text-medium-emphasis">Ventas del Mes (Neto)</div>
            <div class="text-h6 font-weight-bold text-primary">{{ stats.month_count }}</div>
            <div class="text-caption text-medium-emphasis">
              {{ formatMoney(activeCurrency === 'PEN' ? (stats.month_net_pen ?? stats.month_total_pen) : (stats.month_net_bob ?? stats.month_total_bob), activeCurrency) }}
            </div>
            <div
              v-if="(activeCurrency === 'PEN' ? stats.month_warranty_service_pen : stats.month_warranty_service_bob) !== 0"
              class="text-caption text-info"
            >
              Serv. Técnico: {{ formatMoney(activeCurrency === 'PEN' ? stats.month_warranty_service_pen : stats.month_warranty_service_bob, activeCurrency) }}
            </div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Arqueo de Caja del Día -->
    <VCard class="mb-3" variant="tonal" color="primary">
      <VCardText class="pa-3">
        <div class="d-flex flex-wrap align-center justify-space-between gap-2 mb-2">
          <div class="text-caption font-weight-bold text-uppercase d-flex align-center gap-1">
            <VIcon icon="ri-safe-2-line" size="16" />
            Arqueo de Caja por Método ({{ activeCurrency === 'PEN' ? 'S/' : 'Bs.' }})
          </div>
          <div style="width: 170px;">
            <VTextField
              v-model="statsDate"
              type="date"
              :max="todayDate"
              density="compact"
              hide-details
              label="Fecha arqueo"
              bg-color="surface"
            />
          </div>
        </div>

        <VRow dense>
          <VCol cols="6" sm="3">
            <div class="text-caption text-medium-emphasis">Efectivo</div>
            <div class="text-subtitle-2 font-weight-bold">
              {{ formatMoney(activeCurrency === 'PEN' ? stats.today_by_method?.EFECTIVO?.pen : stats.today_by_method?.EFECTIVO?.bob) }}
            </div>
          </VCol>
          <VCol cols="6" sm="3">
            <div class="text-caption text-medium-emphasis">QR</div>
            <div class="text-subtitle-2 font-weight-bold">
              {{ formatMoney(activeCurrency === 'PEN' ? stats.today_by_method?.QR?.pen : stats.today_by_method?.QR?.bob) }}
            </div>
          </VCol>
          <VCol cols="6" sm="3">
            <div class="text-caption text-medium-emphasis">Transferencia</div>
            <div class="text-subtitle-2 font-weight-bold">
              {{ formatMoney(activeCurrency === 'PEN' ? stats.today_by_method?.TRANSFERENCIA?.pen : stats.today_by_method?.TRANSFERENCIA?.bob) }}
            </div>
          </VCol>
          <VCol cols="6" sm="3">
            <div class="text-caption text-medium-emphasis">Tarjeta</div>
            <div class="text-subtitle-2 font-weight-bold">
              {{ formatMoney(activeCurrency === 'PEN' ? stats.today_by_method?.TARJETA?.pen : stats.today_by_method?.TARJETA?.bob) }}
            </div>
          </VCol>
        </VRow>

        <div
          v-if="(activeCurrency === 'PEN' ? stats.today_refund_pen : stats.today_refund_bob) > 0 || (activeCurrency === 'PEN' ? stats.today_credit_note_pen : stats.today_credit_note_bob) > 0 || activeTodayWarrantyService !== 0"
          class="d-flex flex-wrap align-center justify-space-between gap-2 mt-2 pt-2 border-t text-caption"
        >
          <span v-if="(activeCurrency === 'PEN' ? stats.today_credit_note_pen : stats.today_credit_note_bob) > 0" class="text-primary font-weight-bold">
            Canje Nota de Crédito: {{ formatMoney(activeCurrency === 'PEN' ? stats.today_credit_note_pen : stats.today_credit_note_bob) }}
          </span>
          <span v-if="(activeCurrency === 'PEN' ? stats.today_refund_pen : stats.today_refund_bob) > 0" class="text-error font-weight-bold">
            Devoluciones: -{{ formatMoney(activeCurrency === 'PEN' ? stats.today_refund_pen : stats.today_refund_bob) }}
          </span>
          <span class="text-success font-weight-bold">
            Neto Ventas día: {{ formatMoney(activeCurrency === 'PEN' ? stats.today_net_pen : stats.today_net_bob) }}
          </span>
        </div>

        <div
          v-if="activeTodayWarrantyService !== 0"
          class="d-flex flex-wrap align-center justify-space-between gap-2 mt-2 pt-2 border-t text-caption"
        >
          <div class="d-flex flex-wrap align-center gap-2">
            <span class="text-info font-weight-bold">
              Servicio Técnico / Garantías: {{ formatMoney(activeTodayWarrantyService) }}
            </span>
            <span v-if="activeTodayWarrantyMethods.length > 0" class="text-medium-emphasis">
              ({{ activeTodayWarrantyMethods.map(m => `${m.label}: ${formatMoney(m.amount)}`).join(' • ') }})
            </span>
          </div>
          <span class="text-high-emphasis font-weight-bold">
            Total General Caja: {{ formatMoney(activeTodayCashGrandTotal) }}
          </span>
        </div>
      </VCardText>
    </VCard>

    <!-- Filtros -->
    <VCard class="mb-3">
      <VCardText class="pa-3">
        <VRow dense>
          <VCol cols="12" sm="4">
            <VTextField
              v-model="search"
              placeholder="Buscar folio, cliente, CI, NIT, Razón Social o serial..."
              prepend-inner-icon="ri-search-line"
              clearable
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="6" sm="2">
            <VSelect
              v-model="branchId"
              :items="branches"
              item-title="name"
              item-value="id"
              label="Sucursal"
              :clearable="!isBranchLocked"
              :disabled="isBranchLocked"
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="6" sm="2">
            <VAutocomplete
              v-model="sellerId"
              :items="sellers"
              item-title="full_name"
              item-value="id"
              label="Vendedor"
              clearable
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="6" sm="2">
            <VSelect
              v-model="paymentMethod"
              :items="paymentOptions"
              label="Método pago"
              clearable
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="6" sm="2">
            <VSelect
              v-model="status"
              :items="statusOptions"
              label="Estado"
              clearable
              density="compact"
              hide-details
            />
          </VCol>

          <VCol cols="6" sm="3">
            <VTextField
              v-model="dateFrom"
              type="date"
              label="Desde"
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="6" sm="3">
            <VTextField
              v-model="dateTo"
              type="date"
              label="Hasta"
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="6" sm="3">
            <VSelect
              v-model="requiresInvoice"
              :items="invoiceOptions"
              label="Facturación"
              clearable
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="6" sm="3" class="d-flex align-center justify-end">
            <VBtn
              variant="tonal"
              color="secondary"
              prepend-icon="ri-filter-off-line"
              block
              @click="clearFilters"
            >
              Limpiar Filtros
            </VBtn>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <!-- Listado Desktop (Tabla) + Mobile (Tarjetas) -->
    <VCard>
      <VProgressLinear v-if="isLoading" indeterminate color="primary" />

      <div v-if="sales.length === 0 && !isLoading" class="pa-10 text-center text-medium-emphasis">
        <VIcon icon="ri-bill-line" size="46" class="mb-2" />
        <div>No se encontraron ventas con los filtros aplicados.</div>
      </div>

      <!-- Tabla Desktop md+ -->
      <VTable v-else class="d-none d-md-block" density="comfortable" hover>
        <thead>
          <tr>
            <th>Folio / Fecha</th>
            <th>Sucursal / Vendedor</th>
            <th>Cliente / Facturación</th>
            <th>Equipos / Seriales</th>
            <th>Pago</th>
            <th class="text-right">Total / Estado</th>
            <th class="text-right">Boleta</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="sale in sales" :key="sale.id" style="cursor: pointer;" @click="openReceipt(sale)">
            <td class="text-no-wrap">
              <div class="font-weight-bold text-primary">{{ sale.code }}</div>
              <div class="text-caption text-medium-emphasis">
                {{ formatSaleDate(sale.sale_date, sale.created_at) }}
              </div>
            </td>
            <td>
              <div class="font-weight-medium">{{ sale.branch?.name || '—' }}</div>
              <div class="text-caption text-medium-emphasis">
                Vend: {{ sellerDisplay(sale) }}
              </div>
            </td>
            <td>
              <div class="font-weight-medium">{{ sale.customer_name || 'Cliente Mostrador' }}</div>
              <div v-if="sale.customer_document" class="text-caption text-medium-emphasis">
                CI/Doc: {{ sale.customer_document }}
              </div>
              <div v-if="sale.requires_invoice" class="mt-1">
                <VChip size="x-small" color="info" variant="tonal">
                  Factura • {{ sale.currency === 'PEN' ? 'RUC' : 'NIT' }}: {{ sale.invoice_tax_id }}
                </VChip>
              </div>
            </td>
            <td>
              <div class="d-flex flex-wrap gap-1">
                <VChip
                  v-for="item in sale.items"
                  :key="item.id"
                  size="x-small"
                  variant="outlined"
                >
                  {{ item.inventory_unit?.product?.brand?.name }} {{ item.inventory_unit?.product?.model_name }} • {{ item.inventory_unit?.serial }}
                </VChip>
              </div>
            </td>
            <td>
              <VChip size="x-small" color="primary" variant="tonal">
                {{ paymentLabel(sale.payment_method) }}
              </VChip>
              <div v-if="sale.source_return" class="text-caption text-primary mt-1">
                NC: {{ sale.source_return.code }}
              </div>
            </td>
            <td class="text-right text-no-wrap">
              <div class="font-weight-bold text-body-1" :class="sale.status === 'ANULADO' ? 'text-decoration-line-through text-error' : 'text-success'">
                {{ formatMoney(sale.total, sale.currency) }}
              </div>
              <VChip size="x-small" :color="statusColor(sale.status)" variant="tonal">
                {{ sale.status }}
              </VChip>
            </td>
            <td class="text-right text-no-wrap" @click.stop>
              <VBtn
                size="small"
                color="primary"
                variant="tonal"
                prepend-icon="ri-file-pdf-2-line"
                @click="openReceipt(sale)"
              >
                PDF
              </VBtn>
            </td>
          </tr>
        </tbody>
      </VTable>

      <!-- Tarjetas Mobile < md -->
      <div v-if="sales.length > 0" class="d-md-none pa-3 d-flex flex-column gap-2">
        <VSheet
          v-for="sale in sales"
          :key="`mob-${sale.id}`"
          class="pa-3 rounded-lg"
          border
          @click="openReceipt(sale)"
        >
          <div class="d-flex justify-space-between align-start gap-2 mb-1">
            <div>
              <span class="font-weight-bold text-primary">{{ sale.code }}</span>
              <span class="text-caption text-medium-emphasis ms-2">{{ formatSaleDate(sale.sale_date, sale.created_at) }}</span>
            </div>
            <VChip size="x-small" :color="statusColor(sale.status)" variant="tonal">
              {{ sale.status }}
            </VChip>
          </div>
          <div class="text-body-2 font-weight-medium">
            {{ sale.customer_name || 'Cliente Mostrador' }}
            <span v-if="sale.customer_document" class="text-caption text-medium-emphasis"> • {{ sale.customer_document }}</span>
          </div>
          <div class="text-caption text-medium-emphasis mb-2">
            {{ sale.branch?.name }} • Vend: {{ sellerDisplay(sale) }} • {{ paymentLabel(sale.payment_method) }}
          </div>
          <div v-if="sale.requires_invoice" class="mb-2">
            <VChip size="x-small" color="info" variant="tonal">
              Factura: {{ sale.invoice_tax_id }} • {{ sale.invoice_business_name }}
            </VChip>
          </div>
          <div class="d-flex justify-space-between align-center pt-2 border-t">
            <div class="font-weight-bold text-subtitle-1 text-success">
              {{ formatMoney(sale.total, sale.currency) }}
            </div>
            <VBtn size="small" color="primary" variant="tonal" prepend-icon="ri-file-pdf-2-line" @click.stop="openReceipt(sale)">
              Ver Boleta PDF
            </VBtn>
          </div>
        </VSheet>
      </div>

      <div v-if="lastPage > 1" class="d-flex justify-center py-3">
        <VPagination
          v-model="page"
          :length="lastPage"
          :total-visible="5"
          density="compact"
          @update:model-value="fetchSales"
        />
      </div>
    </VCard>

    <!-- Visor PDF Boleta de Venta y Garantía -->
    <SaleReceiptDialog
      v-model="isReceiptOpen"
      :sale="activeReceiptSale"
      :can-cancel="canCancel"
      @cancelled="onSaleCancelled"
    />
  </div>
</template>
