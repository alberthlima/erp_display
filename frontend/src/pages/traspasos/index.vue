<script setup>
import TransferAddDialog from '@/components/system/traspasos/TransferAddDialog.vue'
import TransferDetailDialog from '@/components/system/traspasos/TransferDetailDialog.vue'

const toast = useMaterializeToast()

// Estados reactivos
const isLoading = ref(false)
const list_transfers = ref([])
const totalRecords = ref(0)
const currentPage = ref(1)
const perPage = ref(20)

// Filtros
const search = ref('')
const fromBranchId = ref(null)
const toBranchId = ref(null)
const status = ref(null)

// Auxiliares
const list_branches = ref([])

// Modales
const isAddDialogVisible = ref(false)
const isDetailDialogVisible = ref(false)
const selectedTransferId = ref(null)

const headers = [
  { title: 'Código Traspaso', key: 'code', width: '160px' },
  { title: 'Almacén Origen', key: 'from_branch', width: '180px' },
  { title: 'Sucursal Destino', key: 'to_branch', width: '180px' },
  { title: 'Unidades', key: 'items_count', width: '100px', align: 'center' },
  { title: 'Estado', key: 'status', width: '140px', align: 'center' },
  { title: 'Fecha Salida', key: 'shipped_at', width: '140px' },
  { title: 'Acciones', key: 'action', sortable: false, width: '120px', align: 'center' },
]

const getStatusBadge = (st) => {
  switch (st) {
    case 'BORRADOR': return { text: 'Borrador', color: 'secondary', icon: 'ri-draft-line' }
    case 'EN_TRANSITO': return { text: 'En Tránsito', color: 'purple', icon: 'ri-truck-line' }
    case 'RECIBIDO': return { text: 'Recibido', color: 'success', icon: 'ri-checkbox-circle-line' }
    case 'CANCELADO': return { text: 'Cancelado', color: 'error', icon: 'ri-close-circle-line' }
    default: return { text: st, color: 'secondary', icon: 'ri-information-line' }
  }
}

const loadDependencies = async () => {
  try {
    const branchRes = await $api('/branches?per_page=100', { method: 'GET' })
    const rawBranches = branchRes.data
    list_branches.value = (rawBranches && Array.isArray(rawBranches.data)) ? rawBranches.data : (Array.isArray(rawBranches) ? rawBranches : [])
  } catch (error) {
    console.error('Error cargando sucursales:', error)
  }
}

