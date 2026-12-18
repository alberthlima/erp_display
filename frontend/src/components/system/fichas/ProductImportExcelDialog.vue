<script setup>
const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  brands: {
    type: Array,
    required: true,
  },
  categories: {
    type: Array,
    required: true,
  },
});

const emit = defineEmits(["update:isDialogVisible", "imported"]);

const toast = useMaterializeToast();

// Estados del flujo
const currentStep = ref(1); // 1: Carga, 2: Revisión Staging
const selectedFile = ref(null);
const isAnalyzing = ref(false);
const isExportingObserved = ref(false);
const isCommitting = ref(false);

// Datos del análisis
const summary = ref(null);
const stagedItems = ref([]);

// Filtros dentro del staging
const searchFilter = ref("");
const statusFilter = ref("ALL"); // ALL, GROUPED, NEW, EXISTING

const tiers = [
  "Entrada / Económica",
  "Media / Corporativa",
  "Alta / Workstation",
  "Gamer",
];

const onFileSelected = (event) => {
  const files = event?.target?.files || event;
  if (files && files.length > 0) {
    selectedFile.value = files[0];
  }
};

const downloadObservedExcel = async () => {
  if (!selectedFile.value) {
    toast.showWarning(
      "Selecciona primero el archivo Excel General (.xlsx)",
      "Validación",
    );
    return;
  }

  isExportingObserved.value = true;
  const formData = new FormData();
  formData.append("excel_file", selectedFile.value);

  try {
    const blob = await $api("/products/import-audit-excel", {
      method: "POST",
      body: formData,
      responseType: "blob",
    });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    const baseName = (selectedFile.value.name || "excel_general").replace(
      /\.[^.]+$/,
      "",
    );
    link.href = url;
    link.download = `${baseName}_OBSERVADO_${new Date().toISOString().slice(0, 10)}.xlsx`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
    toast.showSuccess(
      "Excel General con filas observadas descargado (colores de DETALLES preservados)",
      "Listo para verificacion",
    );
  } catch (error) {
    console.error("Error generando Excel observado:", error);
    toast.showError(
      error?._data?.message || "No se pudo generar el Excel observado",
      "Error",
    );
  } finally {
    isExportingObserved.value = false;
  }
};

const analyzeExcel = async () => {
  if (!selectedFile.value) {
    toast.showError("Selecciona un archivo Excel (.xlsx o .xls)", "Validación");
    return;
  }

  isAnalyzing.value = true;
  const formData = new FormData();
  formData.append("excel_file", selectedFile.value);

  try {
    const res = await $api("/products/import-preview", {
      method: "POST",
      body: formData,
      onResponseError({ response }) {
        toast.showError(
          response._data?.message || "Error al procesar el Excel",
          "Error",
        );
      },
    });

    if (res?.data) {
      summary.value = res.data.summary;
      stagedItems.value = res.data.items || [];
      currentStep.value = 2;
      toast.showSuccess(
        `Excel analizado: ${summary.value.total_unique_clusters} modelos encontrados`,
        "Éxito",
      );
    }
  } catch (e) {
    console.error("Error analizando Excel:", e);
  } finally {
    isAnalyzing.value = false;
  }
};

const filteredItems = computed(() => {
  let list = stagedItems.value;

  if (statusFilter.value !== "ALL") {
    list = list.filter((item) => item.status === statusFilter.value);
  }

  if (searchFilter.value.trim()) {
    const q = searchFilter.value.trim().toLowerCase();
    list = list.filter((item) => {
      const matchCanonical = item.canonical_model?.toLowerCase().includes(q);
      const matchBrand = item.brand_name?.toLowerCase().includes(q);
      const matchRaw = item.raw_variations?.some((v) =>
        v.text?.toLowerCase().includes(q),
      );
      return matchCanonical || matchBrand || matchRaw;
    });
  }

  return list;
});

