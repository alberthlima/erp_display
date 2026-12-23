<script setup>
import InitialInventoryImportDialog from "@/components/system/inventario/InitialInventoryImportDialog.vue";
import UnitDetailDialog from "@/components/system/inventario/UnitDetailDialog.vue";

const toast = useMaterializeToast();

// Estados reactivos
const isLoading = ref(false);
const isExportingExcel = ref(false);
const list_units = ref([]);
const totalRecords = ref(0);
const currentPage = ref(1);
const perPage = ref(20);

// Filtros
const search = ref("");
const branchId = ref(null);
const categoryId = ref(null);
const brandId = ref(null);
const productId = ref(null);
const conditionGrade = ref(null);
const status = ref(null);

// Catálogos auxiliares
const list_branches = ref([]);
const list_categories = ref([]);
const list_brands = ref([]);
const list_products = ref([]);

const productOptions = computed(() => {
  return (list_products.value || [])
    .filter(
      (p) =>
        (!brandId.value || p.brand_id === brandId.value) &&
        (!categoryId.value || p.category_id === categoryId.value),
    )
    .map((p) => ({
      id: p.id,
      label: p.brand?.name ? `${p.brand.name} — ${p.model_name}` : p.model_name,
    }))
    .sort((a, b) => a.label.localeCompare(b.label));
});

// Estadísticas de inventario
const stats = ref({
  total: 0,
  disponibles: 0,
  pendientes_aprobacion: 0,
  taller: 0,
  baja: 0,
  transito: 0,
  vendidos: 0,
});

// Diálogos
const isDetailDialogVisible = ref(false);
const isInitialImportDialogVisible = ref(false);
const selectedUnit = ref(null);

// Opciones de Grado
const gradeOptions = [
  { value: null, title: "Todos los Grados (A, B, C+, C, D)" },
  { value: "A", title: "CAT A (Excelente)" },
  { value: "B", title: "CAT B (Muy Bueno)" },
  { value: "C+", title: "CAT C+ (Bueno con Detalle Leve)" },
  { value: "C", title: "CAT C (Detalle Estético / Desgaste)" },
  { value: "D", title: "CAT D (Outlet / Falla / Liquidación)" },
];

// Estados operativos con sus colores oficiales
const statusOptions = [
  { value: null, title: "Todos los Estados Operativos" },
  {
    value: "DISPONIBLE",
    title: "Disponible / Listo (Blanco)",
    color: "success",
  },
  {
    value: "DISPONIBLE_CON_DETALLE",
    title: "Con Detalle Estético (Amarillo)",
    color: "warning",
  },
  {
    value: "EN_ESPERA_REPUESTO",
    title: "Espera Repuesto (Verde)",
    color: "teal",
  },
  {
    value: "EN_TESTEO",
    title: "En Testeo Batería (Naranja)",
    color: "deep-orange",
  },
  {
    value: "PARA_REPUESTO",
    title: "Para Repuesto / Donante (Rosado)",
    color: "pink",
  },
  {
    value: "SIN_SOLUCION",
    title: "Baja Técnica / Sin Solución (Rojo)",
    color: "error",
  },
  {
    value: "USADO_POR_GARANTIA",
    title: "Usado por Garantía (Azul)",
    color: "info",
  },
  { value: "EN_TRANSITO", title: "En Tránsito / Traspaso", color: "purple" },
  { value: "VENDIDO", title: "Vendido / Entregado", color: "secondary" },
  { value: "USO_INTERNO", title: "Uso Interno / TI", color: "blue-grey" },
];

const headers = [
  { title: "Serial / S/N", key: "serial", width: "150px" },
  { title: "Equipo / Modelo", key: "product", width: "220px" },
  { title: "Hardware (Variante)", key: "variant", width: "220px" },
  {
    title: "Condición",
    key: "condition_grade",
    width: "90px",
    align: "center",
  },
  { title: "Estados", key: "status", width: "180px" },
  { title: "Garantía Autóm.", key: "warranty", width: "140px" },
  { title: "Precio Vigente", key: "price", width: "120px", align: "end" },
  { title: "Almacén", key: "branch", width: "110px" },
  {
    title: "Acciones",
    key: "action",
    sortable: false,
    width: "90px",
    align: "center",
  },
];

