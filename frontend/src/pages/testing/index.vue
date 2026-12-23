<script setup>
definePage({
  meta: {
    permission: "listar_testing",
  },
});

const toast = useMaterializeToast();

// Estados y Filtros
const isLoading = ref(false);
const isSubmitting = ref(false);
const serialInput = ref("");
const serialFieldRef = ref(null);

// Datos cargados
const list_products = ref([]);
const list_branches = ref([]);
const stats = ref({
  tested_today: 0,
  available_today: 0,
  pending_approval_today: 0,
  waiting_parts_today: 0,
  donor_today: 0,
});
const recentUnits = ref([]);
const pendingQueue = ref([]);
const rightTab = ref("pending");
const modelVariants = ref([]);
const isLoadingModelVariants = ref(false);

const loadModelVariants = async (productId) => {
  if (!productId) {
    modelVariants.value = [];
    return;
  }
  try {
    isLoadingModelVariants.value = true;
    const res = await $api(`/variants?product_id=${productId}&per_page=50`, {
      method: "GET",
    });
    const list = res?.data?.data || res?.data || [];
    modelVariants.value = list
      .filter((v) => v.cpu || v.ram_gb || v.storage_capacity)
      .sort((a, b) => {
        const aHasPrice = Object.values(a.prices || {}).some((p) => Number(p) > 0) ? 0 : 1;
        const bHasPrice = Object.values(b.prices || {}).some((p) => Number(p) > 0) ? 0 : 1;
        return aHasPrice - bHasPrice;
      });
  } catch {
    modelVariants.value = [];
  } finally {
    isLoadingModelVariants.value = false;
  }
};

const applyExistingVariant = (v) => {
  form.value.cpu = v.cpu || null;
  form.value.ram_gb = v.ram_gb || null;
  form.value.storage_capacity = v.storage_capacity || null;
  form.value.storage_type = v.storage_type || null;
  form.value.gpu = v.gpu || "Integrada";
  toast.showInfo(`Configuración aplicada: ${v.label}`, "Variante Reutilizada");
};

const isVariantSelected = (v) => {
  return (
    (form.value.cpu || "") === (v.cpu || "") &&
    (form.value.ram_gb || null) === (v.ram_gb || null) &&
    (form.value.storage_capacity || "") === (v.storage_capacity || "") &&
    (form.value.gpu || "") === (v.gpu || "")
  );
};

// Autocompletado y candado anti-error de dedo para seriales
const serialSuggestions = ref([]);
const serialStatus = ref("idle"); // 'idle' | 'found' | 'partial' | 'not_found'
const confirmNewSerial = ref(false);
let searchDebounceTimer = null;
const isSelectingSuggestion = ref(false);

// Formulario de Testeo Rápido
const form = ref({
  serial: "",
  product_id: null,
  branch_id: null,
  cpu: null,
  ram_gb: null,
  storage_capacity: null,
  storage_type: null,
  gpu: "Integrada",
  condition_grade: "A",
  status: "DISPONIBLE",
  defects: [],
  details: "",
  battery_health: null,
  battery_cycles: null,
});

watch(
  () => form.value.product_id,
  (newProductId) => {
    loadModelVariants(newProductId);
  },
);

// Opciones rápidas de Hardware
const commonCpus = [
  "I3 8VA",
  "I3 10MA",
  "I3 11VA",
  "I3 12VA",
  "I5 6TA",
  "I5 7MA",
  "I5 8VA",
  "I5 9NA",
  "I5 10MA",
  "I5 11VA",
  "I5 12VA",
  "I5 13VA",
  "I7 6TA",
  "I7 7MA",
  "I7 8VA",
  "I7 9NA",
  "I7 10MA",
  "I7 11VA",
  "I7 12VA",
  "I7 13VA",
  "I9 10MA",
  "I9 11VA",
  "I9 12VA",
  "RYZEN 5 PRO",
  "RYZEN 7 PRO",
  "APPLE M1",
  "APPLE M2",
  "APPLE M3",
  "CELERON",
  "XEON",
];
const commonRams = [4, 8, 16, 32, 64];
const commonStorages = ["128GB", "256GB", "512GB", "1TB", "2TB"];
const storageTypes = ["SSD NVMe", "SSD SATA", "HDD", "eMMC"];
const commonGpus = [
  "Integrada",
  "Intel Iris Xe Graphics",
  "Intel UHD Graphics",
  "AMD Radeon Graphics",
  "NVIDIA Quadro T1000",
  "NVIDIA Quadro T2000",
  "NVIDIA RTX A2000",
  "NVIDIA RTX 3050",
  "NVIDIA RTX 3060",
  "NVIDIA RTX 4060",
];
const grades = [
  { value: "A", title: "CAT A (Excelente)", color: "success" },
  { value: "B", title: "CAT B (Muy Bueno)", color: "info" },
  {
    value: "C+",
    title: "CAT C+ (Bueno con Detalle Leve)",
    color: "amber-darken-2",
  },
  { value: "C", title: "CAT C (Detalles)", color: "warning" },
  { value: "D", title: "CAT D (Outlet / Falla)", color: "secondary" },
];