const totalToCreate = computed(() => {
  return stagedItems.value.filter((item) => item.action === "CREATE").length;
});

const normalizeModelKey = (brandId, modelName) => {
  const clean = (modelName || "")
    .toUpperCase()
    .replace(/\b(GEN|GENERACION)\s*(\d+)/g, "GEN$2")
    .replace(/[^A-Z0-9]+/g, " ")
    .trim()
    .split(/\s+/)
    .filter(Boolean)
    .sort()
    .join(" ");
  return `${brandId || "0"}::${clean}`;
};

const duplicateStagingIds = computed(() => {
  const seen = new Map();
  const dupes = new Set();
  for (const item of stagedItems.value) {
    if (item.action !== "CREATE") continue;
    const key = normalizeModelKey(item.brand_id, item.canonical_model);
    if (seen.has(key)) {
      dupes.add(seen.get(key));
      dupes.add(item.staging_id);
    } else {
      seen.set(key, item.staging_id);
    }
  }
  return dupes;
});

const commitImport = async () => {
  const itemsToCreate = stagedItems.value.filter(
    (item) => item.action === "CREATE",
  );

  if (itemsToCreate.length === 0) {
    toast.showError(
      'No hay fichas seleccionadas con acción "Crear"',
      "Validación",
    );
    return;
  }

  if (duplicateStagingIds.value.size > 0) {
    toast.showWarning(
      'Hay modelos duplicados marcados como "Crear". Cambia los repetidos a "Omitir" antes de confirmar.',
      "Duplicados detectados",
    );
    return;
  }

  const incomplete = itemsToCreate.find(
    (item) =>
      !item.canonical_model?.trim() || !item.brand_id || !item.category_id,
  );
  if (incomplete) {
    toast.showWarning(
      `Completa Marca, Categoría y Modelo para "${incomplete.canonical_model || "Sin nombre"}" o cámbialo a "Omitir"`,
      "Validación",
    );
    return;
  }

  isCommitting.value = true;
  try {
    const res = await $api("/products/import-commit", {
      method: "POST",
      body: {
        items: itemsToCreate,
      },
      onResponseError({ response }) {
        toast.showError(
          response._data?.message || "Error al guardar fichas en el catálogo",
          "Error",
        );
      },
    });

    toast.showSuccess(
      res?.message || "Fichas técnicas creadas exitosamente",
      "Catálogo Master",
    );
    emit("imported");
    closeDialog();
  } catch (e) {
    console.error("Error confirmando importación:", e);
  } finally {
    isCommitting.value = false;
  }
};

const resetAll = () => {
  currentStep.value = 1;
  selectedFile.value = null;
  summary.value = null;
  stagedItems.value = [];
  searchFilter.value = "";
  statusFilter.value = "ALL";
};

const closeDialog = () => {
  resetAll();
  emit("update:isDialogVisible", false);
};
</script>