// Métodos auxiliares de UI
const getStatusInfo = (st) => {
  const match = statusOptions.find((o) => o.value === st);
  if (match) return match;
  return { title: st || "Desconocido", color: "secondary" };
};

const getGradeColor = (grade) => {
  switch (grade) {
    case "A":
      return "success";
    case "B":
      return "info";
    case "C+":
      return "amber-darken-2";
    case "C":
      return "warning";
    case "D":
      return "secondary";
    default:
      return "primary";
  }
};

// Carga de catálogo de filtros y métricas
const loadDependencies = async () => {
  try {
    const [branchRes, catRes, brandRes, statsRes, firstProductsRes] =
      await Promise.all([
        $api("/branches?per_page=100", { method: "GET" }),
        $api("/categories?per_page=100", { method: "GET" }),
        $api("/brands?per_page=100", { method: "GET" }),
        $api("/inventory-units/stats", { method: "GET" }),
        $api("/products?per_page=100&page=1", { method: "GET" }),
      ]);

    const rawBranches = branchRes.data;
    list_branches.value =
      rawBranches && Array.isArray(rawBranches.data)
        ? rawBranches.data
        : Array.isArray(rawBranches)
          ? rawBranches
          : [];

    const rawCats = catRes.data;
    list_categories.value =
      rawCats && Array.isArray(rawCats.data)
        ? rawCats.data
        : Array.isArray(rawCats)
          ? rawCats
          : [];

    const rawBrands = brandRes.data;
    list_brands.value =
      rawBrands && Array.isArray(rawBrands.data)
        ? rawBrands.data
        : Array.isArray(rawBrands)
          ? rawBrands
          : [];

    if (statsRes) {
      stats.value = statsRes;
    }

    const prodPaginator = firstProductsRes?.data;
    const allProds = Array.isArray(prodPaginator?.data)
      ? [...prodPaginator.data]
      : Array.isArray(prodPaginator)
        ? [...prodPaginator]
        : [];
    const lastPage = Number(prodPaginator?.last_page || 1);
    if (lastPage > 1) {
      const rest = await Promise.all(
        Array.from({ length: lastPage - 1 }, (_, i) =>
          $api(`/products?per_page=100&page=${i + 2}`, { method: "GET" }),
        ),
      );
      rest.forEach((r) => {
        if (Array.isArray(r?.data?.data)) allProds.push(...r.data.data);
      });
    }
    list_products.value = allProds;
  } catch (error) {
    console.error("Error cargando dependencias de inventario:", error);
  }
};

// Listado de unidades con filtros reactivos
const fetchInventory = async () => {
  try {
    isLoading.value = true;

    const params = new URLSearchParams();
    params.append("page", currentPage.value);
    params.append("per_page", perPage.value);

    if (search.value && search.value.trim()) {
      params.append("search", search.value.trim());
    }
    if (branchId.value) {
      params.append("branch_id", branchId.value);
    }
    if (categoryId.value) {
      params.append("category_id", categoryId.value);
    }
    if (brandId.value) {
      params.append("brand_id", brandId.value);
    }
    if (productId.value) {
      params.append("product_id", productId.value);
    }
    if (conditionGrade.value) {
      params.append("condition_grade", conditionGrade.value);
    }
    if (status.value) {
      params.append("status", status.value);
    }

    const response = await $api(`/inventory-units?${params.toString()}`, {
      method: "GET",
      onResponseError({ response }) {
        toast.showError(
          response._data?.message || "Error al consultar inventario",
          "Error",
        );
      },
    });

    const rawData = response.data;
    if (rawData && Array.isArray(rawData.data)) {
      list_units.value = rawData.data;
      totalRecords.value = rawData.total || rawData.data.length;
    } else if (Array.isArray(rawData)) {
      list_units.value = rawData;
      totalRecords.value = rawData.length;
    } else {
      list_units.value = [];
      totalRecords.value = 0;
    }
  } catch (error) {
    console.error("Error al listar inventario:", error);
  } finally {
    isLoading.value = false;
  }
};

// Escáner de código de barras rápido
const onBarcodeScan = () => {
  if (!search.value || !search.value.trim()) return;
  currentPage.value = 1;
  fetchInventory().then(() => {
    // Si se encuentra una sola unidad con el serial exacto, abrirla directamente
    const cleanSearch = search.value.trim().toUpperCase();
    const exactMatch = list_units.value.find(
      (u) =>
        u.serial?.toUpperCase() === cleanSearch ||
        u.serial_tapa?.toUpperCase() === cleanSearch,
    );
    if (exactMatch) {
      openDetail(exactMatch);
    }
  });
};

