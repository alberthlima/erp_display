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
})

const emit = defineEmits(['update:isDialogVisible'])

const activeTab = ref('specs')
const toast = useMaterializeToast()

// Colores según los estados operativos de Vania
const getStatusBadge = (status) => {
  switch (status) {
    case 'DISPONIBLE':
      return { text: 'Disponible / Listo (Blanco)', color: 'success', icon: 'ri-checkbox-circle-line' }
    case 'DISPONIBLE_CON_DETALLE':
      return { text: 'Con Detalle Estético (Amarillo)', color: 'warning', icon: 'ri-alert-line' }
    case 'EN_ESPERA_REPUESTO':
      return { text: 'Espera Repuesto (Verde)', color: 'teal', icon: 'ri-time-line' }
    case 'EN_TESTEO':
      return { text: 'En Testeo Batería (Naranja)', color: 'deep-orange', icon: 'ri-battery-charge-line' }
    case 'PARA_REPUESTO':
      return { text: 'Para Repuesto / Donante (Rosado)', color: 'pink', icon: 'ri-cpu-line' }
    case 'SIN_SOLUCION':
      return { text: 'Baja Técnica / Sin Solución (Rojo)', color: 'error', icon: 'ri-close-circle-line' }
    case 'USADO_POR_GARANTIA':
      return { text: 'Usado por Garantía (Azul)', color: 'info', icon: 'ri-shield-user-line' }
    case 'EN_TRANSITO':
      return { text: 'En Tránsito / Traspaso', color: 'purple', icon: 'ri-truck-line' }
    case 'VENDIDO':
      return { text: 'Vendido / Entregado', color: 'secondary', icon: 'ri-shopping-cart-2-line' }
    case 'USO_INTERNO':
      return { text: 'Uso Interno / TI', color: 'blue-grey', icon: 'ri-user-settings-line' }
    default:
      return { text: status || 'Desconocido', color: 'secondary', icon: 'ri-information-line' }
  }
}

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

const getBatteryColor = (health) => {
  if (!health) return 'secondary'
  if (health >= 80) return 'success'
  if (health >= 60) return 'warning'
  return 'error'
}

const copyToClipboard = (text, label = 'Serial') => {
  if (!text) return
  navigator.clipboard.writeText(text)
  toast.showSuccess(`${label} copiado al portapapeles: ${text}`, 'Copiado')
}

const printSticker = () => {
  toast.showInfo(`Preparando etiqueta técnica para ${props.unit?.serial}...`, 'Impresión de Ticket')
  window.print()
}
</script>

