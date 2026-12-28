<script setup>
import ExitAddDialog from '@/components/system/salidas/ExitAddDialog.vue'
import ExitDetailDialog from '@/components/system/salidas/ExitDetailDialog.vue'

const toast = useMaterializeToast()

// Estados reactivos
const isLoading = ref(false)
const list_exits = ref([])
const totalRecords = ref(0)
const currentPage = ref(1)
const perPage = ref(20)

// Filtros
const search = ref('')
const branchId = ref(null)
const type = ref(null)

// Auxiliares
const list_branches = ref([])

// Modales
const isAddDialogVisible = ref(false)
const isDetailDialogVisible = ref(false)
const selectedExitId = ref(null)

const openDetail = (item) => {
  selectedExitId.value = item.id
  isDetailDialogVisible.value = true
}

const headers = [
  { title: 'Código Salida', key: 'code', width: '170px' },
  { title: 'Tipo de Salida', key: 'type', width: '180px' },
  { title: 'Sucursal / Almacén', key: 'branch', width: '160px' },
  { title: 'Cliente / Destino', key: 'client_name', width: '180px' },
  { title: 'Equipos', key: 'items_count', width: '90px', align: 'center' },
  { title: 'Monto Total', key: 'total_amount', width: '130px', align: 'end' },
  { title: 'Estado', key: 'status', width: '120px', align: 'center' },
  { title: 'Fecha Salida', key: 'exit_date', width: '145px' },
]

const formatDateOnly = (dateStr, fallbackIso) => {
  if (typeof dateStr === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(dateStr)) {
    const [year, month, day] = dateStr.split('-')
    return `${day}/${month}/${year}`
  }
  return fallbackIso ? new Date(fallbackIso).toLocaleDateString('es-BO') : '—'
}

const isBackdatedExit = (item) => {
  if (!item?.exit_date || !item?.created_at) return false
  const created = new Date(item.created_at)
  const createdLocal = `${created.getFullYear()}-${String(created.getMonth() + 1).padStart(2, '0')}-${String(created.getDate()).padStart(2, '0')}`
  return item.exit_date !== createdLocal
}

