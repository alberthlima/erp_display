<script setup>
import CustomerAddEditDialog from '@/components/system/clientes/CustomerAddEditDialog.vue'
import CustomerDetailDialog from '@/components/system/clientes/CustomerDetailDialog.vue'

definePage({
  meta: {
    permission: 'listar_clientes',
  },
})

const toast = useMaterializeToast()
const { hasPermission } = usePermissions()

const canCreate = computed(() => hasPermission('registrar_clientes'))
const canEdit = computed(() => hasPermission('editar_clientes'))
const canDelete = computed(() => hasPermission('eliminar_clientes'))

const customers = ref([])
const total = ref(0)
const page = ref(1)
const lastPage = ref(1)
const isLoading = ref(false)

const search = ref('')
const filterType = ref(null)
const filterCountry = ref(null)
const filterInvoice = ref(null)

const isFormOpen = ref(false)
const editingCustomer = ref(null)

const isDetailOpen = ref(false)
const detailCustomerId = ref(null)

const typeOptions = [
  { value: 'PERSONA', title: 'Persona Natural' },
  { value: 'EMPRESA', title: 'Empresa' },
  { value: 'REVENDEDOR', title: 'Revendedor' },
]

const countryOptions = [
  { value: 'BO', title: 'Bolivia (BO)' },
  { value: 'PE', title: 'Perú (PE)' },
]

const invoiceOptions = [
  { value: '1', title: 'Requiere factura' },
  { value: '0', title: 'Sin factura habitual' },
]

const fetchCustomers = async (targetPage = 1) => {
  try {
    isLoading.value = true
    page.value = targetPage
    const params = new URLSearchParams()
    params.append('page', targetPage)
    params.append('per_page', 20)
    if (search.value.trim()) params.append('search', search.value.trim())
    if (filterType.value) params.append('customer_type', filterType.value)
    if (filterCountry.value) params.append('country', filterCountry.value)
    if (filterInvoice.value !== null && filterInvoice.value !== '') params.append('requires_invoice', filterInvoice.value)

    const res = await $api(`/customers?${params.toString()}`, { method: 'GET' })
    const payload = res.data || {}
    customers.value = Array.isArray(payload.data) ? payload.data : []
    total.value = payload.total || 0
    page.value = payload.current_page || 1
    lastPage.value = payload.last_page || 1
  } catch (err) {
    console.error('Error cargando clientes:', err)
    toast.error('Error al cargar el listado de clientes')
  } finally {
    isLoading.value = false
  }
}

let searchTimer = null
watch(search, () => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => fetchCustomers(1), 300)
})

watch([filterType, filterCountry, filterInvoice], () => fetchCustomers(1))

const openCreate = () => {
  editingCustomer.value = null
  isFormOpen.value = true
}

const openEdit = customer => {
  editingCustomer.value = customer
  isFormOpen.value = true
}

const openDetail = customer => {
  detailCustomerId.value = customer.id
  isDetailOpen.value = true
}

const deleteCustomer = async customer => {
  if (!window.confirm(`¿Eliminar al cliente ${customer.full_name}?`)) return
  try {
    const res = await $api(`/customers/${customer.id}`, { method: 'DELETE' })
    toast.success(res.message || 'Cliente eliminado')
    fetchCustomers(page.value)
  } catch (err) {
    toast.error(err?._data?.message || err?.data?.message || 'No se pudo eliminar el cliente')
  }
}

