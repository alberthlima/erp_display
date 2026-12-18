<script setup>
import { requiredValidator } from '@/utils/validators'

const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  branches: {
    type: Array,
    default: () => [],
  },
  products: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits(['update:isDialogVisible', 'imported'])

const toast = useMaterializeToast()

// Flujo
const currentStep = ref(1) // 1: Subir Excel + datos de lote, 2: Revisar grupos y confirmar
const selectedFile = ref(null)
const isAnalyzing = ref(false)
const isCommitting = ref(false)

// Datos del lote (sin proveedor, sin costo, sin cantidad manual)
const code = ref('')
const branchId = ref(null)
const reference = ref('')
const notes = ref('')

// Resultado del análisis
const summary = ref(null)
const stagedGroups = ref([])

// Catálogo de fichas técnicas con búsqueda remota
const remoteProducts = ref([])
const isSearchingProducts = ref(false)
let searchTimer = null

const availableProducts = computed(() => {
  const map = new Map()
  ;(props.products || []).forEach(p => map.set(p.id, p))
  ;(remoteProducts.value || []).forEach(p => map.set(p.id, p))
  ;(stagedGroups.value || []).forEach(g => {
    if (g.product_id && !map.has(g.product_id)) {
      map.set(g.product_id, {
        id: g.product_id,
        model_name: g.matched_product_name || g.model_raw,
        brand: { name: g.brand_raw || '' },
      })
    }
  })
  return Array.from(map.values())
})

const sortedBranches = computed(() => {
  const order = { warehouse: 1, workshop: 2, store: 3 }
  return [...(props.branches || [])].sort((a, b) => {
    const pA = order[a.type] ?? 9
    const pB = order[b.type] ?? 9
    if (pA !== pB) return pA - pB
    return String(a.name || '').localeCompare(String(b.name || ''))
  })
})

const branchTypeLabel = type => {
  if (type === 'warehouse') return 'Almacén'
  if (type === 'workshop') return 'Taller'
  if (type === 'store') return 'Tienda'
  return ''
}

const pickDefaultBranchId = () => {
  const list = sortedBranches.value
  if (!list.length) return null
  const depC = list.find(b => b.code === 'DEP-C')
  if (depC) return depC.id
  const firstWarehouse = list.find(b => b.type === 'warehouse')
  return firstWarehouse ? firstWarehouse.id : list[0].id
}

const generateCode = () => {
  const year = new Date().getFullYear()
  const random = Math.floor(1000 + Math.random() * 9000)
  code.value = `LOT-${year}-${random}`
}

const fetchProducts = async (query = '') => {
  try {
    isSearchingProducts.value = true
    const params = new URLSearchParams({ per_page: '50' })
    if (query.trim()) params.append('search', query.trim())
    const res = await $api(`/products?${params.toString()}`, { method: 'GET' })
    const raw = res?.data
    remoteProducts.value = Array.isArray(raw?.data) ? raw.data : (Array.isArray(raw) ? raw : [])
  } catch (error) {
    console.error('Error buscando fichas técnicas:', error)
  } finally {
    isSearchingProducts.value = false
  }
}

const onProductSearch = val => {
  clearTimeout(searchTimer)
  searchTimer = setTimeout(() => {
    fetchProducts(val || '')
  }, 250)
}

watch(() => props.isDialogVisible, visible => {
  if (visible) {
    if (!code.value) generateCode()
    if (!branchId.value) branchId.value = pickDefaultBranchId()
    if (remoteProducts.value.length === 0) fetchProducts('')
  }
})

watch(() => props.branches, () => {
  if (props.isDialogVisible && !branchId.value) {
    branchId.value = pickDefaultBranchId()
  }
})

const onFileSelected = val => {
  if (!val) {
    selectedFile.value = null
    return
  }
  if (val instanceof File) {
    selectedFile.value = val
  } else if (Array.isArray(val) && val.length > 0) {
    selectedFile.value = val[0]
  } else if (val?.target?.files?.length > 0) {
    selectedFile.value = val.target.files[0]
  } else {
    selectedFile.value = null
  }
}