const statuses = [
  {
    value: "DISPONIBLE",
    title: "Listo / Disponible (Blanco)",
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
    color: "info",
  },
  {
    value: "EN_TESTEO",
    title: "En Testeo Batería (Naranja)",
    color: "warning",
  },
  {
    value: "PARA_REPUESTO",
    title: "Para Repuesto / Donante (Rosado)",
    color: "error",
  },
  {
    value: "SIN_SOLUCION",
    title: "Baja Técnica / Sin Solución (Rojo)",
    color: "error",
  },
];

const commonDefects = [
  "Batería baja / Descarga rápida",
  "Microrayón en tapa superior",
  "Rayones pronunciados",
  "Mancha blanca / Píxeles en pantalla",
  "Pantalla táctil no responde",
  "Teclado con teclas duras",
  "Bisagra floja o con juego",
  "Sonido / Parlantes con distorsión",
  "Puerto USB inhabilitado",
];

const loadDependencies = async () => {
  try {
    const [prodRes, branchRes, statsRes] = await Promise.all([
      $api("/products?per_page=1000", { method: "GET" }),
      $api("/branches?type=warehouse&per_page=100", { method: "GET" }),
      $api("/testing/stats", { method: "GET" }),
    ]);

    const rawProds = prodRes.data;
    list_products.value =
      rawProds && Array.isArray(rawProds.data)
        ? rawProds.data
        : Array.isArray(rawProds)
          ? rawProds
          : [];

    const rawBranches = branchRes.data;
    list_branches.value =
      rawBranches && Array.isArray(rawBranches.data)
        ? rawBranches.data
        : Array.isArray(rawBranches)
          ? rawBranches
          : [];

    // Asignar por defecto Almacén Calatayud DEP-C
    const depC = list_branches.value.find((b) => b.code === "DEP-C");
    if (depC) {
      form.value.branch_id = depC.id;
    } else if (list_branches.value.length > 0) {
      form.value.branch_id = list_branches.value[0].id;
    }

    if (statsRes.stats) {
      stats.value = statsRes.stats;
      recentUnits.value = statsRes.recent || [];
      pendingQueue.value = statsRes.pending_queue || [];
    }
  } catch (error) {
    console.error("Error cargando dependencias de testing:", error);
  }
};

// Cargar una unidad existente (desde coincidencia exacta, sugerencia parcial o cola EN_TESTEO)
const selectUnitForTesting = (unit, showToast = true) => {
  if (!unit) return;
  isSelectingSuggestion.value = true;
  serialInput.value = unit.serial;
  form.value.serial = unit.serial;
  form.value.product_id = unit.product?.id || null;
  form.value.branch_id = unit.branch?.id || form.value.branch_id;
  form.value.condition_grade = unit.condition_grade || "A";
  form.value.status =
    unit.status === "EN_TESTEO" ? "DISPONIBLE" : unit.status || "DISPONIBLE";
  form.value.details = unit.details || "";
  form.value.defects = Array.isArray(unit.defects) ? [...unit.defects] : [];
  form.value.battery_health = unit.battery_health ?? null;
  form.value.battery_cycles = unit.battery_cycles ?? null;
  if (unit.variant) {
    form.value.cpu = unit.variant.cpu || null;
    form.value.ram_gb = unit.variant.ram_gb || null;
    form.value.storage_capacity = unit.variant.storage_capacity || null;
    form.value.storage_type = unit.variant.storage_type || null;
    form.value.gpu = unit.variant.gpu || "Integrada";
  } else {
    form.value.gpu = "Integrada";
  }
  serialSuggestions.value = [];
  serialStatus.value = "found";
  confirmNewSerial.value = false;
  if (showToast) {
    toast.showInfo(
      `${unit.serial} — ${unit.product?.model_name || "Equipo"} cargado para testeo`,
      "Serial Reconocido",
    );
  }
  nextTick(() => {
    isSelectingSuggestion.value = false;
  });
};

const clearSerialState = () => {
  serialInput.value = "";
  form.value.serial = "";
  serialSuggestions.value = [];
  serialStatus.value = "idle";
  confirmNewSerial.value = false;
};