const formatMoney = (value, currency = 'BOB') => {
  const sym = currency === 'PEN' ? 'S/' : 'Bs.'
  return `${sym} ${Number(value || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

onMounted(() => {
  fetchCustomers(1)
})
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardText class="pa-4">
        <div class="d-flex flex-wrap align-center justify-space-between gap-3 mb-4">
          <div>
            <h2 class="text-h5 font-weight-bold d-flex align-center gap-2">
              <VIcon icon="ri-contacts-book-2-line" color="primary" />
              Clientes y Datos de Facturación
            </h2>
            <div class="text-caption text-medium-emphasis">
              Directorio centralizado integrado al POS ({{ total }} clientes registrados)
            </div>
          </div>
          <VBtn
            v-if="canCreate"
            color="primary"
            prepend-icon="ri-user-add-line"
            @click="openCreate"
          >
            Nuevo Cliente
          </VBtn>
        </div>

        <VRow dense>
          <VCol cols="12" sm="5">
            <VTextField
              v-model="search"
              placeholder="Buscar por CI, NIT, Razón Social, Nombre o WhatsApp..."
              prepend-inner-icon="ri-search-line"
              clearable
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="6" sm="2">
            <VSelect
              v-model="filterType"
              :items="typeOptions"
              label="Tipo"
              clearable
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="6" sm="2">
            <VSelect
              v-model="filterCountry"
              :items="countryOptions"
              label="País"
              clearable
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="12" sm="3">
            <VSelect
              v-model="filterInvoice"
              :items="invoiceOptions"
              label="Facturación"
              clearable
              density="compact"
              hide-details
            />
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <VCard>
      <VProgressLinear v-if="isLoading" indeterminate color="primary" />

      <VTable v-if="customers.length > 0" density="comfortable" hover>
        <thead>
          <tr>
            <th>Documento</th>
            <th>Cliente / Contacto</th>
            <th>Facturación (NIT / Razón Social)</th>
            <th>Tipo / País</th>
            <th class="text-right">Compras POS</th>
            <th class="text-right">Acciones</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="c in customers" :key="c.id" style="cursor: pointer;" @click="openDetail(c)">
            <td>
              <div class="font-weight-bold text-primary">
                {{ c.formatted_document || c.document_number }}
              </div>
              <div class="text-caption text-medium-emphasis">{{ c.document_type }}</div>
            </td>
            <td>
              <div class="font-weight-medium">{{ c.full_name }}</div>
              <div class="text-caption text-medium-emphasis">
                <span v-if="c.phone">{{ c.phone }}</span>
                <span v-if="c.phone && c.email"> • </span>
                <span v-if="c.email">{{ c.email }}</span>
              </div>
            </td>
            <td>
              <template v-if="c.requires_invoice || c.tax_id">
                <VChip size="x-small" :color="c.requires_invoice ? 'success' : 'secondary'" variant="tonal" class="mb-1">
                  {{ c.country === 'PE' ? 'RUC' : 'NIT' }}: {{ c.tax_id || '—' }}
                </VChip>
                <div class="text-caption text-medium-emphasis">{{ c.business_name || '—' }}</div>
              </template>
              <span v-else class="text-caption text-medium-emphasis">—</span>
            </td>
            <td>
              <VChip size="x-small" color="primary" variant="tonal" class="me-1">
                {{ c.customer_type }}
              </VChip>
              <VChip size="x-small" variant="outlined">{{ c.country }}</VChip>
            </td>
            <td class="text-right">
              <div class="font-weight-bold">{{ c.sales_count || 0 }} venta(s)</div>
              <div v-if="Number(c.total_spent_bob || 0) > 0" class="text-caption text-success">
                {{ formatMoney(c.total_spent_bob, 'BOB') }}
              </div>
              <div v-if="Number(c.total_spent_pen || 0) > 0" class="text-caption text-warning">
                {{ formatMoney(c.total_spent_pen, 'PEN') }}
              </div>
            </td>
            <td class="text-right text-no-wrap" @click.stop>
              <VBtn icon="ri-eye-line" size="small" variant="text" color="info" @click="openDetail(c)" />
              <VBtn v-if="canEdit" icon="ri-edit-line" size="small" variant="text" color="primary" @click="openEdit(c)" />
              <VBtn v-if="canDelete" icon="ri-delete-bin-line" size="small" variant="text" color="error" @click="deleteCustomer(c)" />
            </td>
          </tr>
        </tbody>
      </VTable>

      <div v-else-if="!isLoading" class="pa-8 text-center text-medium-emphasis">
        <VIcon icon="ri-contacts-book-2-line" size="42" class="mb-2" />
        <div>No se encontraron clientes con los filtros actuales.</div>
      </div>

      <div v-if="lastPage > 1" class="d-flex justify-center py-3">
        <VPagination
          v-model="page"
          :length="lastPage"
          :total-visible="5"
          density="compact"
          @update:model-value="fetchCustomers"
        />
      </div>
    </VCard>

    <CustomerAddEditDialog
      v-model="isFormOpen"
      :customer="editingCustomer"
      @saved="fetchCustomers(page)"
    />

    <CustomerDetailDialog
      v-model="isDetailOpen"
      :customer-id="detailCustomerId"
      @edit="openEdit"
    />
  </div>
</template>