const analyzeExcel = async () => {
  if (!code.value?.trim() || !branchId.value) {
    toast.showWarning('El código de lote y el almacén de recepción son obligatorios', 'Validación')
    return
  }
  if (!selectedFile.value) {
    toast.showWarning('Selecciona el archivo Excel del manifiesto (.xlsx, .xls o .csv)', 'Validación')
    return
  }

  isAnalyzing.value = true
  const formData = new FormData()
  formData.append('excel_file', selectedFile.value)

  try {
    const res = await $api('/inventory-batches/import-preview', {
      method: 'POST',
      body: formData,
    })

    if (res?.data) {
      summary.value = res.data.summary
      stagedGroups.value = res.data.groups || []
      if (!reference.value && res.data.summary?.suggested_reference) {
        reference.value = res.data.summary.suggested_reference
      }
      // Cargar también las fichas que ya vinieron asociadas para que el autocomplete muestre su nombre
      await fetchProducts('')
      currentStep.value = 2
      toast.showSuccess(
        `Excel analizado: ${summary.value.total_units} equipos detectados en ${summary.value.total_groups} modelo(s)`,
        'Cantidad Calculada',
      )
    }
  } catch (error) {
    console.error('Error analizando Excel de lote:', error)
    toast.showError(error?._data?.message || 'Error al analizar el archivo Excel', 'Error')
  } finally {
    isAnalyzing.value = false
  }
}

const totalUnitsToImport = computed(() => {
  return stagedGroups.value
    .filter(g => g.action === 'IMPORT')
    .reduce((acc, g) => acc + (g.rows?.length || 0), 0)
})

const unmatchedToImport = computed(() => {
  return stagedGroups.value.filter(g => g.action === 'IMPORT' && (g.rows?.length || 0) > 0 && !g.product_id)
})

const commitImport = async () => {
  if (totalUnitsToImport.value === 0) {
    toast.showWarning('No hay seriales nuevos seleccionados para importar', 'Validación')
    return
  }

  if (unmatchedToImport.value.length > 0) {
    const names = unmatchedToImport.value.map(g => g.model_raw).slice(0, 2).join(', ')
    toast.showWarning(`Asocia una Ficha Técnica para: ${names} (o cámbialo a "Omitir")`, 'Falta Ficha Técnica')
    return
  }

  isCommitting.value = true
  try {
    const payload = {
      code: code.value.trim().toUpperCase(),
      branch_id: branchId.value,
      reference: reference.value ? reference.value.trim() : null,
      notes: notes.value ? notes.value.trim() : null,
      groups: stagedGroups.value.map(g => ({
        action: (g.rows?.length || 0) > 0 ? g.action : 'SKIP',
        product_id: g.product_id,
        rows: g.rows || [],
      })),
    }

    const res = await $api('/inventory-batches/import-commit', {
      method: 'POST',
      body: payload,
    })

    toast.showSuccess(res?.message || 'Lote e inventario importados con éxito', 'Ingreso Completado')
    emit('imported', res?.data)
    closeDialog()
  } catch (error) {
    console.error('Error importando lote desde Excel:', error)
    toast.showError(error?._data?.message || 'Error al guardar el lote e importar seriales', 'Error')
  } finally {
    isCommitting.value = false
  }
}

const resetAll = () => {
  currentStep.value = 1
  selectedFile.value = null
  summary.value = null
  stagedGroups.value = []
  code.value = ''
  reference.value = ''
  notes.value = ''
  branchId.value = null
}

const closeDialog = () => {
  resetAll()
  emit('update:isDialogVisible', false)
}
</script>

