<script setup>
import SaleReceiptDialog from '@/components/system/ventas/SaleReceiptDialog.vue'

definePage({
  meta: {
    permission: 'listar_ventas',
  },
})

const toast = useMaterializeToast()
const { hasPermission } = usePermissions()

// Permisos del usuario (Super-Admin y Gerencia General tienen acceso total)
const canSell = computed(() => hasPermission('registrar_ventas'))
const canCancelSale = computed(() => hasPermission('anular_ventas'))

// Tabs principales: 'pos' | 'historial'
const activeTab = ref('pos')

// Dependencias
const branches = ref([])
const categories = ref([])
const selectedBranchId = ref(null)
const currentBranchInfo = ref(null)

// Catálogo POS
const isLoadingCatalog = ref(false)
const catalogItems = ref([])
const catalogTotal = ref(0)
const catalogPage = ref(1)
const catalogLastPage = ref(1)
const posSearch = ref('')
const posGrade = ref(null)
const posCategoryId = ref(null)

// Carrito POS
const cart = ref([])
const isMobileCheckoutOpen = ref(false)
const isSubmittingSale = ref(false)

// Formulario de cobro
const checkoutForm = ref({
  customer_name: '',
  customer_document: '',
  customer_phone: '',
  payment_method: 'EFECTIVO',
  payment_reference: '',
  discount: 0,
  notes: '',
})

const paymentMethods = [
  { value: 'EFECTIVO', label: 'Efectivo', icon: 'ri-money-dollar-circle-line', color: 'success' },
  { value: 'QR', label: 'QR', icon: 'ri-qr-code-line', color: 'primary' },
  { value: 'TRANSFERENCIA', label: 'Transf.', icon: 'ri-bank-line', color: 'info' },
  { value: 'TARJETA', label: 'Tarjeta', icon: 'ri-bank-card-line', color: 'warning' },
  { value: 'MIXTO', label: 'Mixto', icon: 'ri-exchange-dollar-line', color: 'secondary' },
]

// Comprobante
const isReceiptOpen = ref(false)
const activeReceiptSale = ref(null)

// Estadísticas y Historial
const stats = ref({
  today_count: 0,
  today_units: 0,
  today_total_bob: 0,
  today_total_pen: 0,
  month_count: 0,
  month_total_bob: 0,
  month_total_pen: 0,
})
const isLoadingHistory = ref(false)
const salesHistory = ref([])
const historyTotal = ref(0)
const historyPage = ref(1)
const historyLastPage = ref(1)
const historySearch = ref('')
const historyBranchId = ref(null)
const historyPaymentMethod = ref(null)
const historyStatus = ref(null)

// Helpers de moneda y formato
const activeCurrency = computed(() => {
  const b = branches.value.find(br => br.id === selectedBranchId.value) || currentBranchInfo.value
  return String(b?.currency || 'BOB').toUpperCase()
})

const currencySymbol = computed(() => (activeCurrency.value === 'PEN' ? 'S/' : 'Bs.'))

