<script setup>
const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  unit: {
    type: Object,
    default: null,
  },
});

const emit = defineEmits(["update:isDialogVisible", "unitUpdated"]);

const activeTab = ref("specs");
const toast = useMaterializeToast();

const isProcessing = ref(false);
const rejectDialog = ref(false);
const rejectReason = ref("");

// Corrección auditada de serial
const correctSerialDialog = ref(false);
const isCorrectingSerial = ref(false);
const newSerialInput = ref("");
const serialReasonInput = ref("");
const saveOldAsAlias = ref(true);

const currentUser = computed(() => {
  if (typeof localStorage === "undefined") return null;
  try {
    return JSON.parse(localStorage.getItem("user") || "null");
  } catch (e) {
    return null;
  }
});

const canApprove = computed(() => {
  const user = currentUser.value;
  if (!user) return false;
  return (
    user.role?.name === "Super-Admin" ||
    (user.permissions || []).includes("aprobar_testing")
  );
});

const canApproveCorrections = computed(() => {
  const user = currentUser.value;
  if (!user) return false;
  return (
    user.role?.name === "Super-Admin" ||
    user.role?.name === "Gerencia General" ||
    (user.permissions || []).includes("aprobar_correcciones")
  );
});

const canRequestCorrections = computed(() => false);
const { hasAnyPermission } = usePermissions();
const canUploadPhotos = computed(() =>
  hasAnyPermission(["registrar_testing", "registrar_lotes", "editar_lotes"]),
);

const canCorrectSerial = computed(
  () => canApproveCorrections.value || canRequestCorrections.value,
);

const formatDuration = (seconds) => {
  if (!seconds || seconds <= 0) return "N/A";
  const mins = Math.floor(seconds / 60);
  const secs = seconds % 60;
  return mins > 0 ? `${mins}m ${secs}s` : `${secs}s`;
};

const unitPhotos = ref([]);
const isUploadingPhoto = ref(false);
const photoInputRef = ref(null);

const loadUnitPhotos = async () => {
  if (!props.unit?.id) return;
  try {
    const res = await $api(`/inventory-units/${props.unit.id}/photos`, { method: "GET" });
    unitPhotos.value = Array.isArray(res?.data) ? res.data : [];
  } catch {
    unitPhotos.value = [];
  }
};

const handlePhotoUpload = async (event) => {
  const file = event?.target?.files?.[0];
  if (!file || !props.unit?.id) return;
  try {
    isUploadingPhoto.value = true;
    const fd = new FormData();
    fd.append("photo", file);
    fd.append("stage", "TESTEO");
    await $api(`/inventory-units/${props.unit.id}/photos`, {
      method: "POST",
      body: fd,
    });
    toast.showSuccess("Fotografía adjuntada al equipo", "Foto Guardada");
    await loadUnitPhotos();
  } catch (error) {
    toast.showError(error?._data?.message || "No se pudo subir la fotografía", "Error");
  } finally {
    isUploadingPhoto.value = false;
    if (event?.target) event.target.value = "";
  }
};

watch(
  () => [props.isDialogVisible, props.unit?.id],
  ([open, id]) => {
    if (open && id) loadUnitPhotos();
  },
  { immediate: true },
);

const openCorrectSerialDialog = () => {
  newSerialInput.value = "";
  serialReasonInput.value = "";
  saveOldAsAlias.value = true;
  correctSerialDialog.value = true;
};

const submitSerialCorrection = async () => {
  if (!props.unit?.id || !newSerialInput.value.trim() || !serialReasonInput.value.trim() || isCorrectingSerial.value) {
    return;
  }
  try {
    isCorrectingSerial.value = true;
    if (canApproveCorrections.value) {
      const response = await $api(`/inventory-units/${props.unit.id}/serial`, {
        method: "PATCH",
        body: {
          new_serial: newSerialInput.value.trim().toUpperCase(),
          reason: serialReasonInput.value.trim(),
          save_old_as_alias: saveOldAsAlias.value,
        },
      });
      toast.showSuccess(response?.message || "Serial corregido correctamente", "Corrección Auditada");
      correctSerialDialog.value = false;
      emit("unitUpdated", response?.data || null);
      if (typeof loadAuditHistory === "function") {
        loadAuditHistory();
      }
    } else {
      const response = await $api("/correction-requests", {
        method: "POST",
        body: {
          type: "CORRECCION_SERIAL",
          inventory_unit_id: props.unit.id,
          new_value: newSerialInput.value.trim().toUpperCase(),
          reason: serialReasonInput.value.trim(),
        },
      });
      toast.showSuccess(
        response?.message || "Solicitud enviada a Gerencia General para autorización",
        "Solicitud Enviada",
      );
      correctSerialDialog.value = false;
    }
  } catch (error) {
    toast.showError(error?._data?.message || "No se pudo procesar la corrección", "Error");
  } finally {
    isCorrectingSerial.value = false;
  }
};

const canBeReviewed = computed(() => {
  const unit = props.unit;
  return (
    !!unit &&
    !!unit.tested_at &&
    ["DISPONIBLE", "DISPONIBLE_CON_DETALLE"].includes(unit.status)
  );
});