<template>
  <VDialog
    :model-value="isDialogVisible"
    :width="$vuetify.display.smAndDown ? '96vw' : (currentStep === 1 ? 680 : '82vw')"
    persistent
    @update:model-value="val => { if (!val) closeDialog() }"
  >
    <VCard class="pa-sm-8 pa-4">
      <DialogCloseBtn variant="text" size="default" @click="closeDialog" />

      <!-- PASO 1: SELECCIONAR ALMACÉN Y SUBIR EXCEL -->
      <template v-if="currentStep === 1">
        <div class="text-center mb-6 pt-2">
          <VAvatar size="60" color="success" variant="tonal" class="mb-3">
            <VIcon icon="ri-file-excel-2-line" size="34" />
          </VAvatar>
          <h4 class="text-h4 font-weight-bold mb-2">
            Importar Lote desde Excel (Manifiesto)
          </h4>
          <p class="text-body-2 text-medium-emphasis mb-0">
            Sube el archivo Excel de ingreso (ej. manifiesto de Alison). El sistema calculará automáticamente la <strong>cantidad de equipos</strong>, agrupará los modelos y precargará los seriales para mesa de testeo.
          </p>
        </div>

        <VRow>
          <VCol cols="12" sm="6">
            <VTextField
              v-model="code"
              label="Código de Lote *"
              density="compact"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-barcode-line"
            >
              <template #append-inner>
                <VTooltip text="Generar código automático">
                  <template #activator="{ props: tProps }">
                    <VIcon
                      v-bind="tProps"
                      icon="ri-magic-line"
                      class="cursor-pointer text-primary"
                      @click="generateCode"
                    />
                  </template>
                </VTooltip>
              </template>
            </VTextField>
          </VCol>

          <VCol cols="12" sm="6">
            <VSelect
              v-model="branchId"
              :items="sortedBranches"
              item-title="name"
              item-value="id"
              label="Almacén de Recepción Física *"
              density="compact"
              :rules="[requiredValidator]"
              prepend-inner-icon="ri-building-line"
            >
              <template #item="{ props: itemProps, item }">
                <VListItem v-bind="itemProps">
                  <template #append>
                    <VChip
                      size="x-small"
                      :color="item.raw.type === 'warehouse' ? 'primary' : 'secondary'"
                      variant="tonal"
                    >
                      {{ branchTypeLabel(item.raw.type) }}
                    </VChip>
                  </template>
                </VListItem>
              </template>
            </VSelect>
          </VCol>

          <VCol cols="12">
            <VCard variant="outlined" class="pa-5 border-dashed">
              <VFileInput
                label="Seleccionar archivo Excel (.xlsx, .xls, .csv) *"
                accept=".xlsx,.xls,.csv"
                prepend-icon=""
                prepend-inner-icon="ri-upload-cloud-2-line"
                density="comfortable"
                show-size
                @update:model-value="onFileSelected"
              />
              <div class="text-caption text-medium-emphasis mt-2">
                Compatible con formato Alison (<code>MFG, MODEL, SERIAL#, GRADE, DEFECTS</code>) y formato español (<code>MARCA, MODELO, SERIAL, CAT</code>).
              </div>
            </VCard>
          </VCol>

          <VCol cols="12">
            <VTextarea
              v-model="notes"
              rows="2"
              label="Observaciones de Recepción (Opcional)"
              placeholder="Ej: Llegó en 4 cajas selladas..."
              density="compact"
              prepend-inner-icon="ri-file-text-line"
            />
          </VCol>
        </VRow>

        <div class="d-flex justify-end gap-3 mt-6">
          <VBtn variant="outlined" color="secondary" @click="closeDialog">
            Cancelar
          </VBtn>
          <VBtn
            color="success"
            :disabled="!selectedFile || !branchId || !code"
            :loading="isAnalyzing"
            @click="analyzeExcel"
          >
            <VIcon start icon="ri-search-eye-line" />
            Analizar Excel y Calcular Cantidad
          </VBtn>
        </div>
      </template>

      <!-- PASO 2: REVISIÓN DE CANTIDAD CALCULADA Y HOMOLOGACIÓN DE FICHAS -->
      <template v-else>
        <div class="d-flex flex-wrap align-center justify-space-between gap-3 mb-4 pe-10">
          <div>
            <h4 class="text-h5 font-weight-bold d-flex align-center gap-2 mb-1">
              <VIcon icon="ri-file-check-line" color="success" />
              Confirmar Ingreso de Lote: {{ code }}
            </h4>
            <p class="text-body-2 text-medium-emphasis mb-0">
              Verifica la cantidad calculada y confirma la Ficha Técnica asignada a cada modelo antes de ingresar los seriales.
            </p>
          </div>
          <VBtn variant="outlined" color="secondary" size="small" @click="currentStep = 1">
            <VIcon start icon="ri-arrow-left-line" />
            Cambiar archivo
          </VBtn>
        </div>

        <!-- KPIs calculados automáticamente del Excel -->
        <VRow class="mb-4">
          <VCol cols="6" sm="3">
            <VCard variant="tonal" color="primary" class="pa-3 text-center">
              <div class="text-caption font-weight-medium">Cantidad Calculada</div>
              <div class="text-h5 font-weight-bold">{{ summary?.total_units || 0 }}</div>
            </VCard>
          </VCol>
          <VCol cols="6" sm="3">
            <VCard variant="tonal" color="success" class="pa-3 text-center">
              <div class="text-caption font-weight-medium">Seriales Nuevos</div>
              <div class="text-h5 font-weight-bold">{{ summary?.total_new_serials || 0 }}</div>
            </VCard>
          </VCol>
          <VCol cols="6" sm="3">
            <VCard variant="tonal" color="info" class="pa-3 text-center">
              <div class="text-caption font-weight-medium">Modelos Detectados</div>
              <div class="text-h5 font-weight-bold">{{ summary?.total_groups || 0 }}</div>
            </VCard>
          </VCol>
          <VCol cols="6" sm="3">
            <VCard variant="tonal" color="warning" class="pa-3 text-center">
              <div class="text-caption font-weight-medium">Duplicados / Sin Serial</div>
              <div class="text-h5 font-weight-bold">
                {{ (summary?.total_duplicate_serials || 0) + (summary?.total_missing_serials || 0) }}
              </div>
            </VCard>
          </VCol>
        </VRow>

        <VRow class="mb-3">
          <VCol cols="12">
            <VTextField
              v-model="reference"
              label="Referencia / Nombre del Manifiesto"
              density="compact"
              prepend-inner-icon="ri-file-list-2-line"
              hide-details
            />
          </VCol>
        </VRow>

        <VAlert
          v-if="unmatchedToImport.length > 0"
          type="warning"
          variant="tonal"
          density="compact"
          class="mb-3"
        >
          Hay <strong>{{ unmatchedToImport.length }}</strong> modelo(s) del Excel sin Ficha Técnica asignada automáticamente. Selecciónala en el desplegable o márcalo como "Omitir".
        </VAlert>

        <!-- Tabla de modelos agrupados del Excel -->
        <VCard variant="outlined" class="mb-4">
          <VTable density="compact" height="340px" fixed-header class="text-no-wrap">
            <thead>
              <tr>
                <th style="width: 130px;">ESTADO</th>
                <th style="width: 240px;">MODELO EN EXCEL</th>
                <th style="min-width: 280px;">FICHA TÉCNICA DEL CATÁLOGO *</th>
                <th class="text-center" style="width: 120px;">CANTIDAD</th>
                <th class="text-center" style="width: 170px;">ACCIÓN</th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="group in stagedGroups" :key="group.group_key">
                <td>
                  <VChip
                    v-if="group.product_id"
                    size="small"
                    color="success"
                    variant="tonal"
                  >
                    Asociado
                  </VChip>
                  <VChip
                    v-else
                    size="small"
                    color="warning"
                    variant="flat"
                  >
                    Seleccionar
                  </VChip>
                </td>

                <td>
                  <div class="font-weight-bold text-body-2">{{ group.model_raw }}</div>
                  <div class="text-caption text-medium-emphasis">{{ group.brand_raw || 'Sin marca' }}</div>
                </td>

                <td class="py-2">
                  <VAutocomplete
                    v-model="group.product_id"
                    :items="availableProducts"
                    :loading="isSearchingProducts"
                    item-title="model_name"
                    item-value="id"
                    placeholder="Buscar Ficha Técnica..."
                    density="compact"
                    variant="outlined"
                    hide-details
                    no-filter
                    clearable
                    @update:search="onProductSearch"
                  >
                    <template #item="{ props: itemProps, item }">
                      <VListItem v-bind="itemProps" :subtitle="item.raw.brand?.name || ''">
                        <template #title>
                          <span class="font-weight-bold">{{ item.raw.model_name }}</span>
                        </template>
                      </VListItem>
                    </template>
                  </VAutocomplete>
                </td>

                <td class="text-center">
                  <div class="font-weight-bold text-body-1">{{ group.new_serials_count }}</div>
                  <div v-if="group.duplicate_serials_count > 0 || group.missing_serials_count > 0" class="text-caption text-warning">
                    ({{ group.duplicate_serials_count }} dup. / {{ group.missing_serials_count }} s/n)
                  </div>
                </td>

                <td class="text-center">
                  <VBtnToggle
                    v-model="group.action"
                    mandatory
                    density="compact"
                    variant="outlined"
                    class="flex-nowrap"
                  >
                    <VBtn value="IMPORT" size="small" color="success" class="px-3 text-none" min-width="76">
                      Importar
                    </VBtn>
                    <VBtn value="SKIP" size="small" color="secondary" class="px-3 text-none" min-width="68">
                      Omitir
                    </VBtn>
                  </VBtnToggle>
                </td>
              </tr>
            </tbody>
          </VTable>
        </VCard>

        <!-- Footer Confirmación -->
        <div class="d-flex flex-wrap align-center justify-space-between gap-3 pt-2">
          <div class="d-flex align-center gap-2">
            <VIcon icon="ri-check-double-line" color="success" size="20" />
            <span class="text-body-2 font-weight-bold">
              Se creará el lote con {{ totalUnitsToImport }} equipo(s) listos para Mesa de Testeo
            </span>
          </div>

          <div class="d-flex gap-3">
            <VBtn variant="outlined" color="secondary" @click="closeDialog">
              Cancelar
            </VBtn>
            <VBtn
              color="success"
              :loading="isCommitting"
              :disabled="totalUnitsToImport === 0 || unmatchedToImport.length > 0"
              @click="commitImport"
            >
              <VIcon start icon="ri-save-3-line" />
              Crear Lote e Importar {{ totalUnitsToImport }} Equipos
            </VBtn>
          </div>
        </div>
      </template>
    </VCard>
  </VDialog>
</template>
