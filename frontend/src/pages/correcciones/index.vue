<script setup>
definePage({
  meta: {
    permission: 'solicitar_correcciones',
  },
})

const toast = useMaterializeToast()

const userPermissions = computed(() => {
  try {
    const raw = localStorage.getItem('user')
    const parsed = raw ? JSON.parse(raw) : null
    return Array.isArray(parsed?.permissions) ? parsed.permissions : []
  } catch {
    return []
  }
})

const canApprove = computed(() => userPermissions.value.includes('aprobar_correcciones'))

const isLoading = ref(false)
const items = ref([])
const stats = ref({ pendientes: 0, aprobadas: 0, rechazadas: 0 })
const filterStatus = ref('PENDIENTE')
const filterType = ref(null)
const search = ref('')
const page = ref(1)
const lastPage = ref(1)

// Modal nueva solicitud genérica
const isNewDialogOpen = ref(false)
const isSubmitting = ref(false)
const newForm = ref({
  type: 'AJUSTE_INVENTARIO',
  old_value: '',
  new_value: '',
  reason: '',
})

// Modal aprobar / rechazar (Gerencia)
const reviewDialog = ref(false)
const reviewAction = ref('approve') // 'approve' | 'reject'
const activeRequest = ref(null)
const reviewNotes = ref('')
const isReviewing = ref(false)

const typeOptions = [
  { value: 'CORRECCION_SERIAL', title: 'Corrección de Serial' },
  { value: 'ANULACION_VENTA', title: 'Anulación de Venta' },
  { value: 'ANULACION_SALIDA', title: 'Anulación de Salida' },
  { value: 'AJUSTE_INVENTARIO', title: 'Ajuste de Inventario / Conteo' },
  { value: 'EXCEPCION_GARANTIA', title: 'Excepción de Garantía' },
]

const typeLabel = t => typeOptions.find(o => o.value === t)?.title || t

const statusColor = s => {
  if (s === 'APROBADO') return 'success'
  if (s === 'RECHAZADO') return 'error'
  return 'warning'
}

