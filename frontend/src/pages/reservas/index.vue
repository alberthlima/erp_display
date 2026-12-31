<script setup>
import ReservationAddDialog from '@/components/system/reservas/ReservationAddDialog.vue'
import ReservationDetailDialog from '@/components/system/reservas/ReservationDetailDialog.vue'

definePage({
  meta: {
    permission: 'listar_reservas',
  },
})

const router = useRouter()
const toast = useMaterializeToast()
const { hasPermission, user: currentUser } = usePermissions()

const canCreate = computed(() => hasPermission('registrar_reservas'))
const canCancel = computed(() => hasPermission('cancelar_reservas'))

const multiBranchRoles = ['Super-Admin', 'Gerencia General', 'Jefe de Inventario']
const isBranchLocked = computed(() =>
  Boolean(currentUser.value?.branch_id) && !multiBranchRoles.includes(currentUser.value?.role?.name || ''),
)

const branches = ref([])
const sellers = ref([])
const reservations = ref([])
const total = ref(0)
const page = ref(1)
const lastPage = ref(1)
const isLoading = ref(false)

const search = ref('')
const branchId = ref(null)
const status = ref('ACTIVA')

const stats = ref({
  active_count: 0,
  expired_count: 0,
  active_units: 0,
  active_deposits_bob: 0,
  active_deposits_pen: 0,
  active_balance_bob: 0,
  active_balance_pen: 0,
})

const isAddOpen = ref(false)
const isDetailOpen = ref(false)
const selectedReservation = ref(null)

const statusOptions = [
  { value: 'ACTIVA', title: 'Activas' },
  { value: 'VENCIDA', title: 'Vencidas (>15 días)' },
  { value: 'CONVERTIDA', title: 'Convertidas en Venta' },
  { value: 'CANCELADA', title: 'Canceladas / Devueltas' },
]

