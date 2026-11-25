<script setup>
import BatchAddDialog from '@/components/system/ingresos/BatchAddDialog.vue'
import BatchAddSerialsDialog from '@/components/system/ingresos/BatchAddSerialsDialog.vue'

const toast = useMaterializeToast()

// Estados reactivos
const isLoading = ref(false)
const list_batches = ref([])
const totalRecords = ref(0)
const currentPage = ref(1)
const perPage = ref(20)

// Filtros
const search = ref('')
const branchId = ref(null)
const status = ref(null)

// Auxiliares
const list_branches = ref([])
const list_products = ref([])

// Modales
const isAddDialogVisible = ref(false)
const isAddSerialsDialogVisible = ref(false)
const selectedBatch = ref(null)

const headers = [
  { title: 'Código de Lote', key: 'code', width: '150px' },
  { title: 'Proveedor / Manifiesto', key: 'supplier', width: '220px' },
  { title: 'Almacén Destino', key: 'branch', width: '150px' },
  { title: 'Progreso Unidades', key: 'progress', width: '180px' },
  { title: 'Costo Total', key: 'total_cost', width: '130px', align: 'end' },
  { title: 'Estado', key: 'status', width: '140px', align: 'center' },
  { title: 'Fecha Recepción', key: 'received_at', width: '150px' },
  { title: 'Acciones', key: 'action', sortable: false, width: '140px', align: 'center' },
]

const getStatusBadge = (st) => {
  switch (st) {
    case 'RECIBIDO': return { text: 'Recibido', color: 'info', icon: 'ri-inbox-line' }
    case 'EN_TESTEO': return { text: 'En Testeo', color: 'warning', icon: 'ri-tools-line' }
    case 'FINALIZADO': return { text: 'Finalizado', color: 'success', icon: 'ri-checkbox-circle-line' }
    case 'BORRADOR': return { text: 'Borrador', color: 'secondary', icon: 'ri-draft-line' }
    default: return { text: st, color: 'secondary', icon: 'ri-information-line' }
  }
}

const loadDependencies = async () => {
  try {
    const [branchRes, prodRes] = await Promise.all([
      $api('/branches?per_page=100', { method: 'GET' }),
      $api('/products?per_page=100', { method: 'GET' }),
    ])

    const rawBranches = branchRes.data
    list_branches.value = (rawBranches && Array.isArray(rawBranches.data)) ? rawBranches.data : (Array.isArray(rawBranches) ? rawBranches : [])

    const rawProds = prodRes.data
    list_products.value = (rawProds && Array.isArray(rawProds.data)) ? rawProds.data : (Array.isArray(rawProds) ? rawProds : [])
  } catch (error) {
    console.error('Error cargando dependencias de lotes:', error)
  }
}

