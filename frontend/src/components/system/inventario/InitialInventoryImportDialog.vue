<script setup>
const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  branches: {
    type: Array,
    default: () => [],
  },
});

const emit = defineEmits(["update:isDialogVisible", "imported"]);

const toast = useMaterializeToast();

// Estado general
const currentStep = ref(1); // 1: Subir Excel General, 2: Staging
const activeTab = ref("models"); // models, locations, warnings
const selectedFile = ref(null);
const isAnalyzing = ref(false);
const isAuditingExcel = ref(false);
const isCommitting = ref(false);

// Datos staging
const stagingToken = ref(null);
const summary = ref(null);
const branchMappings = ref([]);
const modelGroups = ref([]);
const variantGroups = ref([]);
const sampleWarnings = ref([]);

// Opciones de migración
const generateInternalSerials = ref(true);
const syncVariantPrices = ref(true);

// Filtros pestaña modelos
const modelSearch = ref("");
const modelFilter = ref("ALL"); // ALL, UNMATCHED, MATCHED

// Filtros pestaña variantes
const variantSearch = ref("");
const variantFilter = ref("ALL"); // ALL, DUPLICATES, DISPERSION
const storageTypeOptions = ["SSD NVMe", "SSD SATA", "HDD", "eMMC"];

// Catálogo completo de fichas técnicas (precargado al abrir Staging)
const remoteProducts = ref([]);
const isSearchingProducts = ref(false);

const availableProducts = computed(() => {
  const map = new Map();
  (remoteProducts.value || []).forEach((p) => {
    const brandName = p.brand?.name || "";
    map.set(p.id, {
      id: p.id,
      model_name: p.model_name,
      label: brandName ? `${brandName} — ${p.model_name}` : p.model_name,
    });
  });
  (modelGroups.value || []).forEach((g) => {
    if (g.product_id && !map.has(g.product_id)) {
      const name = g.matched_product_name || g.model_raw;
      map.set(g.product_id, {
        id: g.product_id,
        model_name: name,
        label: name,
      });
    }
  });
  return Array.from(map.values()).sort((a, b) =>
    a.label.localeCompare(b.label),
  );
});

const fetchProducts = async () => {
  try {
    isSearchingProducts.value = true;
    const first = await $api("/products?per_page=100&page=1", {
      method: "GET",
    });
    const paginator = first?.data;
    const all = Array.isArray(paginator?.data)
      ? [...paginator.data]
      : Array.isArray(paginator)
        ? [...paginator]
        : [];
    const lastPage = Number(paginator?.last_page || 1);

    if (lastPage > 1) {
      const rest = await Promise.all(
        Array.from({ length: lastPage - 1 }, (_, i) =>
          $api(`/products?per_page=100&page=${i + 2}`, { method: "GET" }),
        ),
      );
      rest.forEach((r) => {
        const pageItems = r?.data?.data;
        if (Array.isArray(pageItems)) all.push(...pageItems);
      });
    }

    remoteProducts.value = all;
  } catch (error) {
    console.error("Error cargando fichas técnicas:", error);
  } finally {
    isSearchingProducts.value = false;
  }
};

const onFileSelected = (val) => {
  if (!val) {
    selectedFile.value = null;
    return;
  }
  if (val instanceof File) {
    selectedFile.value = val;
  } else if (Array.isArray(val) && val.length > 0) {
    selectedFile.value = val[0];
  } else if (val?.target?.files?.length > 0) {
    selectedFile.value = val.target.files[0];
  } else {
    selectedFile.value = null;
  }
};

const downloadAuditExcel = async () => {
  if (!selectedFile.value) {
    toast.showWarning(
      "Selecciona primero el archivo Excel General (.xlsx)",
      "Validación",
    );
    return;
  }

  isAuditingExcel.value = true;
  const formData = new FormData();
  formData.append("excel_file", selectedFile.value);

  try {
    const blob = await $api("/inventory-units/audit-initial-excel", {
      method: "POST",
      body: formData,
      responseType: "blob",
    });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = `auditoria_stock_inicial_${new Date().toISOString().slice(0, 10)}.xlsx`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
    toast.showSuccess(
      "Excel de auditoría (Filas + Variantes + Plantilla limpia) descargado",
      "Auditoría Lista",
    );
  } catch (error) {
    console.error("Error generando auditoría de stock:", error);
    toast.showError(
      error?._data?.message || "No se pudo generar el Excel de auditoría",
      "Error",
    );
  } finally {
    isAuditingExcel.value = false;
  }
};