// Colores según los estados operativos
const getStatusBadge = (status) => {
  switch (status) {
    case "DISPONIBLE":
      return {
        text: "Disponible / Listo",
        color: "success",
        icon: "ri-checkbox-circle-line",
      };
    case "DISPONIBLE_CON_DETALLE":
      return {
        text: "Con Detalle Estético",
        color: "warning",
        icon: "ri-alert-line",
      };
    case "EN_REPARACION":
      return {
        text: "No Enciende / Diagnóstico Taller",
        color: "deep-purple",
        icon: "ri-tools-line",
      };
    case "FALLA_SISTEMA":
      return {
        text: "Falla de Sistema / SO",
        color: "cyan",
        icon: "ri-error-warning-line",
      };
    case "RESERVADO":
      return {
        text: "Reservado (Apartado)",
        color: "info",
        icon: "ri-bookmark-3-line",
      };
    case "EN_GARANTIA":
      return {
        text: "En Garantía / Custodia Taller",
        color: "indigo",
        icon: "ri-shield-check-line",
      };
    case "EN_ESPERA_REPUESTO":
      return {
        text: "Espera Repuesto",
        color: "teal",
        icon: "ri-time-line",
      };
    case "EN_TESTEO":
      return {
        text: "En Testeo Batería",
        color: "deep-orange",
        icon: "ri-battery-charge-line",
      };
    case "PARA_REPUESTO":
      return {
        text: "Para Repuesto / Donante",
        color: "pink",
        icon: "ri-cpu-line",
      };
    case "SIN_SOLUCION":
      return {
        text: "Baja Técnica / Sin Solución",
        color: "error",
        icon: "ri-close-circle-line",
      };
    case "USADO_POR_GARANTIA":
      return {
        text: "Usado por Garantía",
        color: "info",
        icon: "ri-shield-user-line",
      };
    case "EN_TRANSITO":
      return {
        text: "En Tránsito / Traspaso",
        color: "purple",
        icon: "ri-truck-line",
      };
    case "VENDIDO":
      return {
        text: "Vendido / Entregado",
        color: "secondary",
        icon: "ri-shopping-cart-2-line",
      };
    case "USO_INTERNO":
      return {
        text: "Uso Interno / TI",
        color: "blue-grey",
        icon: "ri-user-settings-line",
      };
    default:
      return {
        text: status || "Desconocido",
        color: "secondary",
        icon: "ri-information-line",
      };
  }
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

const getBatteryColor = (health) => {
  if (!health) return "secondary";
  if (health >= 80) return "success";
  if (health >= 60) return "warning";
  return "error";
};

const copyToClipboard = (text, label = "Serial") => {
  if (!text) return;
  navigator.clipboard.writeText(text);
  toast.showSuccess(`${label} copiado al portapapeles: ${text}`, "Copiado");
};

const printSticker = () => {
  toast.showInfo(
    `Preparando etiqueta técnica para ${props.unit?.serial}...`,
    "Impresión de Ticket",
  );
  window.print();
};

const approveUnit = async () => {
  if (!canBeReviewed.value || isProcessing.value) return;

  try {
    isProcessing.value = true;
    const response = await $api(`/testing/${props.unit.id}/approve`, {
      method: "POST",
    });
    toast.showSuccess(
      response?.message || "Unidad aprobada para la venta",
      "Aprobación de Calidad",
    );
    emit("unitUpdated", response?.data || null);
  } catch (error) {
    toast.showError(
      error?.data?.message || "No se pudo aprobar la unidad",
      "Error",
    );
  } finally {
    isProcessing.value = false;
  }
};

const rejectUnit = async () => {
  if (!rejectReason.value.trim() || isProcessing.value) return;

  try {
    isProcessing.value = true;
    const response = await $api(`/testing/${props.unit.id}/reject`, {
      method: "POST",
      body: { reason: rejectReason.value.trim() },
    });
    toast.showSuccess(
      response?.message || "Unidad rechazada en calidad",
      "Aprobación de Calidad",
    );
    rejectDialog.value = false;
    rejectReason.value = "";
    emit("unitUpdated", response?.data || null);
  } catch (error) {
    toast.showError(
      error?.data?.message || "No se pudo rechazar la unidad",
      "Error",
    );
  } finally {
    isProcessing.value = false;
  }
};

// Historial y Auditoría de Movimientos
const auditData = ref({ movements: [], grade_history: [] });
const isLoadingAudit = ref(false);

const loadAuditHistory = async () => {
  if (!props.unit?.id) return;
  try {
    isLoadingAudit.value = true;
    const res = await $api(`/inventory-units/${props.unit.id}/movements`);
    auditData.value = res?.data || { movements: [], grade_history: [] };
  } catch (error) {
    console.error("Error al cargar historial de auditoría:", error);
  } finally {
    isLoadingAudit.value = false;
  }
};

watch(
  () => props.isDialogVisible,
  (visible) => {
    if (visible && props.unit?.id) {
      loadAuditHistory();
    }
  },
);

watch(
  () => props.unit?.id,
  (newId) => {
    if (newId && props.isDialogVisible) {
      loadAuditHistory();
    }
  },
);

const formatDate = (isoString) => {
  if (!isoString) return "N/A";
  const d = new Date(isoString);
  return d.toLocaleString("es-BO", {
    day: "2-digit",
    month: "2-digit",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
};

const getMovementBadge = (type) => {
  switch (type) {
    case "INGRESO_LOTE":
      return {
        text: "Ingreso por Lote",
        color: "primary",
        icon: "ri-inbox-archive-line",
      };
    case "TESTEO_INICIAL":
      return {
        text: "Testeo Técnico Inicial",
        color: "info",
        icon: "ri-flask-line",
      };
    case "RETESTEO":
      return { text: "Re-testeo", color: "indigo", icon: "ri-refresh-line" };
    case "APROBACION_CALIDAD":
      return {
        text: "Aprobación Calidad",
        color: "success",
        icon: "ri-shield-check-line",
      };
    case "RECHAZO_CALIDAD":
      return {
        text: "Rechazo Calidad",
        color: "error",
        icon: "ri-close-circle-line",
      };
    case "TRASPASO_DESPACHO":
      return {
        text: "Despacho de Traspaso",
        color: "purple",
        icon: "ri-truck-line",
      };
    case "TRASPASO_RECEPCION":
      return {
        text: "Recepción de Traspaso",
        color: "teal",
        icon: "ri-checkbox-circle-line",
      };
    case "TRASPASO_CANCELADO":
      return {
        text: "Traspaso Cancelado",
        color: "warning",
        icon: "ri-arrow-go-back-line",
      };
    case "VENTA":
      return {
        text: "Venta a Cliente",
        color: "success",
        icon: "ri-shopping-bag-line",
      };
    case "SALIDA_ANULADA":
      return {
        text: "Salida Anulada",
        color: "warning",
        icon: "ri-arrow-go-back-line",
      };
    case "BAJA_TECNICA":
      return {
        text: "Baja Técnica",
        color: "error",
        icon: "ri-delete-bin-line",
      };
    case "USO_DONANTE":
      return {
        text: "Uso Donante / Repuestos",
        color: "pink",
        icon: "ri-cpu-line",
      };
    case "CORRECCION_MODELO_TESTEO":
      return {
        text: "Corrección de Modelo (Testeo)",
        color: "info",
        icon: "ri-edit-box-line",
      };
    case "CORRECCION_SERIAL_TESTEO":
      return {
        text: "Corrección de Serial (Testeo)",
        color: "error",
        icon: "ri-barcode-box-line",
      };
    case "RECLAMO_TESTEO_SUCURSAL":
      return {
        text: "Reclamo en Testeo (Sucursal)",
        color: "purple",
        icon: "ri-map-pin-user-line",
      };
    case "CORRECCION_SERIAL":
      return {
        text: "Corrección de Serial",
        color: "info",
        icon: "ri-edit-2-line",
      };
    default:
      return { text: type, color: "secondary", icon: "ri-history-line" };
  }
};
</script>

<template>
  <VDialog
    :model-value="isDialogVisible"
    max-width="900"
    :fullscreen="$vuetify.display.xs"
    @update:model-value="(val) => emit('update:isDialogVisible', val)"
  >
    <DialogCloseBtn
      v-if="!$vuetify.display.xs"
      variant="text"
      size="default"
      @click="emit('update:isDialogVisible', false)"
    />

    <VCard
      v-if="unit"
      class="d-flex flex-column"
      :style="$vuetify.display.xs ? 'height: 100vh;' : 'max-height: 90vh;'"
    >
      <div class="pa-4 pa-sm-6 pb-0 flex-shrink-0">
        <!-- Botón cerrar visible en móvil fullscreen -->
        <div v-if="$vuetify.display.xs" class="d-flex justify-end mb-1">
          <VBtn
            icon="ri-close-line"
            variant="text"
            size="small"
            @click="emit('update:isDialogVisible', false)"
          />
        </div>

      <!-- Encabezado con Icono y Estado Operativo -->
      <div class="text-center mb-5">
        <VAvatar size="52" color="primary" variant="tonal" class="mb-2">
          <VIcon icon="ri-barcode-box-line" size="30" />
        </VAvatar>
        <div class="d-flex flex-wrap align-center justify-center gap-2 mb-1">
          <h4 class="text-h5 text-sm-h4 font-weight-bold">
            {{ unit.product?.model_name || "Unidad Serializada" }}
          </h4>
          <VChip
            :color="getGradeColor(unit.condition_grade)"
            size="small"
            class="font-weight-bold"
          >
            CAT {{ unit.condition_grade }}
          </VChip>
        </div>
        <p class="text-body-2 text-sm-body-1 text-medium-emphasis mb-3">
          {{ unit.product?.brand_name }} &bull;
          {{ unit.product?.category_name }} &bull; {{ unit.branch?.name }}
        </p>

        <!-- Barra de Estados y Copiar Serial -->
        <div class="d-flex flex-wrap align-center justify-center gap-2">
          <VChip
            :color="getStatusBadge(unit.status).color"
            variant="flat"
            class="font-weight-medium px-3"
          >
            <VIcon :icon="getStatusBadge(unit.status).icon" size="16" class="me-2 flex-shrink-0" />
            <span>{{ getStatusBadge(unit.status).text }}</span>
          </VChip>

          <VChip
            variant="outlined"
            color="primary"
            class="cursor-pointer px-3"
            @click="copyToClipboard(unit.serial, 'Serial Principal')"
          >
            <VIcon icon="ri-file-copy-line" size="16" class="me-2 flex-shrink-0" />
            <span class="font-weight-bold me-1">S/N:</span>
            <span>{{ unit.serial }}</span>
          </VChip>

          <VBtn
            v-if="canCorrectSerial"
            size="small"
            variant="tonal"
            :color="canApproveCorrections ? 'info' : 'warning'"
            @click="openCorrectSerialDialog"
          >
            <VIcon icon="ri-edit-2-line" size="16" class="me-1 flex-shrink-0" />
            {{ canApproveCorrections ? 'Corregir Serial' : 'Solicitar Corrección' }}
          </VBtn>

          <VChip
            v-if="unit.serial_alias"
            variant="outlined"
            color="info"
            size="small"
            class="cursor-pointer px-3"
            @click="copyToClipboard(unit.serial_alias, 'Serial Alias')"
          >
            <VIcon icon="ri-history-line" size="15" class="me-1 flex-shrink-0" />
            <span class="font-weight-bold me-1">Alias:</span>
            <span>{{ unit.serial_alias }}</span>
          </VChip>

          <VChip
            v-if="unit.serial_tapa && unit.serial_tapa !== unit.serial"
            variant="outlined"
            color="secondary"
            class="cursor-pointer px-3"
            @click="copyToClipboard(unit.serial_tapa, 'Serial Tapa')"
          >
            <VIcon icon="ri-file-copy-line" size="15" class="me-1 flex-shrink-0" />
            <span class="font-weight-bold me-1">Tapa:</span>
            <span>{{ unit.serial_tapa }}</span>
          </VChip>
        </div>
      </div>

      <VDivider class="mb-3" />

      <!-- Pestañas de Detalle Técnico -->
      <VTabs
        v-model="activeTab"
        show-arrows
        center-active
        align-tabs="center"
        color="primary"
        class="mb-5 unit-detail-tabs"
      >
        <VTab value="specs">
          <VIcon icon="ri-cpu-line" size="18" class="me-2 flex-shrink-0" />
          <span>Hardware & Specs</span>
        </VTab>
        <VTab value="quality">
          <VIcon icon="ri-battery-2-charge-line" size="18" class="me-2 flex-shrink-0" />
          <span>Batería & Testeo</span>
        </VTab>
        <VTab value="warranty">
          <VIcon icon="ri-shield-check-line" size="18" class="me-2 flex-shrink-0" />
          <span>Garantía & Precios</span>
        </VTab>
        <VTab value="trace">
          <VIcon icon="ri-history-line" size="18" class="me-2 flex-shrink-0" />
          <span>Trazabilidad</span>
        </VTab>
      </VTabs>
      </div>

      <VCardText class="pa-4 pa-sm-6 pt-3 flex-grow-1 overflow-y-auto">
      <VWindow v-model="activeTab">
        <!-- PESTAÑA 1: HARDWARE Y ESPECIFICACIONES -->
        <VWindowItem value="specs">
          <VRow>
            <!-- Hardware Principal -->
            <VCol cols="12" md="6">
              <VCard variant="tonal" color="primary" class="pa-4 h-100">
                <h6
                  class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center"
                >
                  <VIcon icon="ri-hard-drive-2-line" class="me-2" />
                  Variante Técnica de Hardware
                </h6>
                <VList density="compact" class="bg-transparent pa-0">
                  <VListItem class="px-0">
                    <template #prepend>
                      <VIcon
                        icon="ri-cpu-line"
                        size="20"
                        class="me-2 text-primary"
                      />
                    </template>
                    <VListItemTitle class="font-weight-medium"
                      >Procesador (CPU)</VListItemTitle
                    >
                    <VListItemSubtitle
                      class="text-body-2 font-weight-bold text-high-emphasis"
                    >
                      {{ unit.variant?.cpu || "No especificado" }}
                    </VListItemSubtitle>
                  </VListItem>

                  <VListItem class="px-0">
                    <template #prepend>
                      <VIcon
                        icon="ri-ram-line"
                        size="20"
                        class="me-2 text-primary"
                      />
                    </template>
                    <VListItemTitle class="font-weight-medium"
                      >Memoria RAM</VListItemTitle
                    >
                    <VListItemSubtitle
                      class="text-body-2 font-weight-bold text-high-emphasis"
                    >
                      {{
                        unit.variant?.ram_gb
                          ? unit.variant.ram_gb + " GB"
                          : "N/A"
                      }}
                    </VListItemSubtitle>
                  </VListItem>

                  <VListItem class="px-0">
                    <template #prepend>
                      <VIcon
                        icon="ri-database-2-line"
                        size="20"
                        class="me-2 text-primary"
                      />
                    </template>
                    <VListItemTitle class="font-weight-medium"
                      >Almacenamiento</VListItemTitle
                    >
                    <VListItemSubtitle
                      class="text-body-2 font-weight-bold text-high-emphasis"
                    >
                      {{ unit.variant?.storage_capacity }}
                      {{ unit.variant?.storage_type }}
                    </VListItemSubtitle>
                  </VListItem>

                  <VListItem class="px-0">
                    <template #prepend>
                      <VIcon
                        icon="ri-mac-line"
                        size="20"
                        class="me-2 text-primary"
                      />
                    </template>
                    <VListItemTitle class="font-weight-medium"
                      >Gráficos (GPU)</VListItemTitle
                    >
                    <VListItemSubtitle
                      class="text-body-2 font-weight-bold text-high-emphasis"
                    >
                      {{ unit.variant?.gpu || "Integrada" }}
                    </VListItemSubtitle>
                  </VListItem>

                  <VListItem class="px-0">
                    <template #prepend>
                      <VIcon
                        icon="ri-barcode-line"
                        size="20"
                        class="me-2 text-primary"
                      />
                    </template>
                    <VListItemTitle class="font-weight-medium"
                      >SKU Técnico Variante</VListItemTitle
                    >
                    <VListItemSubtitle
                      class="text-caption font-family-monospace text-high-emphasis"
                    >
                      {{ unit.variant?.sku || "N/A" }}
                    </VListItemSubtitle>
                  </VListItem>
                </VList>
              </VCard>
            </VCol>

            <!-- Ficha Técnica / Chasis Specs -->
            <VCol cols="12" md="6">
              <VCard variant="outlined" class="pa-4 h-100">
                <h6
                  class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center"
                >
                  <VIcon
                    icon="ri-information-line"
                    class="me-2 text-secondary"
                  />
                  Ficha de Chasis y Modelo
                </h6>
                <VList density="compact" class="bg-transparent pa-0">
                  <VListItem class="px-0">
                    <VListItemTitle class="text-caption text-medium-emphasis"
                      >Gama Comercial</VListItemTitle
                    >
                    <VListItemSubtitle class="text-body-2 font-weight-bold">
                      <VChip
                        size="x-small"
                        color="info"
                        class="text-uppercase font-weight-bold"
                      >
                        {{ unit.product?.commercial_tier || "Estándar" }}
                      </VChip>
                    </VListItemSubtitle>
                  </VListItem>

                  <VListItem class="px-0">
                    <VListItemTitle class="text-caption text-medium-emphasis"
                      >Factor de Forma</VListItemTitle
                    >
                    <VListItemSubtitle class="text-body-2 font-weight-bold">
                      {{ unit.product?.form_factor || "Laptop" }}
                    </VListItemSubtitle>
                  </VListItem>

                  <VListItem class="px-0">
                    <VListItemTitle class="text-caption text-medium-emphasis"
                      >SKU Base Catálogo</VListItemTitle
                    >
                    <VListItemSubtitle
                      class="text-caption font-family-monospace"
                    >
                      {{ unit.product?.sku_base }}
                    </VListItemSubtitle>
                  </VListItem>

                  <!-- Atributos dinámicos del chasis (JSONB) -->
                  <template
                    v-if="
                      unit.product?.specs &&
                      Object.keys(unit.product.specs).length > 0
                    "
                  >
                    <VDivider class="my-2" />
                    <div
                      class="text-caption font-weight-bold mb-1 text-medium-emphasis"
                    >
                      Atributos del Modelo:
                    </div>
                    <div class="d-flex flex-wrap gap-1">
                      <VChip
                        v-for="(val, key) in unit.product.specs"
                        :key="key"
                        size="x-small"
                        variant="tonal"
                      >
                        <strong>{{ key }}:</strong>&nbsp;{{ val }}
                      </VChip>
                    </div>
                  </template>
                </VList>
              </VCard>
            </VCol>
          </VRow>
        </VWindowItem>

        <!-- PESTAÑA 2: BATERÍA Y TESTEO FÍSICO -->
        <VWindowItem value="quality">
          <VRow>
            <!-- Salud de Batería -->
            <VCol cols="12" md="6">
              <VCard variant="outlined" class="pa-4 text-center h-100">
                <h6 class="text-subtitle-1 font-weight-bold mb-3">
                  Diagnóstico de Batería
                </h6>

                <div
                  v-if="
                    unit.battery_health !== null &&
                    unit.battery_health !== undefined
                  "
                  class="my-3"
                >
                  <VProgressCircular
                    :model-value="unit.battery_health"
                    :color="getBatteryColor(unit.battery_health)"
                    size="110"
                    width="10"
                    class="font-weight-bold text-h5"
                  >
                    {{ unit.battery_health }}%
                  </VProgressCircular>
                  <p class="text-caption mt-2 text-medium-emphasis">
                    Capacidad Retenida
                  </p>
                </div>
                <div v-else class="text-medium-emphasis py-6">
                  <VIcon icon="ri-battery-low-line" size="40" class="mb-2" />
                  <p>
                    No aplica o no registrada (Equipo de escritorio / Monitor)
                  </p>
                </div>

                <div class="d-flex justify-space-around mt-4 pt-2 border-t">
                  <div>
                    <span class="text-caption text-medium-emphasis d-block"
                      >Ciclos de Carga</span
                    >
                    <span class="text-h6 font-weight-bold">{{
                      unit.battery_cycles !== null ? unit.battery_cycles : "N/A"
                    }}</span>
                  </div>
                  <div>
                    <span class="text-caption text-medium-emphasis d-block"
                      >Cobertura Garantía</span
                    >
                    <span class="text-h6 font-weight-bold text-primary">
                      {{
                        unit.warranty?.battery_label ||
                        (unit.warranty?.battery_months
                          ? unit.warranty.battery_months + "m"
                          : "0m")
                      }}
                    </span>
                  </div>
                </div>
              </VCard>
            </VCol>

            <!-- Defectos y Observaciones -->
            <VCol cols="12" md="6">
              <VCard variant="outlined" class="pa-4 h-100">
                <h6
                  class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center"
                >
                  <VIcon icon="ri-bug-line" class="me-2 text-warning" />
                  Observaciones & Defectos de Testeo
                </h6>

                <div class="mb-4">
                  <span
                    class="text-caption font-weight-bold d-block mb-1 text-medium-emphasis"
                    >Defectos Registrados:</span
                  >
                  <div
                    v-if="unit.defects && unit.defects.length > 0"
                    class="d-flex flex-wrap gap-1"
                  >
                    <VChip
                      v-for="(def, idx) in unit.defects"
                      :key="idx"
                      size="small"
                      color="warning"
                      variant="tonal"
                    >
                      <VIcon start icon="ri-alert-line" size="14" />
                      {{ def }}
                    </VChip>
                  </div>
                  <p
                    v-else
                    class="text-caption text-success font-weight-medium"
                  >
                    <VIcon
                      icon="ri-checkbox-circle-fill"
                      size="16"
                      class="me-1"
                    />
                    Sin defectos funcionales ni estéticos reportados
                  </p>
                </div>

                <div>
                  <span
                    class="text-caption font-weight-bold d-block mb-1 text-medium-emphasis"
                    >Detalles / Nota Libre:</span
                  >
                  <p
                    class="text-body-2 bg-grey-lighten-4 pa-2 rounded text-high-emphasis"
                  >
                    {{
                      unit.details || "Sin observaciones técnicas adicionales."
                    }}
                  </p>
                </div>
              </VCard>
            </VCol>
          </VRow>
        </VWindowItem>

        <!-- PESTAÑA 3: GARANTÍA Y PRECIOS -->
        <VWindowItem value="warranty">
          <VRow>
            <!-- Cobertura de Garantía Calculada -->
            <VCol cols="12" md="6">
              <VCard variant="tonal" color="success" class="pa-4 h-100">
                <h6
                  class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center"
                >
                  <VIcon icon="ri-shield-star-line" class="me-2" />
                  Garantía Automatizada (Regla Vigente)
                </h6>

                <div
                  class="d-flex align-center justify-space-between mb-4 pa-3 bg-white rounded shadow-sm"
                >
                  <div>
                    <span class="text-caption text-medium-emphasis d-block"
                      >Garantía de Hardware</span
                    >
                    <span class="text-h5 font-weight-bold text-success">
                      {{ unit.warranty?.hardware_months }} Meses
                      <span class="text-caption text-medium-emphasis"
                        >({{
                          (unit.warranty?.hardware_months / 12).toFixed(1)
                        }}
                        años)</span
                      >
                    </span>
                  </div>
                  <VIcon
                    icon="ri-shield-check-fill"
                    size="36"
                    color="success"
                  />
                </div>

                <div
                  class="d-flex align-center justify-space-between mb-4 pa-3 bg-white rounded shadow-sm"
                >
                  <div>
                    <span class="text-caption text-medium-emphasis d-block"
                      >Garantía de Batería</span
                    >
                    <span
                      class="text-h6 font-weight-bold"
                      :class="
                        unit.warranty?.battery_months > 0
                          ? 'text-primary'
                          : 'text-secondary'
                      "
                    >
                      {{
                        unit.warranty?.battery_label ||
                        (unit.warranty?.battery_months
                          ? unit.warranty.battery_months + " Meses"
                          : "Sin cobertura")
                      }}
                    </span>
                  </div>
                  <VIcon
                    icon="ri-battery-charge-line"
                    size="36"
                    :color="
                      unit.warranty?.battery_months > 0
                        ? 'primary'
                        : 'secondary'
                    "
                  />
                </div>

                <div
                  v-if="unit.warranty?.observations"
                  class="pa-2 bg-white rounded text-caption text-medium-emphasis"
                >
                  <strong>Regla de negocio aplicada:</strong>
                  {{ unit.warranty.observations }}
                </div>
              </VCard>
            </VCol>

            <!-- Precios y Finanzas -->
            <VCol cols="12" md="6">
              <VCard variant="outlined" class="pa-4 h-100">
                <h6
                  class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center"
                >
                  <VIcon
                    icon="ri-money-dollar-circle-line"
                    class="me-2 text-primary"
                  />
                  Precios y Valor Comercial
                </h6>

                <div class="pa-4 bg-grey-lighten-4 rounded text-center mb-4">
                  <span class="text-caption text-medium-emphasis d-block">
                    Precio Vigente de Venta ({{
                      unit.currency || unit.branch?.currency || "BOB"
                    }})
                  </span>
                  <span class="text-h4 font-weight-bold text-primary">
                    <template v-if="unit.price">
                      {{
                        (unit.currency_symbol ||
                          (unit.branch?.currency === "PEN" ? "S/" : "Bs.")) ===
                        "S/"
                          ? "S/ " + Number(unit.price).toLocaleString("es-PE")
                          : Number(unit.price).toLocaleString("es-BO") + " Bs."
                      }}
                    </template>
                    <template v-else> Por Asignar </template>
                  </span>
                  <div v-if="unit.price_override" class="mt-1">
                    <VChip size="x-small" color="warning" variant="flat">
                      Precio Especial Autorizado
                    </VChip>
                  </div>
                  <div v-else class="text-caption text-medium-emphasis mt-1">
                    Calculado por Matriz
                    {{
                      (unit.currency || unit.branch?.currency) === "PEN"
                        ? "Perú (PEN)"
                        : "Bolivia (BOB)"
                    }}
                    (Variante &times; CAT {{ unit.condition_grade }})
                  </div>
                </div>

                <div
                  v-if="unit.cost"
                  class="d-flex justify-space-between text-body-2 px-2"
                >
                  <span class="text-medium-emphasis"
                    >Costo de Importación / Ingreso:</span
                  >
                  <span class="font-weight-bold">
                    {{
                      (unit.currency_symbol ||
                        (unit.branch?.currency === "PEN" ? "S/" : "Bs.")) ===
                      "S/"
                        ? "S/ " + Number(unit.cost).toLocaleString("es-PE")
                        : Number(unit.cost).toLocaleString("es-BO") + " Bs."
                    }}
                  </span>
                </div>
              </VCard>
            </VCol>
          </VRow>
        </VWindowItem>

        <!-- PESTAÑA 4: TRAZABILIDAD Y RESPONSABLES -->
        <VWindowItem value="trace">
          <VRow>
            <VCol cols="12" md="6">
              <VCard variant="outlined" class="pa-4">
                <h6
                  class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center"
                >
                  <VIcon
                    icon="ri-user-settings-line"
                    class="me-2 text-primary"
                  />
                  Testeo Técnico
                </h6>
                <p class="text-body-2 mb-1">
                  <strong>Técnico Encargado:</strong>
                  {{ unit.tester?.name || "Técnico de Mesa" }}
                </p>
                <p class="text-body-2 mb-1">
                  <strong>Email:</strong> {{ unit.tester?.email || "N/A" }}
                </p>
                <p class="text-body-2 mb-1">
                  <strong>Fecha de Testeo:</strong>
                  {{ unit.tested_at || "Pendiente" }}
                </p>
                <p v-if="unit.testing_started_at || unit.testing_duration_seconds" class="text-body-2 mb-0">
                  <strong>Tiempo Individual:</strong>
                  {{ formatDuration(unit.testing_duration_seconds) }}
                  <span v-if="unit.testing_started_at" class="text-caption text-medium-emphasis">
                    (Inicio: {{ unit.testing_started_at }})
                  </span>
                </p>
              </VCard>
            </VCol>

            <VCol cols="12" md="6">
              <VCard variant="outlined" class="pa-4">
                <h6
                  class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center"
                >
                  <VIcon icon="ri-shield-check-line" class="me-2 text-success" />
                  Estado Comercial (Registro Directo)
                </h6>
                <div class="mb-2">
                  <VChip
                    :color="
                      ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'].includes(unit.status)
                        ? 'success'
                        : 'warning'
                    "
                    size="small"
                    class="font-weight-bold"
                  >
                    <VIcon
                      start
                      :icon="
                        ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'].includes(unit.status)
                          ? 'ri-checkbox-circle-line'
                          : 'ri-tools-line'
                      "
                    />
                    {{
                      ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'].includes(unit.status)
                        ? "Habilitado para Venta / Despacho"
                        : "En Proceso Técnico"
                    }}
                  </VChip>
                </div>
                <p class="text-body-2 mb-1">
                  <strong>Modalidad:</strong> Opción A (Registro Directo)
                </p>
                <p class="text-body-2 mb-0">
                  <strong>Último Registro:</strong>
                  {{ unit.tested_at || unit.approved_at || "Pendiente" }}
                </p>
              </VCard>
            </VCol>

            <VCol cols="12">
              <VCard variant="tonal" color="secondary" class="pa-3">
                <div class="d-flex flex-wrap align-center justify-space-between gap-2">
                  <div>
                    <span class="text-caption font-weight-bold d-block"
                      >Ubicación y Almacén Actual</span
                    >
                    <span class="text-body-2"
                      >{{ unit.branch?.name }} ({{ unit.branch?.code }}) &bull;
                      {{ unit.branch?.city }}</span
                    >
                  </div>
                  <VChip size="small" color="primary">
                    {{
                      unit.branch?.type === "warehouse"
                        ? "Almacén Central"
                        : "Punto de Venta"
                    }}
                  </VChip>
                </div>
              </VCard>
            </VCol>

            <!-- Reclasificaciones de Grado (CAT) si existen -->
            <VCol
              v-if="auditData.grade_history && auditData.grade_history.length"
              cols="12"
            >
              <VCard variant="outlined" class="pa-4">
                <h6
                  class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center"
                >
                  <VIcon
                    icon="ri-exchange-box-line"
                    class="me-2 text-warning"
                  />
                  Historial de Reclasificación Estética (CAT)
                </h6>
                <VTable density="compact" class="text-caption">
                  <thead>
                    <tr>
                      <th>Fecha</th>
                      <th>Grado Origen</th>
                      <th>Nuevo Grado</th>
                      <th>Motivo / Razón</th>
                      <th>Usuario</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr
                      v-for="gradeItem in auditData.grade_history"
                      :key="gradeItem.id"
                    >
                      <td>{{ formatDate(gradeItem.created_at) }}</td>
                      <td>
                        <VChip
                          size="x-small"
                          :color="getGradeColor(gradeItem.from_grade)"
                        >
                          CAT {{ gradeItem.from_grade }}
                        </VChip>
                      </td>
                      <td>
                        <VChip
                          size="x-small"
                          :color="getGradeColor(gradeItem.to_grade)"
                        >
                          CAT {{ gradeItem.to_grade }}
                        </VChip>
                      </td>
                      <td>
                        {{ gradeItem.reason || "Sin motivo especificado" }}
                      </td>
                      <td>{{ gradeItem.user?.name || "Sistema" }}</td>
                    </tr>
                  </tbody>
                </VTable>
              </VCard>
            </VCol>

            <!-- Fotografías de Respaldo (Recepción / Testeo) -->
            <VCol cols="12">
              <VCard variant="outlined" class="pa-4">
                <div class="d-flex flex-wrap align-center justify-space-between gap-2 mb-3">
                  <h6 class="text-subtitle-1 font-weight-bold d-flex align-center mb-0">
                    <VIcon icon="ri-camera-line" class="me-2 text-info" />
                    Fotografías de Respaldo ({{ unitPhotos.length }})
                  </h6>
                  <div v-if="canUploadPhotos">
                    <input
                      ref="photoInputRef"
                      type="file"
                      accept="image/*"
                      capture="environment"
                      class="d-none"
                      @change="handlePhotoUpload"
                    />
                    <VBtn
                      size="small"
                      variant="tonal"
                      color="info"
                      :loading="isUploadingPhoto"
                      @click="photoInputRef?.click()"
                    >
                      <VIcon icon="ri-upload-2-line" size="16" class="me-1" />
                      Adjuntar Foto
                    </VBtn>
                  </div>
                </div>
                <div v-if="unitPhotos.length === 0" class="text-caption text-medium-emphasis">
                  Aún no se adjuntaron fotografías de respaldo para este equipo.
                </div>
                <div v-else class="d-flex flex-wrap gap-3">
                  <a
                    v-for="ph in unitPhotos"
                    :key="ph.id"
                    :href="ph.url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="text-decoration-none"
                  >
                    <VImg
                      :src="ph.url"
                      width="96"
                      height="96"
                      cover
                      class="rounded border"
                    />
                    <div class="text-caption text-center mt-1" style="max-width: 112px;">
                      <div class="font-weight-bold text-truncate">
                        {{ ph.caption || ph.stage }}
                      </div>
                      <div v-if="ph.created_at" class="text-medium-emphasis" style="font-size: 10px;">
                        {{ formatDate(ph.created_at) }}
                      </div>
                      <div v-if="ph.uploader?.name" class="text-medium-emphasis text-truncate" style="font-size: 10px;">
                        {{ ph.uploader.name }}
                      </div>
                    </div>
                  </a>
                </div>
              </VCard>
            </VCol>

            <!-- Historial Unificado de Movimientos de Stock -->
            <VCol cols="12">
              <VCard variant="outlined" class="pa-4">
                <div class="d-flex align-center justify-space-between mb-3">
                  <h6
                    class="text-subtitle-1 font-weight-bold d-flex align-center mb-0"
                  >
                    <VIcon icon="ri-time-line" class="me-2 text-primary" />
                    Historial de Movimientos y Auditoría
                  </h6>
                  <VBtn
                    variant="text"
                    size="small"
                    density="compact"
                    :loading="isLoadingAudit"
                    @click="loadAuditHistory"
                  >
                    <VIcon icon="ri-refresh-line" />
                  </VBtn>
                </div>

                <div v-if="isLoadingAudit" class="text-center py-4">
                  <VProgressCircular indeterminate color="primary" size="28" />
                  <span class="text-caption text-medium-emphasis ms-2"
                    >Cargando historial...</span
                  >
                </div>

                <div
                  v-else-if="
                    !auditData.movements || auditData.movements.length === 0
                  "
                  class="text-center py-4 text-medium-emphasis text-caption"
                >
                  No hay movimientos registrados para esta unidad.
                </div>

                <div
                  v-else
                  class="d-flex flex-column gap-2"
                >
                  <div
                    v-for="mov in auditData.movements"
                    :key="mov.id"
                    class="d-flex align-start gap-3 pa-3 border rounded"
                  >
                    <VAvatar
                      size="34"
                      :color="getMovementBadge(mov.movement_type).color"
                      variant="tonal"
                      class="flex-shrink-0 mt-1"
                    >
                      <VIcon
                        size="18"
                        :icon="getMovementBadge(mov.movement_type).icon"
                      />
                    </VAvatar>

                    <div class="flex-grow-1" style="min-width: 0;">
                      <div class="d-flex flex-wrap align-center gap-2 mb-1">
                        <span class="font-weight-bold text-body-2">
                          {{ getMovementBadge(mov.movement_type).text }}
                        </span>
                        <VChip
                          size="x-small"
                          :color="getStatusBadge(mov.to_status).color"
                          variant="tonal"
                        >
                          {{ mov.from_status }} &rarr; {{ mov.to_status }}
                        </VChip>
                      </div>

                      <div class="text-caption text-medium-emphasis" style="white-space: normal; line-height: 1.45;">
                        <span v-if="mov.from_branch?.name !== mov.to_branch?.name">
                          <strong>Sucursal:</strong>
                          {{ mov.from_branch?.name || "Origen" }} &rarr;
                          {{ mov.to_branch?.name || "Destino" }} &bull;
                        </span>
                        <span>
                          <strong>Fecha:</strong>
                          {{ formatDate(mov.created_at) }}
                        </span>
                        &bull;
                        <span>
                          <strong>Responsable:</strong>
                          {{ mov.user?.name || "Sistema" }}
                        </span>
                      </div>

                      <div
                        v-if="mov.notes"
                        class="text-caption text-medium-emphasis mt-1 font-italic"
                        style="white-space: normal; word-break: break-word;"
                      >
                        {{ mov.notes }}
                      </div>
                    </div>
                  </div>
                </div>
              </VCard>
            </VCol>
          </VRow>
        </VWindowItem>
      </VWindow>
      </VCardText>

      <!-- Botones de Acción -->
      <div class="flex-shrink-0">
        <VDivider />
        <div class="d-flex flex-wrap justify-space-between align-center gap-3 pa-4 pa-sm-6 py-3">
          <VBtn
            variant="outlined"
            color="secondary"
            class="flex-grow-1 flex-sm-grow-0"
            @click="printSticker"
          >
            <VIcon icon="ri-printer-line" size="18" class="me-2 flex-shrink-0" />
            Imprimir Ticket / Sticker
          </VBtn>

          <VBtn
            color="primary"
            class="flex-grow-1 flex-sm-grow-0"
            @click="emit('update:isDialogVisible', false)"
          >
            <VIcon icon="ri-check-line" size="18" class="me-2 flex-shrink-0" />
            Cerrar Ficha
          </VBtn>
        </div>
      </div>

      <!-- Corrección Auditada de Serial -->
      <VDialog v-model="correctSerialDialog" max-width="500">
        <VCard class="pa-4">
          <VCardTitle class="text-h6 font-weight-bold d-flex align-center gap-2">
            <VIcon icon="ri-edit-2-line" color="info" />
            Corregir Número de Serie
          </VCardTitle>
          <VCardText>
            <p class="text-body-2 text-medium-emphasis mb-3">
              Serial actual registrado: <strong class="text-primary">{{ unit.serial }}</strong>.
              El cambio quedará grabado en el historial de auditoría.
            </p>
            <VTextField
              v-model="newSerialInput"
              label="Nuevo Serial Real (BIOS / Etiqueta) *"
              placeholder="Ej: ERT987654"
              density="compact"
              class="mb-3"
              autofocus
            />
            <VTextarea
              v-model="serialReasonInput"
              label="Motivo de la corrección *"
              rows="2"
              density="compact"
              placeholder="Ej: Error de manifiesto del proveedor / Tapa cambiada..."
              class="mb-2"
            />
            <VCheckbox
              v-model="saveOldAsAlias"
              label="Guardar el serial anterior como Alias de búsqueda"
              density="compact"
              hide-details
            />
          </VCardText>
          <VCardActions>
            <VSpacer />
            <VBtn
              variant="text"
              :disabled="isCorrectingSerial"
              @click="correctSerialDialog = false"
            >
              Cancelar
            </VBtn>
            <VBtn
              color="info"
              :loading="isCorrectingSerial"
              :disabled="!newSerialInput.trim() || !serialReasonInput.trim()"
              @click="submitSerialCorrection"
            >
              Guardar Corrección
            </VBtn>
          </VCardActions>
        </VCard>
      </VDialog>

      <!-- Rechazo de calidad -->
      <VDialog v-model="rejectDialog" max-width="480">
        <VCard class="pa-4">
          <VCardTitle class="text-h6 font-weight-bold">
            Rechazar unidad en calidad
          </VCardTitle>
          <VCardText>
            <p class="text-body-2 text-medium-emphasis mb-3">
              Indica el motivo del rechazo. Quedará registrado en las
              observaciones de la unidad para el técnico.
            </p>
            <VTextarea
              v-model="rejectReason"
              label="Motivo del rechazo *"
              rows="3"
              density="compact"
              placeholder="Ej: Pantalla con rayones profundos, batería bajo 80%..."
            />
          </VCardText>
          <VCardActions>
            <VSpacer />
            <VBtn
              variant="text"
              :disabled="isProcessing"
              @click="rejectDialog = false"
            >
              Cancelar
            </VBtn>
            <VBtn
              color="error"
              :loading="isProcessing"
              :disabled="!rejectReason.trim()"
              @click="rejectUnit"
            >
              Confirmar Rechazo
            </VBtn>
          </VCardActions>
        </VCard>
      </VDialog>
    </VCard>
  </VDialog>
</template>

<style scoped>
.unit-detail-tabs :deep(.v-tab) {
  min-width: auto;
  padding-inline: 14px;
  text-transform: none;
  letter-spacing: 0;
}

.unit-detail-tabs :deep(.v-tab__slider) {
  height: 2px;
}
</style>
