<script setup>
definePage({
  meta: {
    permission: 'listar_testing',
  },
})

const toast = useMaterializeToast()

// Estados y Filtros
const isLoading = ref(false)
const isSubmitting = ref(false)
const serialInput = ref('')
const serialFieldRef = ref(null)

// Datos cargados
const list_products = ref([])
const list_branches = ref([])
const stats = ref({
  tested_today: 0,
  available_today: 0,
  pending_approval_today: 0,
  waiting_parts_today: 0,
  donor_today: 0,
})
const recentUnits = ref([])

// Formulario de Testeo Rápido
const form = ref({
  serial: '',
  product_id: null,
  branch_id: null,
  cpu: null,
  ram_gb: null,
  storage_capacity: null,
  storage_type: null,
  gpu: null,
  condition_grade: 'A',
  status: 'DISPONIBLE',
  defects: [],
  details: '',
  battery_health: null,
  battery_cycles: null,
})

// Opciones rápidas de Hardware
const commonRams = [8, 16, 32, 64]
const commonStorages = ['256GB', '512GB', '1TB']
const storageTypes = ['SSD NVMe', 'SSD SATA', 'HDD']
const grades = [
  { value: 'A', title: 'CAT A (Excelente)', color: 'success' },
  { value: 'B', title: 'CAT B (Muy Bueno)', color: 'info' },
  { value: 'C+', title: 'CAT C+ (Bueno con Detalle Leve)', color: 'amber-darken-2' },
  { value: 'C', title: 'CAT C (Detalles)', color: 'warning' },
  { value: 'D', title: 'CAT D (Outlet / Falla)', color: 'secondary' },
]

const statuses = [
  { value: 'DISPONIBLE', title: 'Listo / Disponible (Blanco)', color: 'success' },
  { value: 'DISPONIBLE_CON_DETALLE', title: 'Con Detalle Estético (Amarillo)', color: 'warning' },
  { value: 'EN_ESPERA_REPUESTO', title: 'Espera Repuesto (Verde)', color: 'info' },
  { value: 'EN_TESTEO', title: 'En Testeo Batería (Naranja)', color: 'warning' },
  { value: 'PARA_REPUESTO', title: 'Para Repuesto / Donante (Rosado)', color: 'error' },
  { value: 'SIN_SOLUCION', title: 'Baja Técnica / Sin Solución (Rojo)', color: 'error' },
]

const commonDefects = [
  'Batería baja / Descarga rápida',
  'Microrayón en tapa superior',
  'Rayones pronunciados',
  'Mancha blanca / Píxeles en pantalla',
  'Pantalla táctil no responde',
  'Teclado con teclas duras',
  'Bisagra floja o con juego',
  'Sonido / Parlantes con distorsión',
  'Puerto USB inhabilitado',
]

const loadDependencies = async () => {
  try {
    const [prodRes, branchRes, statsRes] = await Promise.all([
      $api('/products?per_page=100', { method: 'GET' }),
      $api('/branches?type=warehouse&per_page=100', { method: 'GET' }),
      $api('/testing/stats', { method: 'GET' }),
    ])

    const rawProds = prodRes.data
    list_products.value = (rawProds && Array.isArray(rawProds.data)) ? rawProds.data : (Array.isArray(rawProds) ? rawProds : [])

    const rawBranches = branchRes.data
    list_branches.value = (rawBranches && Array.isArray(rawBranches.data)) ? rawBranches.data : (Array.isArray(rawBranches) ? rawBranches : [])

    // Asignar por defecto Almacén Calatayud DEP-C
    const depC = list_branches.value.find(b => b.code === 'DEP-C')
    if (depC) {
      form.value.branch_id = depC.id
    } else if (list_branches.value.length > 0) {
      form.value.branch_id = list_branches.value[0].id
    }

    if (statsRes.stats) {
      stats.value = statsRes.stats
      recentUnits.value = statsRes.recent || []
    }
  } catch (error) {
    console.error('Error cargando dependencias de testing:', error)
  }
}

