<script setup>
import WarrantyRuleAddDialog from '@/components/system/garantia/WarrantyRuleAddDialog.vue'
import WarrantyRuleEditDialog from '@/components/system/garantia/WarrantyRuleEditDialog.vue'
import WarrantyRuleDeleteDialog from '@/components/system/garantia/WarrantyRuleDeleteDialog.vue'
import WarrantyClaimAddDialog from '@/components/system/garantia/WarrantyClaimAddDialog.vue'
import WarrantyClaimDetailDialog from '@/components/system/garantia/WarrantyClaimDetailDialog.vue'
import { formatBs, GRADE_COLORS } from '@/utils/schema'

const activeTab = ref('casos')

// ========== EJECUCIÓN DE GARANTÍAS (CASOS / RMA) ==========
const list_branches = ref([])
const list_claims = ref([])
const claimsTotal = ref(0)
const claimsPage = ref(1)
const claimsPerPage = ref(20)
const isLoadingClaims = ref(false)
const claimsSearch = ref('')
const claimsStatus = ref(null)
const claimsBranchId = ref(null)
const claimStats = ref({
  open_total: 0,
  recibido: 0,
  en_taller: 0,
  listo_para_entrega: 0,
  closed_month: 0,
  replacements_month: 0,
  service_revenue_month_bob: 0,
  service_revenue_month_pen: 0,
})
const isClaimAddOpen = ref(false)
const isClaimDetailOpen = ref(false)
const activeClaim = ref(null)

const claimHeaders = [
  { title: 'Caso', key: 'code', width: '140px' },
  { title: 'Equipo / Serial', key: 'unit', width: '220px' },
  { title: 'Cliente', key: 'customer_name', width: '170px' },
  { title: 'Ubicación', key: 'current_branch', width: '150px' },
  { title: 'Vigencia', key: 'is_within_warranty', width: '130px' },
  { title: 'Estado', key: 'status', width: '155px' },
  { title: 'Ingreso', key: 'received_date', width: '115px' },
  { title: 'Acciones', key: 'actions', sortable: false, width: '80px', align: 'center' },
]

const claimStatusFilterOptions = [
  { value: 'RECIBIDO', title: 'Recibido' },
  { value: 'EN_DIAGNOSTICO', title: 'En Diagnóstico' },
  { value: 'ESPERA_APROBACION', title: 'Espera Aprobación Cliente' },
  { value: 'EN_REPARACION', title: 'En Reparación' },
  { value: 'ESPERA_REPUESTO', title: 'Espera Repuesto' },
  { value: 'LISTO_PARA_ENTREGA', title: 'Listo p/ Entrega' },
  { value: 'ENTREGADO_REPARADO', title: 'Entregado Reparado' },
  { value: 'ENTREGADO_CON_COSTO', title: 'Reparado con Costo' },
  { value: 'APROBADO_UPGRADE', title: 'Aprobado Upgrade' },
  { value: 'CAMBIO_EQUIPO', title: 'Cambio de Equipo' },
  { value: 'RECHAZADO_ENTREGADO', title: 'Devuelto s/ Reparación' },
  { value: 'CANCELADO', title: 'Cancelado' },
]

const claimStatusBadge = st => ({
  RECIBIDO: { text: 'Recibido', color: 'info' },
  EN_DIAGNOSTICO: { text: 'En Diagnóstico', color: 'primary' },
  ESPERA_APROBACION: { text: 'Espera Aprobación', color: 'warning' },
  EN_REPARACION: { text: 'En Reparación', color: 'deep-purple' },
  ESPERA_REPUESTO: { text: 'Espera Repuesto', color: 'warning' },
  LISTO_PARA_ENTREGA: { text: 'Listo p/ Entrega', color: 'success' },
  ENTREGADO_REPARADO: { text: 'Entregado Reparado', color: 'success' },
  ENTREGADO_CON_COSTO: { text: 'Reparado c/ Costo', color: 'teal' },
  APROBADO_UPGRADE: { text: 'Aprobado Upgrade', color: 'primary' },
  CAMBIO_EQUIPO: { text: 'Cambio Equipo', color: 'teal' },
  RECHAZADO_ENTREGADO: { text: 'No Cubierto', color: 'error' },
  CANCELADO: { text: 'Cancelado', color: 'secondary' },
}[st] || { text: st, color: 'secondary' })

