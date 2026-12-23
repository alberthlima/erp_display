<script setup>
import BatchAddDialog from "@/components/system/ingresos/BatchAddDialog.vue";
import BatchAddSerialsDialog from "@/components/system/ingresos/BatchAddSerialsDialog.vue";
import BatchDeleteDialog from "@/components/system/ingresos/BatchDeleteDialog.vue";
import BatchDetailDialog from "@/components/system/ingresos/BatchDetailDialog.vue";
import BatchEditDialog from "@/components/system/ingresos/BatchEditDialog.vue";
import BatchImportExcelDialog from "@/components/system/ingresos/BatchImportExcelDialog.vue";

// Estados reactivos
const isLoading = ref(false);
const list_batches = ref([]);
const totalRecords = ref(0);
const currentPage = ref(1);
const perPage = ref(15);

// Filtros
const search = ref("");
const branchId = ref(null);
const status = ref(null);

// Auxiliares
const list_branches = ref([]);
const list_products = ref([]);

// Modales
const isAddDialogVisible = ref(false);
const isImportExcelDialogVisible = ref(false);
const isAddSerialsDialogVisible = ref(false);
const isDetailDialogVisible = ref(false);
const isEditDialogVisible = ref(false);
const isDeleteDialogVisible = ref(false);
const selectedBatch = ref(null);
const detailBatchId = ref(null);

const headers = [
  { title: "Código de Lote", key: "code", width: "160px" },
  { title: "Referencia", key: "supplier", width: "250px" },
  { title: "Almacén Destino", key: "branch", width: "180px" },
  {
    title: "Equipos / Progreso",
    key: "progress",
    width: "190px",
    sortable: false,
  },
  { title: "Estado", key: "status", width: "140px", align: "center" },
  { title: "Fecha Recepción", key: "received_at", width: "130px" },
  {
    title: "Acciones",
    key: "action",
    sortable: false,
    width: "170px",
    align: "center",
  },
];

const sortedBranches = computed(() => {
  const order = { warehouse: 1, workshop: 2, store: 3 };
  return [...list_branches.value].sort((a, b) => {
    const pA = order[a.type] ?? 9;
    const pB = order[b.type] ?? 9;
    if (pA !== pB) return pA - pB;
    return String(a.name || "").localeCompare(String(b.name || ""));
  });
});

const getStatusBadge = (st) => {
  switch (st) {
    case "RECIBIDO":
      return { text: "Recibido", color: "info", icon: "ri-inbox-line" };
    case "EN_TESTEO":
      return { text: "En Testeo", color: "warning", icon: "ri-tools-line" };
    case "FINALIZADO":
      return {
        text: "Finalizado",
        color: "success",
        icon: "ri-checkbox-circle-line",
      };
    case "BORRADOR":
      return { text: "Borrador", color: "secondary", icon: "ri-draft-line" };
    default:
      return { text: st, color: "secondary", icon: "ri-information-line" };
  }
};

const loadDependencies = async () => {
  try {
    const [branchRes, prodRes] = await Promise.all([
      $api("/branches?per_page=100", { method: "GET" }),
      $api("/products?per_page=1000", { method: "GET" }),
    ]);

    const rawBranches = branchRes?.data;
    list_branches.value =
      rawBranches && Array.isArray(rawBranches.data)
        ? rawBranches.data
        : Array.isArray(rawBranches)
          ? rawBranches
          : [];

    const rawProds = prodRes?.data;
    list_products.value =
      rawProds && Array.isArray(rawProds.data)
        ? rawProds.data
        : Array.isArray(rawProds)
          ? rawProds
          : [];
  } catch (error) {
    console.error("Error cargando dependencias de lotes:", error);
  }
};

const fetchBatches = async (resetPage = false) => {
  if (resetPage) {
    currentPage.value = 1;
  }
  try {
    isLoading.value = true;
    const params = new URLSearchParams();
    params.append("page", String(currentPage.value));
    params.append("per_page", String(perPage.value));

    if (search.value && search.value.trim()) {
      params.append("search", search.value.trim());
    }
    if (branchId.value) {
      params.append("branch_id", String(branchId.value));
    }
    if (status.value) {
      params.append("status", status.value);
    }

    const response = await $api(`/inventory-batches?${params.toString()}`, {
      method: "GET",
    });

    const rawData = response?.data;
    if (rawData && Array.isArray(rawData.data)) {
      list_batches.value = rawData.data;
      totalRecords.value = Number(rawData.total ?? rawData.data.length);
    } else if (Array.isArray(rawData)) {
      list_batches.value = rawData;
      totalRecords.value = rawData.length;
    } else {
      list_batches.value = [];
      totalRecords.value = 0;
    }
  } catch (error) {
    console.error(error);
  } finally {
    isLoading.value = false;
  }
};

