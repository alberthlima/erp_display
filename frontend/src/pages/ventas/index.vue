<script setup>
import ReservationAddDialog from '@/components/system/reservas/ReservationAddDialog.vue'
import SaleReceiptDialog from '@/components/system/ventas/SaleReceiptDialog.vue'

definePage({
  meta: {
    permission: 'listar_ventas',
  },
})

const route = useRoute()
const toast = useMaterializeToast()
const { hasPermission } = usePermissions()

// Permisos del usuario (Super-Admin y Gerencia General tienen acceso total)
const canSell = computed(() => hasPermission('registrar_ventas'))
const canCancelSale = computed(() => hasPermission('anular_ventas'))
const canReserve = computed(() => hasPermission('registrar_reservas'))
const isReservationDialogOpen = ref(false)
const activeReservation = ref(null)

// Usuario actual y restricción de sucursal para vendedores
const currentUser = computed(() => {
  if (typeof localStorage === 'undefined') return null
  try {
    return JSON.parse(localStorage.getItem('user') || 'null')
  } catch {
    return null
  }
})

const isMultiBranchUser = computed(() => {
  const roleName = currentUser.value?.role?.name || ''
  return ['Super-Admin', 'Gerencia General', 'Jefe de Inventario'].includes(roleName)
})

const restrictedBranchId = computed(() => {
  if (isMultiBranchUser.value) return null
  const bid = currentUser.value?.branch_id
  return bid ? Number(bid) : null
})

const isBranchLocked = computed(() => Boolean(restrictedBranchId.value))

const getTodayLocalDate = () => {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

const todayDate = ref(getTodayLocalDate())

// Tabs principales: 'pos' | 'historial'
const activeTab = ref('pos')

// Dependencias
const branches = ref([])
const categories = ref([])
const sellersList = ref([])
const availableCreditNotes = ref([])
const selectedCreditNoteId = ref(null)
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
  sale_date: getTodayLocalDate(),
  seller_id: null,
  customer_id: null,
  customer_name: '',
  customer_document: '',
  customer_document_complement: '',
  customer_document_extension: null,
  customer_phone: '',
  customer_email: '',
  requires_invoice: false,
  invoice_tax_id: '',
  invoice_business_name: '',
  invoice_email: '',
  payment_method: 'EFECTIVO',
  payment_reference: '',
  payment_breakdown: [],
  discount: 0,
  notes: '',
})

const boliviaExtensions = ['LP', 'CB', 'SC', 'OR', 'PT', 'TJ', 'CH', 'BE', 'PD']
const customerLookupItems = ref([])
const customerLookupSearch = ref('')
const isSearchingCustomers = ref(false)
let customerLookupTimer = null

const fetchCustomerLookup = async term => {
  const q = String(term || '').trim()
  if (q.length < 2) {
    customerLookupItems.value = []
    return
  }
  try {
    isSearchingCustomers.value = true
    const res = await $api(`/customers/lookup?q=${encodeURIComponent(q)}`, { method: 'GET' })
    const rows = Array.isArray(res.data) ? res.data : []
    customerLookupItems.value = rows.map(c => ({
      ...c,
      lookupLabel: `${c.formatted_document || c.document_number} — ${c.full_name}${c.tax_id ? ` (NIT: ${c.tax_id})` : ''}`,
    }))
  } catch (err) {
    console.error('Error buscando clientes:', err)
  } finally {
    isSearchingCustomers.value = false
  }
}

watch(customerLookupSearch, val => {
  clearTimeout(customerLookupTimer)
  customerLookupTimer = setTimeout(() => fetchCustomerLookup(val), 280)
})

const onSelectCustomerLookup = customerId => {
  checkoutForm.value.customer_id = customerId || null
  if (!customerId) return
  const c = customerLookupItems.value.find(item => item.id === customerId)
  if (!c) return
  checkoutForm.value.customer_document = c.document_number || ''
  checkoutForm.value.customer_document_complement = c.document_complement || ''
  checkoutForm.value.customer_document_extension = c.document_extension || null
  checkoutForm.value.customer_name = c.full_name || ''
  checkoutForm.value.customer_phone = c.phone || ''
  checkoutForm.value.customer_email = c.email || ''
  checkoutForm.value.requires_invoice = Boolean(c.requires_invoice)
  checkoutForm.value.invoice_tax_id = c.tax_id || ''
  checkoutForm.value.invoice_business_name = c.business_name || ''
  checkoutForm.value.invoice_email = c.tax_email || c.email || ''
}

const copyIdentityToInvoice = () => {
  const doc = String(checkoutForm.value.customer_document || '').trim()
  const comp = String(checkoutForm.value.customer_document_complement || '').trim()
  checkoutForm.value.invoice_tax_id = doc ? (comp ? `${doc}-${comp}` : doc) : ''
  checkoutForm.value.invoice_business_name = String(checkoutForm.value.customer_name || '').trim()
  if (!checkoutForm.value.invoice_email && checkoutForm.value.customer_email) {
    checkoutForm.value.invoice_email = checkoutForm.value.customer_email
  }
}