const analyzeExcel = async () => {
  if (!selectedFile.value) {
    toast.showWarning(
      "Selecciona el archivo 02 EXCEL GENERAL (.xlsx)",
      "Validación",
    );
    return;
  }

  isAnalyzing.value = true;
  const formData = new FormData();
  formData.append("excel_file", selectedFile.value);

  try {
    const res = await $api("/inventory-units/import-initial-preview", {
      method: "POST",
      body: formData,
    });

    if (res?.data) {
      stagingToken.value = res.data.staging_token;
      summary.value = res.data.summary;
      branchMappings.value = res.data.branch_mappings || [];
      modelGroups.value = res.data.model_groups || [];
      variantGroups.value = (res.data.variant_groups || []).map((v) => ({
        ...v,
        _orig_cpu: v.cpu,
        _orig_ram_gb: v.ram_gb,
        _orig_storage_capacity: v.storage_capacity,
        _orig_storage_type: v.storage_type,
        _orig_gpu: v.gpu,
      }));
      sampleWarnings.value = res.data.sample_warnings || [];
      await fetchProducts("");
      currentStep.value = 2;
      activeTab.value = "models";
      toast.showSuccess(
        `Excel General analizado: ${summary.value.total_rows} equipos en ${Object.keys(summary.value.by_sheet || {}).length} pestañas`,
        "Staging Listo",
      );
    }
  } catch (error) {
    console.error("Error analizando Excel General:", error);
    toast.showError(
      error?._data?.message || "Error al analizar el Excel General",
      "Error",
    );
  } finally {
    isAnalyzing.value = false;
  }
};

const filteredGroups = computed(() => {
  let list = modelGroups.value;
  if (modelFilter.value === "UNMATCHED") {
    list = list.filter((g) => !g.product_id);
  } else if (modelFilter.value === "MATCHED") {
    list = list.filter((g) => Boolean(g.product_id));
  }
  if (modelSearch.value.trim()) {
    const q = modelSearch.value.trim().toLowerCase();
    list = list.filter(
      (g) =>
        g.model_raw?.toLowerCase().includes(q) ||
        g.brand_raw?.toLowerCase().includes(q) ||
        g.matched_product_name?.toLowerCase().includes(q),
    );
  }
  return list;
});

const filteredVariants = computed(() => {
  let list = variantGroups.value;
  if (variantFilter.value === "DUPLICATES") {
    list = list.filter((v) => v.possible_duplicate);
  } else if (variantFilter.value === "DISPERSION") {
    list = list.filter((v) => v.has_price_dispersion);
  }
  if (variantSearch.value.trim()) {
    const q = variantSearch.value.trim().toLowerCase();
    list = list.filter(
      (v) =>
        v.model_raw?.toLowerCase().includes(q) ||
        v.matched_product_name?.toLowerCase().includes(q) ||
        v.cpu?.toLowerCase().includes(q) ||
        v.gpu?.toLowerCase().includes(q),
    );
  }
  return list;
});

const possibleDupVariantsCount = computed(() => {
  return variantGroups.value.filter((v) => v.possible_duplicate).length;
});

const isVariantEdited = (v) => {
  return (
    v.cpu !== v._orig_cpu ||
    Number(v.ram_gb || 0) !== Number(v._orig_ram_gb || 0) ||
    v.storage_capacity !== v._orig_storage_capacity ||
    v.storage_type !== v._orig_storage_type ||
    v.gpu !== v._orig_gpu
  );
};

const unmatchedToImport = computed(() => {
  return modelGroups.value.filter(
    (g) => g.action === "IMPORT" && !g.product_id,
  );
});

const totalUnitsToImport = computed(() => {
  return modelGroups.value
    .filter((g) => g.action === "IMPORT" && Boolean(g.product_id))
    .reduce((acc, g) => {
      const base = Number(g.ready_units || 0);
      const missing = generateInternalSerials.value
        ? Number(g.missing_serial_units || 0)
        : 0;
      return acc + base + missing;
    }, 0);
});

const skipAllUnmatched = () => {
  modelGroups.value.forEach((g) => {
    if (!g.product_id) g.action = "SKIP";
  });
  toast.showInfo(
    'Los modelos sin Ficha Técnica fueron marcados como "Omitir"',
    "Staging",
  );
};