const onTableOptionsUpdate = (options) => {
  currentPage.value = options.page;
  perPage.value = options.itemsPerPage;
  fetchBatches(false);
};

const openDetail = (batch) => {
  detailBatchId.value = batch.id;
  isDetailDialogVisible.value = true;
};

const openAddSerials = (batch) => {
  selectedBatch.value = batch;
  isAddSerialsDialogVisible.value = true;
};

const openEdit = (batch) => {
  selectedBatch.value = batch;
  isEditDialogVisible.value = true;
};

const openDelete = (batch) => {
  selectedBatch.value = batch;
  isDeleteDialogVisible.value = true;
};

watch([branchId, status], () => {
  fetchBatches(true);
});

onMounted(() => {
  loadDependencies();
});

const { hasPermission, roleName } = usePermissions();
const canRegisterBatches = computed(() => hasPermission("registrar_lotes"));
const canEditBatches = computed(() => hasPermission("editar_lotes"));
const isSuperAdmin = computed(() => roleName.value === "Super-Admin");

definePage({
  meta: {
    permission: "listar_lotes",
  },
});
</script>

<template>
  <div class="pa-4">
    <!-- TITULO Y ACCIONES PRINCIPALES -->
    <VRow class="mb-4">
      <VCol
        cols="12"
        class="d-flex align-center justify-space-between flex-wrap gap-3"
      >
        <div>
          <h4 class="text-h4 font-weight-bold d-flex align-center">
            <VIcon
              icon="ri-inbox-archive-line"
              size="32"
              class="me-2 text-primary"
            />
            Ingresos de Mercadería
          </h4>
          <p class="text-body-2 text-medium-emphasis mb-0">
            Recepción física de contenedores y bultos de importación (Alison),
            pre-carga de seriales y habilitación a mesa técnica.
          </p>
        </div>

        <div v-if="canRegisterBatches" class="d-flex flex-wrap gap-2">
          <VBtn
            color="success"
            prepend-icon="ri-file-excel-2-line"
            @click="isImportExcelDialogVisible = true"
          >
            Importar Excel
          </VBtn>

          <VBtn
            color="primary"
            variant="tonal"
            prepend-icon="ri-add-line"
            @click="isAddDialogVisible = true"
          >
            Nuevo Lote Manual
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
            placeholder="Buscar por Código de Lote, Referencia..."
            density="compact"
            prepend-inner-icon="ri-search-line"
            clearable
            @keyup.enter="fetchBatches(true)"
            @click:clear="
              search = '';
              fetchBatches(true);
            "
          />
        </VCol>

        <VCol cols="12" sm="3">
          <VSelect
            v-model="branchId"
            :items="sortedBranches"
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
            @click="fetchBatches(false)"
          />
        </VCol>
      </VRow>
    </VCard>

    <!-- TABLA DE LOTES (PAGINACIÓN SERVER-SIDE ÚNICA) -->
    <VCard>
      <VDataTableServer
        v-model:page="currentPage"
        v-model:items-per-page="perPage"
        :headers="headers"
        :items="list_batches"
        :items-length="totalRecords"
        :loading="isLoading"
        loading-text="Cargando lotes de ingreso..."
        no-data-text="No se encontraron lotes registrados."
        class="text-no-wrap"
        :items-per-page-text="'Lotes por página:'"
        :page-text="'{0}-{1} de {2}'"
        :items-per-page-options="[
          { value: 10, title: '10' },
          { value: 15, title: '15' },
          { value: 25, title: '25' },
          { value: 50, title: '50' },
        ]"
        @update:options="onTableOptionsUpdate"
      >
        <!-- Código -->
        <template #item.code="{ item }">
          <div
            class="d-flex align-center gap-2 cursor-pointer"
            @click="openDetail(item)"
          >
            <VAvatar size="32" color="primary" variant="tonal">
              <VIcon icon="ri-inbox-archive-line" size="18" />
            </VAvatar>
            <span class="font-weight-bold font-family-monospace text-primary">
              {{ item.code }}
            </span>
          </div>
        </template>

        <!-- Referencia -->
        <template #item.supplier="{ item }">
          <span class="text-body-2 font-weight-medium">{{
            item.supplier || "Sin referencia"
          }}</span>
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
            <div
              class="d-flex align-center justify-space-between text-caption font-weight-bold mb-1"
            >
              <span>{{ item.received_quantity }} equipos</span>
              <span
                v-if="item.expected_quantity > 0"
                class="text-medium-emphasis"
                >de {{ item.expected_quantity }}</span
              >
            </div>
            <VProgressLinear
              :model-value="
                item.expected_quantity > 0
                  ? Math.min(
                      100,
                      (item.received_quantity / item.expected_quantity) * 100,
                    )
                  : item.received_quantity > 0
                    ? 100
                    : 0
              "
              :color="item.status === 'FINALIZADO' ? 'success' : 'primary'"
              height="6"
              rounded
            />
          </div>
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
            {{
              item.received_at
                ? new Date(item.received_at).toLocaleDateString("es-BO")
                : "N/A"
            }}
          </span>
        </template>

        <!-- Acciones -->
        <template #item.action="{ item }">
          <div class="d-flex align-center justify-center gap-1">
            <VTooltip text="Ver Detalle y Seriales">
              <template #activator="{ props: tProps }">
                <VBtn
                  v-bind="tProps"
                  icon="ri-eye-line"
                  size="small"
                  variant="text"
                  color="info"
                  @click="openDetail(item)"
                />
              </template>
            </VTooltip>

            <VTooltip
              v-if="canRegisterBatches"
              :text="
                item.status === 'FINALIZADO'
                  ? 'Lote finalizado'
                  : 'Cargar Seriales al Lote'
              "
            >
              <template #activator="{ props: tProps }">
                <VBtn
                  v-bind="tProps"
                  icon="ri-barcode-box-line"
                  size="small"
                  variant="text"
                  color="primary"
                  :disabled="item.status === 'FINALIZADO'"
                  @click="openAddSerials(item)"
                />
              </template>
            </VTooltip>

            <VTooltip v-if="canEditBatches" text="Editar / Cambiar Estado">
              <template #activator="{ props: tProps }">
                <VBtn
                  v-bind="tProps"
                  icon="ri-edit-line"
                  size="small"
                  variant="text"
                  color="secondary"
                  @click="openEdit(item)"
                />
              </template>
            </VTooltip>

            <VTooltip
              v-if="canEditBatches"
              :text="
                (item.units_count ?? item.received_quantity) > 0 && !isSuperAdmin
                  ? 'No eliminable: tiene seriales'
                  : 'Eliminar Lote'
              "
            >
              <template #activator="{ props: tProps }">
                <VBtn
                  v-bind="tProps"
                  icon="ri-delete-bin-line"
                  size="small"
                  variant="text"
                  color="error"
                  :disabled="
                    !isSuperAdmin &&
                    Number(item.units_count ?? item.received_quantity ?? 0) > 0
                  "
                  @click="openDelete(item)"
                />
              </template>
            </VTooltip>
          </div>
        </template>
      </VDataTableServer>
    </VCard>

    <!-- DIÁLOGOS -->
    <BatchImportExcelDialog
      v-model:is-dialog-visible="isImportExcelDialogVisible"
      :branches="list_branches"
      :products="list_products"
      @imported="fetchBatches(true)"
    />

    <BatchAddDialog
      v-model:is-dialog-visible="isAddDialogVisible"
      :branches="list_branches"
      @add-batch="fetchBatches(true)"
    />

    <BatchAddSerialsDialog
      v-model:is-dialog-visible="isAddSerialsDialogVisible"
      :batch="selectedBatch"
      :products="list_products"
      @serials-added="fetchBatches(false)"
    />

    <BatchDetailDialog
      v-model:is-dialog-visible="isDetailDialogVisible"
      :batch-id="detailBatchId"
      @open-add-serials="openAddSerials"
      @updated="fetchBatches(false)"
    />

    <BatchEditDialog
      v-model:is-dialog-visible="isEditDialogVisible"
      :batch="selectedBatch"
      :branches="list_branches"
      @edit-batch="fetchBatches(false)"
    />

    <BatchDeleteDialog
      v-model:is-dialog-visible="isDeleteDialogVisible"
      :batch="selectedBatch"
      @deleted="fetchBatches(false)"
    />
  </div>
</template>