const fetchBatches = async () => {
  try {
    isLoading.value = true
    const params = new URLSearchParams()
    params.append('page', currentPage.value)
    params.append('per_page', perPage.value)

    if (search.value && search.value.trim()) {
      params.append('search', search.value.trim())
    }
    if (branchId.value) {
      params.append('branch_id', branchId.value)
    }
    if (status.value) {
      params.append('status', status.value)
    }

    const response = await $api(`/inventory-batches?${params.toString()}`, {
      method: 'GET',
    })

    const rawData = response.data
    if (rawData && Array.isArray(rawData.data)) {
      list_batches.value = rawData.data
      totalRecords.value = rawData.total || rawData.data.length
    } else if (Array.isArray(rawData)) {
      list_batches.value = rawData
      totalRecords.value = rawData.length
    } else {
      list_batches.value = []
      totalRecords.value = 0
    }
  } catch (error) {
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const openAddSerials = (batch) => {
  selectedBatch.value = batch
  isAddSerialsDialogVisible.value = true
}

const onSerialsAdded = () => {
  fetchBatches()
}

watch([branchId, status], () => {
  currentPage.value = 1
  fetchBatches()
})

onMounted(async () => {
  await Promise.all([
    loadDependencies(),
    fetchBatches(),
  ])
})

definePage({
  meta: {
    permission: 'all',
  },
})
</script>

<template>
  <div class="pa-4">
    <!-- TITULO Y ACCIONES PRINCIPALES -->
    <VRow class="mb-4">
      <VCol cols="12" class="d-flex align-center justify-space-between flex-wrap gap-3">
        <div>
          <h4 class="text-h4 font-weight-bold d-flex align-center">
            <VIcon icon="ri-inbox-archive-line" size="32" class="me-2 text-primary" />
            Ingresos de Mercadería &bull; Lotes de Importación
          </h4>
          <p class="text-body-2 text-medium-emphasis mb-0">
            Recepción física de contenedores y bultos de importación (Alison), pre-carga de seriales y habilitación a mesa técnica.
          </p>
        </div>

        <div class="d-flex gap-2">
          <VBtn
            color="primary"
            prepend-icon="ri-add-line"
            @click="isAddDialogVisible = true"
          >
            Nuevo Lote
          </VBtn>
        </div>
      </VCol>
    </VRow>

    <!-- BARRA DE FILTROS -->
    <VCard class="mb-4 pa-4">
      <VRow>
        <VCol cols="12" sm="5">
          <VTextField
            v-model="search"
            placeholder="Buscar por Código de Lote, Proveedor..."
            density="compact"
            prepend-inner-icon="ri-search-line"
            clearable
            @keyup.enter="fetchBatches"
            @click:clear="fetchBatches"
          />
        </VCol>

        <VCol cols="12" sm="3">
          <VSelect
            v-model="branchId"
            :items="list_branches"
            item-title="name"
            item-value="id"
            label="Almacén de Recepción"
            density="compact"
            prepend-inner-icon="ri-building-line"
            clearable
          />
        </VCol>

        <VCol cols="12" sm="3">
          <VSelect
            v-model="status"
            :items="[
              { value: null, title: 'Todos los Estados' },
              { value: 'RECIBIDO', title: 'Recibido' },
              { value: 'EN_TESTEO', title: 'En Testeo' },
              { value: 'FINALIZADO', title: 'Finalizado' },
              { value: 'BORRADOR', title: 'Borrador' },
            ]"
            label="Estado"
            density="compact"
            prepend-inner-icon="ri-flag-line"
            clearable
          />
        </VCol>

        <VCol cols="12" sm="1" class="d-flex align-center">
          <VBtn
            icon="ri-refresh-line"
            variant="text"
            color="secondary"
            :loading="isLoading"
            @click="fetchBatches"
          />
        </VCol>
      </VRow>
    </VCard>

    <!-- TABLA DE LOTES -->
    <VCard>
      <VDataTable
        :headers="headers"
        :items="list_batches"
        :loading="isLoading"
        loading-text="Cargando lotes de ingreso..."
        no-data-text="No se encontraron lotes registrados."
        class="text-no-wrap"
        hide-default-footer
      >
        <!-- Código -->
        <template #item.code="{ item }">
          <div class="d-flex align-center gap-2">
            <VAvatar size="32" color="primary" variant="tonal">
              <VIcon icon="ri-inbox-archive-line" size="18" />
            </VAvatar>
            <span class="font-weight-bold font-family-monospace text-primary">
              {{ item.code }}
            </span>
          </div>
        </template>

        <!-- Proveedor -->
        <template #item.supplier="{ item }">
          <span class="text-body-2 font-weight-medium">{{ item.supplier || 'Importación Directa' }}</span>
        </template>

        <!-- Almacén -->
        <template #item.branch="{ item }">
          <VChip size="small" variant="outlined" color="primary">
            {{ item.branch?.name }} ({{ item.branch?.code }})
          </VChip>
        </template>

        <!-- Progreso Unidades -->
        <template #item.progress="{ item }">
          <div>
            <div class="d-flex align-center justify-space-between text-caption font-weight-bold mb-1">
              <span>{{ item.received_quantity }} cargados</span>
              <span class="text-medium-emphasis">de {{ item.expected_quantity }} esperados</span>
            </div>
            <VProgressLinear
              :model-value="item.expected_quantity > 0 ? (item.received_quantity / item.expected_quantity) * 100 : 0"
              color="primary"
              height="6"
              rounded
            />
          </div>
        </template>

        <!-- Costo -->
        <template #item.total_cost="{ item }">
          <span class="font-weight-bold text-body-2">
            {{ item.total_cost ? Number(item.total_cost).toLocaleString('es-BO') + ' Bs.' : 'N/A' }}
          </span>
        </template>

        <!-- Estado -->
        <template #item.status="{ item }">
          <VChip
            :color="getStatusBadge(item.status).color"
            size="small"
            variant="tonal"
            class="font-weight-bold"
          >
            <VIcon start :icon="getStatusBadge(item.status).icon" size="14" />
            {{ getStatusBadge(item.status).text }}
          </VChip>
        </template>

        <!-- Fecha Recepción -->
        <template #item.received_at="{ item }">
          <span class="text-caption text-medium-emphasis">
            {{ item.received_at ? new Date(item.received_at).toLocaleDateString('es-BO') : 'N/A' }}
          </span>
        </template>

        <!-- Acciones -->
        <template #item.action="{ item }">
          <div class="d-flex align-center justify-center gap-1">
            <VTooltip text="Cargar Seriales al Lote">
              <template #activator="{ props: tProps }">
                <VBtn
                  v-bind="tProps"
                  icon="ri-barcode-box-line"
                  size="small"
                  variant="text"
                  color="primary"
                  @click="openAddSerials(item)"
                />
              </template>
            </VTooltip>
          </div>
        </template>
      </VDataTable>

      <!-- PAGINACIÓN -->
      <VDivider />
      <div class="d-flex align-center justify-space-between px-4 py-3">
        <span class="text-caption text-medium-emphasis">
          Total: {{ totalRecords }} lotes registrados
        </span>

        <VPagination
          v-model="currentPage"
          :length="Math.ceil(totalRecords / perPage) || 1"
          :total-visible="5"
          density="compact"
          @update:model-value="fetchBatches"
        />
      </div>
    </VCard>

    <!-- DIÁLOGOS -->
    <BatchAddDialog
      v-model:is-dialog-visible="isAddDialogVisible"
      :branches="list_branches"
      @add-batch="fetchBatches"
    />

    <BatchAddSerialsDialog
      v-model:is-dialog-visible="isAddSerialsDialogVisible"
      :batch="selectedBatch"
      :products="list_products"
      @serials-added="onSerialsAdded"
    />
  </div>
</template>