const getTypeBadge = (tp) => {
  switch (tp) {
    case 'VENTA': return { text: 'Venta Directa', color: 'success', icon: 'ri-shopping-cart-2-line' }
    case 'BAJA_TECNICA': return { text: 'Baja Técnica', color: 'error', icon: 'ri-close-circle-line' }
    case 'USO_DONANTE': return { text: 'Para Repuesto', color: 'pink', icon: 'ri-cpu-line' }
    case 'CAMBIO_GARANTIA': return { text: 'Garantía', color: 'info', icon: 'ri-shield-user-line' }
    case 'USO_INTERNO': return { text: 'Uso Interno / TI', color: 'teal', icon: 'ri-user-settings-line' }
    default: return { text: tp, color: 'secondary', icon: 'ri-information-line' }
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

const fetchExits = async () => {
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
    if (type.value) {
      params.append('type', type.value)
    }

    const response = await $api(`/inventory-exits?${params.toString()}`, {
      method: 'GET',
    })

    const rawData = response.data
    if (rawData && Array.isArray(rawData.data)) {
      list_exits.value = rawData.data
      totalRecords.value = rawData.total || rawData.data.length
    } else if (Array.isArray(rawData)) {
      list_exits.value = rawData
      totalRecords.value = rawData.length
    } else {
      list_exits.value = []
      totalRecords.value = 0
    }
  } catch (error) {
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

watch([branchId, type], () => {
  currentPage.value = 1
  fetchExits()
})

onMounted(async () => {
  await Promise.all([
    loadDependencies(),
    fetchExits(),
  ])
})

const { hasPermission } = usePermissions()
const canCreateExit = computed(() => hasPermission('registrar_salidas'))

definePage({
  meta: {
    permission: 'listar_salidas',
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
            <VIcon icon="ri-logout-box-r-line" size="32" class="me-2 text-primary" />
            Salidas Físicas de Inventario &bull; Ventas y Bajas
          </h4>
          <p class="text-body-2 text-medium-emphasis mb-0">
            Descargo formal de unidades por ventas directas, donantes de repuesto, siniestros y cambios por garantía.
          </p>
        </div>

        <div v-if="canCreateExit" class="d-flex gap-2">
          <VBtn
            color="primary"
            prepend-icon="ri-add-line"
            @click="isAddDialogVisible = true"
          >
            Nueva Salida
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
            placeholder="Buscar por Código de Salida, Cliente, CI..."
            density="compact"
            prepend-inner-icon="ri-search-line"
            clearable
            @keyup.enter="currentPage = 1; fetchExits()"
            @click:clear="search = ''; currentPage = 1; fetchExits()"
          />
        </VCol>

        <VCol cols="12" sm="3">
          <VSelect
            v-model="branchId"
            :items="list_branches"
            item-title="name"
            item-value="id"
            label="Sucursal / Almacén"
            density="compact"
            prepend-inner-icon="ri-store-2-line"
            clearable
          />
        </VCol>

        <VCol cols="12" sm="3">
          <VSelect
            v-model="type"
            :items="[
              { value: null, title: 'Todos los Tipos' },
              { value: 'VENTA', title: 'Venta a Cliente' },
              { value: 'BAJA_TECNICA', title: 'Baja Técnica' },
              { value: 'USO_DONANTE', title: 'Para Repuesto' },
              { value: 'CAMBIO_GARANTIA', title: 'Garantía' },
              { value: 'USO_INTERNO', title: 'Uso Interno' },
            ]"
            label="Tipo de Salida"
            density="compact"
            prepend-inner-icon="ri-shape-line"
            clearable
          />
        </VCol>

        <VCol cols="12" sm="1" class="d-flex align-center">
          <VBtn
            icon="ri-refresh-line"
            variant="text"
            color="secondary"
            :loading="isLoading"
            @click="fetchExits"
          />
        </VCol>
      </VRow>
    </VCard>

    <!-- TABLA DE SALIDAS -->
    <VCard>
      <VDataTable
        :headers="headers"
        :items="list_exits"
        :loading="isLoading"
        loading-text="Cargando salidas físicas..."
        no-data-text="No se encontraron registros de salidas."
        class="text-no-wrap"
        hide-default-footer
      >
        <!-- Código -->
        <template #item.code="{ item }">
          <div class="d-flex align-center gap-2">
            <VTooltip text="Ver detalle de salida y equipos">
              <template #activator="{ props: tProps }">
                <VBtn
                  v-bind="tProps"
                  icon="ri-eye-line"
                  size="x-small"
                  variant="tonal"
                  color="primary"
                  @click="openDetail(item)"
                />
              </template>
            </VTooltip>
            <span
              class="font-weight-bold font-family-monospace text-primary cursor-pointer"
              @click="openDetail(item)"
            >
              {{ item.code }}
            </span>
          </div>
        </template>

        <!-- Tipo -->
        <template #item.type="{ item }">
          <VChip
            :color="getTypeBadge(item.type).color"
            size="small"
            variant="tonal"
            class="font-weight-bold"
          >
            <VIcon start :icon="getTypeBadge(item.type).icon" size="14" />
            {{ getTypeBadge(item.type).text }}
          </VChip>
        </template>

        <!-- Sucursal -->
        <template #item.branch="{ item }">
          <VChip size="small" variant="outlined" color="primary">
            {{ item.branch?.name }}
          </VChip>
        </template>

        <!-- Cliente / Destino -->
        <template #item.client_name="{ item }">
          <div v-if="item.client_name">
            <span class="text-body-2 font-weight-medium d-block">{{ item.client_name }}</span>
            <span v-if="item.client_document" class="text-caption text-medium-emphasis">CI: {{ item.client_document }}</span>
          </div>
          <span v-else class="text-caption text-medium-emphasis">N/A (Baja / Taller)</span>
        </template>

        <!-- Cantidad de Equipos -->
        <template #item.items_count="{ item }">
          <VChip size="small" color="secondary" class="font-weight-bold">
            {{ item.items_count }} u.
          </VChip>
        </template>

        <!-- Monto Total -->
        <template #item.total_amount="{ item }">
          <span class="font-weight-bold text-body-2 text-primary">
            {{ item.branch?.currency === 'PEN' ? 'S/' : 'Bs.' }} {{ Number(item.total_amount).toLocaleString('es-BO') }}
          </span>
        </template>

        <!-- Estado -->
        <template #item.status="{ item }">
          <VChip
            :color="item.status === 'COMPLETADO' ? 'success' : (item.status === 'DEVOLUCION_PARCIAL' ? 'warning' : (item.status === 'DEVUELTO' ? 'info' : 'error'))"
            size="small"
            class="font-weight-bold"
          >
            {{ item.status === 'DEVOLUCION_PARCIAL' ? 'DEV. PARCIAL' : item.status }}
          </VChip>
        </template>

        <!-- Fecha Salida -->
        <template #item.exit_date="{ item }">
          <div>
            <span class="text-caption font-weight-medium d-block">
              {{ formatDateOnly(item.exit_date, item.created_at) }}
            </span>
            <span v-if="isBackdatedExit(item)" class="text-caption text-medium-emphasis">
              Reg: {{ new Date(item.created_at).toLocaleDateString('es-BO') }}
            </span>
          </div>
        </template>
      </VDataTable>

      <!-- PAGINACIÓN -->
      <VDivider />
      <div class="d-flex flex-wrap align-center justify-center justify-sm-space-between gap-2 px-4 py-3">
        <span class="text-caption text-medium-emphasis">
          Total: {{ totalRecords }} salidas registradas
        </span>

        <VPagination
          v-model="currentPage"
          :length="Math.ceil(totalRecords / perPage) || 1"
          :total-visible="$vuetify.display.xs ? 3 : 5"
          density="compact"
          @update:model-value="fetchExits"
        />
      </div>
    </VCard>

    <!-- DIÁLOGO NUEVA SALIDA -->
    <ExitAddDialog
      v-model:is-dialog-visible="isAddDialogVisible"
      :branches="list_branches"
      @exit-created="fetchExits"
    />

    <!-- DIÁLOGO DETALLE DE SALIDA -->
    <ExitDetailDialog
      v-model:is-dialog-visible="isDetailDialogVisible"
      :exit-id="selectedExitId"
    />
  </div>
</template>