// Búsqueda inteligente en vivo (debounce) al tipear 3+ caracteres para evitar errores de dedo
watch(serialInput, (val) => {
  if (isSelectingSuggestion.value) return;
  const q = (val || "").trim().toUpperCase();
  if (searchDebounceTimer) clearTimeout(searchDebounceTimer);

  if (q.length < 3) {
    serialSuggestions.value = [];
    if (!q) {
      form.value.serial = "";
      serialStatus.value = "idle";
      confirmNewSerial.value = false;
    }
    return;
  }

  searchDebounceTimer = setTimeout(async () => {
    try {
      const res = await $api(
        "/testing/search?serial=" + encodeURIComponent(q),
        { method: "GET" },
      );
      if (res.found && res.data) {
        serialSuggestions.value = [res.data];
      } else {
        serialSuggestions.value = Array.isArray(res.suggestions)
          ? res.suggestions
          : [];
      }
    } catch {
      // Silencioso en sugerencias en vivo
    }
  }, 250);
});

// Búsqueda rápida al presionar Enter o "Buscar / Cargar"
const searchSerial = async () => {
  const s = serialInput.value ? serialInput.value.trim().toUpperCase() : "";
  if (!s) return;

  try {
    isLoading.value = true;
    confirmNewSerial.value = false;
    const res = await $api("/testing/search?serial=" + encodeURIComponent(s), {
      method: "GET",
    });

    if (res.found && res.data) {
      selectUnitForTesting(res.data, true);
    } else if (Array.isArray(res.suggestions) && res.suggestions.length > 0) {
      serialSuggestions.value = res.suggestions;
      serialStatus.value = "partial";
      form.value.serial = s;
      toast.showWarning(
        `No existe "${s}" exacto, pero hay ${res.suggestions.length} serial(es) parecido(s). Selecciónalo de la lista.`,
        "Coincidencias encontradas",
      );
    } else {
      serialSuggestions.value = [];
      serialStatus.value = "not_found";
      form.value.serial = s;
      toast.showWarning(
        `El serial "${s}" no existe en pre-carga. Verifica que no sea un error de dedo antes de registrarlo como nuevo.`,
        "Serial no encontrado",
      );
    }
  } catch (error) {
    console.error(error);
  } finally {
    isLoading.value = false;
  }
};

// Guardar equipo testeado (Crea variante al vuelo en segundo plano)
const submitTest = async () => {
  if (!form.value.serial) {
    toast.showError(
      "Por favor escanea o ingresa el número de serie",
      "Validación",
    );
    return;
  }

  if (!form.value.product_id) {
    toast.showError(
      "Debes seleccionar el modelo master (Ficha Técnica)",
      "Validación",
    );
    return;
  }

  try {
    isSubmitting.value = true;
    const response = await $api("/testing/process", {
      method: "POST",
      body: {
        serial: form.value.serial,
        product_id: form.value.product_id,
        branch_id: form.value.branch_id,
        condition_grade: form.value.condition_grade,
        status: form.value.status,
        cpu: form.value.cpu,
        ram_gb: form.value.ram_gb,
        storage_capacity: form.value.storage_capacity,
        storage_type: form.value.storage_type,
        gpu: form.value.gpu,
        defects: form.value.defects,
        details: form.value.details,
        battery_health: form.value.battery_health,
        battery_cycles: form.value.battery_cycles,
        testing_started_at: testingStartedAt.value,
      },
      onResponse({ response }) {
        if (response.status === 200) {
          const variantMsg = response._data.variant_created
            ? " (Nueva variante técnica creada al vuelo)"
            : " (Variante existente vinculada)";

          toast.showSuccess(
            response._data.message + variantMsg,
            "Equipo Ingresado",
          );

          // Refrescar métricas y lista reciente
          refreshStats();

          // Limpiar formulario y enfocar input para el siguiente equipo
          resetFormForNextScan();
        } else {
          toast.showError(
            response._data.message || "Error al procesar testeo",
            "Error",
          );
        }
      },
    });
  } catch (error) {
    console.error(error);
    toast.showError("Error de conexión al procesar testeo", "Error");
  } finally {
    isSubmitting.value = false;
  }
};

const refreshStats = async () => {
  try {
    const statsRes = await $api("/testing/stats", { method: "GET" });
    if (statsRes.stats) {
      stats.value = statsRes.stats;
      recentUnits.value = statsRes.recent || [];
      pendingQueue.value = statsRes.pending_queue || [];
    }
  } catch (e) {
    console.error(e);
  }
};

const testingStartedAt = ref(null);
const elapsedSeconds = ref(0);
let elapsedInterval = null;

const elapsedLabel = computed(() => {
  const m = String(Math.floor(elapsedSeconds.value / 60)).padStart(2, "0");
  const s = String(elapsedSeconds.value % 60).padStart(2, "0");
  return `${m}:${s}`;
});

const startUnitTimer = () => {
  testingStartedAt.value = new Date().toISOString();
  elapsedSeconds.value = 0;
  if (elapsedInterval) clearInterval(elapsedInterval);
  elapsedInterval = setInterval(() => {
    elapsedSeconds.value += 1;
  }, 1000);
};