<template>
  <VDialog
    :model-value="props.isDialogVisible"
    :width="
      $vuetify.display.smAndDown ? '95vw' : currentStep === 1 ? 600 : '80vw'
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

      <!-- PASO 1: SUBIR ARCHIVO EXCEL -->
      <template v-if="currentStep === 1">
        <VCardText class="pt-4 text-center">
          <VAvatar size="64" color="success" variant="tonal" class="mb-4">
            <VIcon icon="ri-file-excel-2-line" size="36" />
          </VAvatar>
          <h4 class="text-h4 font-weight-bold mb-2">
            Importar Modelos desde Excel (Staging)
          </h4>
          <p class="text-body-1 text-medium-emphasis mb-6">
            Sube el archivo Excel de inventario. El sistema leerá todas las
            pestañas de tiendas, agrupará variaciones de texto y te permitirá
            verificar antes de crear las Fichas Técnicas.
          </p>

          <VCard variant="outlined" class="pa-6 border-dashed mb-6">
            <VFileInput
              label="Seleccionar archivo Excel (.xlsx / .xls)"
              accept=".xlsx,.xls,.csv"
              prepend-icon=""
              prepend-inner-icon="ri-upload-cloud-2-line"
              density="comfortable"
              show-size
              @change="onFileSelected"
            />
            <div class="text-caption text-medium-emphasis mt-2">
              Compatible con inventario multi-hoja (I.G., LP T1, LP T2, CBBA,
              SCZ). Máximo 50MB.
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
              :loading="isExportingObserved"
              @click="downloadObservedExcel"
            >
              <VIcon start icon="ri-file-warning-line" />
              Descargar Excel Observado
            </VBtn>
            <VBtn
              color="success"
              :disabled="!selectedFile"
              :loading="isAnalyzing"
              @click="analyzeExcel"
            >
              <VIcon start icon="ri-search-eye-line" />
              Analizar y Abrir Staging
            </VBtn>
          </div>
        </VCardText>
      </template>

      <!-- PASO 2: PANTALLA DE REVISIÓN Y HOMOLOGACIÓN (STAGING UI) -->
      <template v-else>
        <VCardItem class="pb-2">
          <div
            class="d-flex flex-wrap align-center justify-space-between gap-4 pe-10"
          >
            <div>
              <VCardTitle
                class="text-h5 font-weight-bold d-flex align-center gap-2"
              >
                <VIcon icon="ri-dashboard-3-line" color="success" />
                Mesa de Homologación de Modelos (Staging)
              </VCardTitle>
              <VCardSubtitle class="ps-0">
                Verifica, edita los nombres finales y aprueba qué fichas
                maestras se crearán en el catálogo
              </VCardSubtitle>
            </div>
            <div class="d-flex flex-wrap gap-2">
              <VBtn
                v-if="selectedFile"
                variant="tonal"
                color="warning"
                size="small"
                :loading="isExportingObserved"
                @click="downloadObservedExcel"
              >
                <VIcon start icon="ri-download-2-line" />
                Descargar Excel Observado
              </VBtn>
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
          </div>
        </VCardItem>

        <VCardText>
          <!-- Tarjetas KPI de Resumen -->
          <VRow class="mb-4">
            <VCol cols="6" sm="2">
              <VCard variant="tonal" color="primary" class="pa-3 text-center">
                <div class="text-caption font-weight-medium">Pestañas</div>
                <div class="text-h6 font-weight-bold">
                  {{ summary?.total_sheets || 0 }}
                </div>
              </VCard>
            </VCol>
            <VCol cols="6" sm="2">
              <VCard variant="tonal" color="info" class="pa-3 text-center">
                <div class="text-caption font-weight-medium">
                  Unidades Físicas
                </div>
                <div class="text-h6 font-weight-bold">
                  {{ summary?.total_rows_read || 0 }}
                </div>
              </VCard>
            </VCol>
            <VCol cols="6" sm="3">
              <VCard variant="tonal" color="success" class="pa-3 text-center">
                <div class="text-caption font-weight-medium">
                  Modelos Únicos
                </div>
                <div class="text-h6 font-weight-bold">
                  {{ summary?.total_unique_clusters || 0 }}
                </div>
              </VCard>
            </VCol>
            <VCol cols="6" sm="3">
              <VCard variant="tonal" color="warning" class="pa-3 text-center">
                <div class="text-caption font-weight-medium">
                  Variaciones Agrupadas
                </div>
                <div class="text-h6 font-weight-bold">
                  {{ summary?.total_grouped_variations || 0 }} ⚡
                </div>
              </VCard>
            </VCol>
            <VCol cols="12" sm="2">
              <VCard variant="tonal" color="error" class="pa-3 text-center">
                <div class="text-caption font-weight-medium">
                  Ya en Catálogo
                </div>
                <div class="text-h6 font-weight-bold">
                  {{ summary?.total_already_in_db || 0 }}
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
            class="mb-4"
          >
            <div class="text-body-2">
              <strong
                >{{ summary.total_sheets }} hojas de inventario Bolivia
                leídas</strong
              >
              ({{ (summary.sheet_names || []).join(", ") }}) ·
              <strong
                >{{ summary.skipped_sheets.length }} hojas no-inventario
                omitidas automáticamente:</strong
              >
              {{ summary.skipped_sheets.map((s) => s.name).join(", ") }}
            </div>
          </VAlert>

          <!-- Filtros de la tabla -->
          <VRow class="mb-3" align="center">
            <VCol cols="12" md="5" lg="4">
              <VTextField
                v-model="searchFilter"
                placeholder="Buscar modelo canónico o variante del Excel..."
                density="compact"
                prepend-inner-icon="ri-search-line"
                clearable
                hide-details
              />
            </VCol>
            <VCol
              cols="12"
              md="7"
              lg="8"
              class="d-flex justify-md-end align-center flex-wrap gap-2"
            >
              <VBtnToggle
                v-model="statusFilter"
                mandatory
                density="compact"
                color="success"
                variant="outlined"
                divided
                class="staging-filters-toggle"
              >
                <VBtn value="ALL" size="small" class="px-3 text-no-wrap">
                  Todos ({{ stagedItems.length }})
                </VBtn>
                <VBtn
                  value="GROUPED"
                  size="small"
                  color="warning"
                  class="px-3 text-no-wrap"
                >
                  ⚡ Agrupados ({{ summary?.total_grouped_variations || 0 }})
                </VBtn>
                <VBtn
                  value="NEW"
                  size="small"
                  color="success"
                  class="px-3 text-no-wrap"
                >
                  Nuevos ({{ summary?.total_new_to_create || 0 }})
                </VBtn>
                <VBtn
                  value="OBSERVED"
                  size="small"
                  color="error"
                  class="px-3 text-no-wrap"
                >
                  Observados ({{ summary?.total_observed || 0 }})
                </VBtn>
                <VBtn
                  value="EXISTING"
                  size="small"
                  color="secondary"
                  class="px-3 text-no-wrap"
                >
                  Existentes ({{ summary?.total_already_in_db || 0 }})
                </VBtn>
              </VBtnToggle>
            </VCol>
          </VRow>

          <!-- Tabla Staging de Homologación -->
          <VCard variant="outlined" class="mb-4">
            <VTable
              density="compact"
              class="text-no-wrap"
              height="420px"
              fixed-header
            >
              <thead>
                <tr>
                  <th style="width: 155px">ESTADO / ALERTA</th>
                  <th style="width: 280px">MODELO CANÓNICO (EDITABLE)</th>
                  <th style="width: 175px">MARCA</th>
                  <th style="width: 185px">TIPO / CATEGORÍA</th>
                  <th style="width: 95px" class="text-center">UNIDADES</th>
                  <th style="min-width: 155px" class="text-center">ACCIÓN</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="item in filteredItems" :key="item.staging_id">
                  <!-- Estado / Alerta -->
                  <td>
                    <template v-if="item.status === 'OBSERVED'">
                      <VChip
                        size="small"
                        color="error"
                        variant="flat"
                        class="font-weight-bold"
                      >
                        Observado
                      </VChip>
                      <div
                        v-if="item.observation_reason"
                        class="text-caption text-error mt-1 text-wrap"
                        style="max-width: 155px; line-height: 1.25"
                      >
                        {{ item.observation_reason }}
                      </div>
                    </template>
                    <template v-else-if="item.status === 'GROUPED'">
                      <VChip
                        size="small"
                        color="warning"
                        variant="flat"
                        class="font-weight-bold"
                      >
                        ⚡ Agrupado ({{ item.raw_variations.length }})
                      </VChip>
                      <div class="text-caption text-medium-emphasis mt-1">
                        <span
                          v-for="(v, vi) in item.raw_variations"
                          :key="vi"
                          class="d-block text-truncate"
                          style="max-width: 140px"
                          :title="v.text"
                        >
                          • {{ v.text }} ({{ v.count }})
                        </span>
                      </div>
                    </template>
                    <template v-else-if="item.status === 'EXISTING'">
                      <VChip size="small" color="secondary" variant="tonal">
                        En Catálogo
                      </VChip>
                    </template>
                    <template v-else>
                      <VChip size="small" color="success" variant="tonal">
                        Nuevo
                      </VChip>
                    </template>
                    <VChip
                      v-if="duplicateStagingIds.has(item.staging_id)"
                      size="x-small"
                      color="error"
                      variant="outlined"
                      class="mt-1 d-block"
                    >
                      Duplicado en lote
                    </VChip>
                  </td>

                  <!-- Modelo Canónico Editable -->
                  <td>
                    <VTextField
                      v-model="item.canonical_model"
                      density="compact"
                      hide-details
                      variant="outlined"
                      class="font-weight-medium"
                    />
                    <div
                      v-if="item.common_processors?.length"
                      class="text-caption text-disabled mt-1"
                    >
                      CPU detectado: {{ item.common_processors.join(", ") }}
                    </div>
                  </td>

                  <!-- Marca Autocomplete -->
                  <td>
                    <VAutocomplete
                      v-model="item.brand_id"
                      :items="props.brands"
                      item-title="name"
                      item-value="id"
                      density="compact"
                      hide-details
                      variant="outlined"
                    />
                  </td>

                  <!-- Tipo Autocomplete -->
                  <td>
                    <VAutocomplete
                      v-model="item.category_id"
                      :items="props.categories"
                      item-title="name"
                      item-value="id"
                      density="compact"
                      hide-details
                      variant="outlined"
                    />
                  </td>

                  <!-- Unidades encontradas y pestañas -->
                  <td class="text-center">
                    <span class="font-weight-bold text-body-2">{{
                      item.total_units
                    }}</span>
                    <div
                      class="text-caption text-disabled"
                      :title="item.sheets.join(', ')"
                    >
                      {{ item.sheets.length }} tiendas
                    </div>
                  </td>

                  <!-- Acción: Crear vs Ignorar -->
                  <td class="text-center">
                    <VBtnToggle
                      v-model="item.action"
                      mandatory
                      density="compact"
                      variant="outlined"
                      class="staging-action-toggle"
                    >
                      <VBtn
                        value="CREATE"
                        size="x-small"
                        color="success"
                        class="px-2"
                      >
                        Crear
                      </VBtn>
                      <VBtn
                        value="IGNORE"
                        size="x-small"
                        color="secondary"
                        class="px-2"
                      >
                        Omitir
                      </VBtn>
                    </VBtnToggle>
                  </td>
                </tr>

                <tr v-if="filteredItems.length === 0">
                  <td colspan="6" class="text-center py-6 text-medium-emphasis">
                    No se encontraron registros con los filtros aplicados.
                  </td>
                </tr>
              </tbody>
            </VTable>
          </VCard>

          <!-- Footer de Confirmación -->
          <div
            class="d-flex flex-wrap align-center justify-space-between gap-4 pt-2"
          >
            <div class="d-flex align-center gap-2">
              <VIcon icon="ri-check-double-line" color="success" size="20" />
              <span class="text-body-2 font-weight-bold">
                {{ totalToCreate }} Fichas Técnicas listas para crear en el
                Catálogo Master
              </span>
            </div>

            <div class="d-flex gap-3">
              <VBtn variant="outlined" color="secondary" @click="closeDialog">
                Cancelar
              </VBtn>
              <VBtn
                color="success"
                :loading="isCommitting"
                :disabled="totalToCreate === 0"
                @click="commitImport"
              >
                <VIcon start icon="ri-save-3-line" />
                Confirmar e Importar {{ totalToCreate }} Fichas
              </VBtn>
            </div>
          </div>
        </VCardText>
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