const fetchTransfers = async () => {
  try {
    isLoading.value = true
    const params = new URLSearchParams()
    params.append('page', currentPage.value)
    params.append('per_page', perPage.value)

    if (search.value && search.value.trim()) {
      params.append('search', search.value.trim())
    }
    if (fromBranchId.value) {
      params.append('from_branch_id', fromBranchId.value)
    }
    if (toBranchId.value) {
      params.append('to_branch_id', toBranchId.value)
    }
    if (status.value) {
      params.append('status', status.value)
    }

    const response = await $api(`/transfers?${params.toString()}`, {
      method: 'GET',
    })

    const rawData = response.data
    if (rawData && Array.isArray(rawData.data)) {
      list_transfers.value = rawData.data
      totalRecords.value = rawData.total || rawData.data.length
    } else if (Array.isArray(rawData)) {
      list_transfers.value = rawData
      totalRecords.value = rawData.length
    } else {
      list_transfers.value = []
      totalRecords.value = 0
    }
  } catch (error) {
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const openDetail = (item) => {
  selectedTransferId.value = item.id
  isDetailDialogVisible.value = true
}

watch([fromBranchId, toBranchId, status], () => {
  currentPage.value = 1
  fetchTransfers()
})

onMounted(async () => {
  await Promise.all([
    loadDependencies(),
    fetchTransfers(),
  ])
})

const { hasPermission } = usePermissions()
const canCreateTransfer = computed(() => hasPermission('registrar_traspasos'))

definePage({
  meta: {
    permission: 'listar_traspasos',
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
            <VIcon icon="ri-truck-line" size="32" class="me-2 text-primary" />
            Traspasos entre Almacenes &bull; Control de Tránsito
          </h4>
          <p class="text-body-2 text-medium-emphasis mb-0">
            Despacho y recepción controlada de equipos serializados entre depósitos centrales y tiendas comerciales.
          </p>
        </div>

        <div v-if="canCreateTransfer" class="d-flex gap-2">
          <VBtn
            color="primary"
            prepend-icon="ri-add-line"
            @click="isAddDialogVisible = true"
          >
            Nuevo Traspaso
          </VBtn>
        </div>
      </VCol>
    </VRow>

    <!-- BARRA DE FILTROS -->
    <VCard class="mb-4 pa-4">
      <VRow>
        <VCol cols="12" sm="4">
          <VTextField
            v-model="search"
            placeholder="Buscar por Código de Traspaso..."
            density="compact"
            prepend-inner-icon="ri-search-line"
            clearable
            @keyup.enter="fetchTransfers"
            @click:clear="fetchTransfers"
          />
        </VCol>

        <VCol cols="12" sm="3">
          <VSelect
            v-model="fromBranchId"
            :items="list_branches"
            item-title="name"
            item-value="id"
            label="Origen"
            density="compact"
            prepend-inner-icon="ri-building-line"
            clearable
          />
        </VCol>

        <VCol cols="12" sm="3">
          <VSelect
            v-model="toBranchId"
            :items="list_branches"
            item-title="name"
            item-value="id"
            label="Destino"
            density="compact"
            prepend-inner-icon="ri-store-2-line"
            clearable
          />
        </VCol>

        <VCol cols="12" sm="2">
          <VSelect
            v-model="status"
            :items="[
              { value: null, title: 'Todos' },
              { value: 'EN_TRANSITO', title: 'En Tránsito' },
              { value: 'RECIBIDO', title: 'Recibido' },
              { value: 'BORRADOR', title: 'Borrador' },
              { value: 'CANCELADO', title: 'Cancelado' },
            ]"
            label="Estado"
            density="compact"
            prepend-inner-icon="ri-flag-line"
            clearable
          />
        </VCol>
      </VRow>
    </VCard>

    <!-- TABLA DE TRASPASOS -->
    <VCard>
      <VDataTable
        :headers="headers"
        :items="list_transfers"
        :loading="isLoading"
        loading-text="Cargando traspasos..."
        no-data-text="No se encontraron registros de traspasos."
        class="text-no-wrap"
        hide-default-footer
      >
        <!-- Código -->
        <template #item.code="{ item }">
          <div class="d-flex align-center gap-2">
            <VAvatar size="32" color="primary" variant="tonal">
              <VIcon icon="ri-truck-line" size="18" />
            </VAvatar>
            <span class="font-weight-bold font-family-monospace text-primary cursor-pointer" @click="openDetail(item)">
              {{ item.code }}
            </span>
          </div>
        </template>

        <!-- Origen -->
        <template #item.from_branch="{ item }">
          <VChip size="small" variant="outlined" color="secondary">
            {{ item.from_branch?.name }}
          </VChip>
        </template>

        <!-- Destino -->
        <template #item.to_branch="{ item }">
          <VChip size="small" variant="tonal" color="primary">
            {{ item.to_branch?.name }}
          </VChip>
        </template>

        <!-- Cantidad de Unidades -->
        <template #item.items_count="{ item }">
          <VChip size="small" color="info" class="font-weight-bold">
            {{ item.items_count }} equipos
          </VChip>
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

        <!-- Fecha Salida -->
        <template #item.shipped_at="{ item }">
          <span class="text-caption text-medium-emphasis">
            {{ item.shipped_at ? new Date(item.shipped_at).toLocaleDateString('es-BO') : 'Pendiente' }}
          </span>
        </template>

        <!-- Acciones -->
        <template #item.action="{ item }">
          <VTooltip text="Ver Detalle y Gestionar">
            <template #activator="{ props: tProps }">
              <VBtn
                v-bind="tProps"
                icon="ri-eye-line"
                size="small"
                variant="text"
                color="primary"
                @click="openDetail(item)"
              />
            </template>
          </VTooltip>
        </template>
      </VDataTable>

      <!-- PAGINACIÓN -->
      <VDivider />
      <div class="d-flex flex-wrap align-center justify-center justify-sm-space-between gap-2 px-4 py-3">
        <span class="text-caption text-medium-emphasis">
          Total: {{ totalRecords }} traspasos registrados
        </span>

        <VPagination
          v-model="currentPage"
          :length="Math.ceil(totalRecords / perPage) || 1"
          :total-visible="$vuetify.display.xs ? 3 : 5"
          density="compact"
          @update:model-value="fetchTransfers"
        />
      </div>
    </VCard>

    <!-- DIÁLOGOS -->
    <TransferAddDialog
      v-model:is-dialog-visible="isAddDialogVisible"
      :branches="list_branches"
      @transfer-created="fetchTransfers"
    />

    <TransferDetailDialog
      v-model:is-dialog-visible="isDetailDialogVisible"
      :transfer-id="selectedTransferId"
      @transfer-updated="fetchTransfers"
    />
  </div>
</template>