const stopUnitTimer = () => {
  if (elapsedInterval) {
    clearInterval(elapsedInterval);
    elapsedInterval = null;
  }
  testingStartedAt.value = null;
  elapsedSeconds.value = 0;
};

watch(
  () => form.value.serial,
  (val, oldVal) => {
    if (val && val !== oldVal) {
      startUnitTimer();
    } else if (!val) {
      stopUnitTimer();
    }
  },
);

onUnmounted(() => {
  if (elapsedInterval) clearInterval(elapsedInterval);
});

const resetFormForNextScan = () => {
  stopUnitTimer();
  serialInput.value = "";
  form.value.serial = "";
  serialSuggestions.value = [];
  serialStatus.value = "idle";
  confirmNewSerial.value = false;
  form.value.defects = [];
  form.value.details = "";
  form.value.status = "DISPONIBLE";
  form.value.condition_grade = "A";
  form.value.cpu = null;
  form.value.ram_gb = null;
  form.value.storage_capacity = null;
  form.value.storage_type = null;
  form.value.gpu = "Integrada";
  form.value.battery_health = null;
  form.value.battery_cycles = null;

  // Mantener el modelo actual por comodidad si el lote es del mismo modelo
  // Enfocar barra de escaneo
  nextTick(() => {
    const el = document.getElementById("barcode-scan-input");
    if (el) el.focus();
  });
};

const toggleDefect = (defect) => {
  const index = form.value.defects.indexOf(defect);
  if (index === -1) {
    form.value.defects.push(defect);
    // Degradar sugerencia a CAT B o C si se marcan defectos
    if (
      defect.includes("Mancha") ||
      defect.includes("táctil") ||
      defect.includes("Bisagra")
    ) {
      form.value.condition_grade = "C";
      form.value.status = "DISPONIBLE_CON_DETALLE";
    } else if (form.value.condition_grade === "A") {
      form.value.condition_grade = "B";
      form.value.status = "DISPONIBLE_CON_DETALLE";
    }
  } else {
    form.value.defects.splice(index, 1);
  }
};

const statusBadgeColor = (status) => {
  switch (status) {
    case "DISPONIBLE":
      return "success";
    case "DISPONIBLE_CON_DETALLE":
      return "warning";
    case "EN_ESPERA_REPUESTO":
      return "info";
    case "EN_TESTEO":
      return "warning";
    case "PARA_REPUESTO":
      return "error";
    case "SIN_SOLUCION":
      return "error";
    default:
      return "primary";
  }
};

