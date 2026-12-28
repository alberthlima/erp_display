<script setup>
const { hasPermission } = usePermissions()
const isLoading = ref(false)
const stats = ref({
  inventory: {
    total: 0,
    available: 0,
    testing: 0,
    in_transit: 0,
    sold: 0,
    scrap: 0,
  },
  catalog: {
    products: 0,
    variants: 0,
    brands: 0,
    categories: 0,
    branches: 0,
  },
  by_branch: [],
  by_grade: {},
  recent: {
    batches: [],
    transfers: [],
    exits: [],
  },
})

const getGradeColor = (grade) => {
  switch (grade) {
    case 'A': return 'success'
    case 'B': return 'info'
    case 'C+': return 'amber-darken-2'
    case 'C': return 'warning'
    case 'D': return 'secondary'
    default: return 'primary'
  }
}

const loadDashboard = async () => {
  try {
    isLoading.value = true
    const res = await $api('/dashboard/stats', { method: 'GET' })
    if (res) {
      stats.value = res
    }
  } catch (error) {
    console.error('Error cargando métricas de dashboard:', error)
  } finally {
    isLoading.value = false
  }
}

onMounted(() => {
  loadDashboard()
})

definePage({
  meta: {
    permission: 'escritorio',
  },
})
</script>

<template>
  <div class="pa-4">
    <!-- ENCABEZADO EJECUTIVO -->
    <VRow class="mb-4">
      <VCol cols="12" class="d-flex align-center justify-space-between flex-wrap gap-3">
        <div>
          <h4 class="text-h4 font-weight-bold d-flex align-center">
            <VIcon icon="ri-dashboard-3-line" size="32" class="me-2 text-primary" />
            Panel Ejecutivo &bull; Operaciones TI e Inventario
          </h4>
          <p class="text-body-2 text-medium-emphasis mb-0">
            Control integral de Fase I: Catálogo técnico, testing de mesa, stock serializado, garantías y logística.
          </p>
        </div>

        <div class="d-flex gap-2">
          <VBtn
            color="primary"
            variant="tonal"
            prepend-icon="ri-refresh-line"
            :loading="isLoading"
            @click="loadDashboard"
          >
            Actualizar Métricas
          </VBtn>
        </div>
      </VCol>
    </VRow>

    <!-- TARJETAS PRINCIPALES DE STOCK FÍSICO -->
    <VRow class="mb-4">
      <VCol cols="12" sm="6" md="3">
        <VCard variant="tonal" color="primary" class="pa-4">
          <div class="d-flex align-center justify-space-between">
            <div>
              <span class="text-caption font-weight-bold text-uppercase d-block">Total Unidades Físicas</span>
              <span class="text-h4 font-weight-bold">{{ stats.inventory?.total || 0 }}</span>
              <span class="text-caption text-medium-emphasis d-block mt-1">
                {{ stats.catalog?.products || 0 }} modelos en catálogo
              </span>
            </div>
            <VAvatar size="48" color="primary" variant="flat">
              <VIcon icon="ri-computer-line" size="26" class="text-white" />
            </VAvatar>
          </div>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" md="3">
        <VCard variant="tonal" color="success" class="pa-4">
          <div class="d-flex align-center justify-space-between">
            <div>
              <span class="text-caption font-weight-bold text-uppercase d-block">Disponibles para Venta</span>
              <span class="text-h4 font-weight-bold">{{ stats.inventory?.available || 0 }}</span>
              <span class="text-caption text-medium-emphasis d-block mt-1">
                Disponibles y con detalle listos
              </span>
            </div>
            <VAvatar size="48" color="success" variant="flat">
              <VIcon icon="ri-checkbox-circle-line" size="26" class="text-white" />
            </VAvatar>
          </div>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" md="3">
        <VCard variant="tonal" color="warning" class="pa-4">
          <div class="d-flex align-center justify-space-between">
            <div>
              <span class="text-caption font-weight-bold text-uppercase d-block">En Testeo / Taller</span>
              <span class="text-h4 font-weight-bold">{{ stats.inventory?.testing || 0 }}</span>
              <span class="text-caption text-medium-emphasis d-block mt-1">
                Diagnóstico & Repuestos
              </span>
            </div>
            <VAvatar size="48" color="warning" variant="flat">
              <VIcon icon="ri-tools-line" size="26" class="text-white" />
            </VAvatar>
          </div>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" md="3">
        <VCard variant="tonal" color="purple" class="pa-4">
          <div class="d-flex align-center justify-space-between">
            <div>
              <span class="text-caption font-weight-bold text-uppercase d-block">En Tránsito</span>
              <span class="text-h4 font-weight-bold">{{ stats.inventory?.in_transit || 0 }}</span>
              <span class="text-caption text-medium-emphasis d-block mt-1">
                Traspasos en viaje
              </span>
            </div>
            <VAvatar size="48" color="purple" variant="flat">
              <VIcon icon="ri-truck-line" size="26" class="text-white" />
            </VAvatar>
          </div>
        </VCard>
      </VCol>
    </VRow>

    <!-- ACCESOS RÁPIDOS A MÓDULOS OPERATIVOS -->
    <VCard class="mb-4 pa-4">
      <span class="text-subtitle-2 font-weight-bold d-block mb-3 text-medium-emphasis">ACCESOS RÁPIDOS:</span>
      <div class="d-flex flex-wrap gap-2 gap-sm-3">
        <VBtn
          v-if="hasPermission('listar_ventas')"
          color="success"
          variant="flat"
          prepend-icon="ri-shopping-bag-3-line"
          to="/ventas"
        >
          Punto de Venta (POS)
        </VBtn>

        <VBtn
          v-if="hasPermission('listar_inventario')"
          color="primary"
          variant="outlined"
          prepend-icon="ri-barcode-box-line"
          to="/inventario"
        >
          Stock por Serial
        </VBtn>

        <VBtn
          v-if="hasPermission('listar_testing')"
          color="info"
          variant="outlined"
          prepend-icon="ri-check-double-line"
          to="/testing"
        >
          Mesa de Testeo
        </VBtn>

        <VBtn
          v-if="hasPermission('listar_lotes')"
          color="success"
          variant="outlined"
          prepend-icon="ri-inbox-archive-line"
          to="/ingresos"
        >
          Recepción de Lotes
        </VBtn>

        <VBtn
          v-if="hasPermission('listar_traspasos')"
          color="purple"
          variant="outlined"
          prepend-icon="ri-truck-line"
          to="/traspasos"
        >
          Traspasos entre Tiendas
        </VBtn>

        <VBtn
          v-if="hasPermission('listar_salidas')"
          color="warning"
          variant="outlined"
          prepend-icon="ri-logout-box-r-line"
          to="/salidas"
        >
          Salidas Físicas
        </VBtn>

        <VBtn
          v-if="hasPermission('listar_garantias')"
          color="secondary"
          variant="outlined"
          prepend-icon="ri-shield-check-line"
          to="/garantias"
        >
          Reglas de Garantía
        </VBtn>
      </div>
    </VCard>

    <VRow>
      <!-- DISTRIBUCIÓN POR ALMACÉN Y TIENDA -->
      <VCol cols="12" md="7">
        <VCard class="pa-4 h-100">
          <div class="d-flex align-center justify-space-between mb-3">
            <h6 class="text-h6 font-weight-bold d-flex align-center">
              <VIcon icon="ri-building-line" class="me-2 text-primary" />
              Stock Físico por Almacén / Sucursal
            </h6>
            <VChip size="small" color="primary">
              {{ stats.by_branch?.length || 0 }} sucursales
            </VChip>
          </div>

          <VTable density="compact">
            <thead>
              <tr>
                <th>Código</th>
                <th>Nombre Sucursal</th>
                <th>Tipo</th>
                <th>Ciudad</th>
                <th class="text-end">Stock Activo</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="b in stats.by_branch" :key="b.id">
                <td class="font-weight-bold font-family-monospace text-primary">{{ b.code }}</td>
                <td>{{ b.name }}</td>
                <td>
                  <VChip size="x-small" :color="b.type === 'warehouse' ? 'primary' : 'success'">
                    {{ b.type === 'warehouse' ? 'Almacén' : 'Tienda' }}
                  </VChip>
                </td>
                <td class="text-caption">{{ b.city }}</td>
                <td class="text-end font-weight-bold text-body-2">{{ b.stock_count }} u.</td>
              </tr>
              <tr v-if="!stats.by_branch || stats.by_branch.length === 0">
                <td colspan="5" class="text-center text-medium-emphasis py-3">No hay sucursales registradas</td>
              </tr>
            </tbody>
          </VTable>
        </VCard>
      </VCol>

      <!-- DISTRIBUCIÓN POR CONDICIÓN ESTÉTICA (CAT) -->
      <VCol cols="12" md="5">
        <VCard class="pa-4 h-100">
          <h6 class="text-h6 font-weight-bold mb-3 d-flex align-center">
            <VIcon icon="ri-award-line" class="me-2 text-primary" />
            Condición Estética en Stock Disponible
          </h6>

          <div v-if="stats.by_grade && Object.keys(stats.by_grade).length > 0" class="d-flex flex-column gap-3 my-2">
            <div
              v-for="(count, grade) in stats.by_grade"
              :key="grade"
              class="d-flex align-center justify-space-between pa-2 border rounded"
            >
              <div class="d-flex align-center gap-2">
                <VChip :color="getGradeColor(grade)" size="small" class="font-weight-bold">
                  CAT {{ grade }}
                </VChip>
                <span class="text-body-2 font-weight-medium">Grado {{ grade }}</span>
              </div>
              <span class="text-h6 font-weight-bold">{{ count }} u.</span>
            </div>
          </div>
          <div v-else class="text-center text-medium-emphasis py-8">
            <VIcon icon="ri-inbox-line" size="36" class="mb-2" />
            <p class="text-caption">Sin equipos disponibles en inventario actualmente.</p>
          </div>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