const statusMeta = (st) => {
  switch (st) {
    case "DISPONIBLE":
      return { label: "Disponible (Blanco)", color: "success" };
    case "DISPONIBLE_CON_DETALLE":
      return { label: "Con Detalle (Amarillo)", color: "warning" };
    case "EN_ESPERA_REPUESTO":
      return { label: "Espera Repuesto (Verde)", color: "teal" };
    case "EN_TESTEO":
      return { label: "En Testeo (Naranja)", color: "deep-orange" };
    case "PARA_REPUESTO":
      return { label: "Para Repuesto (Rosado)", color: "pink" };
    case "USADO_POR_GARANTIA":
      return { label: "Usado por Garantía (Lila)", color: "info" };
    case "SIN_SOLUCION":
      return { label: "Baja / Sin Solución (Rojo)", color: "error" };
    case "EN_TRANSITO":
      return { label: "En Tránsito", color: "purple" };
    case "USO_INTERNO":
      return { label: "Uso Interno", color: "blue-grey" };
    default:
      return { label: st, color: "secondary" };
  }
};

const commitImport = async () => {
  if (unmatchedToImport.value.length > 0) {
    toast.showWarning(
      `Tienes ${unmatchedToImport.value.length} modelo(s) sin Ficha Técnica. Asócialos o usa "Omitir sin ficha".`,
      "Validación",
    );
    return;
  }

  if (totalUnitsToImport.value === 0) {
    toast.showWarning(
      "No hay equipos seleccionados para importar",
      "Validación",
    );
    return;
  }

  isCommitting.value = true;
  try {
    const branchOverrides = {};
    branchMappings.value.forEach((m) => {
      if (m.branch_id) branchOverrides[m.location_key] = m.branch_id;
    });

    const variantOverrides = {};
    variantGroups.value.forEach((v) => {
      if (v.requires_specs && isVariantEdited(v)) {
        variantOverrides[v.variant_key] = {
          cpu: v.cpu || null,
          ram_gb: v.ram_gb ? Number(v.ram_gb) : null,
          storage_capacity: v.storage_capacity || null,
          storage_type: v.storage_type || null,
          gpu: v.gpu || null,
        };
      }
    });

    const payload = {
      staging_token: stagingToken.value,
      generate_internal_serials: generateInternalSerials.value,
      sync_variant_prices: syncVariantPrices.value,
      branch_overrides: branchOverrides,
      variant_overrides: variantOverrides,
      groups: modelGroups.value.map((g) => ({
        group_key: g.group_key,
        action: g.action,
        product_id: g.product_id,
      })),
    };

    const res = await $api("/inventory-units/import-initial-commit", {
      method: "POST",
      body: payload,
    });

    toast.showSuccess(
      res?.message || "Inventario inicial cargado correctamente",
      "Migración Completada",
    );
    emit("imported", res?.data);
    closeDialog();
  } catch (error) {
    console.error("Error confirmando carga inicial:", error);
    toast.showError(
      error?._data?.message || "Error al cargar el inventario inicial",
      "Error",
    );
  } finally {
    isCommitting.value = false;
  }
};

const resetAll = () => {
  currentStep.value = 1;
  activeTab.value = "models";
  selectedFile.value = null;
  stagingToken.value = null;
  summary.value = null;
  branchMappings.value = [];
  modelGroups.value = [];
  variantGroups.value = [];
  sampleWarnings.value = [];
  modelSearch.value = "";
  modelFilter.value = "ALL";
  variantSearch.value = "";
  variantFilter.value = "ALL";
};

const closeDialog = () => {
  resetAll();
  emit("update:isDialogVisible", false);
};
</script>