const gradeBadgeColor = (grade) => {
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

onMounted(() => {
  loadDependencies();
  nextTick(() => {
    const el = document.getElementById("barcode-scan-input");
    if (el) el.focus();
  });
});
</script>

<template>
  <div class="pa-4">
    <!-- 1. Banner de Métricas del Día -->
    <VRow class="mb-4">
      <VCol cols="6" sm="3">
        <VCard color="primary" variant="tonal" class="pa-3">
          <div class="d-flex align-center justify-space-between">
            <div>
              <div class="text-caption text-medium-emphasis">Testeados Hoy</div>
              <h3 class="text-h4 font-weight-bold mt-1">
                {{ stats.tested_today }}
              </h3>
            </div>
            <VIcon icon="ri-qr-code-line" size="36" color="primary" />
          </div>
        </VCard>
      </VCol>

      <VCol cols="6" sm="3">
        <VCard color="success" variant="tonal" class="pa-3">
          <div class="d-flex align-center justify-space-between">
            <div>
              <div class="text-caption text-medium-emphasis">
                Disponibles Venta
              </div>
              <h3 class="text-h4 font-weight-bold mt-1 text-success">
                {{ stats.available_today }}
              </h3>
              <span v-if="stats.pending_approval_today" class="text-caption">
                + {{ stats.pending_approval_today }} por aprobar
              </span>
            </div>
            <VIcon icon="ri-checkbox-circle-line" size="36" color="success" />
          </div>
        </VCard>
      </VCol>

      <VCol cols="6" sm="3">
        <VCard color="info" variant="tonal" class="pa-3">
          <div class="d-flex align-center justify-space-between">
            <div>
              <div class="text-caption text-medium-emphasis">
                Espera Repuesto
              </div>
              <h3 class="text-h4 font-weight-bold mt-1 text-info">
                {{ stats.waiting_parts_today }}
              </h3>
            </div>
            <VIcon icon="ri-tools-line" size="36" color="info" />
          </div>
        </VCard>
      </VCol>

      <VCol cols="6" sm="3">
        <VCard color="warning" variant="tonal" class="pa-3">
          <div class="d-flex align-center justify-space-between">
            <div>
              <div class="text-caption text-medium-emphasis">
                Donantes / Piezas
              </div>
              <h3 class="text-h4 font-weight-bold mt-1 text-warning">
                {{ stats.donor_today }}
              </h3>
            </div>
            <VIcon icon="ri-archive-line" size="36" color="warning" />
          </div>
        </VCard>
      </VCol>
    </VRow>

    <!-- 2. Mesa de Testeo Rápido (15 segundos) -->
    <VRow>
      <VCol cols="12" lg="8">
        <VCard class="pa-3 pa-sm-6">
          <VCardTitle class="d-flex flex-wrap align-center justify-space-between gap-2 pb-3 px-0" style="white-space: normal;">
            <div class="d-flex align-center gap-2">
              <VIcon icon="ri-scan-2-line" size="26" color="primary" class="flex-shrink-0" />
              <span class="text-h6 text-sm-h5 font-weight-bold"
                >Mesa de Testeo Rápido</span
              >
            </div>
            <VChip size="small" color="primary" variant="outlined">
              15 seg / equipo
            </VChip>
          </VCardTitle>

          <!-- Input Gigante de Escaneo / Búsqueda Inteligente de Serial -->
          <div class="bg-var-theme-background border rounded pa-3 mb-4">
            <VTextField
              id="barcode-scan-input"
              v-model="serialInput"
              placeholder="ESCANEAR O ESCRIBIR SERIAL (3+ chars)... [Enter]"
              density="comfortable"
              prepend-inner-icon="ri-barcode-line"
              clearable
              autofocus
              :loading="isLoading"
              hide-details
              @keyup.enter="searchSerial"
              @click:clear="clearSerialState"
            >
              <template #append-inner>
                <VBtn
                  size="small"
                  color="primary"
                  :icon="$vuetify.display.xs ? 'ri-search-line' : undefined"
                  @click="searchSerial"
                >
                  <template v-if="!$vuetify.display.xs">Buscar / Cargar</template>
                </VBtn>
              </template>
            </VTextField>

            <!-- Lista de coincidencias parciales clicables (evita errores de dedo) -->
            <VCard
              v-if="serialSuggestions.length > 0"
              variant="outlined"
              class="mt-2"
              style="max-height: 220px; overflow-y: auto"
            >
              <div
                class="px-3 py-1 bg-var-theme-background text-caption font-weight-bold text-primary border-b"
              >
                Coincidencias encontradas en inventario ({{
                  serialSuggestions.length
                }}) — haz clic para cargar:
              </div>
              <VList density="compact" class="pa-0">
                <VListItem
                  v-for="sug in serialSuggestions"
                  :key="sug.id"
                  class="cursor-pointer border-b"
                  @click="selectUnitForTesting(sug, true)"
                >
                  <VListItemTitle
                    class="d-flex align-center justify-space-between gap-2"
                  >
                    <span class="font-weight-bold text-body-2">{{
                      sug.serial
                    }}</span>
                    <div class="d-flex align-center gap-1">
                      <VChip size="x-small" color="secondary" variant="tonal">
                        {{ sug.branch?.code || "DEP" }}
                      </VChip>
                      <VChip
                        size="x-small"
                        :color="statusBadgeColor(sug.status)"
                        variant="flat"
                      >
                        {{ sug.status }}
                      </VChip>
                    </div>
                  </VListItemTitle>
                  <VListItemSubtitle class="text-caption">
                    {{ sug.product?.brand_name }} {{ sug.product?.model_name }}
                    <span v-if="sug.serial_alias">
                      • Alias: {{ sug.serial_alias }}</span
                    >
                  </VListItemSubtitle>
                </VListItem>
              </VList>
            </VCard>

            <!-- Estado del serial seleccionado -->
            <div
              v-if="form.serial && serialStatus === 'found'"
              class="mt-2 d-flex flex-wrap align-center gap-2"
            >
              <VIcon icon="ri-checkbox-circle-fill" color="success" size="18" />
              <span class="text-caption text-medium-emphasis"
                >Serial verificado en inventario:</span
              >
              <VChip
                size="small"
                color="success"
                variant="tonal"
                class="font-weight-bold"
                >{{ form.serial }}</VChip
              >
              <VChip
                v-if="testingStartedAt"
                size="small"
                color="info"
                variant="tonal"
                class="font-weight-bold"
              >
                <VIcon icon="ri-timer-line" size="14" class="me-1" />
                Tiempo: {{ elapsedLabel }}
              </VChip>
            </div>

            <!-- Alerta anti-error de dedo cuando el serial NO existe exacto -->
            <VAlert
              v-else-if="
                form.serial &&
                (serialStatus === 'partial' || serialStatus === 'not_found')
              "
              type="warning"
              variant="tonal"
              density="compact"
              class="mt-3"
            >
              <div class="text-caption font-weight-bold mb-1">
                <template v-if="serialStatus === 'partial'">
                  El serial exacto "{{ form.serial }}" no existe, pero hay
                  {{ serialSuggestions.length }} coincidencia(s) arriba.
                  Selecciona el equipo correcto para evitar duplicados.
                </template>
                <template v-else>
                  El serial "{{ form.serial }}" no figura en ningún lote de
                  pre-carga. Verifica que no sea un error de dedo.
                </template>
              </div>
              <VCheckbox
                v-model="confirmNewSerial"
                label="Confirmar que es un serial nuevo fuera de lote (verificado físicamente)"
                density="compact"
                hide-details
                color="warning"
              />
            </VAlert>
          </div>

          <VForm @submit.prevent="submitTest">
            <VRow>
              <!-- Selección de Modelo Master -->
              <VCol cols="12" sm="8">
                <VAutocomplete
                  v-model="form.product_id"
                  :items="list_products"
                  item-title="model_name"
                  item-value="id"
                  label="Modelo Master (Ficha Técnica) *"
                  density="compact"
                  placeholder="Escribe para buscar modelo (ej. ThinkPad T490, Latitude 5420)"
                >
                  <template #item="{ props: itemProps, item }">
                    <VListItem
                      v-bind="itemProps"
                      :subtitle="
                        item.raw.brand?.name + ' • ' + (item.raw.sku_base || '')
                      "
                    />
                  </template>
                </VAutocomplete>
              </VCol>

              <!-- Almacén Destino -->
              <VCol cols="12" sm="4">
                <VSelect
                  v-model="form.branch_id"
                  :items="list_branches"
                  item-title="name"
                  item-value="id"
                  label="Almacén Destino"
                  density="compact"
                />
              </VCol>

              <!-- Hardware Puro (CPU, RAM, Disco) -->
              <VCol cols="12">
                <VCard variant="outlined" class="pa-4 bg-var-theme-background">
                  <div
                    class="text-subtitle-2 font-weight-bold mb-3 d-flex align-center gap-1"
                  >
                    <VIcon icon="ri-cpu-line" size="18" color="primary" />
                    Hardware Verificado en Pantalla (Reutiliza o crea variante al vuelo)
                  </div>

                  <!-- Variantes ya existentes de este modelo (1 clic para evitar duplicados) -->
                  <div v-if="modelVariants.length > 0" class="mb-3 pb-3 border-b">
                    <div class="text-caption font-weight-bold text-primary mb-2 d-flex align-center gap-1">
                      <VIcon icon="ri-flashlight-line" size="15" />
                      Configuraciones ya registradas para este modelo (haz clic para reutilizar y conservar su precio):
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                      <VChip
                        v-for="v in modelVariants"
                        :key="v.id"
                        size="small"
                        :color="isVariantSelected(v) ? 'success' : 'primary'"
                        :variant="isVariantSelected(v) ? 'flat' : 'tonal'"
                        class="cursor-pointer"
                        @click="applyExistingVariant(v)"
                      >
                        <VIcon
                          start
                          size="14"
                          :icon="isVariantSelected(v) ? 'ri-check-line' : 'ri-cpu-line'"
                        />
                        {{ v.label }}
                        <span
                          v-if="v.prices?.A || v.prices?.B"
                          class="ms-1 font-weight-bold"
                        >
                          &bull; {{ v.prices?.A || v.prices?.B }} Bs.
                        </span>
                      </VChip>
                    </div>
                  </div>

                  <VRow>
                    <!-- CPU Estandarizado -->
                    <VCol cols="12" sm="4">
                      <VCombobox
                        v-model="form.cpu"
                        :items="commonCpus"
                        label="Procesador (CPU)"
                        placeholder="Ej: I5 11VA, I7 11VA, RYZEN 5 PRO"
                        density="compact"
                        clearable
                      />
                    </VCol>

                    <!-- RAM Rápida -->
                    <VCol cols="12" sm="4">
                      <div class="d-flex flex-column gap-1">
                        <span class="text-caption text-medium-emphasis"
                          >Memoria RAM:
                          <strong>{{
                            form.ram_gb
                              ? form.ram_gb + " GB"
                              : "Sin especificar"
                          }}</strong></span
                        >
                        <div class="d-flex flex-wrap gap-1">
                          <VBtn
                            v-for="ram in commonRams"
                            :key="ram"
                            size="x-small"
                            :variant="form.ram_gb === ram ? 'flat' : 'outlined'"
                            :color="
                              form.ram_gb === ram ? 'primary' : 'secondary'
                            "
                            @click="form.ram_gb = ram"
                          >
                            {{ ram }}GB
                          </VBtn>
                        </div>
                      </div>
                    </VCol>

                    <!-- Disco Rápido -->
                    <VCol cols="12" sm="4">
                      <div class="d-flex flex-column gap-1">
                        <span class="text-caption text-medium-emphasis"
                          >Almacenamiento:
                          <strong>{{
                            form.storage_capacity || "Sin especificar"
                          }}</strong></span
                        >
                        <div class="d-flex flex-wrap gap-1">
                          <VBtn
                            v-for="st in commonStorages"
                            :key="st"
                            size="x-small"
                            :variant="
                              form.storage_capacity === st ? 'flat' : 'outlined'
                            "
                            :color="
                              form.storage_capacity === st
                                ? 'primary'
                                : 'secondary'
                            "
                            @click="form.storage_capacity = st"
                          >
                            {{ st }}
                          </VBtn>
                        </div>
                      </div>
                    </VCol>

                    <!-- Tipo de Disco -->
                    <VCol cols="12" sm="5">
                      <VSelect
                        v-model="form.storage_type"
                        :items="storageTypes"
                        label="Tipo de Disco"
                        placeholder="Ej: SSD NVMe, SSD SATA, HDD"
                        density="compact"
                        clearable
                        hide-details
                      />
                    </VCol>

                    <!-- Tarjeta de Video (GPU) -->
                    <VCol cols="12" sm="7">
                      <VCombobox
                        v-model="form.gpu"
                        :items="commonGpus"
                        label="Tarjeta de Video (GPU)"
                        placeholder="Selecciona o escribe (ej: Integrada, NVIDIA RTX 3060)"
                        density="compact"
                        clearable
                        hide-details
                      />
                    </VCol>
                  </VRow>
                </VCard>
              </VCol>

              <!-- Condición Cosmética (CAT A/B/C/D) -->
              <VCol cols="12">
                <div
                  class="text-subtitle-2 font-weight-bold mb-2 d-flex align-center gap-1"
                >
                  <VIcon icon="ri-award-line" size="18" color="primary" />
                  Condición Cosmética / Grado Comercial (CAT):
                </div>
                <div class="d-flex flex-wrap gap-2">
                  <VBtn
                    v-for="g in grades"
                    :key="g.value"
                    size="small"
                    :color="g.color"
                    :variant="
                      form.condition_grade === g.value ? 'flat' : 'tonal'
                    "
                    class="font-weight-bold"
                    @click="form.condition_grade = g.value"
                  >
                    CAT {{ g.value }}
                  </VBtn>
                </div>
              </VCol>

              <!-- Estado Operativo (Colores Oficiales) -->
              <VCol cols="12" sm="7">
                <VSelect
                  v-model="form.status"
                  :items="statuses"
                  item-title="title"
                  item-value="value"
                  label="Estado Operativo (Ciclo de Vida)"
                  density="compact"
                />
              </VCol>

              <!-- Salud de Batería -->
              <VCol cols="6" sm="2">
                <VTextField
                  v-model.number="form.battery_health"
                  label="Salud %"
                  type="number"
                  min="0"
                  max="100"
                  density="compact"
                  suffix="%"
                />
              </VCol>

              <VCol cols="6" sm="3">
                <VTextField
                  v-model.number="form.battery_cycles"
                  label="Ciclos Batería"
                  type="number"
                  min="0"
                  density="compact"
                />
              </VCol>

              <!-- Checklist Rápido de Defectos (10 Familias) -->
              <VCol cols="12">
                <div
                  class="text-subtitle-2 font-weight-bold mb-2 d-flex align-center gap-1"
                >
                  <VIcon
                    icon="ri-checkbox-multiple-line"
                    size="18"
                    color="primary"
                  />
                  Checklist Rápido de Detalles Físicos (Degrada CAT
                  automáticamente):
                </div>
                <div class="d-flex flex-wrap gap-1">
                  <VChip
                    v-for="defect in commonDefects"
                    :key="defect"
                    size="small"
                    :color="form.defects.includes(defect) ? 'error' : 'default'"
                    :variant="
                      form.defects.includes(defect) ? 'flat' : 'outlined'
                    "
                    class="cursor-pointer"
                    @click="toggleDefect(defect)"
                  >
                    <VIcon
                      start
                      :icon="
                        form.defects.includes(defect)
                          ? 'ri-close-circle-line'
                          : 'ri-add-line'
                      "
                      size="14"
                    />
                    {{ defect }}
                  </VChip>
                </div>
              </VCol>

              <!-- Observaciones / Notas Técnicas -->
              <VCol cols="12">
                <VTextarea
                  v-model="form.details"
                  label="Observaciones Técnicas / Accesorios Faltantes"
                  placeholder="Ej: Equipo probado 2 hrs de video OK. Falta cargador de 65W."
                  rows="2"
                  density="compact"
                />
              </VCol>

              <!-- Botón Gigante de Acción -->
              <VCol cols="12" class="pt-2">
                <VBtn
                  block
                  color="success"
                  size="large"
                  type="submit"
                  :loading="isSubmitting"
                  :disabled="
                    isSubmitting ||
                    !form.serial ||
                    (serialStatus !== 'found' && !confirmNewSerial)
                  "
                  class="text-subtitle-1 text-sm-h6 font-weight-bold py-3"
                >
                  <VIcon start icon="ri-check-line" size="22" />
                  {{ $vuetify.display.xs ? 'GUARDAR Y CONTINUAR' : 'GUARDAR EQUIPO Y CONTINUAR (Enter)' }}
                </VBtn>
              </VCol>
            </VRow>
          </VForm>
        </VCard>
      </VCol>

      <!-- 3. Cola Pendiente EN_TESTEO + Historial Reciente -->
      <VCol cols="12" lg="4">
        <VCard class="pa-4">
          <div class="d-flex align-center justify-space-between mb-2">
            <VTabs v-model="rightTab" density="compact" color="primary">
              <VTab value="pending" class="text-caption px-2">
                En Testeo ({{ pendingQueue.length }})
              </VTab>
              <VTab value="recent" class="text-caption px-2">
                Testeados ({{ recentUnits.length }})
              </VTab>
            </VTabs>
            <VBtn icon size="x-small" variant="text" @click="refreshStats">
              <VIcon icon="ri-refresh-line" />
            </VBtn>
          </div>

          <VDivider class="mb-2" />

          <!-- TAB 1: COLA EN_TESTEO (1 clic para cargar) -->
          <template v-if="rightTab === 'pending'">
            <div
              v-if="pendingQueue.length === 0"
              class="text-center py-8 text-medium-emphasis"
            >
              <VIcon
                icon="ri-checkbox-circle-line"
                size="48"
                color="success"
                class="mb-2"
              />
              <p class="text-body-2 mb-0">
                Sin equipos pendientes en cola EN_TESTEO.
              </p>
            </div>

            <VList
              v-else
              lines="two"
              density="compact"
              class="pa-0"
              style="max-height: 560px; overflow-y: auto"
            >
              <VListItem
                v-for="unit in pendingQueue"
                :key="unit.id"
                class="px-2 border-b cursor-pointer"
                :active="form.serial === unit.serial"
                @click="selectUnitForTesting(unit, true)"
              >
                <template #prepend>
                  <VAvatar
                    size="34"
                    color="warning"
                    variant="tonal"
                    class="me-2"
                  >
                    <VIcon icon="ri-tools-line" size="18" />
                  </VAvatar>
                </template>

                <VListItemTitle
                  class="d-flex align-center justify-space-between"
                >
                  <span class="font-weight-bold text-body-2">{{
                    unit.serial
                  }}</span>
                  <VChip size="x-small" color="primary" variant="tonal">
                    {{ unit.branch?.code || "DEP" }}
                  </VChip>
                </VListItemTitle>

                <VListItemSubtitle class="text-caption mt-1">
                  <div>
                    {{ unit.product?.brand_name }}
                    {{ unit.product?.model_name }}
                  </div>
                  <div class="text-primary">Clic para cargar en mesa</div>
                </VListItemSubtitle>
              </VListItem>
            </VList>
          </template>

          <!-- TAB 2: ÚLTIMOS TESTEADOS -->
          <template v-else>
            <div
              v-if="recentUnits.length === 0"
              class="text-center py-8 text-medium-emphasis"
            >
              <VIcon icon="ri-inbox-line" size="48" class="mb-2" />
              <p class="text-body-2">
                Aún no has procesado equipos en esta sesión.
              </p>
            </div>

            <VList
              v-else
              lines="two"
              density="compact"
              class="pa-0"
              style="max-height: 560px; overflow-y: auto"
            >
              <VListItem
                v-for="unit in recentUnits"
                :key="unit.id"
                class="px-2 border-b"
              >
                <template #prepend>
                  <VAvatar
                    size="36"
                    color="primary"
                    variant="tonal"
                    class="me-2"
                  >
                    <span class="text-caption font-weight-bold">{{
                      unit.condition_grade
                    }}</span>
                  </VAvatar>
                </template>

                <VListItemTitle
                  class="d-flex align-center justify-space-between"
                >
                  <span class="font-weight-bold text-body-2">{{
                    unit.serial
                  }}</span>
                  <VChip
                    size="x-small"
                    :color="statusBadgeColor(unit.status)"
                    variant="flat"
                  >
                    {{ unit.status }}
                  </VChip>
                </VListItemTitle>

                <VListItemSubtitle class="text-caption mt-1">
                  <div>
                    {{ unit.product?.model_name }} •
                    {{ unit.variant?.cpu || "" }}
                    {{ unit.variant?.ram_gb ? unit.variant.ram_gb + "GB" : "" }}
                  </div>
                  <div class="text-medium-emphasis">
                    {{ unit.tested_at }} • {{ unit.branch?.name }}
                  </div>
                </VListItemSubtitle>
              </VListItem>
            </VList>
          </template>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