const formatDate = d => {
  if (!d) return '—'
  return new Date(d).toLocaleString('es-BO', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

const fetchRequests = async (p = 1) => {
  try {
    isLoading.value = true
    const params = new URLSearchParams()
    params.append('page', p)
    params.append('per_page', 20)
    if (filterStatus.value) params.append('status', filterStatus.value)
    if (filterType.value) params.append('type', filterType.value)
    if (search.value.trim()) params.append('search', search.value.trim())

    const res = await $api(`/correction-requests?${params.toString()}`, { method: 'GET' })
    const payload = res.data || {}
    items.value = Array.isArray(payload.data) ? payload.data : []
    page.value = payload.current_page || 1
    lastPage.value = payload.last_page || 1
    if (res.stats) stats.value = res.stats
  } catch (err) {
    toast.error(err?.data?.message || 'Error al cargar solicitudes de corrección')
  } finally {
    isLoading.value = false
  }
}

const submitNewRequest = async () => {
  if (!newForm.value.reason.trim() || newForm.value.reason.trim().length < 5) {
    toast.warning('Debes ingresar un motivo claro (mínimo 5 caracteres)')
    return
  }
  try {
    isSubmitting.value = true
    const res = await $api('/correction-requests', {
      method: 'POST',
      body: {
        type: newForm.value.type,
        old_value: newForm.value.old_value.trim() || null,
        new_value: newForm.value.new_value.trim() || null,
        reason: newForm.value.reason.trim(),
      },
    })
    toast.success(res.message || 'Solicitud enviada a Gerencia General')
    isNewDialogOpen.value = false
    newForm.value = { type: 'AJUSTE_INVENTARIO', old_value: '', new_value: '', reason: '' }
    await fetchRequests(1)
  } catch (err) {
    toast.error(err?.data?.message || 'No se pudo enviar la solicitud')
  } finally {
    isSubmitting.value = false
  }
}

const openReview = (req, action) => {
  activeRequest.value = req
  reviewAction.value = action
  reviewNotes.value = ''
  reviewDialog.value = true
}

const confirmReview = async () => {
  if (!activeRequest.value) return
  if (reviewAction.value === 'reject' && reviewNotes.value.trim().length < 3) {
    toast.warning('Indica el motivo del rechazo')
    return
  }
  try {
    isReviewing.value = true
    const endpoint = reviewAction.value === 'approve'
      ? `/correction-requests/${activeRequest.value.id}/approve`
      : `/correction-requests/${activeRequest.value.id}/reject`

    const res = await $api(endpoint, {
      method: 'POST',
      body: { review_notes: reviewNotes.value.trim() || null },
    })
    toast.success(res.message || 'Decisión registrada correctamente')
    reviewDialog.value = false
    await fetchRequests(page.value)
  } catch (err) {
    toast.error(err?.data?.message || 'No se pudo procesar la decisión')
  } finally {
    isReviewing.value = false
  }
}

let timer = null
watch(search, () => {
  clearTimeout(timer)
  timer = setTimeout(() => fetchRequests(1), 300)
})
watch([filterStatus, filterType], () => fetchRequests(1))

onMounted(() => fetchRequests(1))
</script>

<template>
  <div>
    <!-- Encabezado -->
    <VCard class="mb-4">
      <VCardText class="d-flex flex-wrap align-center justify-space-between gap-3">
        <div class="d-flex align-center gap-3">
          <VAvatar color="error" variant="tonal" size="44" rounded>
            <VIcon icon="ri-shield-keyhole-line" size="24" />
          </VAvatar>
          <div>
            <h1 class="text-h5 font-weight-bold mb-0">
              Bandeja de Correcciones Definitivas
            </h1>
            <div class="text-caption text-medium-emphasis">
              Autorización exclusiva de Gerencia General • Auditoría inmutable de cambios
            </div>
          </div>
        </div>

        <VBtn
          color="primary"
          prepend-icon="ri-add-line"
          @click="isNewDialogOpen = true"
        >
          Nueva Solicitud
        </VBtn>
      </VCardText>
    </VCard>

    <!-- KPIs -->
    <VRow dense class="mb-4">
      <VCol cols="4">
        <VCard variant="tonal" color="warning" @click="filterStatus = 'PENDIENTE'" style="cursor: pointer;">
          <VCardText class="pa-3 text-center">
            <div class="text-caption">Pendientes</div>
            <div class="text-h5 font-weight-bold">{{ stats.pendientes }}</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="4">
        <VCard variant="tonal" color="success" @click="filterStatus = 'APROBADO'" style="cursor: pointer;">
          <VCardText class="pa-3 text-center">
            <div class="text-caption">Aprobadas</div>
            <div class="text-h5 font-weight-bold">{{ stats.aprobadas }}</div>
          </VCardText>
        </VCard>
      </VCol>
      <VCol cols="4">
        <VCard variant="tonal" color="error" @click="filterStatus = 'RECHAZADO'" style="cursor: pointer;">
          <VCardText class="pa-3 text-center">
            <div class="text-caption">Rechazadas</div>
            <div class="text-h5 font-weight-bold">{{ stats.rechazadas }}</div>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Filtros -->
    <VCard class="mb-4">
      <VCardText class="pa-3">
        <VRow dense>
          <VCol cols="12" sm="5">
            <VTextField
              v-model="search"
              placeholder="Buscar código, serial o motivo..."
              prepend-inner-icon="ri-search-line"
              clearable
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="6" sm="4">
            <VSelect
              v-model="filterType"
              :items="typeOptions"
              item-title="title"
              item-value="value"
              label="Tipo de Corrección"
              clearable
              density="compact"
              hide-details
            />
          </VCol>
          <VCol cols="6" sm="3">
            <VSelect
              v-model="filterStatus"
              :items="['PENDIENTE', 'APROBADO', 'RECHAZADO']"
              label="Estado"
              clearable
              density="compact"
              hide-details
            />
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <!-- Listado -->
    <div v-if="isLoading" class="py-10 text-center">
      <VProgressCircular indeterminate color="primary" />
    </div>

    <VCard v-else-if="items.length === 0" class="pa-8 text-center">
      <VIcon icon="ri-checkbox-circle-line" size="46" color="success" class="mb-2" />
      <div class="text-subtitle-1 font-weight-bold">Sin solicitudes en este filtro</div>
      <div class="text-body-2 text-medium-emphasis">
        Las correcciones definitivas enviadas para aprobación de Gerencia aparecerán aquí.
      </div>
    </VCard>

    <div v-else class="d-flex flex-column gap-3">
      <VCard v-for="req in items" :key="req.id" border>
        <VCardText class="pa-4">
          <div class="d-flex flex-wrap justify-space-between align-start gap-3">
            <div class="flex-grow-1">
              <div class="d-flex flex-wrap align-center gap-2 mb-1">
                <span class="text-subtitle-2 font-weight-bold text-primary">{{ req.code }}</span>
                <VChip size="x-small" :color="statusColor(req.status)" variant="elevated">
                  {{ req.status }}
                </VChip>
                <VChip size="x-small" color="info" variant="tonal">
                  {{ typeLabel(req.type) }}
                </VChip>
              </div>

              <div v-if="req.old_value || req.new_value" class="d-flex flex-wrap align-center gap-2 my-2">
                <VChip v-if="req.old_value" size="small" color="secondary" variant="outlined">
                  Actual: <strong class="ms-1">{{ req.old_value }}</strong>
                </VChip>
                <VIcon v-if="req.old_value && req.new_value" icon="ri-arrow-right-line" size="16" />
                <VChip v-if="req.new_value" size="small" color="primary" variant="tonal">
                  Propuesto: <strong class="ms-1">{{ req.new_value }}</strong>
                </VChip>
              </div>

              <div class="text-body-2 mb-1">
                <strong>Motivo:</strong> {{ req.reason }}
              </div>

              <div class="text-caption text-medium-emphasis">
                <strong>Solicitó:</strong> {{ req.requester?.name || 'Usuario' }} • {{ formatDate(req.created_at) }}
                <span v-if="req.unit?.product">
                  • Equipo: {{ req.unit.product.brand?.name }} {{ req.unit.product.model_name }}
                </span>
              </div>

              <div v-if="req.reviewed_at" class="text-caption mt-1" :class="req.status === 'APROBADO' ? 'text-success' : 'text-error'">
                <strong>{{ req.status === 'APROBADO' ? 'Autorizó' : 'Rechazó' }}:</strong>
                {{ req.reviewer?.name || 'Gerencia' }} ({{ formatDate(req.reviewed_at) }})
                <span v-if="req.review_notes"> — {{ req.review_notes }}</span>
              </div>
            </div>

            <!-- Botones exclusivos de Gerencia General -->
            <div v-if="canApprove && req.status === 'PENDIENTE'" class="d-flex flex-wrap gap-2">
              <VBtn
                color="success"
                size="small"
                prepend-icon="ri-check-line"
                @click="openReview(req, 'approve')"
              >
                Aprobar y Ejecutar
              </VBtn>
              <VBtn
                color="error"
                variant="tonal"
                size="small"
                prepend-icon="ri-close-line"
                @click="openReview(req, 'reject')"
              >
                Rechazar
              </VBtn>
            </div>
          </div>
        </VCardText>
      </VCard>

      <div v-if="lastPage > 1" class="d-flex justify-center mt-2">
        <VPagination v-model="page" :length="lastPage" density="compact" @update:model-value="fetchRequests" />
      </div>
    </div>

    <!-- Modal Nueva Solicitud -->
    <VDialog v-model="isNewDialogOpen" max-width="520">
      <VCard class="pa-4">
        <VCardTitle class="text-h6 font-weight-bold">
          Nueva Solicitud de Corrección a Gerencia
        </VCardTitle>
        <VCardText>
          <VSelect
            v-model="newForm.type"
            :items="typeOptions"
            item-title="title"
            item-value="value"
            label="Tipo de Corrección"
            density="comfortable"
            class="mb-3"
          />
          <VTextField
            v-model="newForm.old_value"
            label="Valor / Referencia Actual (opcional)"
            placeholder="Ej: VTA-2026-0001 o serial actual"
            density="comfortable"
            class="mb-3"
          />
          <VTextField
            v-model="newForm.new_value"
            label="Valor Propuesto (opcional)"
            placeholder="Ej: Nuevo serial o acción solicitada"
            density="comfortable"
            class="mb-3"
          />
          <VTextarea
            v-model="newForm.reason"
            label="Motivo detallado *"
            rows="3"
            placeholder="Explica claramente por qué se requiere esta corrección..."
          />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="isNewDialogOpen = false">Cancelar</VBtn>
          <VBtn color="primary" :loading="isSubmitting" @click="submitNewRequest">
            Enviar a Gerencia
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Modal Confirmación Gerencia -->
    <VDialog v-model="reviewDialog" max-width="480">
      <VCard v-if="activeRequest" class="pa-4">
        <VCardTitle class="text-h6 font-weight-bold">
          {{ reviewAction === 'approve' ? 'Autorizar y Ejecutar Corrección' : 'Rechazar Solicitud' }}
        </VCardTitle>
        <VCardText>
          <div class="text-body-2 mb-3">
            <strong>{{ activeRequest.code }}</strong> — {{ typeLabel(activeRequest.type) }}
          </div>
          <VTextarea
            v-model="reviewNotes"
            :label="reviewAction === 'approve' ? 'Observación de Gerencia (opcional)' : 'Motivo del rechazo *'"
            rows="3"
          />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="reviewDialog = false">Cancelar</VBtn>
          <VBtn
            :color="reviewAction === 'approve' ? 'success' : 'error'"
            :loading="isReviewing"
            @click="confirmReview"
          >
            {{ reviewAction === 'approve' ? 'Confirmar Autorización' : 'Confirmar Rechazo' }}
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>