<template>
  <VDialog
    :model-value="isDialogVisible"
    :width="
      $vuetify.display.smAndDown ? '96vw' : currentStep === 1 ? 680 : '88vw'
    "
    persistent
    @update:model-value="
      (val) => {
        if (!val) closeDialog();
      }
    "
  >
    <VCard class="pa-sm-8 pa-4">
      <DialogCloseBtn variant="text" size="default" @click="closeDialog" />

      <!-- PASO 1: SUBIR EXCEL GENERAL (02) -->
      <template v-if="currentStep === 1">
        <div class="text-center mb-6 pt-2">
          <VAvatar size="64" color="success" variant="tonal" class="mb-3">
            <VIcon icon="ri-database-2-line" size="34" />
          </VAvatar>
          <h4 class="text-h4 font-weight-bold mb-2">
            Carga de Inventario Inicial (Excel General)
          </h4>
          <p class="text-body-2 text-medium-emphasis mb-0">
            Sube el archivo maestro <strong>02 EXCEL GENERAL</strong>. El
            sistema leerá las pestañas de inventario activo (<code
              >I.G., LP T1, LP T2, CBBA, SCZ, ALMACEN SCZ, PERU</code
            >), interpretará los <strong>colores de estados</strong>, creará
            variantes de hardware + precios por CAT separados por moneda (<code
              >Bs.</code
            >
            / <code>S/</code>) y ubicará cada serial en su almacén o sucursal
            real.
          </p>
        </div>

        <VAlert type="info" variant="tonal" density="compact" class="mb-4">
          <strong>Requisito previo:</strong> Asegúrate de haber importado
          primero las <strong>Fichas Técnicas</strong> del mismo Excel en el
          módulo de Catálogo para que el sistema asocie automáticamente cada
          modelo.
        </VAlert>

        <VCard variant="outlined" class="pa-6 border-dashed mb-6">
          <VFileInput
            label="Seleccionar 02 EXCEL GENERAL (.xlsx / .xls)"
            accept=".xlsx,.xls"
            prepend-icon=""
            prepend-inner-icon="ri-upload-cloud-2-line"
            density="comfortable"
            show-size
            @update:model-value="onFileSelected"
          />
          <div class="text-caption text-medium-emphasis mt-2">
            Conserva los colores XML de las celdas de detalles, limpia sufijos
            <code>/G</code> y <code>/T</code> en <code>serial_alias</code> y
            omite seriales ya cargados.
          </div>
        </VCard>

        <div class="d-flex flex-wrap justify-end gap-3">
          <VBtn variant="outlined" color="secondary" @click="closeDialog">
            Cancelar
          </VBtn>
          <VBtn
            color="warning"
            variant="tonal"
            :disabled="!selectedFile"
            :loading="isAuditingExcel"
            @click="downloadAuditExcel"
          >
            <VIcon start icon="ri-file-search-line" />
            Descargar Auditoría Excel
          </VBtn>
          <VBtn
            color="success"
            :disabled="!selectedFile"
            :loading="isAnalyzing"
            @click="analyzeExcel"
          >
            <VIcon start icon="ri-search-eye-line" />
            Analizar Excel General
          </VBtn>
        </div>
      </template>

      <!-- PASO 2: MESA DE STAGING DE INVENTARIO INICIAL -->
      <template v-else>
        <div
          class="d-flex flex-wrap align-center justify-space-between gap-3 mb-4 pe-10"
        >
          <div>
            <h4 class="text-h5 font-weight-bold d-flex align-center gap-2 mb-1">
              <VIcon icon="ri-dashboard-3-line" color="success" />
              Mesa de Staging &bull; Carga Inicial de Stock
            </h4>
            <p class="text-body-2 text-medium-emphasis mb-0">
              Archivo: <strong>{{ summary?.file_name }}</strong> &bull; Revisa
              las fichas técnicas, sucursales y colores detectados antes de
              escribir en la base de datos.
            </p>
          </div>
          <VBtn
            variant="outlined"
            color="secondary"
            size="small"
            @click="resetAll"
          >
            <VIcon start icon="ri-arrow-left-line" />
            Subir otro archivo
          </VBtn>
        </div>

        <!-- KPIs de lectura -->
        <VRow class="mb-3">
          <VCol cols="6" sm="2">
            <VCard variant="tonal" color="primary" class="pa-3 text-center">
              <div class="text-caption">Filas Leídas</div>
              <div class="text-h6 font-weight-bold">
                {{ summary?.total_rows || 0 }}
              </div>
            </VCard>
          </VCol>
          <VCol cols="6" sm="2">
            <VCard variant="tonal" color="success" class="pa-3 text-center">
              <div class="text-caption">Seriales Nuevos</div>
              <div class="text-h6 font-weight-bold">
                {{ summary?.total_new_serials || 0 }}
              </div>
            </VCard>
          </VCol>
          <VCol cols="6" sm="2">
            <VCard variant="tonal" color="info" class="pa-3 text-center">
              <div class="text-caption">Modelos</div>
              <div class="text-h6 font-weight-bold">
                {{ summary?.total_model_groups || 0 }}
              </div>
            </VCard>
          </VCol>
          <VCol cols="6" sm="2">
            <VCard variant="tonal" color="warning" class="pa-3 text-center">
              <div class="text-caption">Sin Ficha</div>
              <div class="text-h6 font-weight-bold">
                {{ unmatchedToImport.length }}
              </div>
            </VCard>
          </VCol>
          <VCol cols="6" sm="2">
            <VCard variant="tonal" color="secondary" class="pa-3 text-center">
              <div class="text-caption">Alias (/G, /T)</div>
              <div class="text-h6 font-weight-bold">
                {{ summary?.total_slash_aliases || 0 }}
              </div>
            </VCard>
          </VCol>
          <VCol cols="6" sm="2">
            <VCard variant="tonal" color="error" class="pa-3 text-center">
              <div class="text-caption">Dup. / Sin S/N</div>
              <div class="text-h6 font-weight-bold">
                {{
                  (summary?.total_duplicate_serials || 0) +
                  (summary?.total_missing_serials || 0)
                }}
              </div>
            </VCard>
          </VCol>
        </VRow>

        <!-- Alerta de hojas omitidas automáticamente -->
        <VAlert
          v-if="summary?.skipped_sheets?.length"
          type="info"
          variant="tonal"
          density="compact"
          class="mb-3"
        >
          <div class="text-body-2">
            <strong
              >{{ (summary.included_sheets || []).length }} hojas de inventario
              leídas</strong
            >
            ({{ (summary.included_sheets || []).join(", ") }}) ·
            <strong
              >{{ summary.skipped_sheets.length }} hojas no-inventario omitidas
              automáticamente:</strong
            >
            {{ summary.skipped_sheets.map((s) => s.name).join(", ") }}
          </div>
        </VAlert>

        <!-- Opciones rápidas -->
        <div
          class="d-flex flex-wrap align-center gap-6 mb-3 px-2 py-1 border rounded"
        >
          <VSwitch
            v-model="generateInternalSerials"
            label="Autogenerar código interno (INT-...) para filas sin serial"
            color="primary"
            density="compact"
            hide-details
          />
          <VSwitch
            v-model="syncVariantPrices"
            label="Sincronizar precios del Excel en la matriz de Tarifario (Variante × CAT)"
            color="success"
            density="compact"
            hide-details
          />
        </div>

        <!-- Tabs de revisión -->
        <VTabs v-model="activeTab" color="primary" class="mb-3">
          <VTab value="models">
            <VIcon start icon="ri-computer-line" />
            Modelos y Fichas ({{ modelGroups.length }})
          </VTab>
          <VTab value="variants">
            <VIcon start icon="ri-cpu-line" />
            Variantes por Modelo ({{ variantGroups.length }})
            <VChip
              v-if="possibleDupVariantsCount > 0"
              size="x-small"
              color="warning"
              class="ms-1"
            >
              {{ possibleDupVariantsCount }}
            </VChip>
          </VTab>
          <VTab value="locations">
            <VIcon start icon="ri-map-pin-line" />
            Sucursales y Estados ({{ branchMappings.length }})
          </VTab>
          <VTab value="warnings">
            <VIcon start icon="ri-alert-line" />
            Alertas / Seriales ({{ sampleWarnings.length }})
          </VTab>
        </VTabs>

        <VWindow v-model="activeTab" class="mb-4">
          <!-- TAB 1: MODELOS Y FICHAS -->
          <VWindowItem value="models">
            <VRow class="mb-2" align="center">
              <VCol cols="12" md="5">
                <VTextField
                  v-model="modelSearch"
                  placeholder="Filtrar modelo o marca..."
                  density="compact"
                  prepend-inner-icon="ri-search-line"
                  clearable
                  hide-details
                />
              </VCol>
              <VCol
                cols="12"
                md="7"
                class="d-flex justify-md-end align-center flex-wrap gap-2"
              >
                <VBtnToggle
                  v-model="modelFilter"
                  mandatory
                  density="compact"
                  variant="outlined"
                  color="primary"
                  divided
                  class="staging-filters-toggle"
                >
                  <VBtn value="ALL" size="small" class="px-3 text-no-wrap"
                    >Todos</VBtn
                  >
                  <VBtn
                    value="UNMATCHED"
                    size="small"
                    color="warning"
                    class="px-3 text-no-wrap"
                  >
                    Sin Ficha ({{
                      modelGroups.filter((g) => !g.product_id).length
                    }})
                  </VBtn>
                  <VBtn
                    value="MATCHED"
                    size="small"
                    color="success"
                    class="px-3 text-no-wrap"
                    >Asociados</VBtn
                  >
                </VBtnToggle>

                <VBtn
                  v-if="unmatchedToImport.length > 0"
                  size="small"
                  color="warning"
                  variant="tonal"
                  @click="skipAllUnmatched"
                >
                  Omitir sin ficha ({{ unmatchedToImport.length }})
                </VBtn>
              </VCol>
            </VRow>

            <VCard variant="outlined">
              <VTable
                density="compact"
                height="330px"
                fixed-header
                class="text-no-wrap"
              >
                <thead>
                  <tr>
                    <th style="width: 115px">ESTADO</th>
                    <th style="width: 240px">MODELO EN EXCEL</th>
                    <th style="min-width: 280px">FICHA TÉCNICA DEL ERP *</th>
                    <th class="text-center" style="width: 110px">UNIDADES</th>
                    <th class="text-center" style="min-width: 165px">ACCIÓN</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="group in filteredGroups" :key="group.group_key">
                    <td>
                      <VChip
                        v-if="group.product_id"
                        size="x-small"
                        color="success"
                        variant="tonal"
                      >
                        Asociado
                      </VChip>
                      <VChip
                        v-else
                        size="x-small"
                        color="warning"
                        variant="flat"
                      >
                        Sin ficha
                      </VChip>
                    </td>
                    <td>
                      <div class="font-weight-bold text-body-2">
                        {{ group.model_raw }}
                      </div>
                      <div class="text-caption text-medium-emphasis">
                        {{ group.brand_raw || "Sin marca" }}
                        {{ group.type_raw ? `• ${group.type_raw}` : "" }}
                      </div>
                    </td>
                    <td class="py-1">
                      <VAutocomplete
                        v-model="group.product_id"
                        :items="availableProducts"
                        :loading="isSearchingProducts"
                        item-title="label"
                        item-value="id"
                        placeholder="Buscar Ficha Técnica..."
                        density="compact"
                        variant="outlined"
                        hide-details
                        clearable
                        :menu-props="{ maxHeight: 280 }"
                      />
                    </td>
                    <td class="text-center">
                      <span class="font-weight-bold">{{
                        group.ready_units
                      }}</span>
                      <span
                        v-if="group.missing_serial_units > 0"
                        class="text-caption text-warning d-block"
                      >
                        +{{ group.missing_serial_units }} s/n
                      </span>
                      <span
                        v-if="group.duplicate_units > 0"
                        class="text-caption text-error d-block"
                      >
                        {{ group.duplicate_units }} dup.
                      </span>
                    </td>
                    <td class="text-center">
                      <VBtnToggle
                        v-model="group.action"
                        mandatory
                        density="compact"
                        variant="outlined"
                        class="staging-action-toggle"
                      >
                        <VBtn
                          value="IMPORT"
                          size="x-small"
                          color="success"
                          class="px-2"
                          >Importar</VBtn
                        >
                        <VBtn
                          value="SKIP"
                          size="x-small"
                          color="secondary"
                          class="px-2"
                          >Omitir</VBtn
                        >
                      </VBtnToggle>
                    </td>
                  </tr>
                </tbody>
              </VTable>
            </VCard>
          </VWindowItem>

          <!-- TAB 2: VARIANTES POR MODELO Y TARIFARIO (NIVEL 2) -->
          <VWindowItem value="variants">
            <VRow class="mb-2" align="center">
              <VCol cols="12" md="5">
                <VTextField
                  v-model="variantSearch"
                  placeholder="Filtrar por modelo, CPU o GPU..."
                  density="compact"
                  prepend-inner-icon="ri-search-line"
                  clearable
                  hide-details
                />
              </VCol>
              <VCol
                cols="12"
                md="7"
                class="d-flex justify-md-end align-center flex-wrap gap-2"
              >
                <VBtnToggle
                  v-model="variantFilter"
                  mandatory
                  density="compact"
                  variant="outlined"
                  color="primary"
                  divided
                  class="staging-filters-toggle"
                >
                  <VBtn value="ALL" size="small" class="px-3 text-no-wrap"
                    >Todas ({{ variantGroups.length }})</VBtn
                  >
                  <VBtn
                    value="DUPLICATES"
                    size="small"
                    color="warning"
                    class="px-3 text-no-wrap"
                  >
                    Posibles Duplicadas ({{ possibleDupVariantsCount }})
                  </VBtn>
                  <VBtn
                    value="DISPERSION"
                    size="small"
                    color="info"
                    class="px-3 text-no-wrap"
                  >
                    Precios Dispersos
                  </VBtn>
                </VBtnToggle>
              </VCol>
            </VRow>

            <VAlert
              type="info"
              variant="tonal"
              density="compact"
              class="mb-2 text-caption"
            >
              Estas son las <strong>Variantes Técnicas (Nivel 2)</strong> que se
              crearán automáticamente por modelo. Si dos filas tienen el mismo
              hardware escrito diferente (ej. <code>I5 8VA</code> vs
              <code>CORE I5 8VA</code>), edítalas para que coincidan y el
              sistema las <strong>fusionará en 1 sola variante</strong> al
              confirmar.
            </VAlert>

            <VCard variant="outlined">
              <VTable
                density="compact"
                height="310px"
                fixed-header
                class="text-no-wrap"
              >
                <thead>
                  <tr>
                    <th style="min-width: 210px">MODELO / FICHA</th>
                    <th style="min-width: 150px">CPU</th>
                    <th style="width: 85px">RAM (GB)</th>
                    <th style="width: 105px">CAPACIDAD</th>
                    <th style="width: 130px">TIPO DISCO</th>
                    <th style="min-width: 125px">GPU</th>
                    <th class="text-center" style="width: 70px">UDS.</th>
                    <th style="min-width: 170px">TARIFARIO MODA (CAT)</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="v in filteredVariants" :key="v.variant_key">
                    <td class="py-1">
                      <div class="font-weight-bold text-body-2">
                        {{ v.matched_product_name || v.model_raw }}
                      </div>
                      <div class="d-flex gap-1 mt-1">
                        <VChip
                          size="x-small"
                          :color="v.currency === 'PEN' ? 'info' : 'primary'"
                          variant="tonal"
                        >
                          {{
                            v.currency === "PEN" ? "Perú (S/)" : "Bolivia (Bs.)"
                          }}
                        </VChip>
                        <VChip
                          v-if="v.possible_duplicate"
                          size="x-small"
                          color="warning"
                          variant="flat"
                        >
                          Posible duplicada
                        </VChip>
                        <VChip
                          v-if="isVariantEdited(v)"
                          size="x-small"
                          color="primary"
                          variant="tonal"
                        >
                          Editada
                        </VChip>
                        <VChip
                          v-if="!v.requires_specs"
                          size="x-small"
                          color="secondary"
                          variant="tonal"
                        >
                          Configuración única
                        </VChip>
                      </div>
                    </td>

                    <template v-if="v.requires_specs">
                      <td class="py-1">
                        <VTextField
                          v-model="v.cpu"
                          density="compact"
                          variant="outlined"
                          hide-details
                          placeholder="Sin CPU"
                        />
                      </td>
                      <td class="py-1">
                        <VTextField
                          v-model.number="v.ram_gb"
                          type="number"
                          density="compact"
                          variant="outlined"
                          hide-details
                          placeholder="-"
                        />
                      </td>
                      <td class="py-1">
                        <VTextField
                          v-model="v.storage_capacity"
                          density="compact"
                          variant="outlined"
                          hide-details
                          placeholder="256GB"
                        />
                      </td>
                      <td class="py-1">
                        <VSelect
                          v-model="v.storage_type"
                          :items="storageTypeOptions"
                          density="compact"
                          variant="outlined"
                          hide-details
                          clearable
                          placeholder="-"
                        />
                      </td>
                      <td class="py-1">
                        <VTextField
                          v-model="v.gpu"
                          density="compact"
                          variant="outlined"
                          hide-details
                          placeholder="Integrada"
                        />
                      </td>
                    </template>
                    <td
                      v-else
                      colspan="5"
                      class="text-caption text-medium-emphasis"
                    >
                      Categoría sin especificaciones de hardware (ej. Monitor) —
                      se crea 1 variante estándar.
                    </td>

                    <td class="text-center font-weight-bold">
                      {{ v.units_count }}
                    </td>
                    <td class="text-caption">
                      <div class="d-flex flex-wrap gap-1">
                        <template v-for="g in ['A', 'B', 'C', 'D']" :key="g">
                          <VChip
                            v-if="v.prices_by_grade?.[g]"
                            size="x-small"
                            :color="
                              v.prices_by_grade[g].unique_count > 1
                                ? 'warning'
                                : 'success'
                            "
                            variant="tonal"
                            :title="
                              v.prices_by_grade[g].unique_count > 1
                                ? 'Hay precios distintos en el Excel; se usará la moda en el tarifario y las excepciones en price_override'
                                : 'Precio uniforme en el Excel'
                            "
                          >
                            {{ g }}: {{ v.currency_symbol === "S/" ? "S/ " : ""
                            }}{{ v.prices_by_grade[g].modal
                            }}{{ v.currency_symbol !== "S/" ? " Bs." : "" }}
                            <span v-if="v.prices_by_grade[g].unique_count > 1"
                              >*</span
                            >
                          </VChip>
                        </template>
                      </div>
                    </td>
                  </tr>
                  <tr v-if="filteredVariants.length === 0">
                    <td
                      colspan="8"
                      class="text-center py-6 text-medium-emphasis"
                    >
                      No se encontraron variantes con los filtros aplicados.
                    </td>
                  </tr>
                </tbody>
              </VTable>
            </VCard>
          </VWindowItem>

          <!-- TAB 3: UBICACIONES Y ESTADOS POR COLOR -->
          <VWindowItem value="locations">
            <VRow>
              <VCol cols="12" md="7">
                <VCard variant="outlined">
                  <VCardTitle class="text-subtitle-2 pa-3">
                    Mapeo de Pestañas / Ubicaciones a Sucursales del ERP
                  </VCardTitle>
                  <VTable density="compact" height="300px" fixed-header>
                    <thead>
                      <tr>
                        <th>UBICACIÓN EN EXCEL</th>
                        <th class="text-center">EQUIPOS</th>
                        <th>ALMACÉN / TIENDA DESTINO</th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="loc in branchMappings" :key="loc.location_key">
                        <td class="font-weight-bold">{{ loc.location_key }}</td>
                        <td class="text-center">{{ loc.count }}</td>
                        <td class="py-1">
                          <VSelect
                            v-model="loc.branch_id"
                            :items="branches"
                            item-title="name"
                            item-value="id"
                            density="compact"
                            variant="outlined"
                            hide-details
                          />
                        </td>
                      </tr>
                    </tbody>
                  </VTable>
                </VCard>
              </VCol>

              <VCol cols="12" md="5">
                <VCard variant="outlined" class="pa-3">
                  <div class="text-subtitle-2 font-weight-bold mb-2">
                    Estados Detectados (Colores + Columna A)
                  </div>
                  <div class="d-flex flex-column gap-2">
                    <div
                      v-for="(cnt, st) in summary?.by_status || {}"
                      :key="st"
                      class="d-flex align-center justify-space-between"
                    >
                      <VChip
                        size="small"
                        :color="statusMeta(st).color"
                        variant="tonal"
                      >
                        {{ statusMeta(st).label }}
                      </VChip>
                      <span class="font-weight-bold text-body-2"
                        >{{ cnt }} uds.</span
                      >
                    </div>
                  </div>
                </VCard>
              </VCol>
            </VRow>
          </VWindowItem>

          <!-- TAB 3: ALERTAS DE SERIALES -->
          <VWindowItem value="warnings">
            <VCard variant="outlined">
              <VTable density="compact" height="330px" fixed-header>
                <thead>
                  <tr>
                    <th>TIPO</th>
                    <th>HOJA / FILA</th>
                    <th>MODELO</th>
                    <th>SERIAL</th>
                    <th>DETALLE</th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(w, idx) in sampleWarnings" :key="idx">
                    <td>
                      <VChip
                        size="x-small"
                        :color="w.type === 'DUPLICATE' ? 'error' : 'warning'"
                        variant="tonal"
                      >
                        {{
                          w.type === "DUPLICATE" ? "Duplicado" : "Sin Serial"
                        }}
                      </VChip>
                    </td>
                    <td class="text-caption">{{ w.sheet }} #{{ w.row }}</td>
                    <td class="text-caption font-weight-medium">
                      {{ w.model }}
                    </td>
                    <td class="text-caption font-family-monospace">
                      {{ w.serial }}
                    </td>
                    <td class="text-caption text-medium-emphasis">
                      {{ w.message }}
                    </td>
                  </tr>
                  <tr v-if="sampleWarnings.length === 0">
                    <td
                      colspan="5"
                      class="text-center py-6 text-medium-emphasis"
                    >
                      No se detectaron duplicados ni filas sin serial.
                    </td>
                  </tr>
                </tbody>
              </VTable>
            </VCard>
          </VWindowItem>
        </VWindow>

        <!-- Footer Confirmación -->
        <div
          class="d-flex flex-wrap align-center justify-space-between gap-3 pt-2"
        >
          <div class="d-flex align-center gap-2">
            <VIcon icon="ri-check-double-line" color="success" size="20" />
            <span class="text-body-2 font-weight-bold">
              {{ totalUnitsToImport }} equipos listos para ingresar al
              inventario activo
            </span>
          </div>

          <div class="d-flex gap-3">
            <VBtn variant="outlined" color="secondary" @click="closeDialog">
              Cancelar
            </VBtn>
            <VBtn
              color="success"
              :loading="isCommitting"
              :disabled="
                totalUnitsToImport === 0 || unmatchedToImport.length > 0
              "
              @click="commitImport"
            >
              <VIcon start icon="ri-database-2-line" />
              Confirmar y Cargar {{ totalUnitsToImport }} Equipos
            </VBtn>
          </div>
        </div>
      </template>
    </VCard>
  </VDialog>
</template>

<style scoped>
:deep(.staging-filters-toggle) {
  flex-wrap: wrap;
  height: auto !important;
}

:deep(.staging-filters-toggle .v-btn),
:deep(.staging-action-toggle .v-btn) {
  min-width: max-content !important;
  white-space: nowrap !important;
  flex: none !important;
  letter-spacing: normal;
}
</style>