// Limpiar filtros
const resetFilters = () => {
  search.value = "";
  branchId.value = null;
  categoryId.value = null;
  brandId.value = null;
  productId.value = null;
  conditionGrade.value = null;
  status.value = null;
  currentPage.value = 1;
  fetchInventory();
};

// Abrir detalle de unidad
const openDetail = (item) => {
  selectedUnit.value = item;
  isDetailDialogVisible.value = true;
};

// Refrescar la ficha y el listado tras aprobar o rechazar en calidad
const handleUnitUpdated = async () => {
  await Promise.all([fetchInventory(), loadDependencies()]);

  if (selectedUnit.value) {
    const updated = list_units.value.find(
      (unit) => unit.id === selectedUnit.value.id,
    );
    if (updated) selectedUnit.value = updated;
  }
};

// Exportar inventario filtrado actual a Excel (.xlsx)
const exportInventoryExcel = async () => {
  try {
    isExportingExcel.value = true;
    const params = new URLSearchParams();
    if (search.value && search.value.trim())
      params.append("search", search.value.trim());
    if (branchId.value) params.append("branch_id", branchId.value);
    if (categoryId.value) params.append("category_id", categoryId.value);
    if (brandId.value) params.append("brand_id", brandId.value);
    if (productId.value) params.append("product_id", productId.value);
    if (conditionGrade.value)
      params.append("condition_grade", conditionGrade.value);
    if (status.value) params.append("status", status.value);

    const qs = params.toString();
    const blob = await $api(
      `/inventory-units/export-excel${qs ? `?${qs}` : ""}`,
      {
        method: "GET",
        responseType: "blob",
      },
    );
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = `inventario_stock_${new Date().toISOString().slice(0, 10)}.xlsx`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
    toast.showSuccess("Reporte de inventario Excel descargado", "Reportes");
  } catch (error) {
    console.error("Error exportando inventario:", error);
    toast.showError(
      error?._data?.message || "No se pudo exportar el inventario a Excel",
      "Error",
    );
  } finally {
    isExportingExcel.value = false;
  }
};

const { hasPermission } = usePermissions();

// Copiar serial
const copySerial = (text) => {
  navigator.clipboard.writeText(text);
  toast.showSuccess(`Serial ${text} copiado`, "Portapapeles");
};

watch(
  [branchId, categoryId, brandId, productId, conditionGrade, status],
  () => {
    currentPage.value = 1;
    fetchInventory();
  },
);

onMounted(async () => {
  await Promise.all([loadDependencies(), fetchInventory()]);
});

definePage({
  meta: {
    permission: "listar_inventario",
  },
});
</script>