const formatMoney = (val, curr = 'BOB') => {
  const sym = String(curr).toUpperCase() === 'PEN' ? 'S/' : 'Bs.'
  return `${sym} ${Number(val || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

const formatDateOnly = dateStr => {
  if (typeof dateStr === 'string' && /^\d{4}-\d{2}-\d{2}/.test(dateStr)) {
    const [y, m, d] = dateStr.slice(0, 10).split('-')
    return `${d}/${m}/${y}`
  }
  return dateStr || '—'
}

const fetchCatalogs = async () => {
  const [bRes, sRes] = await Promise.all([
    $api('/public/branches', { method: 'GET' }).catch(() => ({ data: [] })),
    $api('/sales/sellers', { method: 'GET' }).catch(() => ({ data: [] })),
  ])
  branches.value = Array.isArray(bRes.data) ? bRes.data : (Array.isArray(bRes) ? bRes : [])
  sellers.value = Array.isArray(sRes.data) ? sRes.data : []
  if (isBranchLocked.value && currentUser.value?.branch_id) {
    branchId.value = Number(currentUser.value.branch_id)
  }
}

const fetchReservations = async (targetPage = 1) => {
  try {
    isLoading.value = true
    page.value = targetPage
    const params = new URLSearchParams({ page: targetPage, per_page: 20 })
    if (search.value.trim()) params.append('search', search.value.trim())
    if (branchId.value) params.append('branch_id', branchId.value)
    if (status.value) params.append('status', status.value)

    const res = await $api(`/reservations?${params.toString()}`, { method: 'GET' })
    const payload = res.data || {}
    reservations.value = Array.isArray(payload.data) ? payload.data : []
    total.value = payload.total || 0
    page.value = payload.current_page || 1
    lastPage.value = payload.last_page || 1
    if (res.stats) stats.value = { ...stats.value, ...res.stats }
  } catch (err) {
    toast.error('Error al cargar reservas')
  } finally {
    isLoading.value = false
  }
}

const openDetail = resItem => {
  selectedReservation.value = resItem
  isDetailOpen.value = true
}

const onCreated = created => {
  fetchReservations(1)
  if (created?.id) {
    selectedReservation.value = created
    isDetailOpen.value = true
  }
}

let timer = null
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(() => fetchReservations(1), 300)
})
watch([branchId, status], () => fetchReservations(1))

onMounted(async () => {
  await fetchCatalogs()
  await fetchReservations(1)
})
</script>

<template>
  <div>
    <VCard class="mb-4">
      <VCardText class="pa-4">
        <div class="d-flex flex-wrap align-center justify-space-between gap-3">
          <div>
            <h2 class="text-h5 font-weight-bold d-flex align-center gap-2">
              <VIcon icon="ri-bookmark-3-line" color="primary" />
              Reservas de Equipos
            </h2>
            <div class="text-caption text-medium-emphasis">
              Apartados con adelanto (plazo 15 días) integrados al POS y arqueo de caja ({{ total }} registros)
            </div>
          </div>
          <VBtn v-if="canCreate" color="primary" prepend-icon="ri-add-line" @click="isAddOpen = true">
            Nueva Reserva
          </VBtn>
        </div>
      </VCardText>
    </VCard>

    <VRow dense class="mb-3">
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="pa-3">
            <div class="text-caption text-medium-emphasis">Reservas Activas</div>
            <div class="text-h6 font-weight-bold text-primary">{{ stats.active_count }}</div>
            <div class="text-caption text-medium-emphasis">{{ stats.active_units }} equipo(s) apartados</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="pa-3">
            <div class="text-caption text-medium-emphasis">Vencidas (&gt;15 días)</div>
            <div class="text-h6 font-weight-bold" :class="stats.expired_count > 0 ? 'text-error' : 'text-success'">
              {{ stats.expired_count }}
            </div>
            <div class="text-caption text-medium-emphasis">Requieren seguimiento</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="pa-3">
            <div class="text-caption text-medium-emphasis">Adelantos en Custodia</div>
            <div class="text-h6 font-weight-bold text-success">{{ formatMoney(stats.active_deposits_bob, 'BOB') }}</div>
            <div v-if="stats.active_deposits_pen > 0" class="text-caption text-warning">{{ formatMoney(stats.active_deposits_pen, 'PEN') }}</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="6" sm="3">
        <VCard>
          <VCardText class="pa-3">
            <div class="text-caption text-medium-emphasis">Saldos por Cobrar</div>
            <div class="text-h6 font-weight-bold text-info">{{ formatMoney(stats.active_balance_bob, 'BOB') }}</div>
            <div v-if="stats.active_balance_pen > 0" class="text-caption text-warning">{{ formatMoney(stats.active_balance_pen, 'PEN') }}</div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <VCard class="mb-3">
      <VCardText class="pa-3">
        <VRow dense>
          <VCol cols="12" sm="5">
            <VTextField
              v-model="search"
              placeholder="Buscar folio RES-, cliente, CI o serial..."
              prepend-inner-icon="ri-search-line"
              clearable
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="6" sm="3">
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
          <VCol cols="6" sm="4">
            <VSelect
              v-model="status"
              :items="statusOptions"
              label="Estado"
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

      <div v-if="reservations.length === 0 && !isLoading" class="pa-10 text-center text-medium-emphasis">
        <VIcon icon="ri-bookmark-3-line" size="46" class="mb-2" />
        <div>No se encontraron reservas con los filtros actuales.</div>
      </div>

      <VTable v-else density="comfortable" hover>
        <thead>
          <tr>
            <th>Folio / Plazo</th>
            <th>Cliente / Vendedor</th>
            <th>Equipos Reservados</th>
            <th class="text-right">Adelanto / Saldo</th>
            <th>Estado</th>
            <th class="text-right">Acciones</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="r in reservations" :key="r.id" style="cursor: pointer;" @click="openDetail(r)">
            <td class="text-no-wrap">
              <div class="font-weight-bold text-primary">{{ r.code }}</div>
              <div class="text-caption" :class="r.is_expired ? 'text-error font-weight-bold' : 'text-medium-emphasis'">
                Vence: {{ formatDateOnly(r.expires_at) }}
              </div>
            </td>
            <td>
              <div class="font-weight-medium">{{ r.customer_name }}</div>
              <div class="text-caption text-medium-emphasis">
                {{ r.branch?.name }} • {{ r.seller ? `${r.seller.name} ${r.seller.surname || ''}`.trim() : '—' }}
              </div>
            </td>
            <td>
              <div class="d-flex flex-wrap gap-1">
                <VChip v-for="it in r.items" :key="it.id" size="x-small" variant="outlined">
                  {{ it.inventory_unit?.product?.brand?.name }} {{ it.inventory_unit?.product?.model_name }} ({{ it.inventory_unit?.serial }})
                </VChip>
              </div>
            </td>
            <td class="text-right text-no-wrap">
              <div class="text-caption text-success font-weight-bold">Adelanto: {{ formatMoney(r.deposit_amount, r.currency) }}</div>
              <div class="font-weight-bold">Saldo: {{ formatMoney(r.balance_due, r.currency) }}</div>
            </td>
            <td>
              <VChip
                size="small"
                :color="r.is_expired ? 'error' : (r.status === 'ACTIVA' ? 'info' : (r.status === 'CONVERTIDA' ? 'success' : 'secondary'))"
                variant="tonal"
              >
                {{ r.is_expired ? 'VENCIDA' : r.status }}
              </VChip>
            </td>
            <td class="text-right text-no-wrap" @click.stop>
              <VBtn
                v-if="r.status === 'ACTIVA'"
                size="small"
                color="success"
                variant="tonal"
                prepend-icon="ri-shopping-bag-3-line"
                class="me-1"
                @click="router.push({ name: 'ventas', query: { reservation: String(r.id) } })"
              >
                Cobrar
              </VBtn>
              <VBtn size="small" color="primary" variant="tonal" prepend-icon="ri-file-pdf-2-line" @click="openDetail(r)">
                Ver
              </VBtn>
            </td>
          </tr>
        </tbody>
      </VTable>

      <div v-if="lastPage > 1" class="d-flex justify-center py-3">
        <VPagination v-model="page" :length="lastPage" :total-visible="5" density="compact" @update:model-value="fetchReservations" />
      </div>
    </VCard>

    <ReservationAddDialog
      v-model="isAddOpen"
      :branches="branches"
      :sellers="sellers"
      :default-branch-id="branchId"
      :is-branch-locked="isBranchLocked"
      @saved="onCreated"
    />

    <ReservationDetailDialog
      v-model="isDetailOpen"
      :reservation="selectedReservation"
      :can-manage="canCreate"
      :can-cancel="canCancel"
      @updated="fetchReservations(page)"
    />
  </div>
</template>