const formatDateOnly = dateStr => {
  if (typeof dateStr === 'string' && /^\d{4}-\d{2}-\d{2}/.test(dateStr)) {
    const [y, m, d] = dateStr.slice(0, 10).split('-')
    return `${d}/${m}/${y}`
  }
  return '—'
}

const fetchClaimStats = async () => {
  try {
    const params = new URLSearchParams()
    if (claimsBranchId.value) params.append('branch_id', claimsBranchId.value)
    const res = await $api(`/warranty-claims/stats?${params.toString()}`, { method: 'GET' })
    if (res?.data) claimStats.value = res.data
  } catch (e) {
    console.error('Error cargando stats garantías:', e)
  }
}

const fetchClaims = async (page = claimsPage.value) => {
  try {
    isLoadingClaims.value = true
    claimsPage.value = page
    const params = new URLSearchParams()
    params.append('page', page)
    params.append('per_page', claimsPerPage.value)
    if (claimsSearch.value.trim()) params.append('search', claimsSearch.value.trim())
    if (claimsStatus.value) params.append('status', claimsStatus.value)
    if (claimsBranchId.value) params.append('branch_id', claimsBranchId.value)

    const res = await $api(`/warranty-claims?${params.toString()}`, { method: 'GET' })
    const payload = res?.data || {}
    list_claims.value = Array.isArray(payload.data) ? payload.data : []
    claimsTotal.value = payload.total || 0
  } catch (e) {
    console.error('Error cargando casos de garantía:', e)
  } finally {
    isLoadingClaims.value = false
  }
}

const openClaimDetail = async item => {
  try {
    const res = await $api(`/warranty-claims/${item.id}`, { method: 'GET' })
    activeClaim.value = res?.data || item
  } catch {
    activeClaim.value = item
  }
  isClaimDetailOpen.value = true
}

const onClaimCreated = async created => {
  await Promise.all([fetchClaims(1), fetchClaimStats()])
  if (created) {
    activeClaim.value = created
    isClaimDetailOpen.value = true
  }
}

const onClaimUpdated = async updated => {
  if (updated) activeClaim.value = updated
  await Promise.all([fetchClaims(claimsPage.value), fetchClaimStats()])
}

watch([claimsStatus, claimsBranchId], () => {
  fetchClaims(1)
  fetchClaimStats()
})

const headers = [
  { title: 'Tipo / Categoría', key: 'category', width: '180px' },
  { title: 'Grado / Condición', key: 'condition_grade', width: '140px' },
  { title: 'Umbral de Precio / Modelo', key: 'price_model', sortable: false },
  { title: 'Garantía Hardware', key: 'hardware_months', width: '160px' },
  { title: 'Garantía Batería', key: 'battery_months', width: '160px' },
  { title: 'Observaciones y Excepciones', key: 'observations' },
  { title: 'Estado', key: 'is_active', width: '90px' },
  { title: 'Acciones', key: 'action', sortable: false, width: '100px' },
]

const list_rules = ref([])
const list_categories = ref([])
const list_products = ref([])
const isLoading = ref(false)

const selectedCategory = ref(null)
const selectedGrade = ref(null)

const isAddDialogVisible = ref(false)
const isEditDialogVisible = ref(false)
const isDeleteDialogVisible = ref(false)
const ruleSelected = ref(null)

// Simulador interactivo al vuelo
const isSimulatorOpen = ref(false)
const simCategory = ref(null)
const simGrade = ref('A')
const simPrice = ref(2500)
const simProduct = ref(null)
const simResult = ref(null)
const isSimulating = ref(false)