const breakdownMethods = [
  { value: 'EFECTIVO', title: 'Efectivo' },
  { value: 'QR', title: 'QR' },
  { value: 'TRANSFERENCIA', title: 'Transferencia' },
  { value: 'TARJETA', title: 'Tarjeta' },
]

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
  month_gross_bob: 0,
  month_gross_pen: 0,
  month_credit_note_bob: 0,
  month_credit_note_pen: 0,
  month_refund_bob: 0,
  month_refund_pen: 0,
  month_net_bob: 0,
  month_net_pen: 0,
  month_total_bob: 0,
  month_total_pen: 0,
  month_warranty_service_bob: 0,
  month_warranty_service_pen: 0,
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
const historyDateFrom = ref('')
const historyDateTo = ref('')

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

const formatSaleDate = (saleDate, createdAt) => {
  if (typeof saleDate === 'string' && /^\d{4}-\d{2}-\d{2}/.test(saleDate)) {
    const [y, m, d] = saleDate.slice(0, 10).split('-')
    return `${d}/${m}/${y}`
  }
  return formatDate(createdAt)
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
    NOTA_CREDITO: 'Nota de Crédito',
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

const selectedCreditNote = computed(() =>
  availableCreditNotes.value.find(c => c.id === selectedCreditNoteId.value) || null,
)
const appliedCreditAmount = computed(() =>
  selectedCreditNote.value ? Math.min(Number(selectedCreditNote.value.refund_amount || 0), cartTotal.value) : 0,
)
const appliedReservationDeposit = computed(() =>
  activeReservation.value ? Math.min(Number(activeReservation.value.deposit_amount || 0), cartTotal.value) : 0,
)
const netCashToPay = computed(() =>
  Math.max(0, Math.round((cartTotal.value - appliedCreditAmount.value - appliedReservationDeposit.value) * 100) / 100),
)
const creditNoteExcess = computed(() =>
  selectedCreditNote.value
    ? Math.max(0, Math.round((Number(selectedCreditNote.value.refund_amount || 0) - cartTotal.value) * 100) / 100)
    : 0,
)
const isCreditNoteDowngrade = computed(() =>
  Boolean(selectedCreditNote.value)
  && cart.value.length > 0
  && cartTotal.value + 0.001 < Number(selectedCreditNote.value.refund_amount || 0),
)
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

const creditNoteOptions = computed(() =>
  availableCreditNotes.value
    .filter(c => c.currency === activeCurrency.value)
    .map(c => ({
      ...c,
      label: `${c.code} • ${formatMoney(c.refund_amount, c.currency)} — ${c.customer_name || 'Cliente'}${c.warranty_claim_code ? ` (${c.warranty_claim_code})` : ''}`,
    })),
)

watch(selectedCreditNoteId, async newId => {
  const note = availableCreditNotes.value.find(c => c.id === newId)
  if (!note) return
  if (!checkoutForm.value.customer_name && note.customer_name) checkoutForm.value.customer_name = note.customer_name
  if (!checkoutForm.value.customer_document && note.customer_document) checkoutForm.value.customer_document = note.customer_document
  if (!checkoutForm.value.customer_phone && note.customer_phone) checkoutForm.value.customer_phone = note.customer_phone
  if (note.original_seller_id) checkoutForm.value.seller_id = note.original_seller_id

  if (note.customer_document && !checkoutForm.value.customer_id) {
    const baseDoc = String(note.customer_document).trim().split(/[\s-]/)[0]
    if (baseDoc.length >= 2) {
      await fetchCustomerLookup(baseDoc)
      const exact = customerLookupItems.value.find(
        c => String(c.document_number || '').toLowerCase() === baseDoc.toLowerCase()
          || String(c.formatted_document || '').toLowerCase() === String(note.customer_document).trim().toLowerCase(),
      )
      if (exact) {
        onSelectCustomerLookup(exact.id)
      }
    }
  }
})

// Detecta si se aplicó descuento o se bajó el precio respecto al tarifario (requiere nota de autorización)
const needsDiscountAuth = computed(() => {
  if (cartDiscount.value > 0) return true
  return cart.value.some(item => item.has_price && Number(item.sale_price || 0) < Number(item.effective_price || 0))
})

const mixedBreakdownTotal = computed(() =>
  (checkoutForm.value.payment_breakdown || []).reduce((acc, row) => acc + Math.max(0, Number(row.amount || 0)), 0),
)

const mixedBreakdownDiff = computed(() =>
  Math.round((netCashToPay.value - mixedBreakdownTotal.value) * 100) / 100,
)

const addBreakdownRow = () => {
  checkoutForm.value.payment_breakdown.push({
    method: 'QR',
    amount: mixedBreakdownDiff.value > 0 ? mixedBreakdownDiff.value : 0,
    reference: '',
  })
}

const removeBreakdownRow = idx => {
  checkoutForm.value.payment_breakdown.splice(idx, 1)
}

watch(() => checkoutForm.value.payment_method, method => {
  if (method === 'MIXTO' && checkoutForm.value.payment_breakdown.length === 0) {
    const target = netCashToPay.value
    checkoutForm.value.payment_breakdown = [
      { method: 'EFECTIVO', amount: target > 0 ? Math.floor(target / 2) : 0, reference: '' },
      { method: 'QR', amount: target > 0 ? Math.ceil(target / 2) : 0, reference: '' },
    ]
  }
})

// Carga inicial
const fetchCreditNotes = async () => {
  try {
    const res = await $api('/sales/credit-notes', { method: 'GET' })
    availableCreditNotes.value = Array.isArray(res?.data) ? res.data : []
    const qCode = typeof route.query?.credit_note === 'string' ? route.query.credit_note.trim().toUpperCase() : ''
    if (qCode && !selectedCreditNoteId.value) {
      const match = availableCreditNotes.value.find(c => c.code?.toUpperCase() === qCode)
      if (match) selectedCreditNoteId.value = match.id
    }
  } catch (err) {
    console.error('Error cargando notas de crédito:', err)
  }
}

const loadDependencies = async () => {
  try {
    const [branchRes, catRes, sellersRes] = await Promise.all([
      $api('/branches?per_page=100', { method: 'GET' }),
      $api('/categories?per_page=100', { method: 'GET' }),
      $api('/sales/sellers', { method: 'GET' }),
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

    sellersList.value = Array.isArray(sellersRes?.data) ? sellersRes.data : []
    if (!checkoutForm.value.seller_id && currentUser.value?.id) {
      checkoutForm.value.seller_id = Number(currentUser.value.id)
    }

    await fetchCreditNotes()

    if (restrictedBranchId.value) {
      selectedBranchId.value = restrictedBranchId.value
      historyBranchId.value = restrictedBranchId.value
    } else if (!selectedBranchId.value && listB.length > 0) {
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
    toast.error(err?._data?.message || err?.data?.message || 'Error al cargar equipos disponibles')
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
    if (historyDateFrom.value) params.append('date_from', historyDateFrom.value)
    if (historyDateTo.value) params.append('date_to', historyDateTo.value)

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
  todayDate.value = getTodayLocalDate()
  cart.value = []
  selectedCreditNoteId.value = null
  activeReservation.value = null
  customerLookupSearch.value = ''
  customerLookupItems.value = []
  checkoutForm.value = {
    sale_date: todayDate.value,
    seller_id: currentUser.value?.id ? Number(currentUser.value.id) : null,
    customer_id: null,
    customer_name: '',
    customer_document: '',
    customer_document_complement: '',
    customer_document_extension: null,
    customer_phone: '',
    customer_email: '',
    requires_invoice: false,
    invoice_tax_id: '',
    invoice_business_name: '',
    invoice_email: '',
    payment_method: 'EFECTIVO',
    payment_reference: '',
    payment_breakdown: [],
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
  if (checkoutForm.value.sale_date && checkoutForm.value.sale_date > todayDate.value) {
    toast.error('La fecha de venta no puede ser futura')
    return
  }
  if (isCreditNoteDowngrade.value) {
    toast.error(`El total de la nueva venta (${formatMoney(cartTotal.value)}) no puede ser menor al monto de la Nota de Crédito (${formatMoney(selectedCreditNote.value.refund_amount)}). Para devoluciones parciales de efectivo usa el módulo de Devoluciones.`)
    return
  }
  if (needsDiscountAuth.value && !checkoutForm.value.notes.trim()) {
    toast.warning('Indica en Observaciones quién autorizó el descuento o ajuste de precio (ej: Autorizado por Gerencia)')
    return
  }
  if (checkoutForm.value.requires_invoice) {
    if (!checkoutForm.value.invoice_tax_id.trim() || !checkoutForm.value.invoice_business_name.trim()) {
      toast.warning(`Para emitir con factura debes ingresar ${activeCurrency.value === 'PEN' ? 'RUC' : 'NIT'} y Razón Social`)
      return
    }
  }
  if (checkoutForm.value.payment_method === 'MIXTO' && netCashToPay.value > 0) {
    const validRows = (checkoutForm.value.payment_breakdown || []).filter(r => Number(r.amount || 0) > 0)
    if (validRows.length < 2) {
      toast.warning('En pago mixto debes ingresar al menos 2 métodos con monto mayor a 0')
      return
    }
    if (Math.abs(mixedBreakdownDiff.value) > 0.01) {
      toast.error(`El desglose de pago mixto debe sumar exactamente ${formatMoney(netCashToPay.value)}`)
      return
    }
  }

  try {
    isSubmittingSale.value = true
    const hasCreditNote = Boolean(selectedCreditNote.value)
    const hasReservation = Boolean(activeReservation.value)
    const effectiveMethod = hasCreditNote && netCashToPay.value <= 0.01
      ? 'NOTA_CREDITO'
      : (hasReservation && netCashToPay.value <= 0.01 ? 'ADELANTO_RESERVA' : checkoutForm.value.payment_method)

    const payload = {
      branch_id: selectedBranchId.value,
      sale_date: checkoutForm.value.sale_date || todayDate.value,
      seller_id: checkoutForm.value.seller_id || null,
      source_return_id: selectedCreditNoteId.value || null,
      reservation_id: activeReservation.value?.id || null,
      customer_id: checkoutForm.value.customer_id || null,
      customer_name: checkoutForm.value.customer_name.trim() || null,
      customer_document: checkoutForm.value.customer_document.trim() || null,
      customer_document_complement: checkoutForm.value.customer_document_complement.trim() || null,
      customer_document_extension: checkoutForm.value.customer_document_extension || null,
      customer_phone: checkoutForm.value.customer_phone.trim() || null,
      customer_email: checkoutForm.value.customer_email.trim() || null,
      requires_invoice: Boolean(checkoutForm.value.requires_invoice),
      invoice_tax_id: checkoutForm.value.requires_invoice ? (checkoutForm.value.invoice_tax_id.trim() || null) : null,
      invoice_business_name: checkoutForm.value.requires_invoice ? (checkoutForm.value.invoice_business_name.trim() || null) : null,
      invoice_email: checkoutForm.value.requires_invoice ? (checkoutForm.value.invoice_email.trim() || null) : null,
      payment_method: effectiveMethod,
      payment_reference: checkoutForm.value.payment_reference.trim() || null,
      payment_breakdown: effectiveMethod === 'MIXTO'
        ? checkoutForm.value.payment_breakdown
          .filter(r => Number(r.amount || 0) > 0)
          .map(r => ({
            method: r.method,
            amount: Number(r.amount),
            reference: r.reference?.trim() || null,
          }))
        : null,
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
      fetchCreditNotes(),
    ])
  } catch (err) {
    toast.error(err?._data?.message || err?.data?.message || 'No se pudo registrar la venta')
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
    fetchCreditNotes(),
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

watch([historyBranchId, historyPaymentMethod, historyStatus, historyDateFrom, historyDateTo], () => fetchHistory(1))

watch(activeTab, tab => {
  if (tab === 'historial') {
    fetchHistory(1)
    fetchStats()
  }
})

const loadReservationFromQuery = async () => {
  const resId = route.query?.reservation
  if (!resId) return
  try {
    const res = await $api(`/reservations/${resId}`, { method: 'GET' })
    const r = res.data
    if (!r || r.status !== 'ACTIVA') {
      toast.warning('La reserva ya no se encuentra activa')
      return
    }
    activeReservation.value = r
    if (r.branch_id && !isBranchLocked.value) {
      selectedBranchId.value = Number(r.branch_id)
    }
    cart.value = (r.items || []).map(it => ({
      id: it.inventory_unit_id,
      serial: it.inventory_unit?.serial,
      condition_grade: it.inventory_unit?.condition_grade,
      effective_price: Number(it.agreed_price || 0),
      sale_price: Number(it.agreed_price || 0),
      product: {
        brand: it.inventory_unit?.product?.brand?.name,
        model_name: it.inventory_unit?.product?.model_name,
      },
      variant: it.inventory_unit?.variant,
    }))
    checkoutForm.value.customer_id = r.customer_id || null
    checkoutForm.value.customer_name = r.customer_name || ''
    checkoutForm.value.customer_document = r.customer_document || ''
    checkoutForm.value.customer_phone = r.customer_phone || ''
    if (r.seller_id) checkoutForm.value.seller_id = Number(r.seller_id)
    toast.info(`Reserva ${r.code} cargada — Adelanto aplicado: ${formatMoney(r.deposit_amount, r.currency)}`)
  } catch (err) {
    toast.error('No se pudo cargar la reserva seleccionada')
  }
}

const onReservationCreated = async () => {
  clearCart()
  await Promise.all([fetchCatalog(1), fetchStats()])
}

onMounted(async () => {
  await loadDependencies()
  await Promise.all([fetchCatalog(1), fetchStats(), fetchHistory(1)])
  await loadReservationFromQuery()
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
              :label="restrictedBranchId ? 'Tu Sucursal Asignada' : 'Sucursal / Tienda'"
              :disabled="Boolean(restrictedBranchId)"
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
                    v-for="g in ['A', 'B', 'C+', 'C', 'D']"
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
                      {{ unit.warranty_months }}m HW
                    </VChip>
                    <VChip
                      v-if="unit.battery_warranty_months > 0"
                      size="x-small"
                      color="success"
                      variant="tonal"
                      prepend-icon="ri-battery-charge-line"
                    >
                      {{ unit.battery_warranty_months }}m Bat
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

                <!-- Nota de Crédito (Upgrade / DEV-XXXX) -->
                <VAutocomplete
                  v-if="creditNoteOptions.length > 0"
                  v-model="selectedCreditNoteId"
                  :items="creditNoteOptions"
                  item-title="label"
                  item-value="id"
                  label="Aplicar Nota de Crédito (Upgrade)"
                  prepend-inner-icon="ri-coupon-3-line"
                  clearable
                  density="compact"
                  hide-details
                  class="mb-2"
                />

                <!-- Vendedor (Comisión) -->
                <VSelect
                  v-if="sellersList.length > 0"
                  v-model="checkoutForm.seller_id"
                  :items="sellersList"
                  item-title="full_name"
                  item-value="id"
                  label="Vendedor (Comisión)"
                  prepend-inner-icon="ri-user-star-line"
                  density="compact"
                  hide-details
                  class="mb-2"
                />

                <!-- Método de pago (si queda diferencia > 0) -->
                <template v-if="netCashToPay > 0">
                  <div class="text-caption font-weight-bold mb-1">
                    {{ selectedCreditNote ? 'Método de pago (Diferencia)' : 'Método de pago' }}
                  </div>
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
                </template>
                <VAlert v-else-if="isCreditNoteDowngrade" type="error" variant="tonal" density="compact" class="mb-2">
                  El total de la nueva venta (<strong>{{ formatMoney(cartTotal) }}</strong>) no puede ser menor al monto de la Nota de Crédito (<strong>{{ formatMoney(selectedCreditNote.refund_amount) }}</strong>). Para devoluciones parciales de efectivo usa el módulo de Devoluciones.
                </VAlert>
                <VAlert v-else-if="selectedCreditNote" type="success" variant="tonal" density="compact" class="mb-2">
                  Cubierto 100% por Nota de Crédito {{ selectedCreditNote.code }} ({{ currencySymbol }} 0 en caja).
                </VAlert>

                <VTextField
                  v-if="checkoutForm.payment_method !== 'EFECTIVO' && checkoutForm.payment_method !== 'MIXTO'"
                  v-model="checkoutForm.payment_reference"
                  label="N° Operación / Banco / Ref."
                  density="compact"
                  hide-details
                  class="mb-2"
                />

                <!-- Desglose Pago Mixto (Desktop) -->
                <VSheet v-if="checkoutForm.payment_method === 'MIXTO'" class="pa-2 rounded-lg mb-2" border>
                  <div class="d-flex align-center justify-space-between mb-1">
                    <span class="text-caption font-weight-bold">Desglose Pago Mixto</span>
                    <VBtn size="x-small" variant="text" color="primary" prepend-icon="ri-add-line" @click="addBreakdownRow">
                      Añadir
                    </VBtn>
                  </div>
                  <div v-for="(row, idx) in checkoutForm.payment_breakdown" :key="idx" class="d-flex align-center gap-1 mb-1">
                    <VSelect
                      v-model="row.method"
                      :items="breakdownMethods"
                      item-title="title"
                      item-value="value"
                      density="compact"
                      hide-details
                      style="max-width: 115px;"
                    />
                    <VTextField
                      v-model.number="row.amount"
                      type="number"
                      min="0"
                      :prefix="currencySymbol"
                      density="compact"
                      hide-details
                    />
                    <VBtn
                      v-if="checkoutForm.payment_breakdown.length > 2"
                      icon="ri-close-line"
                      size="x-small"
                      variant="text"
                      color="error"
                      @click="removeBreakdownRow(idx)"
                    />
                  </div>
                  <div class="text-caption mt-1" :class="Math.abs(mixedBreakdownDiff) <= 0.01 ? 'text-success font-weight-bold' : 'text-error font-weight-bold'">
                    {{ Math.abs(mixedBreakdownDiff) <= 0.01 ? '✓ Cuadrado con el total' : (mixedBreakdownDiff > 0 ? `Falta: ${formatMoney(mixedBreakdownDiff)}` : `Excede: ${formatMoney(Math.abs(mixedBreakdownDiff))}`) }}
                  </div>
                </VSheet>

                <!-- Fecha de Venta -->
                <VTextField
                  v-model="checkoutForm.sale_date"
                  type="date"
                  :max="todayDate"
                  label="Fecha de Venta"
                  density="compact"
                  hide-details
                  prepend-inner-icon="ri-calendar-line"
                  class="mb-2"
                />

                <!-- Cliente + Buscador CI/NIT + Facturación (Desktop) -->
                <VAutocomplete
                  :model-value="checkoutForm.customer_id"
                  v-model:search="customerLookupSearch"
                  :items="customerLookupItems"
                  :loading="isSearchingCustomers"
                  item-title="lookupLabel"
                  item-value="id"
                  no-filter
                  clearable
                  label="Buscar cliente por CI / NIT / Nombre"
                  placeholder="Escribe al menos 2 caracteres..."
                  prepend-inner-icon="ri-user-search-line"
                  density="compact"
                  hide-details
                  class="mb-2"
                  @update:model-value="onSelectCustomerLookup"
                />

                <VRow dense class="mb-2">
                  <VCol :cols="activeCurrency === 'PEN' ? 12 : 6">
                    <VTextField
                      v-model="checkoutForm.customer_document"
                      :label="activeCurrency === 'PEN' ? 'DNI / RUC' : 'CI / Documento'"
                      density="compact"
                      hide-details
                    />
                  </VCol>
                  <VCol v-if="activeCurrency !== 'PEN'" cols="3">
                    <VTextField
                      v-model="checkoutForm.customer_document_complement"
                      label="Comp."
                      placeholder="1A"
                      density="compact"
                      hide-details
                    />
                  </VCol>
                  <VCol v-if="activeCurrency !== 'PEN'" cols="3">
                    <VSelect
                      v-model="checkoutForm.customer_document_extension"
                      :items="boliviaExtensions"
                      label="Ext."
                      clearable
                      density="compact"
                      hide-details
                    />
                  </VCol>
                </VRow>

                <VTextField
                  v-model="checkoutForm.customer_name"
                  label="Nombre completo (opcional)"
                  placeholder="Nombre del comprador"
                  density="compact"
                  hide-details
                  class="mb-2"
                />
                <VTextField
                  v-model="checkoutForm.customer_phone"
                  label="WhatsApp"
                  placeholder="591..."
                  prepend-inner-icon="ri-whatsapp-line"
                  density="compact"
                  hide-details
                  class="mb-2"
                />

                <!-- Switch Facturación (Desktop) -->
                <VSheet class="pa-2 rounded-lg mb-2" color="surface" border>
                  <div class="d-flex align-center justify-space-between">
                    <VSwitch
                      v-model="checkoutForm.requires_invoice"
                      label="¿Requiere Factura?"
                      color="primary"
                      density="compact"
                      hide-details
                    />
                    <VBtn
                      v-if="checkoutForm.requires_invoice"
                      size="x-small"
                      variant="tonal"
                      color="primary"
                      @click="copyIdentityToInvoice"
                    >
                      Usar mismo CI y Nombre
                    </VBtn>
                  </div>
                  <VExpandTransition>
                    <div v-if="checkoutForm.requires_invoice" class="mt-2 d-flex flex-column gap-2">
                      <VTextField
                        v-model="checkoutForm.invoice_tax_id"
                        :label="activeCurrency === 'PEN' ? 'RUC *' : 'NIT / CI Factura *'"
                        density="compact"
                        hide-details
                      />
                      <VTextField
                        v-model="checkoutForm.invoice_business_name"
                        label="Razón Social *"
                        density="compact"
                        hide-details
                      />
                      <VTextField
                        v-model="checkoutForm.invoice_email"
                        label="Correo factura (opcional)"
                        type="email"
                        density="compact"
                        hide-details
                      />
                    </div>
                  </VExpandTransition>
                </VSheet>

                <VTextField
                  v-model.number="checkoutForm.discount"
                  type="number"
                  min="0"
                  :prefix="currencySymbol"
                  label="Descuento"
                  density="compact"
                  hide-details
                  class="mb-2"
                />

                <VTextarea
                  v-model="checkoutForm.notes"
                  :label="needsDiscountAuth ? 'Autorización de descuento / Observaciones *' : 'Observaciones (opcional)'"
                  :placeholder="needsDiscountAuth ? 'Ej: Autorizado por Gerencia' : 'Notas de la venta...'"
                  :color="needsDiscountAuth && !checkoutForm.notes.trim() ? 'warning' : undefined"
                  rows="2"
                  density="compact"
                  :hint="needsDiscountAuth ? 'Requerido cuando se aplica descuento o se baja el precio de lista' : ''"
                  :persistent-hint="needsDiscountAuth"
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
                  <div v-if="selectedCreditNote" class="d-flex justify-space-between text-caption text-primary mb-1">
                    <span>Nota de Crédito ({{ selectedCreditNote.code }})</span>
                    <span>-{{ formatMoney(appliedCreditAmount) }}</span>
                  </div>
                  <div v-if="activeReservation" class="d-flex justify-space-between text-caption text-info mb-1">
                    <span>Adelanto Reserva ({{ activeReservation.code }})</span>
                    <span>-{{ formatMoney(appliedReservationDeposit) }}</span>
                  </div>
                  <div class="d-flex justify-space-between text-subtitle-1 font-weight-bold">
                    <span>{{ (selectedCreditNote || activeReservation) ? 'SALDO A COBRAR' : 'TOTAL' }}</span>
                    <span class="text-success">{{ formatMoney(netCashToPay) }}</span>
                  </div>
                </VSheet>

                <VBtn
                  block
                  color="success"
                  size="large"
                  prepend-icon="ri-check-double-line"
                  :loading="isSubmittingSale"
                  :disabled="!canSell || isCreditNoteDowngrade"
                  @click="submitSale"
                >
                  Confirmar Venta
                </VBtn>
                <VBtn
                  v-if="canReserve && !activeReservation && !selectedCreditNote && cart.length > 0"
                  block
                  color="info"
                  variant="tonal"
                  size="small"
                  prepend-icon="ri-bookmark-3-line"
                  class="mt-2"
                  @click="isReservationDialogOpen = true"
                >
                  Reservar con Adelanto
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

      <!-- Arqueo del Día por Método de Pago -->
      <VCard class="mb-3" variant="tonal" color="primary">
        <VCardText class="pa-3">
          <div class="text-caption font-weight-bold text-uppercase mb-2 d-flex align-center gap-1">
            <VIcon icon="ri-safe-2-line" size="16" />
            Arqueo de Hoy por Método de Pago ({{ activeCurrency === 'PEN' ? 'S/' : 'Bs.' }})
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
              Devoluciones hoy: -{{ formatMoney(activeCurrency === 'PEN' ? stats.today_refund_pen : stats.today_refund_bob) }}
            </span>
            <span class="text-success font-weight-bold">
              Neto Ventas hoy: {{ formatMoney(activeCurrency === 'PEN' ? stats.today_net_pen : stats.today_net_bob) }}
            </span>
          </div>
          <div
            v-if="activeTodayWarrantyService !== 0"
            class="d-flex flex-wrap align-center justify-space-between gap-2 mt-2 pt-2 border-t text-caption"
          >
            <div class="d-flex flex-wrap align-center gap-2">
              <span class="text-info font-weight-bold">
                Servicio Técnico / Garantías hoy: {{ formatMoney(activeTodayWarrantyService) }}
              </span>
              <span v-if="activeTodayWarrantyMethods.length > 0" class="text-medium-emphasis">
                ({{ activeTodayWarrantyMethods.map(m => `${m.label}: ${formatMoney(m.amount)}`).join(' • ') }})
              </span>
            </div>
            <span class="text-high-emphasis font-weight-bold">
              Total General Caja Hoy: {{ formatMoney(activeTodayCashGrandTotal) }}
            </span>
          </div>
        </VCardText>
      </VCard>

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
            <VCol cols="6" sm="2">
              <VSelect
                v-model="historyBranchId"
                :items="branches"
                item-title="name"
                item-value="id"
                label="Sucursal"
                :disabled="Boolean(restrictedBranchId)"
                :clearable="!restrictedBranchId"
                density="compact"
                hide-details
              />
            </VCol>
            <VCol cols="6" sm="2">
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
            <VCol cols="6" sm="2">
              <VTextField
                v-model="historyDateFrom"
                type="date"
                label="Desde"
                density="compact"
                hide-details
              />
            </VCol>
            <VCol cols="6" sm="2">
              <VTextField
                v-model="historyDateTo"
                type="date"
                label="Hasta"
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
                    :color="sale.status === 'COMPLETADO' ? 'success' : (sale.status === 'DEVOLUCION_PARCIAL' ? 'warning' : (sale.status === 'DEVUELTO' ? 'info' : 'error'))"
                    variant="tonal"
                  >
                    {{ sale.status === 'DEVOLUCION_PARCIAL' ? 'DEV. PARCIAL' : sale.status }}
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
                  {{ formatSaleDate(sale.sale_date, sale.created_at) }}
                  <span v-if="sale.seller"> • Vendedor: {{ sale.seller.name }}</span>
                  <span v-else-if="sale.user"> • Vendedor: {{ sale.user.name }}</span>
                  <span v-if="sale.source_return"> • NC: {{ sale.source_return.code }}</span>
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

          <!-- Nota de Crédito (Móvil) -->
          <VAutocomplete
            v-if="creditNoteOptions.length > 0"
            v-model="selectedCreditNoteId"
            :items="creditNoteOptions"
            item-title="label"
            item-value="id"
            label="Aplicar Nota de Crédito (Upgrade)"
            prepend-inner-icon="ri-coupon-3-line"
            clearable
            density="comfortable"
            class="mb-2"
          />

          <!-- Vendedor Comisión (Móvil) -->
          <VSelect
            v-if="sellersList.length > 0"
            v-model="checkoutForm.seller_id"
            :items="sellersList"
            item-title="full_name"
            item-value="id"
            label="Vendedor (Comisión)"
            prepend-inner-icon="ri-user-star-line"
            density="comfortable"
            class="mb-2"
          />

          <!-- Método de pago -->
          <template v-if="netCashToPay > 0">
            <div class="text-subtitle-2 font-weight-bold mb-2">
              {{ selectedCreditNote ? 'Método de pago (Diferencia)' : 'Método de pago' }}
            </div>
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
          </template>
          <VAlert v-else-if="isCreditNoteDowngrade" type="error" variant="tonal" density="compact" class="mb-3">
            El total de la nueva venta (<strong>{{ formatMoney(cartTotal) }}</strong>) no puede ser menor al monto de la Nota de Crédito (<strong>{{ formatMoney(selectedCreditNote.refund_amount) }}</strong>). Para devoluciones parciales de efectivo usa el módulo de Devoluciones.
          </VAlert>
          <VAlert v-else-if="selectedCreditNote" type="success" variant="tonal" density="compact" class="mb-3">
            Cubierto 100% por Nota de Crédito {{ selectedCreditNote.code }}.
          </VAlert>

          <VTextField
            v-if="checkoutForm.payment_method !== 'EFECTIVO' && checkoutForm.payment_method !== 'MIXTO'"
            v-model="checkoutForm.payment_reference"
            label="N° Operación / Banco / Referencia"
            density="comfortable"
            class="mb-2"
          />

          <!-- Desglose Pago Mixto (Móvil) -->
          <VSheet v-if="checkoutForm.payment_method === 'MIXTO'" class="pa-3 rounded-lg mb-3" border>
            <div class="d-flex align-center justify-space-between mb-2">
              <span class="text-subtitle-2 font-weight-bold">Desglose Pago Mixto</span>
              <VBtn size="x-small" variant="tonal" color="primary" prepend-icon="ri-add-line" @click="addBreakdownRow">
                Añadir
              </VBtn>
            </div>
            <div v-for="(row, idx) in checkoutForm.payment_breakdown" :key="idx" class="d-flex align-center gap-2 mb-2">
              <VSelect
                v-model="row.method"
                :items="breakdownMethods"
                item-title="title"
                item-value="value"
                density="compact"
                hide-details
                style="max-width: 130px;"
              />
              <VTextField
                v-model.number="row.amount"
                type="number"
                min="0"
                :prefix="currencySymbol"
                density="compact"
                hide-details
              />
              <VBtn
                v-if="checkoutForm.payment_breakdown.length > 2"
                icon="ri-close-line"
                size="small"
                variant="text"
                color="error"
                @click="removeBreakdownRow(idx)"
              />
            </div>
            <div class="text-caption mt-1" :class="Math.abs(mixedBreakdownDiff) <= 0.01 ? 'text-success font-weight-bold' : 'text-error font-weight-bold'">
              {{ Math.abs(mixedBreakdownDiff) <= 0.01 ? '✓ Cuadrado con el total' : (mixedBreakdownDiff > 0 ? `Falta: ${formatMoney(mixedBreakdownDiff)}` : `Excede: ${formatMoney(Math.abs(mixedBreakdownDiff))}`) }}
            </div>
          </VSheet>

          <!-- Fecha de venta (Móvil) -->
          <VTextField
            v-model="checkoutForm.sale_date"
            type="date"
            :max="todayDate"
            label="Fecha de Venta"
            prepend-inner-icon="ri-calendar-line"
            density="comfortable"
            class="mb-2"
          />

          <!-- Datos cliente + Buscador + Facturación (Móvil) -->
          <div class="text-subtitle-2 font-weight-bold mb-2 mt-2">Datos del cliente (opcional)</div>
          <VAutocomplete
            :model-value="checkoutForm.customer_id"
            v-model:search="customerLookupSearch"
            :items="customerLookupItems"
            :loading="isSearchingCustomers"
            item-title="lookupLabel"
            item-value="id"
            no-filter
            clearable
            label="Buscar cliente por CI / NIT / Nombre"
            placeholder="Escribe al menos 2 caracteres..."
            prepend-inner-icon="ri-user-search-line"
            density="comfortable"
            class="mb-2"
            @update:model-value="onSelectCustomerLookup"
          />

          <VRow dense class="mb-2">
            <VCol :cols="activeCurrency === 'PEN' ? 12 : 6">
              <VTextField
                v-model="checkoutForm.customer_document"
                :label="activeCurrency === 'PEN' ? 'DNI / RUC' : 'CI / Documento'"
                density="comfortable"
              />
            </VCol>
            <VCol v-if="activeCurrency !== 'PEN'" cols="3">
              <VTextField
                v-model="checkoutForm.customer_document_complement"
                label="Comp."
                placeholder="1A"
                density="comfortable"
              />
            </VCol>
            <VCol v-if="activeCurrency !== 'PEN'" cols="3">
              <VSelect
                v-model="checkoutForm.customer_document_extension"
                :items="boliviaExtensions"
                label="Ext."
                clearable
                density="comfortable"
              />
            </VCol>
          </VRow>

          <VTextField
            v-model="checkoutForm.customer_name"
            label="Nombre completo"
            density="comfortable"
            class="mb-2"
          />
          <VTextField
            v-model="checkoutForm.customer_phone"
            label="WhatsApp"
            placeholder="591..."
            prepend-inner-icon="ri-whatsapp-line"
            density="comfortable"
            class="mb-2"
          />

          <VSheet class="pa-3 rounded-lg mb-3" color="surface" border>
            <div class="d-flex align-center justify-space-between flex-wrap gap-2">
              <VSwitch
                v-model="checkoutForm.requires_invoice"
                label="¿Requiere Factura?"
                color="primary"
                density="compact"
                hide-details
              />
              <VBtn
                v-if="checkoutForm.requires_invoice"
                size="small"
                variant="tonal"
                color="primary"
                @click="copyIdentityToInvoice"
              >
                Usar mismo CI y Nombre
              </VBtn>
            </div>
            <VExpandTransition>
              <div v-if="checkoutForm.requires_invoice" class="mt-3 d-flex flex-column gap-2">
                <VTextField
                  v-model="checkoutForm.invoice_tax_id"
                  :label="activeCurrency === 'PEN' ? 'RUC *' : 'NIT / CI Factura *'"
                  density="comfortable"
                />
                <VTextField
                  v-model="checkoutForm.invoice_business_name"
                  label="Razón Social *"
                  density="comfortable"
                />
                <VTextField
                  v-model="checkoutForm.invoice_email"
                  label="Correo factura (opcional)"
                  type="email"
                  density="comfortable"
                />
              </div>
            </VExpandTransition>
          </VSheet>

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
            :label="needsDiscountAuth ? 'Autorización de descuento / Observaciones *' : 'Observaciones (opcional)'"
            :placeholder="needsDiscountAuth ? 'Ej: Autorizado por Gerencia' : 'Notas de la venta...'"
            :hint="needsDiscountAuth ? 'Requerido cuando se aplica descuento o se baja el precio de lista' : ''"
            :persistent-hint="needsDiscountAuth"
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
            <div v-if="selectedCreditNote" class="d-flex justify-space-between text-body-2 text-primary mb-1">
              <span>Nota de Crédito ({{ selectedCreditNote.code }})</span>
              <span>-{{ formatMoney(appliedCreditAmount) }}</span>
            </div>
            <VDivider class="my-2" />
            <div class="d-flex justify-space-between text-h6 font-weight-bold">
              <span>{{ selectedCreditNote ? 'DIFERENCIA A COBRAR' : 'TOTAL A COBRAR' }}</span>
              <span class="text-success">{{ formatMoney(netCashToPay) }}</span>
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
            :disabled="cart.length === 0 || !canSell || isCreditNoteDowngrade"
            @click="submitSale"
          >
            Confirmar • {{ formatMoney(netCashToPay) }}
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

    <!-- Modal rápido para Reservar carrito actual -->
    <ReservationAddDialog
      v-model="isReservationDialogOpen"
      :branches="branches"
      :sellers="sellersList"
      :default-branch-id="selectedBranchId"
      :is-branch-locked="isBranchLocked"
      :preselected-units="cart"
      @saved="onReservationCreated"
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
