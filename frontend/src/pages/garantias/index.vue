<script setup>
import WarrantyRuleAddDialog from '@/components/system/garantia/WarrantyRuleAddDialog.vue'
import WarrantyRuleEditDialog from '@/components/system/garantia/WarrantyRuleEditDialog.vue'
import WarrantyRuleDeleteDialog from '@/components/system/garantia/WarrantyRuleDeleteDialog.vue'
import { formatBs, GRADE_COLORS } from '@/utils/schema'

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
    const [catRes, prodRes] = await Promise.all([
      $api('/categories?per_page=100', { method: 'GET' }),
      $api('/products?per_page=1000', { method: 'GET' }),
    ])

    const rawCats = catRes.data
    list_categories.value = (rawCats && Array.isArray(rawCats.data)) ? rawCats.data : (Array.isArray(rawCats) ? rawCats : [])

    const rawProds = prodRes.data
    list_products.value = (rawProds && Array.isArray(rawProds.data)) ? rawProds.data : (Array.isArray(rawProds) ? rawProds : [])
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
    <VRow>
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
  </div>
</template>