<template>
  <VDialog
    :model-value="isDialogVisible"
    max-width="900"
    @update:model-value="val => emit('update:isDialogVisible', val)"
  >
    <DialogCloseBtn
      variant="text"
      size="default"
      @click="emit('update:isDialogVisible', false)"
    />

    <VCard v-if="unit" class="pa-sm-8 pa-4">
      <!-- Encabezado con Icono y Estado Operativo -->
      <div class="text-center mb-6">
        <VAvatar
          size="56"
          color="primary"
          variant="tonal"
          class="mb-3"
        >
          <VIcon icon="ri-barcode-box-line" size="34" />
        </VAvatar>
        <div class="d-flex align-center justify-center gap-2 mb-1">
          <h4 class="text-h4 font-weight-bold">
            {{ unit.product?.model_name || 'Unidad Serializada' }}
          </h4>
          <VChip
            :color="getGradeColor(unit.condition_grade)"
            size="small"
            class="font-weight-bold"
          >
            CAT {{ unit.condition_grade }}
          </VChip>
        </div>
        <p class="text-body-1 text-medium-emphasis mb-2">
          {{ unit.product?.brand_name }} &bull; {{ unit.product?.category_name }} &bull; {{ unit.branch?.name }}
        </p>

        <!-- Barra de Estado Vania y Copiar Serial -->
        <div class="d-flex flex-wrap align-center justify-center gap-3">
          <VChip
            :color="getStatusBadge(unit.status).color"
            variant="flat"
            class="font-weight-medium"
          >
            <VIcon start :icon="getStatusBadge(unit.status).icon" />
            {{ getStatusBadge(unit.status).text }}
          </VChip>

          <VChip
            variant="outlined"
            color="primary"
            class="cursor-pointer"
            @click="copyToClipboard(unit.serial, 'Serial Principal')"
          >
            <VIcon start icon="ri-file-copy-line" />
            <span class="font-weight-bold me-1">S/N:</span> {{ unit.serial }}
          </VChip>

          <VChip
            v-if="unit.serial_tapa && unit.serial_tapa !== unit.serial"
            variant="outlined"
            color="secondary"
            class="cursor-pointer"
            @click="copyToClipboard(unit.serial_tapa, 'Serial Tapa')"
          >
            <VIcon start icon="ri-file-copy-line" />
            <span class="font-weight-bold me-1">Tapa:</span> {{ unit.serial_tapa }}
          </VChip>
        </div>
      </div>

      <VDivider class="mb-4" />

      <!-- Pestañas de Detalle Técnico -->
      <VTabs
        v-model="activeTab"
        grow
        class="mb-6"
      >
        <VTab value="specs">
          <VIcon start icon="ri-cpu-line" />
          Hardware & Specs
        </VTab>
        <VTab value="quality">
          <VIcon start icon="ri-battery-2-charge-line" />
          Batería & Testeo
        </VTab>
        <VTab value="warranty">
          <VIcon start icon="ri-shield-check-line" />
          Garantía & Precios
        </VTab>
        <VTab value="trace">
          <VIcon start icon="ri-history-line" />
          Trazabilidad
        </VTab>
      </VTabs>

      <VWindow v-model="activeTab">
        <!-- PESTAÑA 1: HARDWARE Y ESPECIFICACIONES -->
        <VWindowItem value="specs">
          <VRow>
            <!-- Hardware Principal -->
            <VCol cols="12" md="6">
              <VCard variant="tonal" color="primary" class="pa-4 h-100">
                <h6 class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center">
                  <VIcon icon="ri-hard-drive-2-line" class="me-2" />
                  Variante Técnica de Hardware
                </h6>
                <VList density="compact" class="bg-transparent pa-0">
                  <VListItem class="px-0">
                    <template #prepend>
                      <VIcon icon="ri-cpu-line" size="20" class="me-2 text-primary" />
                    </template>
                    <VListItemTitle class="font-weight-medium">Procesador (CPU)</VListItemTitle>
                    <VListItemSubtitle class="text-body-2 font-weight-bold text-high-emphasis">
                      {{ unit.variant?.cpu || 'No especificado' }}
                    </VListItemSubtitle>
                  </VListItem>

                  <VListItem class="px-0">
                    <template #prepend>
                      <VIcon icon="ri-ram-line" size="20" class="me-2 text-primary" />
                    </template>
                    <VListItemTitle class="font-weight-medium">Memoria RAM</VListItemTitle>
                    <VListItemSubtitle class="text-body-2 font-weight-bold text-high-emphasis">
                      {{ unit.variant?.ram_gb ? unit.variant.ram_gb + ' GB' : 'N/A' }}
                    </VListItemSubtitle>
                  </VListItem>

                  <VListItem class="px-0">
                    <template #prepend>
                      <VIcon icon="ri-database-2-line" size="20" class="me-2 text-primary" />
                    </template>
                    <VListItemTitle class="font-weight-medium">Almacenamiento</VListItemTitle>
                    <VListItemSubtitle class="text-body-2 font-weight-bold text-high-emphasis">
                      {{ unit.variant?.storage_capacity }} {{ unit.variant?.storage_type }}
                    </VListItemSubtitle>
                  </VListItem>

                  <VListItem class="px-0">
                    <template #prepend>
                      <VIcon icon="ri-mac-line" size="20" class="me-2 text-primary" />
                    </template>
                    <VListItemTitle class="font-weight-medium">Gráficos (GPU)</VListItemTitle>
                    <VListItemSubtitle class="text-body-2 font-weight-bold text-high-emphasis">
                      {{ unit.variant?.gpu || 'Integrada' }}
                    </VListItemSubtitle>
                  </VListItem>

                  <VListItem class="px-0">
                    <template #prepend>
                      <VIcon icon="ri-barcode-line" size="20" class="me-2 text-primary" />
                    </template>
                    <VListItemTitle class="font-weight-medium">SKU Técnico Variante</VListItemTitle>
                    <VListItemSubtitle class="text-caption font-family-monospace text-high-emphasis">
                      {{ unit.variant?.sku || 'N/A' }}
                    </VListItemSubtitle>
                  </VListItem>
                </VList>
              </VCard>
            </VCol>

            <!-- Ficha Técnica / Chasis Specs -->
            <VCol cols="12" md="6">
              <VCard variant="outlined" class="pa-4 h-100">
                <h6 class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center">
                  <VIcon icon="ri-information-line" class="me-2 text-secondary" />
                  Ficha de Chasis y Modelo
                </h6>
                <VList density="compact" class="bg-transparent pa-0">
                  <VListItem class="px-0">
                    <VListItemTitle class="text-caption text-medium-emphasis">Gama Comercial</VListItemTitle>
                    <VListItemSubtitle class="text-body-2 font-weight-bold">
                      <VChip size="x-small" color="info" class="text-uppercase font-weight-bold">
                        {{ unit.product?.commercial_tier || 'Estándar' }}
                      </VChip>
                    </VListItemSubtitle>
                  </VListItem>

                  <VListItem class="px-0">
                    <VListItemTitle class="text-caption text-medium-emphasis">Factor de Forma</VListItemTitle>
                    <VListItemSubtitle class="text-body-2 font-weight-bold">
                      {{ unit.product?.form_factor || 'Laptop' }}
                    </VListItemSubtitle>
                  </VListItem>

                  <VListItem class="px-0">
                    <VListItemTitle class="text-caption text-medium-emphasis">SKU Base Catálogo</VListItemTitle>
                    <VListItemSubtitle class="text-caption font-family-monospace">
                      {{ unit.product?.sku_base }}
                    </VListItemSubtitle>
                  </VListItem>

                  <!-- Atributos dinámicos del chasis (JSONB) -->
                  <template v-if="unit.product?.specs && Object.keys(unit.product.specs).length > 0">
                    <VDivider class="my-2" />
                    <div class="text-caption font-weight-bold mb-1 text-medium-emphasis">Atributos del Modelo:</div>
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
                <h6 class="text-subtitle-1 font-weight-bold mb-3">Diagnóstico de Batería</h6>

                <div v-if="unit.battery_health !== null && unit.battery_health !== undefined" class="my-3">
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
                  <p>No aplica o no registrada (Equipo de escritorio / Monitor)</p>
                </div>

                <div class="d-flex justify-space-around mt-4 pt-2 border-t">
                  <div>
                    <span class="text-caption text-medium-emphasis d-block">Ciclos de Carga</span>
                    <span class="text-h6 font-weight-bold">{{ unit.battery_cycles !== null ? unit.battery_cycles : 'N/A' }}</span>
                  </div>
                  <div>
                    <span class="text-caption text-medium-emphasis d-block">Cobertura Garantía</span>
                    <span class="text-h6 font-weight-bold text-primary">
                      {{ unit.warranty?.battery_label || (unit.warranty?.battery_months ? unit.warranty.battery_months + 'm' : '0m') }}
                    </span>
                  </div>
                </div>
              </VCard>
            </VCol>

            <!-- Defectos y Observaciones -->
            <VCol cols="12" md="6">
              <VCard variant="outlined" class="pa-4 h-100">
                <h6 class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center">
                  <VIcon icon="ri-bug-line" class="me-2 text-warning" />
                  Observaciones & Defectos de Testeo
                </h6>

                <div class="mb-4">
                  <span class="text-caption font-weight-bold d-block mb-1 text-medium-emphasis">Defectos Registrados:</span>
                  <div v-if="unit.defects && unit.defects.length > 0" class="d-flex flex-wrap gap-1">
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
                  <p v-else class="text-caption text-success font-weight-medium">
                    <VIcon icon="ri-checkbox-circle-fill" size="16" class="me-1" />
                    Sin defectos funcionales ni estéticos reportados
                  </p>
                </div>

                <div>
                  <span class="text-caption font-weight-bold d-block mb-1 text-medium-emphasis">Detalles / Nota Libre:</span>
                  <p class="text-body-2 bg-grey-lighten-4 pa-2 rounded text-high-emphasis">
                    {{ unit.details || 'Sin observaciones técnicas adicionales.' }}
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
                <h6 class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center">
                  <VIcon icon="ri-shield-star-line" class="me-2" />
                  Garantía Automatizada (Regla Vigente)
                </h6>

                <div class="d-flex align-center justify-space-between mb-4 pa-3 bg-white rounded shadow-sm">
                  <div>
                    <span class="text-caption text-medium-emphasis d-block">Garantía de Hardware</span>
                    <span class="text-h5 font-weight-bold text-success">
                      {{ unit.warranty?.hardware_months }} Meses
                      <span class="text-caption text-medium-emphasis">({{ (unit.warranty?.hardware_months / 12).toFixed(1) }} años)</span>
                    </span>
                  </div>
                  <VIcon icon="ri-shield-check-fill" size="36" color="success" />
                </div>

                <div class="d-flex align-center justify-space-between mb-4 pa-3 bg-white rounded shadow-sm">
                  <div>
                    <span class="text-caption text-medium-emphasis d-block">Garantía de Batería</span>
                    <span class="text-h6 font-weight-bold" :class="unit.warranty?.battery_months > 0 ? 'text-primary' : 'text-secondary'">
                      {{ unit.warranty?.battery_label || (unit.warranty?.battery_months ? unit.warranty.battery_months + ' Meses' : 'Sin cobertura') }}
                    </span>
                  </div>
                  <VIcon icon="ri-battery-charge-line" size="36" :color="unit.warranty?.battery_months > 0 ? 'primary' : 'secondary'" />
                </div>

                <div v-if="unit.warranty?.observations" class="pa-2 bg-white rounded text-caption text-medium-emphasis">
                  <strong>Regla de negocio aplicada:</strong> {{ unit.warranty.observations }}
                </div>
              </VCard>
            </VCol>

            <!-- Precios y Finanzas -->
            <VCol cols="12" md="6">
              <VCard variant="outlined" class="pa-4 h-100">
                <h6 class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center">
                  <VIcon icon="ri-money-dollar-circle-line" class="me-2 text-primary" />
                  Precios y Valor Comercial
                </h6>

                <div class="pa-4 bg-grey-lighten-4 rounded text-center mb-4">
                  <span class="text-caption text-medium-emphasis d-block">Precio Vigente de Venta</span>
                  <span class="text-h4 font-weight-bold text-primary">
                    {{ unit.price ? Number(unit.price).toLocaleString('es-BO') + ' Bs.' : 'Por Asignar' }}
                  </span>
                  <div v-if="unit.price_override" class="mt-1">
                    <VChip size="x-small" color="warning" variant="flat">
                      Precio Especial Autorizado
                    </VChip>
                  </div>
                  <div v-else class="text-caption text-medium-emphasis mt-1">
                    Calculado por Matriz Nacional (Variante &times; CAT {{ unit.condition_grade }})
                  </div>
                </div>

                <div v-if="unit.cost" class="d-flex justify-space-between text-body-2 px-2">
                  <span class="text-medium-emphasis">Costo de Importación / Ingreso:</span>
                  <span class="font-weight-bold">{{ Number(unit.cost).toLocaleString('es-BO') }} Bs.</span>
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
                <h6 class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center">
                  <VIcon icon="ri-user-settings-line" class="me-2 text-primary" />
                  Testeo Técnico
                </h6>
                <p class="text-body-2 mb-1">
                  <strong>Técnico Encargado:</strong> {{ unit.tester?.name || 'Técnico de Mesa' }}
                </p>
                <p class="text-body-2 mb-1">
                  <strong>Email:</strong> {{ unit.tester?.email || 'N/A' }}
                </p>
                <p class="text-body-2 mb-0">
                  <strong>Fecha de Testeo:</strong> {{ unit.tested_at || 'Pendiente' }}
                </p>
              </VCard>
            </VCol>

            <VCol cols="12" md="6">
              <VCard variant="outlined" class="pa-4">
                <h6 class="text-subtitle-1 font-weight-bold mb-3 d-flex align-center">
                  <VIcon icon="ri-award-line" class="me-2 text-success" />
                  Aprobación de Calidad
                </h6>
                <div class="mb-2">
                  <VChip
                    :color="unit.is_approved ? 'success' : 'warning'"
                    size="small"
                    class="font-weight-bold"
                  >
                    <VIcon start :icon="unit.is_approved ? 'ri-checkbox-circle-line' : 'ri-time-line'" />
                    {{ unit.is_approved ? 'Aprobado para Venta' : 'En Revisión / Pendiente' }}
                  </VChip>
                </div>
                <p class="text-body-2 mb-1">
                  <strong>Supervisor(a):</strong> {{ unit.approver?.name || 'Wendy / Calidad' }}
                </p>
                <p class="text-body-2 mb-0">
                  <strong>Fecha de Aprobación:</strong> {{ unit.approved_at || 'N/A' }}
                </p>
              </VCard>
            </VCol>

            <VCol cols="12">
              <VCard variant="tonal" color="secondary" class="pa-3">
                <div class="d-flex align-center justify-space-between">
                  <div>
                    <span class="text-caption font-weight-bold d-block">Ubicación y Almacén Actual</span>
                    <span class="text-body-2">{{ unit.branch?.name }} ({{ unit.branch?.code }}) &bull; {{ unit.branch?.city }}</span>
                  </div>
                  <VChip size="small" color="primary">
                    {{ unit.branch?.type === 'warehouse' ? 'Almacén Central' : 'Punto de Venta' }}
                  </VChip>
                </div>
              </VCard>
            </VCol>
          </VRow>
        </VWindowItem>
      </VWindow>

      <!-- Botones de Acción -->
      <VDivider class="my-6" />
      <div class="d-flex flex-wrap justify-space-between align-center">
        <VBtn
          variant="outlined"
          color="secondary"
          @click="printSticker"
        >
          <VIcon start icon="ri-printer-line" />
          Imprimir Ticket / Sticker
        </VBtn>

        <VBtn
          color="primary"
          @click="emit('update:isDialogVisible', false)"
        >
          <VIcon start icon="ri-check-line" />
          Cerrar Ficha
        </VBtn>
      </div>
    </VCard>
  </VDialog>
</template>