<template>
  <div class="pa-4">
    <!-- TITULO Y ACCIONES PRINCIPALES -->
    <VRow class="mb-2">
      <VCol
        cols="12"
        class="d-flex align-center justify-space-between flex-wrap gap-3"
      >
        <div>
          <h4 class="text-h4 font-weight-bold d-flex align-center">
            <VIcon
              icon="ri-barcode-box-line"
              size="32"
              class="me-2 text-primary"
            />
            Inventario Físico &bull; Stock Serializado
          </h4>
          <p class="text-body-2 text-medium-emphasis mb-0">
            Control de equipos por número de serie, condición estética (CAT
            A/B/C/D), estados y garantías dinámicas.
          </p>
        </div>

        <div class="d-flex flex-wrap gap-2">
          <VBtn
            color="info"
            variant="tonal"
            prepend-icon="ri-download-2-line"
            :loading="isExportingExcel"
            @click="exportInventoryExcel"
          >
            Exportar Excel
          </VBtn>

          <VBtn
            v-if="hasPermission('registrar_lotes')"
            color="success"
            prepend-icon="ri-file-excel-2-line"
            @click="isInitialImportDialogVisible = true"
          >
            {{ $vuetify.display.xs ? 'Importar Excel Inicial' : 'Cargar Inventario Inicial (Excel General)' }}
          </VBtn>

          <VBtn
            color="primary"
            variant="tonal"
            prepend-icon="ri-refresh-line"
            :loading="isLoading"
            @click="fetchInventory"
          >
            Actualizar
          </VBtn>
        </div>
      </VCol>
    </VRow>

    <!-- TARJETAS DE MÉTRICAS KPI -->
    <VRow class="mb-4">
      <VCol cols="12" sm="6" md="3">
        <VCard variant="tonal" color="primary" class="pa-4">
          <div class="d-flex align-center justify-space-between">
            <div>
              <span class="text-caption font-weight-bold text-uppercase d-block"
                >Total Unidades Físicas</span
              >
              <span class="text-h4 font-weight-bold">{{ stats.total }}</span>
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
              <span class="text-caption font-weight-bold text-uppercase d-block"
                >Disponibles Venta</span
              >
              <span class="text-h4 font-weight-bold">{{
                stats.disponibles
              }}</span>
              <span
                v-if="stats.pendientes_aprobacion"
                class="text-caption d-block"
              >
                + {{ stats.pendientes_aprobacion }} pendientes de calidad
              </span>
            </div>
            <VAvatar size="48" color="success" variant="flat">
              <VIcon
                icon="ri-checkbox-circle-line"
                size="26"
                class="text-white"
              />
            </VAvatar>
          </div>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" md="3">
        <VCard variant="tonal" color="warning" class="pa-4">
          <div class="d-flex align-center justify-space-between">
            <div>
              <span class="text-caption font-weight-bold text-uppercase d-block"
                >En Taller / Repuesto</span
              >
              <span class="text-h4 font-weight-bold">{{ stats.taller }}</span>
            </div>
            <VAvatar size="48" color="warning" variant="flat">
              <VIcon icon="ri-tools-line" size="26" class="text-white" />
            </VAvatar>
          </div>
        </VCard>
      </VCol>

      <VCol cols="12" sm="6" md="3">
        <VCard variant="tonal" color="error" class="pa-4">
          <div class="d-flex align-center justify-space-between">
            <div>
              <span class="text-caption font-weight-bold text-uppercase d-block"
                >Donante / Baja Técnica</span
              >
              <span class="text-h4 font-weight-bold">{{ stats.baja }}</span>
            </div>
            <VAvatar size="48" color="error" variant="flat">
              <VIcon icon="ri-close-circle-line" size="26" class="text-white" />
            </VAvatar>
          </div>
        </VCard>
      </VCol>
    </VRow>

    <!-- BARRA DE FILTROS AVANZADOS -->
    <VCard class="mb-4 pa-4">
      <VRow>
        <!-- Escaneo Rápido de Código de Barras / Serial -->
        <VCol cols="12" md="4">
          <VTextField
            v-model="search"
            label="Escanear Código de Barras / Serial"
            placeholder="Ingrese o pistolee el Serial..."
            density="compact"
            prepend-inner-icon="ri-barcode-line"
            clearable
            @keyup.enter="onBarcodeScan"
            @click:clear="
              search = '';
              currentPage = 1;
              fetchInventory();
            "
          >
            <template #append-inner>
              <VTooltip
                text="Pistolee el serial con la lectora o presione Enter"
              >
                <template #activator="{ props: tooltipProps }">
                  <VIcon
                    v-bind="tooltipProps"
                    icon="ri-qr-scan-2-line"
                    color="primary"
                    class="cursor-pointer"
                    @click="onBarcodeScan"
                  />
                </template>
              </VTooltip>
            </template>
          </VTextField>
        </VCol>

        <!-- Filtro Almacén / Sucursal -->
        <VCol cols="12" sm="6" md="2">
          <VSelect
            v-model="branchId"
            :items="list_branches"
            item-title="name"
            item-value="id"
            label="Almacén / Sucursal"
            density="compact"
            prepend-inner-icon="ri-building-line"
            clearable
          />
        </VCol>

        <!-- Filtro Categoría -->
        <VCol cols="12" sm="6" md="2">
          <VSelect
            v-model="categoryId"
            :items="list_categories"
            item-title="name"
            item-value="id"
            label="Categoría"
            density="compact"
            prepend-inner-icon="ri-apps-2-line"
            clearable
          />
        </VCol>

        <!-- Filtro Marca -->
        <VCol cols="12" sm="6" md="2">
          <VSelect
            v-model="brandId"
            :items="list_brands"
            item-title="name"
            item-value="id"
            label="Marca"
            density="compact"
            prepend-inner-icon="ri-price-tag-3-line"
            clearable
          />
        </VCol>

        <!-- Filtro Condición CAT -->
        <VCol cols="12" sm="6" md="2">
          <VSelect
            v-model="conditionGrade"
            :items="gradeOptions"
            label="Condición CAT"
            density="compact"
            prepend-inner-icon="ri-award-line"
            clearable
          />
        </VCol>

        <!-- Buscador por Modelo (Ficha Técnica) -->
        <VCol cols="12" sm="6" md="4">
          <VAutocomplete
            v-model="productId"
            :items="productOptions"
            item-title="label"
            item-value="id"
            label="Modelo / Ficha Técnica"
            placeholder="Buscar modelo (ej. Latitude 7420, Zbook...)"
            density="compact"
            prepend-inner-icon="ri-macbook-line"
            clearable
            :menu-props="{ maxHeight: 280 }"
          />
        </VCol>

        <!-- Filtro Estados -->
        <VCol cols="12" sm="6" md="4">
          <VSelect
            v-model="status"
            :items="statusOptions"
            label="Estado Operativo"
            density="compact"
            prepend-inner-icon="ri-palette-line"
            clearable
          />
        </VCol>

        <!-- Botón Limpiar Filtros -->
        <VCol
          cols="12"
          sm="12"
          md="4"
          class="d-flex align-center justify-end gap-2"
        >
          <VBtn
            variant="text"
            color="secondary"
            prepend-icon="ri-filter-off-line"
            @click="resetFilters"
          >
            Limpiar Filtros
          </VBtn>
        </VCol>
      </VRow>
    </VCard>

    <!-- TABLA DE INVENTARIO FÍSICO SERIALIZADO -->
    <VCard>
      <VDataTable
        :headers="headers"
        :items="list_units"
        :items-per-page="perPage"
        :loading="isLoading"
        loading-text="Cargando unidades de inventario físico..."
        no-data-text="No se encontraron unidades serializadas con los filtros seleccionados."
        class="text-no-wrap"
      >
        <!-- Columna Serial -->
        <template #item.serial="{ item }">
          <div class="d-flex align-center gap-1">
            <span
              class="font-weight-bold font-family-monospace text-primary cursor-pointer"
              @click="openDetail(item)"
            >
              {{ item.serial }}
            </span>
            <VBtn
              icon="ri-file-copy-line"
              size="x-small"
              variant="text"
              color="secondary"
              @click="copySerial(item.serial)"
            />
          </div>
          <div
            v-if="item.serial_tapa && item.serial_tapa !== item.serial"
            class="text-caption text-medium-emphasis"
          >
            Tapa: {{ item.serial_tapa }}
          </div>
        </template>

        <!-- Columna Equipo / Modelo -->
        <template #item.product="{ item }">
          <div class="d-flex align-center gap-2">
            <div>
              <span class="font-weight-bold d-block">{{
                item.product?.model_name || "Sin Modelo"
              }}</span>
              <span class="text-caption text-medium-emphasis">
                {{ item.product?.brand_name }} &bull;
                {{ item.product?.category_name }}
              </span>
            </div>
          </div>
        </template>

        <!-- Columna Hardware / Variante -->
        <template #item.variant="{ item }">
          <div
            v-if="
              item.variant &&
              (item.variant.cpu ||
                item.variant.ram_gb ||
                item.variant.storage_capacity ||
                item.variant.gpu)
            "
          >
            <span
              v-if="item.variant.cpu || item.variant.ram_gb"
              class="text-body-2 font-weight-medium d-block"
            >
              {{
                [
                  item.variant.cpu,
                  item.variant.ram_gb ? `${item.variant.ram_gb}GB` : null,
                ]
                  .filter(Boolean)
                  .join(" • ")
              }}
            </span>
            <span
              v-if="item.variant.storage_capacity || item.variant.gpu"
              class="text-caption text-medium-emphasis"
            >
              {{
                [
                  [item.variant.storage_capacity, item.variant.storage_type]
                    .filter(Boolean)
                    .join(" "),
                  item.variant.gpu,
                ]
                  .filter(Boolean)
                  .join(" • ")
              }}
            </span>
          </div>
          <span v-else class="text-caption text-medium-emphasis"
            >No aplica (chasis fijo)</span
          >
        </template>

        <!-- Columna Condición (CAT) -->
        <template #item.condition_grade="{ item }">
          <VChip
            :color="getGradeColor(item.condition_grade)"
            size="small"
            class="font-weight-bold"
          >
            CAT {{ item.condition_grade }}
          </VChip>
        </template>

        <!-- Columna Estado -->
        <template #item.status="{ item }">
          <VChip
            :color="getStatusInfo(item.status).color"
            size="small"
            variant="tonal"
            class="font-weight-medium"
          >
            {{ getStatusInfo(item.status).title }}
          </VChip>
        </template>

        <!-- Columna Garantía Dinámica -->
        <template #item.warranty="{ item }">
          <div v-if="item.warranty">
            <div class="d-flex align-center gap-1">
              <VIcon icon="ri-shield-check-fill" size="14" color="success" />
              <span class="text-body-2 font-weight-bold text-success"
                >{{ item.warranty.hardware_months }}m Hard</span
              >
            </div>
            <div
              class="text-caption"
              :class="
                item.warranty.battery_months > 0
                  ? 'text-primary'
                  : 'text-medium-emphasis'
              "
            >
              <VIcon icon="ri-battery-charge-line" size="12" class="me-1" />
              {{
                item.warranty.battery_label ||
                (item.warranty.battery_months
                  ? item.warranty.battery_months + "m Bat"
                  : "Sin Bat")
              }}
            </div>
          </div>
          <span v-else class="text-caption text-secondary">N/A</span>
        </template>

        <!-- Columna Precio Vigente -->
        <template #item.price="{ item }">
          <div class="text-end">
            <span class="font-weight-bold text-body-1 text-primary">
              <template v-if="item.price">
                {{
                  (item.currency_symbol ||
                    (item.branch?.currency === "PEN" ? "S/" : "Bs.")) === "S/"
                    ? "S/ " + Number(item.price).toLocaleString("es-PE")
                    : Number(item.price).toLocaleString("es-BO") + " Bs."
                }}
              </template>
              <template v-else> Por Asignar </template>
            </span>
            <div v-if="item.price_override">
              <VChip size="x-small" color="warning" variant="tonal"
                >Precio Especial</VChip
              >
            </div>
          </div>
        </template>

        <!-- Columna Almacén / Sucursal -->
        <template #item.branch="{ item }">
          <VChip
            size="small"
            variant="outlined"
            :color="item.branch?.currency === 'PEN' ? 'info' : 'primary'"
          >
            {{ item.branch?.code || "DEP-C" }}
            <span
              v-if="item.branch?.currency === 'PEN'"
              class="ms-1 text-caption"
              >(S/)</span
            >
          </VChip>
        </template>

        <!-- Columna Acciones -->
        <template #item.action="{ item }">
          <VTooltip text="Ver Ficha y Diagnóstico de Unidad">
            <template #activator="{ props: tooltipProps }">
              <VBtn
                v-bind="tooltipProps"
                icon="ri-eye-line"
                size="small"
                variant="text"
                color="primary"
                @click="openDetail(item)"
              />
            </template>
          </VTooltip>
        </template>
        <!-- Ocultar footer interno de Vuetify 3 para usar solo nuestro paginador del servidor -->
        <template #bottom />
      </VDataTable>

      <!-- PAGINACIÓN -->
      <VDivider />
      <div class="d-flex flex-wrap align-center justify-center justify-sm-space-between gap-2 px-4 py-3">
        <span class="text-caption text-medium-emphasis">
          Total: {{ totalRecords }} unidades serializadas registradas
        </span>

        <VPagination
          v-model="currentPage"
          :length="Math.ceil(totalRecords / perPage) || 1"
          :total-visible="$vuetify.display.xs ? 3 : 5"
          density="compact"
          @update:model-value="fetchInventory"
        />
      </div>
    </VCard>

    <!-- DIÁLOGO DE INSPECCIÓN TÉCNICA -->
    <UnitDetailDialog
      v-model:is-dialog-visible="isDetailDialogVisible"
      :unit="selectedUnit"
      @unit-updated="handleUnitUpdated"
    />

    <!-- DIÁLOGO DE CARGA DE INVENTARIO INICIAL (EXCEL GENERAL 02) -->
    <InitialInventoryImportDialog
      v-model:is-dialog-visible="isInitialImportDialogVisible"
      :branches="list_branches"
      @imported="handleUnitUpdated"
    />
  </div>
</template>