const formatMoney = (value, currency = activeCurrency.value) => {
  const sym = String(currency).toUpperCase() === 'PEN' ? 'S/' : 'Bs.'
  const num = Number(value || 0)
  return `${sym} ${num.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

const formatDate = dateStr => {
  if (!dateStr) return '—'
  return new Date(dateStr).toLocaleString('es-BO', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

const gradeColor = grade => {
  const map = {
    'A': 'success',
    'B': 'info',
    'C+': 'warning',
    'C': 'warning',
    'D': 'secondary',
  }
  return map[grade] || 'secondary'
}

const paymentLabel = method => {
  const map = {
    EFECTIVO: 'Efectivo',
    QR: 'QR',
    TRANSFERENCIA: 'Transferencia',
    TARJETA: 'Tarjeta',
    MIXTO: 'Mixto',
  }
  return map[method] || method
}

// Cálculos del carrito
const cartIds = computed(() => new Set(cart.value.map(i => i.id)))
const cartSubtotal = computed(() =>
  cart.value.reduce((acc, item) => acc + Math.max(0, Number(item.sale_price || 0)), 0),
)
const cartDiscount = computed(() => Math.max(0, Number(checkoutForm.value.discount || 0)))
const cartTotal = computed(() => Math.max(0, cartSubtotal.value - cartDiscount.value))

// Carga inicial
const loadDependencies = async () => {
  try {
    const [branchRes, catRes] = await Promise.all([
      $api('/branches?per_page=100', { method: 'GET' }),
      $api('/categories?per_page=100', { method: 'GET' }),
    ])

    const rawBranches = branchRes.data
    const listB = (rawBranches && Array.isArray(rawBranches.data))
      ? rawBranches.data
      : (Array.isArray(rawBranches) ? rawBranches : [])
    branches.value = listB

    const rawCats = catRes.data
    categories.value = (rawCats && Array.isArray(rawCats.data))
      ? rawCats.data
      : (Array.isArray(rawCats) ? rawCats : [])

    if (!selectedBranchId.value && listB.length > 0) {
      // Priorizar una tienda comercial (store) por defecto para los vendedores
      const preferred = listB.find(b => b.type === 'store' && b.is_active !== false) || listB[0]
      selectedBranchId.value = preferred.id
    }
  } catch (err) {
    console.error('Error cargando dependencias POS:', err)
    toast.error('No se pudieron cargar las sucursales')
  }
}

const fetchCatalog = async (page = 1) => {
  if (!selectedBranchId.value) return
  try {
    isLoadingCatalog.value = true
    const params = new URLSearchParams()
    params.append('branch_id', selectedBranchId.value)
    params.append('page', page)
    params.append('per_page', 24)
    if (posSearch.value.trim()) params.append('search', posSearch.value.trim())
    if (posGrade.value) params.append('grade', posGrade.value)
    if (posCategoryId.value) params.append('category_id', posCategoryId.value)

    const res = await $api(`/sales/catalog?${params.toString()}`, { method: 'GET' })
    currentBranchInfo.value = res.branch || null
    const payload = res.data || {}
    catalogItems.value = Array.isArray(payload.data) ? payload.data : []
    catalogTotal.value = payload.total || 0
    catalogPage.value = payload.current_page || 1
    catalogLastPage.value = payload.last_page || 1
  } catch (err) {
    console.error('Error cargando catálogo POS:', err)
    toast.error(err?.data?.message || 'Error al cargar equipos disponibles')
  } finally {
    isLoadingCatalog.value = false
  }
}

const fetchStats = async () => {
  try {
    const params = new URLSearchParams()
    if (selectedBranchId.value) params.append('branch_id', selectedBranchId.value)
    const res = await $api(`/sales/stats?${params.toString()}`, { method: 'GET' })
    if (res.data) stats.value = res.data
  } catch (err) {
    console.error('Error cargando estadísticas POS:', err)
  }
}

const fetchHistory = async (page = 1) => {
  try {
    isLoadingHistory.value = true
    const params = new URLSearchParams()
    params.append('page', page)
    params.append('per_page', 20)
    if (historySearch.value.trim()) params.append('search', historySearch.value.trim())
    if (historyBranchId.value) params.append('branch_id', historyBranchId.value)
    if (historyPaymentMethod.value) params.append('payment_method', historyPaymentMethod.value)
    if (historyStatus.value) params.append('status', historyStatus.value)

    const res = await $api(`/sales?${params.toString()}`, { method: 'GET' })
    const payload = res.data || {}
    salesHistory.value = Array.isArray(payload.data) ? payload.data : []
    historyTotal.value = payload.total || 0
    historyPage.value = payload.current_page || 1
    historyLastPage.value = payload.last_page || 1
  } catch (err) {
    console.error('Error cargando historial de ventas:', err)
    toast.error('Error al cargar el historial de ventas')
  } finally {
    isLoadingHistory.value = false
  }
}

// Acciones de carrito
const toggleCartItem = unit => {
  if (!canSell.value) {
    toast.warning('Tu rol solo tiene permiso de consulta en el POS')
    return
  }
  const idx = cart.value.findIndex(i => i.id === unit.id)
  if (idx >= 0) {
    cart.value.splice(idx, 1)
    return
  }
  cart.value.push({
    ...unit,
    sale_price: Number(unit.effective_price || 0),
  })
}

const removeFromCart = id => {
  cart.value = cart.value.filter(i => i.id !== id)
}

const clearCart = () => {
  cart.value = []
  checkoutForm.value = {
    customer_name: '',
    customer_document: '',
    customer_phone: '',
    payment_method: 'EFECTIVO',
    payment_reference: '',
    discount: 0,
    notes: '',
  }
}

// Enter en buscador: si hay coincidencia exacta de serial o 1 solo resultado, agregar directo al carrito
const handleSearchEnter = async () => {
  await fetchCatalog(1)
  const term = posSearch.value.trim().toLowerCase()
  if (!term) return

  const exact = catalogItems.value.find(
    u => u.serial?.toLowerCase() === term || u.serial_alias?.toLowerCase() === term,
  )
  const target = exact || (catalogItems.value.length === 1 ? catalogItems.value[0] : null)
  if (target && !cartIds.value.has(target.id)) {
    toggleCartItem(target)
    toast.success(`Agregado al carrito: ${target.product?.model_name} (${target.serial})`)
    posSearch.value = ''
    await fetchCatalog(1)
  }
}

// Confirmar Venta
const submitSale = async () => {
  if (!canSell.value) return
  if (cart.value.length === 0) {
    toast.warning('Agrega al menos un equipo al carrito')
    return
  }
  const missingPriceItem = cart.value.find(item => !Number.isFinite(Number(item.sale_price)) || Number(item.sale_price) <= 0)
  if (missingPriceItem) {
    toast.warning(`Ingresa un precio mayor a 0 para ${missingPriceItem.product?.model_name || missingPriceItem.serial}`)
    return
  }
  if (cartDiscount.value > cartSubtotal.value) {
    toast.error('El descuento no puede superar el subtotal')
    return
  }

  try {
    isSubmittingSale.value = true
    const payload = {
      branch_id: selectedBranchId.value,
      customer_name: checkoutForm.value.customer_name.trim() || null,
      customer_document: checkoutForm.value.customer_document.trim() || null,
      customer_phone: checkoutForm.value.customer_phone.trim() || null,
      payment_method: checkoutForm.value.payment_method,
      payment_reference: checkoutForm.value.payment_reference.trim() || null,
      discount: cartDiscount.value,
      notes: checkoutForm.value.notes.trim() || null,
      items: cart.value.map(item => ({
        inventory_unit_id: item.id,
        sale_price: Math.max(0, Number(item.sale_price || 0)),
        warranty_months: item.warranty_months,
      })),
    }

    const res = await $api('/sales', {
      method: 'POST',
      body: payload,
    })

    toast.success(res.message || 'Venta registrada exitosamente')
    activeReceiptSale.value = res.data
    isMobileCheckoutOpen.value = false
    isReceiptOpen.value = true
    clearCart()

    await Promise.all([
      fetchCatalog(1),
      fetchStats(),
      fetchHistory(1),
    ])
  } catch (err) {
    toast.error(err?.data?.message || 'No se pudo registrar la venta')
  } finally {
    isSubmittingSale.value = false
  }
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
  await Promise.all([
    fetchCatalog(catalogPage.value),
    fetchStats(),
    fetchHistory(historyPage.value),
  ])
}

// Debounce búsqueda POS
let posSearchTimer = null
watch(posSearch, () => {
  clearTimeout(posSearchTimer)
  posSearchTimer = setTimeout(() => fetchCatalog(1), 320)
})

watch([posGrade, posCategoryId], () => fetchCatalog(1))

watch(selectedBranchId, (newVal, oldVal) => {
  if (oldVal && newVal !== oldVal && cart.value.length > 0) {
    cart.value = []
    toast.info('Carrito vaciado al cambiar de sucursal')
  }
  fetchCatalog(1)
  fetchStats()
})

// Debounce búsqueda Historial
let histSearchTimer = null
watch(historySearch, () => {
  clearTimeout(histSearchTimer)
  histSearchTimer = setTimeout(() => fetchHistory(1), 320)
})

watch([historyBranchId, historyPaymentMethod, historyStatus], () => fetchHistory(1))

watch(activeTab, tab => {
  if (tab === 'historial') {
    fetchHistory(1)
    fetchStats()
  }
})

onMounted(async () => {
  await loadDependencies()
  await Promise.all([fetchCatalog(1), fetchStats(), fetchHistory(1)])
})
</script>

<template>
  <div class="pos-wrapper pb-16 pb-md-4">
    <!-- Cabecera compacta + Tabs -->
    <VCard class="mb-4">
      <VCardText class="pa-3 pa-sm-4">
        <div class="d-flex flex-wrap align-center justify-space-between gap-3">
          <div class="d-flex align-center gap-3">
            <VAvatar color="primary" variant="tonal" size="42" rounded>
              <VIcon icon="ri-shopping-bag-3-line" size="24" />
            </VAvatar>
            <div>
              <h1 class="text-h6 text-sm-h5 font-weight-bold mb-0">
                Punto de Venta (POS)
              </h1>
              <div class="text-caption text-medium-emphasis">
                Venta rápida por serial/IMEI • Optimizado para celular
              </div>
            </div>
          </div>

          <div class="d-flex flex-wrap align-center gap-2 flex-grow-1 flex-sm-grow-0">
            <VSelect
              v-model="selectedBranchId"
              :items="branches"
              item-title="name"
              item-value="id"
              label="Sucursal / Tienda"
              density="compact"
              hide-details
              style="min-width: 200px;"
              prepend-inner-icon="ri-store-2-line"
            />
            <VChip
              :color="activeCurrency === 'PEN' ? 'warning' : 'success'"
              variant="tonal"
              size="default"
              class="font-weight-bold"
            >
              {{ activeCurrency === 'PEN' ? 'Perú (S/)' : 'Bolivia (Bs.)' }}
            </VChip>
          </div>
        </div>

        <!-- Tabs grandes táctiles -->
        <VTabs v-model="activeTab" color="primary" class="mt-3" grow>
          <VTab value="pos" prepend-icon="ri-store-3-line">
            Vender ({{ catalogTotal }})
          </VTab>
          <VTab value="historial" prepend-icon="ri-history-line">
            Historial ({{ historyTotal }})
          </VTab>
        </VTabs>
      </VCardText>
    </VCard>

    <!-- ====================================================== -->
    <!-- TAB 1: PUNTO DE VENTA (POS)                            -->
    <!-- ====================================================== -->
    <div v-show="activeTab === 'pos'">
      <!-- Mini resumen del día -->
      <VRow dense class="mb-3">
        <VCol cols="4">
          <VCard variant="tonal" color="primary">
            <VCardText class="pa-2 pa-sm-3 text-center">
              <div class="text-caption">Ventas Hoy</div>
              <div class="text-subtitle-1 text-sm-h6 font-weight-bold">
                {{ stats.today_count }}
              </div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="4">
          <VCard variant="tonal" color="info">
            <VCardText class="pa-2 pa-sm-3 text-center">
              <div class="text-caption">Equipos Hoy</div>
              <div class="text-subtitle-1 text-sm-h6 font-weight-bold">
                {{ stats.today_units }}
              </div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="4">
          <VCard variant="tonal" color="success">
            <VCardText class="pa-2 pa-sm-3 text-center">
              <div class="text-caption">Total Hoy</div>
              <div class="text-subtitle-2 text-sm-h6 font-weight-bold text-truncate">
                {{ formatMoney(activeCurrency === 'PEN' ? stats.today_total_pen : stats.today_total_bob) }}
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <VRow>
        <!-- COLUMNA IZQUIERDA: BUSCADOR + TARJETAS DE EQUIPOS -->
        <VCol cols="12" md="8">
          <!-- Barra de búsqueda y filtros rápidos -->
          <VCard class="mb-3">
            <VCardText class="pa-3">
              <VTextField
                v-model="posSearch"
                placeholder="Buscar por serial, IMEI, modelo, marca o CPU..."
                prepend-inner-icon="ri-barcode-line"
                clearable
                density="comfortable"
                hide-details
                class="mb-3"
                @keyup.enter="handleSearchEnter"
              >
                <template #append-inner>
                  <VBtn
                    icon="ri-search-line"
                    size="small"
                    variant="text"
                    @click="fetchCatalog(1)"
                  />
                </template>
              </VTextField>

              <div class="d-flex flex-wrap align-center justify-space-between gap-2">
                <!-- Chips CAT táctiles -->
                <div class="d-flex flex-wrap gap-1">
                  <VChip
                    :color="!posGrade ? 'primary' : 'default'"
                    :variant="!posGrade ? 'elevated' : 'tonal'"
                    size="small"
                    @click="posGrade = null"
                  >
                    Todos
                  </VChip>
                  <VChip
                    v-for="g in ['A', 'B', 'C', 'D']"
                    :key="g"
                    :color="posGrade === g ? gradeColor(g) : 'default'"
                    :variant="posGrade === g ? 'elevated' : 'tonal'"
                    size="small"
                    @click="posGrade = posGrade === g ? null : g"
                  >
                    CAT {{ g }}
                  </VChip>
                </div>

                <VSelect
                  v-model="posCategoryId"
                  :items="categories"
                  item-title="name"
                  item-value="id"
                  placeholder="Categoría"
                  clearable
                  density="compact"
                  hide-details
                  style="max-width: 190px; min-width: 140px;"
                />
              </div>
            </VCardText>
          </VCard>

          <!-- Loading -->
          <div v-if="isLoadingCatalog" class="py-10 text-center">
            <VProgressCircular indeterminate color="primary" size="40" />
            <div class="text-body-2 text-medium-emphasis mt-2">
              Buscando equipos disponibles...
            </div>
          </div>

          <!-- Vacío -->
          <VCard v-else-if="catalogItems.length === 0" class="pa-8 text-center">
            <VIcon icon="ri-inbox-2-line" size="48" color="disabled" class="mb-2" />
            <div class="text-subtitle-1 font-weight-bold">
              Sin equipos disponibles con este filtro
            </div>
            <div class="text-body-2 text-medium-emphasis mt-1">
              Verifica la sucursal seleccionada o intenta con otro serial / modelo.
            </div>
          </VCard>

          <!-- Grilla de tarjetas táctiles -->
          <VRow v-else dense>
            <VCol
              v-for="unit in catalogItems"
              :key="unit.id"
              cols="12"
              sm="6"
            >
              <VCard
                class="h-100 d-flex flex-column pos-unit-card"
                :class="{ 'pos-unit-selected': cartIds.has(unit.id) }"
                border
                @click="toggleCartItem(unit)"
              >
                <VCardText class="pa-3 flex-grow-1">
                  <!-- Fila superior: Marca/Modelo + CAT -->
                  <div class="d-flex justify-space-between align-start gap-2 mb-1">
                    <div>
                      <div class="text-caption text-uppercase text-medium-emphasis font-weight-medium">
                        {{ unit.product?.brand || 'Equipo' }} • {{ unit.product?.category || '' }}
                      </div>
                      <div class="text-subtitle-2 font-weight-bold line-clamp-2">
                        {{ unit.product?.model_name || 'Sin modelo' }}
                      </div>
                    </div>
                    <VChip
                      :color="gradeColor(unit.condition_grade)"
                      size="x-small"
                      variant="elevated"
                      class="font-weight-bold flex-shrink-0"
                    >
                      CAT {{ unit.condition_grade || '—' }}
                    </VChip>
                  </div>

                  <!-- Serial -->
                  <div class="d-flex flex-wrap align-center gap-1 my-2">
                    <VChip size="x-small" color="primary" variant="tonal" prepend-icon="ri-barcode-line">
                      {{ unit.serial }}
                    </VChip>
                    <VChip
                      v-if="unit.warranty_months"
                      size="x-small"
                      color="info"
                      variant="tonal"
                      prepend-icon="ri-shield-check-line"
                    >
                      {{ unit.warranty_months }}m
                    </VChip>
                    <VChip
                      v-if="unit.battery_health"
                      size="x-small"
                      color="secondary"
                      variant="tonal"
                      prepend-icon="ri-battery-2-charge-line"
                    >
                      {{ unit.battery_health }}%
                    </VChip>
                  </div>

                  <!-- Hardware -->
                  <div v-if="unit.variant" class="text-caption text-medium-emphasis mb-2">
                    {{ [
                      unit.variant.cpu,
                      unit.variant.ram,
                      unit.variant.storage,
                      unit.variant.gpu,
                    ].filter(Boolean).join(' • ') || 'Configuración estándar' }}
                  </div>

                  <!-- Alerta de detalles estéticos/funcionales -->
                  <VChip
                    v-if="unit.status === 'DISPONIBLE_CON_DETALLE' || (unit.defects && unit.defects.length)"
                    size="x-small"
                    color="warning"
                    variant="tonal"
                    prepend-icon="ri-alert-line"
                    class="mb-2"
                  >
                    {{ unit.defects?.length ? `${unit.defects.length} detalle(s) registrado(s)` : 'Con detalle estético' }}
                  </VChip>
                </VCardText>

                <VDivider />

                <!-- Pie de tarjeta: Precio + Botón 1-tap -->
                <div class="pa-3 d-flex align-center justify-space-between gap-2">
                  <div>
                    <div
                      v-if="unit.has_price"
                      class="text-subtitle-1 font-weight-bold text-success"
                    >
                      {{ formatMoney(unit.effective_price, unit.currency) }}
                    </div>
                    <div v-else class="text-caption text-warning font-weight-bold">
                      Sin precio tarifario
                    </div>
                  </div>

                  <VBtn
                    :color="cartIds.has(unit.id) ? 'success' : 'primary'"
                    :variant="cartIds.has(unit.id) ? 'elevated' : 'tonal'"
                    size="small"
                    :prepend-icon="cartIds.has(unit.id) ? 'ri-check-line' : 'ri-add-line'"
                    @click.stop="toggleCartItem(unit)"
                  >
                    {{ cartIds.has(unit.id) ? 'En carrito' : 'Agregar' }}
                  </VBtn>
                </div>
              </VCard>
            </VCol>
          </VRow>

          <!-- Paginación catálogo -->
          <div v-if="catalogLastPage > 1" class="d-flex justify-center mt-4">
            <VPagination
              v-model="catalogPage"
              :length="catalogLastPage"
              :total-visible="5"
              density="compact"
              @update:model-value="fetchCatalog"
            />
          </div>
        </VCol>

        <!-- COLUMNA DERECHA (SOLO DESKTOP md+): CARRITO Y COBRO -->
        <VCol cols="12" md="4" class="d-none d-md-block">
          <VCard class="pos-sticky-cart" border>
            <VCardTitle class="d-flex align-center justify-space-between pa-3 bg-primary text-white">
              <div class="d-flex align-center gap-2">
                <VIcon icon="ri-shopping-cart-2-line" />
                <span class="text-subtitle-1 font-weight-bold text-white">
                  Carrito ({{ cart.length }})
                </span>
              </div>
              <VBtn
                v-if="cart.length > 0"
                size="x-small"
                variant="text"
                color="white"
                @click="clearCart"
              >
                Limpiar
              </VBtn>
            </VCardTitle>

            <VCardText class="pa-3">
              <div v-if="cart.length === 0" class="py-8 text-center text-medium-emphasis">
                <VIcon icon="ri-shopping-bag-line" size="42" class="mb-2" />
                <div class="text-body-2">Toca cualquier equipo para agregarlo a la venta</div>
              </div>

              <div v-else>
                <!-- Lista de ítems en carrito -->
                <div class="d-flex flex-column gap-2 mb-3" style="max-height: 240px; overflow-y: auto;">
                  <VSheet
                    v-for="item in cart"
                    :key="item.id"
                    class="pa-2 rounded-lg"
                    border
                  >
                    <div class="d-flex justify-space-between align-start gap-1">
                      <div class="text-caption font-weight-bold text-truncate">
                        {{ item.product?.brand }} {{ item.product?.model_name }}
                      </div>
                      <VBtn
                        icon="ri-close-line"
                        size="x-small"
                        variant="text"
                        color="error"
                        @click="removeFromCart(item.id)"
                      />
                    </div>
                    <div class="text-caption text-medium-emphasis mb-1">
                      S/N: {{ item.serial }} • CAT {{ item.condition_grade }}
                    </div>
                    <VTextField
                      v-model.number="item.sale_price"
                      type="number"
                      min="0"
                      step="1"
                      :prefix="currencySymbol"
                      density="compact"
                      hide-details
                      label="Precio venta"
                    />
                  </VSheet>
                </div>

                <VDivider class="my-3" />

                <!-- Método de pago -->
                <div class="text-caption font-weight-bold mb-1">Método de pago</div>
                <div class="d-flex flex-wrap gap-1 mb-3">
                  <VChip
                    v-for="pm in paymentMethods"
                    :key="pm.value"
                    :color="checkoutForm.payment_method === pm.value ? pm.color : 'default'"
                    :variant="checkoutForm.payment_method === pm.value ? 'elevated' : 'tonal'"
                    size="small"
                    :prepend-icon="pm.icon"
                    @click="checkoutForm.payment_method = pm.value"
                  >
                    {{ pm.label }}
                  </VChip>
                </div>

                <VTextField
                  v-if="checkoutForm.payment_method !== 'EFECTIVO'"
                  v-model="checkoutForm.payment_reference"
                  label="N° Operación / Banco / Ref."
                  density="compact"
                  hide-details
                  class="mb-2"
                />

                <!-- Cliente -->
                <VTextField
                  v-model="checkoutForm.customer_name"
                  label="Cliente (opcional)"
                  placeholder="Nombre del comprador"
                  density="compact"
                  hide-details
                  class="mb-2"
                />
                <VRow dense class="mb-2">
                  <VCol cols="6">
                    <VTextField
                      v-model="checkoutForm.customer_document"
                      label="CI / NIT"
                      density="compact"
                      hide-details
                    />
                  </VCol>
                  <VCol cols="6">
                    <VTextField
                      v-model="checkoutForm.customer_phone"
                      label="WhatsApp"
                      placeholder="591..."
                      density="compact"
                      hide-details
                    />
                  </VCol>
                </VRow>

                <VTextField
                  v-model.number="checkoutForm.discount"
                  type="number"
                  min="0"
                  :prefix="currencySymbol"
                  label="Descuento"
                  density="compact"
                  hide-details
                  class="mb-3"
                />

                <!-- Totales -->
                <VSheet class="pa-3 rounded-lg mb-3" color="surface" border>
                  <div class="d-flex justify-space-between text-caption mb-1">
                    <span>Subtotal</span>
                    <span>{{ formatMoney(cartSubtotal) }}</span>
                  </div>
                  <div v-if="cartDiscount > 0" class="d-flex justify-space-between text-caption text-error mb-1">
                    <span>Descuento</span>
                    <span>-{{ formatMoney(cartDiscount) }}</span>
                  </div>
                  <div class="d-flex justify-space-between text-subtitle-1 font-weight-bold">
                    <span>TOTAL</span>
                    <span class="text-success">{{ formatMoney(cartTotal) }}</span>
                  </div>
                </VSheet>

                <VBtn
                  block
                  color="success"
                  size="large"
                  prepend-icon="ri-check-double-line"
                  :loading="isSubmittingSale"
                  :disabled="!canSell"
                  @click="submitSale"
                >
                  Confirmar Venta
                </VBtn>
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>
    </div>

    <!-- ====================================================== -->
    <!-- TAB 2: HISTORIAL DE VENTAS                             -->
    <!-- ====================================================== -->
    <div v-show="activeTab === 'historial'">
      <!-- KPIs -->
      <VRow dense class="mb-3">
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="pa-3">
              <div class="text-caption text-medium-emphasis">Ventas Hoy</div>
              <div class="text-h6 font-weight-bold">{{ stats.today_count }}</div>
              <div class="text-caption text-medium-emphasis">{{ stats.today_units }} equipo(s)</div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="pa-3">
              <div class="text-caption text-medium-emphasis">Total Hoy (Bs.)</div>
              <div class="text-h6 font-weight-bold text-success">
                {{ formatMoney(stats.today_total_bob, 'BOB') }}
              </div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="pa-3">
              <div class="text-caption text-medium-emphasis">Total Hoy (S/)</div>
              <div class="text-h6 font-weight-bold text-warning">
                {{ formatMoney(stats.today_total_pen, 'PEN') }}
              </div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard>
            <VCardText class="pa-3">
              <div class="text-caption text-medium-emphasis">Ventas del Mes</div>
              <div class="text-h6 font-weight-bold text-primary">{{ stats.month_count }}</div>
              <div class="text-caption text-medium-emphasis">
                {{ formatMoney(stats.month_total_bob, 'BOB') }}
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <!-- Filtros historial -->
      <VCard class="mb-3">
        <VCardText class="pa-3">
          <VRow dense>
            <VCol cols="12" sm="4">
              <VTextField
                v-model="historySearch"
                placeholder="Buscar código, cliente o serial..."
                prepend-inner-icon="ri-search-line"
                clearable
                density="compact"
                hide-details
              />
            </VCol>
            <VCol cols="6" sm="3">
              <VSelect
                v-model="historyBranchId"
                :items="branches"
                item-title="name"
                item-value="id"
                label="Sucursal"
                clearable
                density="compact"
                hide-details
              />
            </VCol>
            <VCol cols="6" sm="3">
              <VSelect
                v-model="historyPaymentMethod"
                :items="paymentMethods"
                item-title="label"
                item-value="value"
                label="Pago"
                clearable
                density="compact"
                hide-details
              />
            </VCol>
            <VCol cols="12" sm="2">
              <VSelect
                v-model="historyStatus"
                :items="['COMPLETADO', 'ANULADO']"
                label="Estado"
                clearable
                density="compact"
                hide-details
              />
            </VCol>
          </VRow>
        </VCardText>
      </VCard>

      <!-- Lista de ventas -->
      <div v-if="isLoadingHistory" class="py-10 text-center">
        <VProgressCircular indeterminate color="primary" />
      </div>

      <VCard v-else-if="salesHistory.length === 0" class="pa-8 text-center">
        <VIcon icon="ri-receipt-line" size="48" color="disabled" class="mb-2" />
        <div class="text-subtitle-1 font-weight-bold">Aún no hay ventas registradas</div>
        <div class="text-body-2 text-medium-emphasis">
          Las ventas que realices desde el Punto de Venta aparecerán aquí al instante.
        </div>
      </VCard>

      <div v-else class="d-flex flex-column gap-2">
        <VCard
          v-for="sale in salesHistory"
          :key="sale.id"
          border
          @click="openReceipt(sale)"
        >
          <VCardText class="pa-3">
            <div class="d-flex flex-wrap justify-space-between align-center gap-2">
              <div>
                <div class="d-flex align-center gap-2">
                  <span class="text-subtitle-2 font-weight-bold text-primary">
                    {{ sale.code }}
                  </span>
                  <VChip
                    size="x-small"
                    :color="sale.status === 'COMPLETADO' ? 'success' : 'error'"
                    variant="tonal"
                  >
                    {{ sale.status }}
                  </VChip>
                  <VChip size="x-small" color="secondary" variant="tonal">
                    {{ paymentLabel(sale.payment_method) }}
                  </VChip>
                </div>
                <div class="text-body-2 mt-1">
                  {{ sale.customer_name || 'Cliente Mostrador' }}
                  <span class="text-caption text-medium-emphasis">
                    • {{ sale.branch?.name }} • {{ sale.items_count }} equipo(s)
                  </span>
                </div>
                <div class="text-caption text-medium-emphasis">
                  {{ formatDate(sale.created_at) }}
                  <span v-if="sale.user"> • Vendedor: {{ sale.user.name }}</span>
                </div>
              </div>

              <div class="text-right">
                <div class="text-subtitle-1 font-weight-bold text-success">
                  {{ formatMoney(sale.total, sale.currency) }}
                </div>
                <VBtn
                  size="x-small"
                  variant="tonal"
                  color="primary"
                  prepend-icon="ri-receipt-line"
                  class="mt-1"
                  @click.stop="openReceipt(sale)"
                >
                  Comprobante
                </VBtn>
              </div>
            </div>
          </VCardText>
        </VCard>

        <div v-if="historyLastPage > 1" class="d-flex justify-center mt-3">
          <VPagination
            v-model="historyPage"
            :length="historyLastPage"
            :total-visible="5"
            density="compact"
            @update:model-value="fetchHistory"
          />
        </div>
      </div>
    </div>

    <!-- ====================================================== -->
    <!-- BARRA FLOTANTE INFERIOR (SOLO CELULAR < md)            -->
    <!-- ====================================================== -->
    <VSheet
      v-if="activeTab === 'pos' && cart.length > 0"
      class="d-md-none pos-mobile-bar pa-3"
      elevation="12"
      color="surface"
    >
      <div class="d-flex align-center justify-space-between gap-3">
        <div>
          <div class="text-caption text-medium-emphasis">
            {{ cart.length }} equipo(s) seleccionado(s)
          </div>
          <div class="text-subtitle-1 font-weight-bold text-success">
            {{ formatMoney(cartTotal) }}
          </div>
        </div>
        <VBtn
          color="success"
          size="large"
          append-icon="ri-arrow-right-line"
          @click="isMobileCheckoutOpen = true"
        >
          Cobrar
        </VBtn>
      </div>
    </VSheet>

    <!-- ====================================================== -->
    <!-- MODAL DE COBRO PANTALLA COMPLETA PARA CELULAR          -->
    <!-- ====================================================== -->
    <VDialog
      v-model="isMobileCheckoutOpen"
      fullscreen
      scrollable
      transition="dialog-bottom-transition"
    >
      <VCard class="d-flex flex-column" style="height: 100dvh;">
        <VToolbar color="primary" density="comfortable" class="flex-grow-0">
          <VBtn icon="ri-arrow-left-line" color="white" @click="isMobileCheckoutOpen = false" />
          <VToolbarTitle class="text-white font-weight-bold">
            Finalizar Venta ({{ cart.length }})
          </VToolbarTitle>
          <VBtn variant="text" color="white" size="small" @click="clearCart(); isMobileCheckoutOpen = false">
            Vaciar
          </VBtn>
        </VToolbar>

        <VCardText class="pa-4 flex-grow-1" style="overflow-y: auto;">
          <!-- Ítems -->
          <div class="text-subtitle-2 font-weight-bold mb-2">Equipos en carrito</div>
          <div class="d-flex flex-column gap-2 mb-4">
            <VSheet v-for="item in cart" :key="item.id" class="pa-3 rounded-lg" border>
              <div class="d-flex justify-space-between align-start">
                <div>
                  <div class="text-body-2 font-weight-bold">
                    {{ item.product?.brand }} {{ item.product?.model_name }}
                  </div>
                  <div class="text-caption text-medium-emphasis">
                    S/N: {{ item.serial }} • CAT {{ item.condition_grade }}
                  </div>
                </div>
                <VBtn
                  icon="ri-delete-bin-line"
                  size="small"
                  variant="text"
                  color="error"
                  @click="removeFromCart(item.id)"
                />
              </div>
              <VTextField
                v-model.number="item.sale_price"
                type="number"
                min="0"
                :prefix="currencySymbol"
                label="Precio de venta"
                density="comfortable"
                hide-details
                class="mt-2"
              />
            </VSheet>
          </div>

          <!-- Método de pago -->
          <div class="text-subtitle-2 font-weight-bold mb-2">Método de pago</div>
          <div class="d-flex flex-wrap gap-2 mb-3">
            <VChip
              v-for="pm in paymentMethods"
              :key="pm.value"
              :color="checkoutForm.payment_method === pm.value ? pm.color : 'default'"
              :variant="checkoutForm.payment_method === pm.value ? 'elevated' : 'tonal'"
              size="large"
              :prepend-icon="pm.icon"
              @click="checkoutForm.payment_method = pm.value"
            >
              {{ pm.label }}
            </VChip>
          </div>

          <VTextField
            v-if="checkoutForm.payment_method !== 'EFECTIVO'"
            v-model="checkoutForm.payment_reference"
            label="N° Operación / Banco / Referencia"
            density="comfortable"
            class="mb-2"
          />

          <!-- Datos cliente -->
          <div class="text-subtitle-2 font-weight-bold mb-2 mt-2">Datos del cliente (opcional)</div>
          <VTextField
            v-model="checkoutForm.customer_name"
            label="Nombre del cliente"
            density="comfortable"
            class="mb-2"
          />
          <VRow dense class="mb-2">
            <VCol cols="6">
              <VTextField
                v-model="checkoutForm.customer_document"
                label="CI / NIT"
                density="comfortable"
              />
            </VCol>
            <VCol cols="6">
              <VTextField
                v-model="checkoutForm.customer_phone"
                label="WhatsApp"
                placeholder="591..."
                density="comfortable"
              />
            </VCol>
          </VRow>

          <VTextField
            v-model.number="checkoutForm.discount"
            type="number"
            min="0"
            :prefix="currencySymbol"
            label="Descuento"
            density="comfortable"
            class="mb-2"
          />

          <VTextarea
            v-model="checkoutForm.notes"
            label="Observaciones (opcional)"
            rows="2"
            density="comfortable"
          />

          <!-- Resumen total -->
          <VSheet class="pa-3 rounded-lg mt-2" color="surface" border>
            <div class="d-flex justify-space-between text-body-2 mb-1">
              <span>Subtotal</span>
              <span>{{ formatMoney(cartSubtotal) }}</span>
            </div>
            <div v-if="cartDiscount > 0" class="d-flex justify-space-between text-body-2 text-error mb-1">
              <span>Descuento</span>
              <span>-{{ formatMoney(cartDiscount) }}</span>
            </div>
            <VDivider class="my-2" />
            <div class="d-flex justify-space-between text-h6 font-weight-bold">
              <span>TOTAL A COBRAR</span>
              <span class="text-success">{{ formatMoney(cartTotal) }}</span>
            </div>
          </VSheet>
        </VCardText>

        <VDivider />
        <VCardActions class="pa-3 bg-surface flex-grow-0">
          <VBtn
            block
            color="success"
            size="large"
            prepend-icon="ri-check-double-line"
            :loading="isSubmittingSale"
            :disabled="cart.length === 0 || !canSell"
            @click="submitSale"
          >
            Confirmar • {{ formatMoney(cartTotal) }}
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Comprobante Digital + WhatsApp -->
    <SaleReceiptDialog
      v-model="isReceiptOpen"
      :sale="activeReceiptSale"
      :can-cancel="canCancelSale"
      @cancelled="onSaleCancelled"
    />
  </div>
</template>

<style scoped>
.pos-unit-card {
  cursor: pointer;
  transition: transform 0.12s ease, border-color 0.15s ease, box-shadow 0.15s ease;
}

.pos-unit-card:hover {
  transform: translateY(-2px);
}

.pos-unit-selected {
  border: 2px solid rgb(var(--v-theme-success)) !important;
  box-shadow: 0 4px 14px rgba(var(--v-theme-success), 0.18);
}

.pos-sticky-cart {
  position: sticky;
  top: 84px;
}

.pos-mobile-bar {
  position: fixed;
  bottom: 0;
  left: 0;
  right: 0;
  z-index: 1005;
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}

.line-clamp-2 {
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
</style>