// Búsqueda rápida al escanear código de barras
const searchSerial = async () => {
  const s = serialInput.value ? serialInput.value.trim().toUpperCase() : ''
  if (!s) return

  try {
    isLoading.value = true
    const res = await $api('/testing/search?serial=' + encodeURIComponent(s), {
      method: 'GET',
    })

    form.value.serial = s

    if (res.found && res.data) {
      toast.showInfo('Equipo encontrado en pre-carga de inventario', 'Serial Reconocido')
      form.value.product_id = res.data.product?.id || null
      form.value.condition_grade = res.data.condition_grade || 'A'
      form.value.status = res.data.status || 'DISPONIBLE'
      if (res.data.variant) {
        form.value.cpu = res.data.variant.cpu || form.value.cpu
        form.value.ram_gb = res.data.variant.ram_gb || form.value.ram_gb
        form.value.storage_capacity = res.data.variant.storage_capacity || form.value.storage_capacity
      }
    } else {
      toast.showSuccess('Serial listo para registrar modelo y testeo', 'Nuevo Serial')
    }
  } catch (error) {
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

// Guardar equipo testeado (Crea variante al vuelo en segundo plano)
const submitTest = async () => {
  if (!form.value.serial) {
    toast.showError('Por favor escanea o ingresa el número de serie', 'Validación')
    return
  }

  if (!form.value.product_id) {
    toast.showError('Debes seleccionar el modelo master (Ficha Técnica)', 'Validación')
    return
  }

  try {
    isSubmitting.value = true
    const response = await $api('/testing/process', {
      method: 'POST',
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
      },
      onResponse({ response }) {
        if (response.status === 200) {
          const variantMsg = response._data.variant_created 
            ? ' (Nueva variante técnica creada al vuelo)' 
            : ' (Variante existente vinculada)'

          toast.showSuccess(response._data.message + variantMsg, 'Equipo Ingresado')

          // Refrescar métricas y lista reciente
          refreshStats()

          // Limpiar formulario y enfocar input para el siguiente equipo
          resetFormForNextScan()
        } else {
          toast.showError(response._data.message || 'Error al procesar testeo', 'Error')
        }
      },
    })
  } catch (error) {
    console.error(error)
    toast.showError('Error de conexión al procesar testeo', 'Error')
  } finally {
    isSubmitting.value = false
  }
}

const refreshStats = async () => {
  try {
    const statsRes = await $api('/testing/stats', { method: 'GET' })
    if (statsRes.stats) {
      stats.value = statsRes.stats
      recentUnits.value = statsRes.recent || []
    }
  } catch (e) {
    console.error(e)
  }
}

const resetFormForNextScan = () => {
  serialInput.value = ''
  form.value.serial = ''
  form.value.defects = []
  form.value.details = ''
  form.value.status = 'DISPONIBLE'
  form.value.condition_grade = 'A'
  form.value.cpu = null
  form.value.ram_gb = null
  form.value.storage_capacity = null
  form.value.storage_type = null
  form.value.gpu = null
  form.value.battery_health = null
  form.value.battery_cycles = null

  // Mantener el modelo actual por comodidad si el lote es del mismo modelo
  // Enfocar barra de escaneo
  nextTick(() => {
    const el = document.getElementById('barcode-scan-input')
    if (el) el.focus()
  })
}

const toggleDefect = defect => {
  const index = form.value.defects.indexOf(defect)
  if (index === -1) {
    form.value.defects.push(defect)
    // Degradar sugerencia a CAT B o C si se marcan defectos
    if (defect.includes('Mancha') || defect.includes('táctil') || defect.includes('Bisagra')) {
      form.value.condition_grade = 'C'
      form.value.status = 'DISPONIBLE_CON_DETALLE'
    } else if (form.value.condition_grade === 'A') {
      form.value.condition_grade = 'B'
      form.value.status = 'DISPONIBLE_CON_DETALLE'
    }
  } else {
    form.value.defects.splice(index, 1)
  }
}

const statusBadgeColor = status => {
  switch (status) {
    case 'DISPONIBLE': return 'success'
    case 'DISPONIBLE_CON_DETALLE': return 'warning'
    case 'EN_ESPERA_REPUESTO': return 'info'
    case 'EN_TESTEO': return 'warning'
    case 'PARA_REPUESTO': return 'error'
    case 'SIN_SOLUCION': return 'error'
    default: return 'primary'
  }
}

const gradeBadgeColor = grade => {
  switch (grade) {
    case 'A': return 'success'
    case 'B': return 'info'
    case 'C+': return 'amber-darken-2'
    case 'C': return 'warning'
    case 'D': return 'secondary'
    default: return 'primary'
  }
}

onMounted(() => {
  loadDependencies()
  nextTick(() => {
    const el = document.getElementById('barcode-scan-input')
    if (el) el.focus()
  })
})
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
              <h3 class="text-h4 font-weight-bold mt-1">{{ stats.tested_today }}</h3>
            </div>
            <VIcon icon="ri-qr-code-line" size="36" color="primary" />
          </div>
        </VCard>
      </VCol>

      <VCol cols="6" sm="3">
        <VCard color="success" variant="tonal" class="pa-3">
          <div class="d-flex align-center justify-space-between">
            <div>
              <div class="text-caption text-medium-emphasis">Disponibles Venta</div>
              <h3 class="text-h4 font-weight-bold mt-1 text-success">{{ stats.available_today }}</h3>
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
              <div class="text-caption text-medium-emphasis">Espera Repuesto</div>
              <h3 class="text-h4 font-weight-bold mt-1 text-info">{{ stats.waiting_parts_today }}</h3>
            </div>
            <VIcon icon="ri-tools-line" size="36" color="info" />
          </div>
        </VCard>
      </VCol>

      <VCol cols="6" sm="3">
        <VCard color="warning" variant="tonal" class="pa-3">
          <div class="d-flex align-center justify-space-between">
            <div>
              <div class="text-caption text-medium-emphasis">Donantes / Piezas</div>
              <h3 class="text-h4 font-weight-bold mt-1 text-warning">{{ stats.donor_today }}</h3>
            </div>
            <VIcon icon="ri-archive-line" size="36" color="warning" />
          </div>
        </VCard>
      </VCol>
    </VRow>

    <!-- 2. Mesa de Testeo Rápido (15 segundos) -->
    <VRow>
      <VCol cols="12" lg="8">
        <VCard class="pa-4 pa-sm-6">
          <VCardTitle class="d-flex align-center justify-space-between pb-3">
            <div class="d-flex align-center gap-2">
              <VIcon icon="ri-scan-2-line" size="28" color="primary" />
              <span class="text-h5 font-weight-bold">Mesa de Testeo Rápido (Técnicos & Calidad)</span>
            </div>
            <VChip size="small" color="primary" variant="outlined">
              15 segundos por equipo
            </VChip>
          </VCardTitle>

          <!-- Input Gigante de Escaneo de Serial -->
          <div class="bg-var-theme-background border rounded pa-3 mb-4">
            <VTextField
              id="barcode-scan-input"
              v-model="serialInput"
              placeholder="ESCANEAR CÓDIGO DE BARRAS / SERIAL FÍSICO... [Enter]"
              density="comfortable"
              prepend-inner-icon="ri-barcode-line"
              clearable
              autofocus
              :loading="isLoading"
              @keyup.enter="searchSerial"
              @click:clear="serialInput = ''; form.serial = ''"
            >
              <template #append-inner>
                <VBtn size="small" color="primary" @click="searchSerial">
                  Buscar / Cargar
                </VBtn>
              </template>
            </VTextField>
            <div v-if="form.serial" class="mt-2 d-flex align-center gap-2">
              <span class="text-caption text-medium-emphasis">Serial en proceso:</span>
              <VChip size="small" color="primary" class="font-weight-bold">{{ form.serial }}</VChip>
            </div>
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
                    <VListItem v-bind="itemProps" :subtitle="item.raw.brand?.name + ' • ' + (item.raw.sku_base || '')" />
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
                  <div class="text-subtitle-2 font-weight-bold mb-3 d-flex align-center gap-1">
                    <VIcon icon="ri-cpu-line" size="18" color="primary" />
                    Hardware Verificado en Pantalla (Crea variante al vuelo si no existe)
                  </div>

                  <VRow>
                    <!-- CPU -->
                    <VCol cols="12" sm="4">
                      <VTextField
                        v-model="form.cpu"
                        label="Procesador (CPU)"
                        placeholder="Ej: Core i5-8365U, Ryzen 5"
                        density="compact"
                      />
                    </VCol>

                    <!-- RAM Rápida -->
                    <VCol cols="12" sm="4">
                      <div class="d-flex flex-column gap-1">
                        <span class="text-caption text-medium-emphasis">Memoria RAM: <strong>{{ form.ram_gb ? form.ram_gb + ' GB' : 'Sin especificar' }}</strong></span>
                        <div class="d-flex gap-1">
                          <VBtn
                            v-for="ram in commonRams"
                            :key="ram"
                            size="x-small"
                            :variant="form.ram_gb === ram ? 'flat' : 'outlined'"
                            :color="form.ram_gb === ram ? 'primary' : 'secondary'"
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
                        <span class="text-caption text-medium-emphasis">Almacenamiento: <strong>{{ form.storage_capacity || 'Sin especificar' }}</strong></span>
                        <div class="d-flex gap-1">
                          <VBtn
                            v-for="st in commonStorages"
                            :key="st"
                            size="x-small"
                            :variant="form.storage_capacity === st ? 'flat' : 'outlined'"
                            :color="form.storage_capacity === st ? 'primary' : 'secondary'"
                            @click="form.storage_capacity = st"
                          >
                            {{ st }}
                          </VBtn>
                        </div>
                      </div>
                    </VCol>
                  </VRow>
                </VCard>
              </VCol>

              <!-- Condición Cosmética (CAT A/B/C/D) -->
              <VCol cols="12">
                <div class="text-subtitle-2 font-weight-bold mb-2 d-flex align-center gap-1">
                  <VIcon icon="ri-award-line" size="18" color="primary" />
                  Condición Cosmética / Grado Comercial (CAT):
                </div>
                <div class="d-flex flex-wrap gap-2">
                  <VBtn
                    v-for="g in grades"
                    :key="g.value"
                    size="small"
                    :color="g.color"
                    :variant="form.condition_grade === g.value ? 'flat' : 'tonal'"
                    class="font-weight-bold"
                    @click="form.condition_grade = g.value"
                  >
                    CAT {{ g.value }}
                  </VBtn>
                </div>
              </VCol>

              <!-- Estado Operativo (Colores Oficiales de Vania) -->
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
                <div class="text-subtitle-2 font-weight-bold mb-2 d-flex align-center gap-1">
                  <VIcon icon="ri-checkbox-multiple-line" size="18" color="primary" />
                  Checklist Rápido de Detalles Físicos (Degrada CAT automáticamente):
                </div>
                <div class="d-flex flex-wrap gap-1">
                  <VChip
                    v-for="defect in commonDefects"
                    :key="defect"
                    size="small"
                    :color="form.defects.includes(defect) ? 'error' : 'default'"
                    :variant="form.defects.includes(defect) ? 'flat' : 'outlined'"
                    class="cursor-pointer"
                    @click="toggleDefect(defect)"
                  >
                    <VIcon start :icon="form.defects.includes(defect) ? 'ri-close-circle-line' : 'ri-add-line'" size="14" />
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
                  :disabled="isSubmitting || !form.serial"
                  class="text-h6 font-weight-bold py-3"
                >
                  <VIcon start icon="ri-check-line" size="24" />
                  GUARDAR EQUIPO Y CONTINUAR (Enter)
                </VBtn>
              </VCol>
            </VRow>
          </VForm>
        </VCard>
      </VCol>

      <!-- 3. Historial Reciente de la Mesa de Trabajo -->
      <VCol cols="12" lg="4">
        <VCard class="pa-4">
          <VCardTitle class="d-flex align-center justify-space-between pb-2">
            <span class="text-h6 font-weight-bold">Últimos Testeados</span>
            <VBtn icon size="x-small" variant="text" @click="refreshStats">
              <VIcon icon="ri-refresh-line" />
            </VBtn>
          </VCardTitle>

          <VDivider class="my-2" />

          <div v-if="recentUnits.length === 0" class="text-center py-8 text-medium-emphasis">
            <VIcon icon="ri-inbox-line" size="48" class="mb-2" />
            <p class="text-body-2">Aún no has procesado equipos en esta sesión.</p>
          </div>

          <VList v-else lines="two" density="compact" class="pa-0">
            <VListItem
              v-for="unit in recentUnits"
              :key="unit.id"
              class="px-2 border-b"
            >
              <template #prepend>
                <VAvatar size="36" color="primary" variant="tonal" class="me-2">
                  <span class="text-caption font-weight-bold">{{ unit.condition_grade }}</span>
                </VAvatar>
              </template>

              <VListItemTitle class="d-flex align-center justify-space-between">
                <span class="font-weight-bold text-body-2">{{ unit.serial }}</span>
                <VChip size="x-small" :color="statusBadgeColor(unit.status)" variant="flat">
                  {{ unit.status }}
                </VChip>
              </VListItemTitle>

              <VListItemSubtitle class="text-caption mt-1">
                <div>{{ unit.product?.model_name }} • {{ unit.variant?.cpu || '' }} {{ unit.variant?.ram_gb ? unit.variant.ram_gb + 'GB' : '' }}</div>
                <div class="text-medium-emphasis">{{ unit.tested_at }} • {{ unit.branch?.name }}</div>
                <VChip
                  v-if="!unit.is_approved"
                  size="x-small"
                  color="warning"
                  variant="tonal"
                  class="mt-1"
                >
                  Pendiente de calidad
                </VChip>
              </VListItemSubtitle>
            </VListItem>
          </VList>
        </VCard>
      </VCol>
    </VRow>
  </div>
</template>