const loadDependencies = async () => {
  try {
    const [catRes, prodRes, branchRes] = await Promise.all([
      $api('/categories?per_page=100', { method: 'GET' }),
      $api('/products?per_page=1000', { method: 'GET' }),
      $api('/branches?per_page=100', { method: 'GET' }),
    ])

    const rawCats = catRes.data
    list_categories.value = (rawCats && Array.isArray(rawCats.data)) ? rawCats.data : (Array.isArray(rawCats) ? rawCats : [])

    const rawProds = prodRes.data
    list_products.value = (rawProds && Array.isArray(rawProds.data)) ? rawProds.data : (Array.isArray(rawProds) ? rawProds : [])

    const rawBranches = branchRes.data
    list_branches.value = (rawBranches && Array.isArray(rawBranches.data)) ? rawBranches.data : (Array.isArray(rawBranches) ? rawBranches : [])
  } catch (error) {
    console.error('Error cargando dependencias de garantías:', error)
  }
}

const list = async () => {
  try {
    isLoading.value = true
    let query = '/warranty-rules?per_page=100'
    if (selectedCategory.value) query += '&category_id=' + selectedCategory.value
    if (selectedGrade.value) query += '&condition_grade=' + selectedGrade.value

    const response = await $api(query, { method: 'GET' })
    const raw = response.data
    list_rules.value = (raw && Array.isArray(raw.data)) ? raw.data : (Array.isArray(raw) ? raw : [])
  } catch (error) {
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const openEdit = item => {
  ruleSelected.value = item
  isEditDialogVisible.value = true
}

const openDelete = item => {
  ruleSelected.value = item
  isDeleteDialogVisible.value = true
}

const runSimulation = async () => {
  try {
    isSimulating.value = true
    const response = await $api('/warranty-rules/calculate', {
      method: 'POST',
      body: {
        category_id: simCategory.value || null,
        product_id: simProduct.value || null,
        condition_grade: simGrade.value,
        price: simPrice.value ? Number(simPrice.value) : null,
      },
    })
    simResult.value = response.data
  } catch (e) {
    console.error(e)
  } finally {
    isSimulating.value = false
  }
}

const gradeChipColor = grade => {
  if (['A', 'A_B'].includes(grade)) return 'success'
  if (grade === 'B') return 'info'
  if (['C', 'C+'].includes(grade)) return 'warning'
  if (['D', 'C_D'].includes(grade)) return 'secondary'
  return 'primary'
}

const gradeTitle = grade => {
  switch (grade) {
    case 'ALL': return 'Todos (A, B, C, D)'
    case 'A_B': return 'CAT A y B'
    case 'C_D': return 'CAT C y D'
    default: return 'CAT ' + grade
  }
}

onMounted(() => {
  loadDependencies()
  fetchClaims(1)
  fetchClaimStats()
  list()
})

const { hasPermission } = usePermissions()
const canManageWarranties = computed(() => hasPermission('gestionar_garantias'))

definePage({
  meta: {
    permission: 'listar_garantias',
  },
})
</script>

<template>
  <div class="pa-4">
    <VCard class="mb-4">
      <VCardText class="pa-3 pa-sm-4">
        <div class="d-flex flex-wrap align-center justify-space-between gap-3">
          <div class="d-flex align-center gap-2">
            <VIcon icon="ri-shield-check-line" size="28" color="primary" class="flex-shrink-0" />
            <div>
              <h4 class="text-h5 font-weight-bold mb-0">Garantías</h4>
              <div class="text-caption text-medium-emphasis">
                Ejecución de garantías (recepción, diagnóstico, reparación/cambio y entrega sin costo) y matriz de reglas.
              </div>
            </div>
          </div>
          <VBtn
            v-if="canManageWarranties && activeTab === 'casos'"
            color="primary"
            prepend-icon="ri-add-line"
            @click="isClaimAddOpen = true"
          >
            Nuevo Ingreso por Garantía
          </VBtn>
        </div>
        <VTabs v-model="activeTab" color="primary" class="mt-3">
          <VTab value="casos" prepend-icon="ri-tools-line">
            Ejecución de Garantías ({{ claimStats.open_total }} activos)
          </VTab>
          <VTab value="reglas" prepend-icon="ri-settings-4-line">
            Reglas y Políticas ({{ list_rules.length }})
          </VTab>
        </VTabs>
      </VCardText>
    </VCard>

    <!-- TAB 1: EJECUCIÓN DE GARANTÍAS (CASOS) -->
    <div v-show="activeTab === 'casos'">
      <VRow dense class="mb-3">
        <VCol cols="6" sm="3">
          <VCard variant="tonal" color="info">
            <VCardText class="pa-3">
              <div class="text-caption">Activos en Custodia</div>
              <div class="text-h5 font-weight-bold">{{ claimStats.open_total }}</div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard variant="tonal" color="deep-purple">
            <VCardText class="pa-3">
              <div class="text-caption">En Diagnóstico / Taller</div>
              <div class="text-h5 font-weight-bold">{{ claimStats.en_taller }}</div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard variant="tonal" color="success">
            <VCardText class="pa-3">
              <div class="text-caption">Listos para Entrega</div>
              <div class="text-h5 font-weight-bold">{{ claimStats.listo_para_entrega }}</div>
            </VCardText>
          </VCard>
        </VCol>
        <VCol cols="6" sm="3">
          <VCard variant="tonal" color="primary">
            <VCardText class="pa-3">
              <div class="text-caption">Cerrados este Mes</div>
              <div class="text-h5 font-weight-bold">{{ claimStats.closed_month }}</div>
              <div v-if="claimStats.service_revenue_month_bob > 0" class="text-caption text-medium-emphasis">
                Taller: Bs. {{ Number(claimStats.service_revenue_month_bob).toLocaleString('es-BO', { minimumFractionDigits: 2 }) }}
              </div>
            </VCardText>
          </VCard>
        </VCol>
      </VRow>

      <VCard class="mb-3 pa-3">
        <VRow dense>
          <VCol cols="12" sm="5">
            <VTextField
              v-model="claimsSearch"
              placeholder="Buscar caso, serial, cliente o falla..."
              prepend-inner-icon="ri-search-line"
              density="compact"
              clearable
              hide-details
              @keyup.enter="fetchClaims(1)"
              @click:clear="claimsSearch = ''; fetchClaims(1)"
            />
          </VCol>
          <VCol cols="6" sm="4">
            <VSelect
              v-model="claimsStatus"
              :items="claimStatusFilterOptions"
              item-title="title"
              item-value="value"
              label="Estado"
              density="compact"
              clearable
              hide-details
            />
          </VCol>
          <VCol cols="6" sm="3">
            <VSelect
              v-model="claimsBranchId"
              :items="list_branches"
              item-title="name"
              item-value="id"
              label="Sucursal / Taller"
              density="compact"
              clearable
              hide-details
            />
          </VCol>
        </VRow>
      </VCard>

      <VCard>
        <VDataTable
          :headers="claimHeaders"
          :items="list_claims"
          :loading="isLoadingClaims"
          no-data-text="Aún no hay casos de garantía registrados."
          class="text-no-wrap"
          hide-default-footer
        >
          <template #[`item.code`]="{ item }">
            <span class="font-weight-bold text-primary cursor-pointer" @click="openClaimDetail(item)">
              {{ item.code }}
            </span>
          </template>
          <template #[`item.unit`]="{ item }">
            <div>
              <div class="text-body-2 font-weight-medium">
                {{ item.inventory_unit?.product?.brand?.name }} {{ item.inventory_unit?.product?.model_name }}
              </div>
              <div class="text-caption text-medium-emphasis">S/N: {{ item.inventory_unit?.serial }}</div>
            </div>
          </template>
          <template #[`item.current_branch`]="{ item }">
            <span class="text-caption">{{ item.current_branch?.name || item.received_branch?.name }}</span>
          </template>
          <template #[`item.is_within_warranty`]="{ item }">
            <VChip size="x-small" :color="item.is_within_warranty ? 'success' : 'error'" variant="tonal">
              {{ item.is_within_warranty ? 'En Garantía' : 'Vencida' }}
            </VChip>
          </template>
          <template #[`item.status`]="{ item }">
            <div>
              <VChip size="small" :color="claimStatusBadge(item.status).color" variant="tonal">
                {{ claimStatusBadge(item.status).text }}
              </VChip>
              <div v-if="Number(item.service_cost || 0) !== 0" class="text-caption text-medium-emphasis mt-1">
                {{ item.currency === 'PEN' ? 'S/' : 'Bs.' }} {{ Number(item.service_cost).toLocaleString('es-BO', { minimumFractionDigits: 2 }) }}
              </div>
            </div>
          </template>
          <template #[`item.received_date`]="{ item }">
            <span class="text-caption">{{ formatDateOnly(item.received_date) }}</span>
          </template>
          <template #[`item.actions`]="{ item }">
            <VBtn icon="ri-eye-line" size="small" variant="text" color="primary" @click="openClaimDetail(item)" />
          </template>
        </VDataTable>
        <VDivider />
        <div class="d-flex flex-wrap align-center justify-center justify-sm-space-between gap-2 px-4 py-3">
          <span class="text-caption text-medium-emphasis">Total: {{ claimsTotal }} casos</span>
          <VPagination
            v-model="claimsPage"
            :length="Math.ceil(claimsTotal / claimsPerPage) || 1"
            :total-visible="$vuetify.display.xs ? 3 : 5"
            density="compact"
            @update:model-value="fetchClaims"
          />
        </div>
      </VCard>
    </div>

    <!-- TAB 2: REGLAS Y POLÍTICAS DE GARANTÍA -->
    <VRow v-show="activeTab === 'reglas'">
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex flex-wrap align-center justify-space-between gap-3" style="white-space: normal;">
            <div class="d-flex align-center gap-2">
              <VIcon icon="ri-shield-check-line" size="26" color="primary" class="flex-shrink-0" />
              <div>
                <span class="text-h6 text-sm-h5 font-weight-bold">Reglas y Políticas de Garantía</span>
                <div class="text-caption text-medium-emphasis">
                  Matriz automatizada por tipo de equipo, condición CAT, umbral de precio y excepciones de lote.
                </div>
              </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
              <VBtn
                variant="outlined"
                color="info"
                prepend-icon="ri-calculator-line"
                @click="isSimulatorOpen = !isSimulatorOpen"
              >
                {{ isSimulatorOpen ? 'Ocultar Simulador' : 'Simular Garantía' }}
              </VBtn>
              <VBtn
                v-if="canManageWarranties"
                color="primary"
                prepend-icon="ri-add-line"
                @click="isAddDialogVisible = true"
              >
                Nueva Regla
              </VBtn>
            </div>
          </VCardTitle>

          <!-- Simulador Interactivo al Vuelo -->
          <VExpandTransition>
            <div v-if="isSimulatorOpen" class="px-6 pt-3 pb-4 border-b bg-var-theme-background">
              <div class="text-subtitle-2 font-weight-bold mb-3 d-flex align-center gap-2">
                <VIcon icon="ri-magic-line" size="18" color="info" />
                Probador en Vivo: Calcula la garantía exacta que asignará el sistema
              </div>
              <VRow dense class="align-center">
                <VCol cols="12" sm="3">
                  <VSelect
                    v-model="simCategory"
                    :items="list_categories"
                    item-title="name"
                    item-value="id"
                    label="Tipo de Producto"
                    density="compact"
                    clearable
                    @update:model-value="runSimulation"
                  />
                </VCol>
                <VCol cols="12" sm="2">
                  <VSelect
                    v-model="simGrade"
                    :items="['A', 'B', 'C+', 'C', 'D']"
                    label="Grado (CAT)"
                    density="compact"
                    @update:model-value="runSimulation"
                  />
                </VCol>
                <VCol cols="12" sm="3">
                  <VTextField
                    v-model.number="simPrice"
                    label="Precio en Bs"
                    type="number"
                    prefix="Bs"
                    density="compact"
                    @keyup.enter="runSimulation"
                    @blur="runSimulation"
                  />
                </VCol>
                <VCol cols="12" sm="4">
                  <VAutocomplete
                    v-model="simProduct"
                    :items="list_products"
                    item-title="model_name"
                    item-value="id"
                    label="Modelo (Opcional p/ Excepciones)"
                    placeholder="Ninguno / Estándar"
                    density="compact"
                    clearable
                    @update:model-value="runSimulation"
                  />
                </VCol>
              </VRow>

              <div v-if="simResult" class="mt-3 d-flex flex-wrap align-center gap-3 pa-3 rounded border bg-surface">
                <div class="d-flex align-center gap-1">
                  <span class="text-caption text-medium-emphasis">Resultado:</span>
                  <VChip size="small" color="primary" variant="flat" class="font-weight-bold">
                    {{ simResult.hardware_months }} meses Hardware
                  </VChip>
                  <VChip
                    size="small"
                    :color="simResult.battery_months > 0 ? 'success' : (simResult.battery_months === 0 ? 'error' : 'secondary')"
                    variant="tonal"
                  >
                    Batería: {{ simResult.battery_label }}
                  </VChip>
                </div>
                <span v-if="simResult.observations" class="text-caption text-medium-emphasis">
                  ({{ simResult.observations }})
                </span>
              </div>
            </div>
          </VExpandTransition>

          <VCardText>
            <!-- Barra de Filtros Rápidos -->
            <VRow dense class="mb-3 align-center">
              <VCol cols="12" sm="4">
                <VSelect
                  v-model="selectedCategory"
                  :items="list_categories"
                  item-title="name"
                  item-value="id"
                  label="Filtrar por Categoría"
                  placeholder="Todas"
                  density="compact"
                  clearable
                  @update:model-value="list"
                />
              </VCol>
              <VCol cols="12" sm="3">
                <VSelect
                  v-model="selectedGrade"
                  :items="['ALL', 'A', 'B', 'A_B', 'C+', 'C', 'C_D', 'D']"
                  label="Filtrar por Grado"
                  placeholder="Todos"
                  density="compact"
                  clearable
                  @update:model-value="list"
                />
              </VCol>
              <VCol cols="12" sm="5" class="text-sm-end text-caption text-medium-emphasis">
                Total de reglas registradas: <strong>{{ list_rules.length }}</strong>
              </VCol>
            </VRow>

            <!-- Tabla de Políticas -->
            <VDataTable
              :headers="headers"
              :items="list_rules"
              :loading="isLoading"
              loading-text="Cargando reglas de garantía..."
              no-data-text="No hay reglas de garantía registradas. Haz clic en 'Nueva Regla' para comenzar."
              class="elevation-1 rounded"
              hover
            >
              <!-- Categoría / Tipo -->
              <template #[`item.category`]="{ item }">
                <div class="d-flex align-center gap-2 py-1">
                  <VChip
                    v-if="item.category"
                    size="small"
                    variant="tonal"
                    color="primary"
                    class="font-weight-bold"
                  >
                    {{ item.category.name }}
                  </VChip>
                  <VChip
                    v-else
                    size="small"
                    variant="outlined"
                    color="secondary"
                  >
                    Universal / Todas
                  </VChip>
                </div>
              </template>

              <!-- Grado / Condición -->
              <template #[`item.condition_grade`]="{ item }">
                <VChip
                  size="small"
                  :color="gradeChipColor(item.condition_grade)"
                  variant="flat"
                  class="font-weight-bold"
                >
                  {{ gradeTitle(item.condition_grade) }}
                </VChip>
              </template>

              <!-- Umbral de Precio / Modelo -->
              <template #[`item.price_model`]="{ item }">
                <div class="d-flex flex-column text-body-2">
                  <span v-if="item.product" class="font-weight-bold text-primary">
                    <VIcon icon="ri-computer-line" size="14" class="me-1" />
                    {{ item.product.model_name }}
                  </span>
                  <span v-if="item.min_price !== null && item.max_price !== null">
                    {{ formatBs(item.min_price) }} a {{ formatBs(item.max_price) }}
                  </span>
                  <span v-else-if="item.min_price !== null">
                    &ge; {{ formatBs(item.min_price) }}
                  </span>
                  <span v-else-if="item.max_price !== null">
                    &lt; {{ formatBs(item.max_price) }}
                  </span>
                  <span v-else-if="!item.product" class="text-medium-emphasis">
                    Cualquier precio
                  </span>
                </div>
              </template>

              <!-- Garantía Hardware -->
              <template #[`item.hardware_months`]="{ item }">
                <div class="d-flex align-center gap-1 font-weight-bold">
                  <VIcon icon="ri-cpu-line" size="16" color="primary" />
                  <span>{{ item.hardware_months }} meses</span>
                  <span class="text-caption text-medium-emphasis">
                    ({{ item.hardware_months === 24 ? '2 años' : (item.hardware_months === 12 ? '1 año' : item.hardware_months + 'm') }})
                  </span>
                </div>
              </template>

              <!-- Garantía Batería -->
              <template #[`item.battery_months`]="{ item }">
                <div class="d-flex align-center gap-1">
                  <VChip
                    v-if="item.battery_months > 0"
                    size="x-small"
                    color="success"
                    variant="tonal"
                    class="font-weight-bold"
                  >
                    <VIcon start icon="ri-battery-charge-line" size="14" />
                    {{ item.battery_months }} {{ item.battery_months === 1 ? 'mes' : 'meses' }}
                  </VChip>
                  <VChip
                    v-else-if="item.battery_months === 0"
                    size="x-small"
                    color="error"
                    variant="tonal"
                    class="font-weight-bold"
                  >
                    <VIcon start icon="ri-battery-line" size="14" />
                    0 meses
                  </VChip>
                  <span v-else class="text-caption text-medium-emphasis">
                    No aplica
                  </span>
                </div>
              </template>

              <!-- Observaciones -->
              <template #[`item.observations`]="{ item }">
                <span class="text-caption text-high-emphasis">
                  {{ item.observations || '—' }}
                </span>
              </template>

              <!-- Estado -->
              <template #[`item.is_active`]="{ item }">
                <VChip
                  size="x-small"
                  :color="item.is_active ? 'success' : 'error'"
                  variant="tonal"
                >
                  {{ item.is_active ? 'Activa' : 'Inactiva' }}
                </VChip>
              </template>

              <!-- Acciones -->
              <template #[`item.action`]="{ item }">
                <div v-if="canManageWarranties" class="d-flex gap-1">
                  <VBtn
                    icon
                    size="x-small"
                    color="primary"
                    variant="text"
                    title="Editar Regla"
                    @click="openEdit(item)"
                  >
                    <VIcon icon="ri-edit-line" size="18" />
                  </VBtn>
                  <VBtn
                    icon
                    size="x-small"
                    color="error"
                    variant="text"
                    title="Eliminar Regla"
                    @click="openDelete(item)"
                  >
                    <VIcon icon="ri-delete-bin-line" size="18" />
                  </VBtn>
                </div>
              </template>
            </VDataTable>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Diálogos CRUD -->
    <WarrantyRuleAddDialog
      v-model:is-dialog-visible="isAddDialogVisible"
      :categories="list_categories"
      :products="list_products"
      @add-rule="list"
    />

    <WarrantyRuleEditDialog
      v-if="ruleSelected"
      v-model:is-dialog-visible="isEditDialogVisible"
      :rule-selected="ruleSelected"
      :categories="list_categories"
      :products="list_products"
      @edit-rule="list"
    />

    <WarrantyRuleDeleteDialog
      v-if="ruleSelected"
      v-model:is-dialog-visible="isDeleteDialogVisible"
      :rule-selected="ruleSelected"
      @delete-rule="list"
    />

    <WarrantyClaimAddDialog
      v-model:is-dialog-visible="isClaimAddOpen"
      :branches="list_branches"
      @claim-created="onClaimCreated"
    />

    <WarrantyClaimDetailDialog
      v-model="isClaimDetailOpen"
      :claim="activeClaim"
      :branches="list_branches"
      :can-manage="canManageWarranties"
      @claim-updated="onClaimUpdated"
    />
  </div>
</template>
