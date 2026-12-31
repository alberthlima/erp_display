<script setup>
const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  claim: {
    type: Object,
    default: null,
  },
  branches: {
    type: Array,
    default: () => [],
  },
  canManage: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:modelValue', 'claimUpdated'])

const router = useRouter()
const toast = useMaterializeToast()

const isOpen = computed({
  get: () => props.modelValue,
  set: val => emit('update:modelValue', val),
})

const getTodayLocalDate = () => {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`
}

const formatDateOnly = dateStr => {
  if (typeof dateStr === 'string' && /^\d{4}-\d{2}-\d{2}/.test(dateStr)) {
    const [y, m, d] = dateStr.slice(0, 10).split('-')
    return `${d}/${m}/${y}`
  }
  return '—'
}

const openStatuses = ['RECIBIDO', 'EN_DIAGNOSTICO', 'ESPERA_APROBACION', 'EN_REPARACION', 'ESPERA_REPUESTO', 'LISTO_PARA_ENTREGA']

const statusOptions = [
  { value: 'RECIBIDO', title: 'Recibido en Custodia' },
  { value: 'EN_DIAGNOSTICO', title: 'En Diagnóstico Técnico' },
  { value: 'ESPERA_APROBACION', title: 'Esperando Aprobación Cliente' },
  { value: 'EN_REPARACION', title: 'En Reparación' },
  { value: 'ESPERA_REPUESTO', title: 'Espera de Repuesto' },
  { value: 'LISTO_PARA_ENTREGA', title: 'Listo para Entrega' },
]

const coverageOptions = [
  { value: 'CUBIERTO', title: 'Cubierto por Garantía' },
  { value: 'NO_CUBIERTO', title: 'No Cubierto (Daño Físico / Líquido / Sin Póliza / Vencida)' },
  { value: 'EXCEPCION_GERENCIA', title: 'Excepción Autorizada por Gerencia' },
]

const resolutionOptions = [
  { value: 'ENTREGADO_REPARADO', title: 'Entregado Reparado (Cubierto — Sin costo)' },
  { value: 'ENTREGADO_CON_COSTO', title: 'Entregado Reparado con Costo (Servicio Técnico)' },
  { value: 'APROBADO_UPGRADE', title: 'Aprobado para Upgrade / Cambio Comercial (Emite Nota de Crédito)' },
  { value: 'CAMBIO_EQUIPO', title: 'Cambio por otro Equipo (Reemplazo de almacén)' },
  { value: 'RECHAZADO_ENTREGADO', title: 'Devuelto sin Reparación (No cubierto)' },
]

const paymentMethods = [
  { value: 'EFECTIVO', title: 'Efectivo' },
  { value: 'QR', title: 'QR' },
  { value: 'TRANSFERENCIA', title: 'Transferencia' },
  { value: 'TARJETA', title: 'Tarjeta' },
]

const defectiveFinalStatusOptions = [
  { value: 'EN_REPARACION', title: 'No Enciende / Diagnóstico Taller' },
  { value: 'PARA_REPUESTO', title: 'Para Repuesto / Donante' },
  { value: 'SIN_SOLUCION', title: 'Baja Técnica / Sin Solución' },
]

const statusMeta = status => ({
  RECIBIDO: { text: 'Recibido', color: 'info' },
  EN_DIAGNOSTICO: { text: 'En Diagnóstico', color: 'primary' },
  ESPERA_APROBACION: { text: 'Espera Aprobación', color: 'warning' },
  EN_REPARACION: { text: 'En Reparación', color: 'deep-purple' },
  ESPERA_REPUESTO: { text: 'Espera Repuesto', color: 'warning' },
  LISTO_PARA_ENTREGA: { text: 'Listo p/ Entrega', color: 'success' },
  ENTREGADO_REPARADO: { text: 'Entregado Reparado', color: 'success' },
  ENTREGADO_CON_COSTO: { text: 'Reparado con Costo', color: 'teal' },
  APROBADO_UPGRADE: { text: 'Aprobado Upgrade', color: 'primary' },
  CAMBIO_EQUIPO: { text: 'Cambio de Equipo', color: 'teal' },
  RECHAZADO_ENTREGADO: { text: 'Devuelto s/ Reparación', color: 'error' },
  CANCELADO: { text: 'Cancelado', color: 'secondary' },
}[status] || { text: status, color: 'secondary' })

const currencySymbol = computed(() =>
  String(props.claim?.currency || props.claim?.current_branch?.currency || 'BOB').toUpperCase() === 'PEN' ? 'S/' : 'Bs.',
)

const formatMoney = value => {
  const num = Number(value || 0)
  return `${currencySymbol.value} ${num.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

const serviceCostLabel = computed(() => {
  switch (deliverForm.value.resolution) {
    case 'ENTREGADO_CON_COSTO': return `Monto cobrado (Diagnóstico + Reparación) (${currencySymbol.value})`
    case 'RECHAZADO_ENTREGADO': return `Costo de Diagnóstico cobrado (${currencySymbol.value})`
    case 'CAMBIO_EQUIPO': return `Ajuste / Diferencia (+ adición / - sustracción) (${currencySymbol.value})`
    default: return `Monto (${currencySymbol.value})`
  }
})

const isClaimOpen = computed(() => openStatuses.includes(props.claim?.status))

const todayDate = ref(getTodayLocalDate())
const isSavingDiag = ref(false)
const showDeliverBox = ref(false)
const isDelivering = ref(false)
const isCancelling = ref(false)

const diagForm = ref({
  status: 'RECIBIDO',
  current_branch_id: null,
  coverage_decision: null,
  diagnosis: '',
  repair_work: '',
})

const deliverForm = ref({
  resolution: 'ENTREGADO_REPARADO',
  delivered_date: getTodayLocalDate(),
  resolution_notes: '',
  service_cost: 0,
  payment_method: 'EFECTIVO',
  payment_reference: '',
  replacement_unit_id: null,
  defective_unit_final_status: 'EN_REPARACION',
  defective_unit_branch_id: null,
  upgrade_return_branch_id: null,
  upgrade_credit_amount: 0,
})

const replacementSearch = ref('')
const replacementCandidates = ref([])
const isSearchingReplacement = ref(false)

watch(() => props.claim, c => {
  if (!c) return
  todayDate.value = getTodayLocalDate()
  showDeliverBox.value = false
  diagForm.value = {
    status: openStatuses.includes(c.status) ? c.status : 'LISTO_PARA_ENTREGA',
    current_branch_id: c.current_branch_id,
    coverage_decision: c.coverage_decision || null,
    diagnosis: c.diagnosis || '',
    repair_work: c.repair_work || '',
  }
  deliverForm.value = {
    resolution: c.coverage_decision === 'NO_CUBIERTO' ? 'ENTREGADO_CON_COSTO' : 'ENTREGADO_REPARADO',
    delivered_date: todayDate.value,
    resolution_notes: '',
    service_cost: 0,
    payment_method: 'EFECTIVO',
    payment_reference: '',
    replacement_unit_id: null,
    defective_unit_final_status: 'EN_REPARACION',
    defective_unit_branch_id: c.current_branch_id,
    upgrade_return_branch_id: c.current_branch_id,
    upgrade_credit_amount: Number(c.original_sale_price || 0),
  }
  replacementSearch.value = ''
  replacementCandidates.value = []
}, { immediate: true })

const saveDiagnosis = async () => {
  if (!props.claim?.id) return
  try {
    isSavingDiag.value = true
    const res = await $api(`/warranty-claims/${props.claim.id}/diagnosis`, {
      method: 'PATCH',
      body: {
        status: diagForm.value.status,
        current_branch_id: diagForm.value.current_branch_id,
        coverage_decision: diagForm.value.coverage_decision || null,
        diagnosis: diagForm.value.diagnosis?.trim() || null,
        repair_work: diagForm.value.repair_work?.trim() || null,
      },
    })
    toast.showSuccess(res?.message || 'Avance guardado', 'Actualizado')
    emit('claimUpdated', res?.data)
  } catch (err) {
    toast.showError(err?._data?.message || err?.data?.message || 'Error guardando avance', 'Error')
  } finally {
    isSavingDiag.value = false
  }
}

const searchReplacementUnits = async () => {
  const q = replacementSearch.value.trim()
  if (q.length < 2) return
  try {
    isSearchingReplacement.value = true
    const res = await $api(`/inventory-units?search=${encodeURIComponent(q)}&per_page=20`, { method: 'GET' })
    const raw = res?.data
    const list = Array.isArray(raw?.data) ? raw.data : (Array.isArray(raw) ? raw : [])
    replacementCandidates.value = list
      .filter(u => ['DISPONIBLE', 'DISPONIBLE_CON_DETALLE'].includes(u.status) && u.is_approved && u.id !== props.claim?.inventory_unit_id)
      .map(u => ({
        id: u.id,
        label: `${u.serial} — ${u.product?.brand?.name || ''} ${u.product?.model_name || ''} • CAT ${u.condition_grade} (${u.branch?.name || ''})`,
      }))
    if (replacementCandidates.value.length === 0) {
      toast.showWarning('No se encontraron equipos disponibles aprobados con ese criterio', 'Sin coincidencias')
    }
  } catch {
    toast.showError('Error buscando equipo de reemplazo', 'Error')
  } finally {
    isSearchingReplacement.value = false
  }
}

const confirmDeliver = async () => {
  if (!props.claim?.id) return
  if (deliverForm.value.resolution === 'CAMBIO_EQUIPO' && !deliverForm.value.replacement_unit_id) {
    toast.showWarning('Selecciona el equipo de reemplazo disponible', 'Validación')
    return
  }
  if (deliverForm.value.resolution === 'APROBADO_UPGRADE' && Number(deliverForm.value.upgrade_credit_amount || 0) <= 0) {
    toast.showWarning('Ingresa un monto de Nota de Crédito mayor a 0 para el upgrade', 'Validación')
    return
  }

  try {
    isDelivering.value = true
    const costValue = ['ENTREGADO_REPARADO', 'APROBADO_UPGRADE'].includes(deliverForm.value.resolution)
      ? 0
      : Number(deliverForm.value.service_cost || 0)
    const res = await $api(`/warranty-claims/${props.claim.id}/deliver`, {
      method: 'POST',
      body: {
        resolution: deliverForm.value.resolution,
        delivered_date: deliverForm.value.delivered_date,
        resolution_notes: deliverForm.value.resolution_notes?.trim() || null,
        service_cost: costValue,
        payment_method: costValue !== 0 ? deliverForm.value.payment_method : null,
        payment_reference: costValue !== 0 && deliverForm.value.payment_method !== 'EFECTIVO'
          ? (deliverForm.value.payment_reference?.trim() || null)
          : null,
        replacement_unit_id: deliverForm.value.resolution === 'CAMBIO_EQUIPO' ? deliverForm.value.replacement_unit_id : null,
        defective_unit_final_status: deliverForm.value.resolution === 'CAMBIO_EQUIPO' ? deliverForm.value.defective_unit_final_status : null,
        defective_unit_branch_id: deliverForm.value.resolution === 'CAMBIO_EQUIPO' ? deliverForm.value.defective_unit_branch_id : null,
        upgrade_return_branch_id: deliverForm.value.resolution === 'APROBADO_UPGRADE' ? deliverForm.value.upgrade_return_branch_id : null,
        upgrade_credit_amount: deliverForm.value.resolution === 'APROBADO_UPGRADE' ? Number(deliverForm.value.upgrade_credit_amount || 0) : null,
      },
    })
    toast.showSuccess(res?.message || 'Salida por garantía registrada', 'Caso Cerrado')
    showDeliverBox.value = false
    emit('claimUpdated', res?.data)
  } catch (err) {
    toast.showError(err?._data?.message || err?.data?.message || 'No se pudo cerrar el caso', 'Error')
  } finally {
    isDelivering.value = false
  }
}

const goToPosWithCreditNote = () => {
  const code = props.claim?.sale_return?.code
  if (!code) return
  isOpen.value = false
  router.push({ name: 'ventas', query: { credit_note: code } })
}

const cancelClaim = async () => {
  if (!props.claim?.id) return
  try {
    isCancelling.value = true
    const res = await $api(`/warranty-claims/${props.claim.id}/cancel`, {
      method: 'POST',
      body: { reason: 'Anulado desde detalle de garantía' },
    })
    toast.showSuccess(res?.message || 'Caso anulado', 'Anulado')
    emit('claimUpdated', res?.data)
  } catch (err) {
    toast.showError(err?._data?.message || err?.data?.message || 'No se pudo anular el caso', 'Error')
  } finally {
    isCancelling.value = false
  }
}

const printDocument = () => {
  if (!props.claim) return
  const c = props.claim
  const isDelivery = !openStatuses.includes(c.status) && c.status !== 'CANCELADO'
  const title = isDelivery
    ? `ACTA DE ENTREGA / EJECUCIÓN DE GARANTÍA ${c.code}`
    : `CONSTANCIA DE RECEPCIÓN POR GARANTÍA ${c.code}`

  const win = window.open('', '_blank', 'width=820,height=720')
  if (!win) return
  win.document.write(`
    <!DOCTYPE html>
    <html><head><title>${title}</title>
    <style>
      body { font-family: Arial, sans-serif; padding: 24px; color: #111; max-width: 740px; margin: 0 auto; }
      h1 { margin: 0 0 4px; font-size: 18px; }
      .tag { display: inline-block; background: #0f172a; color: #fff; padding: 3px 8px; border-radius: 4px; font-size: 11px; margin-bottom: 10px; }
      .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; border: 1px solid #cbd5e1; padding: 10px 12px; border-radius: 6px; margin: 10px 0; font-size: 13px; }
      .box { border: 1px solid #cbd5e1; padding: 10px 12px; border-radius: 6px; margin: 10px 0; font-size: 13px; }
      .signs { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 56px; text-align: center; font-size: 12.5px; }
      .line { border-top: 1px solid #334155; padding-top: 6px; }
    </style></head><body>
      <h1>RGM DISPLAY S.R.L. — ${isDelivery ? (c.status === 'ENTREGADO_CON_COSTO' ? 'ACTA DE SERVICIO TÉCNICO' : 'ACTA DE EJECUCIÓN DE GARANTÍA') : 'RECEPCIÓN POR GARANTÍA'}</h1>
      <div class="tag">${Number(c.service_cost || 0) !== 0 ? `SERVICIO TÉCNICO / AJUSTE: ${formatMoney(c.service_cost)}${c.payment_method ? ` (${c.payment_method})` : ''}` : 'OPERACIÓN DE GARANTÍA — SIN COSTO DE VENTA'}</div>
      <div style="font-size:13px;"><strong>Caso:</strong> ${c.code} &nbsp;|&nbsp; <strong>Estado:</strong> ${statusMeta(c.status).text} &nbsp;|&nbsp; <strong>Ingreso:</strong> ${formatDateOnly(c.received_date)}${c.delivered_date ? ` &nbsp;|&nbsp; <strong>Entrega:</strong> ${formatDateOnly(c.delivered_date)}` : ''}</div>
      <div class="meta">
        <div><strong>Cliente:</strong> ${c.customer_name}</div>
        <div><strong>CI / NIT:</strong> ${c.customer_document || '—'}</div>
        <div><strong>Equipo:</strong> ${c.inventory_unit?.product?.brand?.name || ''} ${c.inventory_unit?.product?.model_name || ''}</div>
        <div><strong>Serial (S/N):</strong> ${c.inventory_unit?.serial || '—'}</div>
        <div><strong>Sucursal:</strong> ${c.current_branch?.name || c.received_branch?.name || '—'}</div>
        <div><strong>Vigencia:</strong> ${c.is_within_warranty ? 'EN GARANTÍA' : 'FUERA DE GARANTÍA'}${c.warranty_expires_at ? ` (Vence ${formatDateOnly(c.warranty_expires_at)})` : ''}</div>
        ${c.replacement_unit ? `<div style="grid-column:1/-1;"><strong>Equipo Reemplazo Entregado:</strong> ${c.replacement_unit.product?.brand?.name || ''} ${c.replacement_unit.product?.model_name || ''} — S/N: <strong>${c.replacement_unit.serial}</strong></div>` : ''}
      </div>
      <div class="box"><strong>Falla reportada:</strong><br/>${c.reported_issue}</div>
      ${c.accessories_received ? `<div class="box"><strong>Accesorios recibidos:</strong> ${c.accessories_received}</div>` : ''}
      ${c.physical_condition ? `<div class="box"><strong>Estado físico al recibir:</strong> ${c.physical_condition}</div>` : ''}
      ${c.diagnosis ? `<div class="box"><strong>Diagnóstico técnico:</strong><br/>${c.diagnosis}</div>` : ''}
      ${c.repair_work ? `<div class="box"><strong>Trabajo realizado / Repuestos:</strong><br/>${c.repair_work}</div>` : ''}
      ${c.resolution_notes ? `<div class="box"><strong>Notas de entrega:</strong><br/>${c.resolution_notes}</div>` : ''}
      <div class="signs">
        <div class="line">${isDelivery ? 'Entregado por (Display Importadora)' : 'Recibido por (Display Importadora)'}</div>
        <div class="line">${isDelivery ? 'Recibido conforme (Cliente)' : 'Entregado conforme (Cliente)'}</div>
      </div>
      <script>window.onload = () => window.print();<\/script>
    </body></html>
  `)
  win.document.close()
}

const sendWhatsapp = () => {
  if (!props.claim) return
  const c = props.claim
  const lines = [
    `*DISPLAY IMPORTADORA — GARANTÍA ${c.code}*`,
    `Equipo: ${c.inventory_unit?.product?.brand?.name || ''} ${c.inventory_unit?.product?.model_name || ''}`,
    `Serial: ${c.inventory_unit?.serial || '—'}`,
    `Estado actual: *${statusMeta(c.status).text}*`,
    c.status === 'LISTO_PARA_ENTREGA' ? `Su equipo ya está listo para recoger en *${c.current_branch?.name || 'nuestra tienda'}*.` : null,
    c.diagnosis ? `Diagnóstico: ${c.diagnosis}` : null,
    c.replacement_unit ? `Equipo reemplazo: S/N ${c.replacement_unit.serial}` : null,
    Number(c.service_cost || 0) !== 0
      ? `Costo servicio técnico / ajuste: ${formatMoney(c.service_cost)}${c.payment_method ? ` (${c.payment_method})` : ''}`
      : `(Ejecución de garantía — sin costo de venta)`,
  ].filter(Boolean)

  const phone = String(c.customer_phone || '').replace(/\D+/g, '')
  const url = phone
    ? `https://wa.me/${phone}?text=${encodeURIComponent(lines.join('\n'))}`
    : `https://wa.me/?text=${encodeURIComponent(lines.join('\n'))}`
  window.open(url, '_blank', 'noopener,noreferrer')
}
</script>

<template>
  <VDialog
    v-model="isOpen"
    max-width="860"
    :fullscreen="$vuetify.display.xs"
    scrollable
  >
    <VCard v-if="claim">
      <VCardTitle class="d-flex align-center justify-space-between pa-4 bg-primary text-white">
        <div>
          <div class="text-subtitle-1 font-weight-bold text-white">{{ claim.code }}</div>
          <div class="text-caption text-white" style="opacity: 0.85;">
            {{ claim.inventory_unit?.serial }} • Ingreso: {{ formatDateOnly(claim.received_date) }}
          </div>
        </div>
        <div class="d-flex align-center gap-2">
          <VChip size="small" :color="statusMeta(claim.status).color" variant="elevated">
            {{ statusMeta(claim.status).text }}
          </VChip>
          <VBtn icon="ri-close-line" variant="text" color="white" size="small" @click="isOpen = false" />
        </div>
      </VCardTitle>

      <VCardText class="pa-4">
        <!-- Info Principal -->
        <VSheet class="pa-3 rounded-lg mb-4" border>
          <VRow dense>
            <VCol cols="12" sm="6">
              <div class="text-caption text-medium-emphasis">Equipo</div>
              <div class="text-body-2 font-weight-bold">
                {{ claim.inventory_unit?.product?.brand?.name }} {{ claim.inventory_unit?.product?.model_name }}
              </div>
              <div class="text-caption text-medium-emphasis">
                S/N: <strong>{{ claim.inventory_unit?.serial }}</strong> • CAT {{ claim.inventory_unit?.condition_grade }}
              </div>
            </VCol>
            <VCol cols="12" sm="6">
              <div class="text-caption text-medium-emphasis">Cliente</div>
              <div class="text-body-2 font-weight-bold">{{ claim.customer_name }}</div>
              <div class="text-caption text-medium-emphasis">
                {{ [claim.customer_document ? `CI: ${claim.customer_document}` : null, claim.customer_phone].filter(Boolean).join(' • ') || '—' }}
              </div>
            </VCol>
            <VCol cols="12" sm="6" class="mt-2">
              <div class="text-caption text-medium-emphasis">Vigencia de Garantía</div>
              <VChip size="x-small" :color="claim.is_within_warranty ? 'success' : 'error'" variant="tonal" class="mt-1">
                {{ claim.is_within_warranty ? 'En Garantía' : 'Fuera de Garantía' }}
                <span v-if="claim.warranty_expires_at"> (Vence {{ formatDateOnly(claim.warranty_expires_at) }})</span>
              </VChip>
            </VCol>
            <VCol cols="12" sm="6" class="mt-2">
              <div class="text-caption text-medium-emphasis">Falla reportada</div>
              <div class="text-body-2">{{ claim.reported_issue }}</div>
            </VCol>
            <VCol v-if="claim.accessories_received || claim.physical_condition" cols="12" class="mt-2 text-caption">
              <span v-if="claim.accessories_received"><strong>Accesorios:</strong> {{ claim.accessories_received }}</span>
              <span v-if="claim.accessories_received && claim.physical_condition"> • </span>
              <span v-if="claim.physical_condition"><strong>Estado físico:</strong> {{ claim.physical_condition }}</span>
            </VCol>
          </VRow>
        </VSheet>

        <!-- Resultado si ya fue cerrado -->
        <VAlert v-if="!isClaimOpen" :type="claim.status === 'CANCELADO' ? 'warning' : 'success'" variant="tonal" class="mb-4">
          <div class="font-weight-bold">
            Caso cerrado: {{ statusMeta(claim.status).text }} ({{ formatDateOnly(claim.delivered_date) }})
          </div>
          <div v-if="claim.replacement_unit" class="text-body-2 mt-1">
            Equipo reemplazo entregado: <strong>{{ claim.replacement_unit.product?.brand?.name }} {{ claim.replacement_unit.product?.model_name }} — S/N: {{ claim.replacement_unit.serial }}</strong>
          </div>
          <div v-if="Number(claim.service_cost || 0) !== 0" class="text-body-2 mt-1">
            <strong>{{ claim.status === 'CAMBIO_EQUIPO' ? 'Ajuste / Diferencia:' : 'Monto cobrado (Servicio Técnico / Diagnóstico):' }}</strong>
            {{ formatMoney(claim.service_cost) }}
            <span v-if="claim.payment_method"> ({{ claim.payment_method }}<span v-if="claim.payment_reference"> — {{ claim.payment_reference }}</span>)</span>
          </div>
          <div v-if="claim.sale_return" class="d-flex flex-wrap align-center justify-space-between gap-2 mt-2 pt-2 border-t">
            <div class="text-body-2">
              <strong>Nota de Crédito emitida:</strong> {{ claim.sale_return.code }}
              — <strong>{{ formatMoney(claim.sale_return.refund_amount) }}</strong>
              <VChip
                size="x-small"
                :color="claim.sale_return.consumed_by_sale_id ? 'secondary' : 'success'"
                variant="flat"
                class="ms-2"
              >
                {{ claim.sale_return.consumed_by_sale_id ? `Canjeada (${claim.sale_return.consumed_by_sale?.code || 'VTA'})` : 'Disponible para POS' }}
              </VChip>
            </div>
            <VBtn
              v-if="!claim.sale_return.consumed_by_sale_id"
              size="small"
              color="primary"
              variant="elevated"
              prepend-icon="ri-shopping-bag-3-line"
              @click="goToPosWithCreditNote"
            >
              Cobrar Upgrade en POS
            </VBtn>
          </div>
          <div v-if="claim.diagnosis" class="text-caption mt-1"><strong>Diagnóstico:</strong> {{ claim.diagnosis }}</div>
          <div v-if="claim.repair_work" class="text-caption mt-1"><strong>Reparación:</strong> {{ claim.repair_work }}</div>
          <div v-if="claim.resolution_notes" class="text-caption mt-1"><strong>Notas:</strong> {{ claim.resolution_notes }}</div>
        </VAlert>

        <!-- Panel Diagnóstico / Reparación (solo mientras está abierto) -->
        <VCard v-if="isClaimOpen && canManage" variant="outlined" class="pa-3 mb-4">
          <div class="text-subtitle-2 font-weight-bold mb-3 d-flex align-center gap-1">
            <VIcon icon="ri-tools-line" size="18" color="primary" />
            Diagnóstico y Reparación
          </div>
          <VRow dense>
            <VCol cols="12" sm="4">
              <VSelect
                v-model="diagForm.status"
                :items="statusOptions"
                item-title="title"
                item-value="value"
                label="Estado del Caso"
                density="compact"
              />
            </VCol>
            <VCol cols="12" sm="4">
              <VSelect
                v-model="diagForm.current_branch_id"
                :items="branches"
                item-title="name"
                item-value="id"
                label="Ubicación Física Actual"
                density="compact"
              />
            </VCol>
            <VCol cols="12" sm="4">
              <VSelect
                v-model="diagForm.coverage_decision"
                :items="coverageOptions"
                item-title="title"
                item-value="value"
                label="Evaluación de Cobertura"
                clearable
                density="compact"
              />
            </VCol>
            <VCol cols="12" sm="6">
              <VTextarea
                v-model="diagForm.diagnosis"
                label="Diagnóstico técnico"
                rows="2"
                density="compact"
              />
            </VCol>
            <VCol cols="12" sm="6">
              <VTextarea
                v-model="diagForm.repair_work"
                label="Trabajo realizado / Repuestos"
                rows="2"
                density="compact"
              />
            </VCol>
          </VRow>
          <div class="d-flex justify-end mt-1">
            <VBtn color="primary" variant="tonal" :loading="isSavingDiag" prepend-icon="ri-save-line" @click="saveDiagnosis">
              Guardar Avance
            </VBtn>
          </div>
        </VCard>

        <!-- Panel Entrega / Salida por Garantía -->
        <VExpandTransition>
          <VCard v-if="showDeliverBox && isClaimOpen && canManage" variant="outlined" color="success" class="pa-3 mb-2">
            <div class="text-subtitle-2 font-weight-bold mb-2 d-flex align-center gap-1 text-success">
              <VIcon icon="ri-logout-box-r-line" size="18" />
              Salida por Ejecución de Garantía (Sin generar venta)
            </div>
            <VRow dense>
              <VCol cols="12" sm="8">
                <VSelect
                  v-model="deliverForm.resolution"
                  :items="resolutionOptions"
                  item-title="title"
                  item-value="value"
                  label="Resolución Final *"
                  density="compact"
                />
              </VCol>
              <VCol cols="12" sm="4">
                <VTextField
                  v-model="deliverForm.delivered_date"
                  type="date"
                  :min="claim.received_date"
                  :max="todayDate"
                  label="Fecha de Entrega *"
                  density="compact"
                />
              </VCol>

              <template v-if="deliverForm.resolution === 'CAMBIO_EQUIPO'">
                <VCol cols="12">
                  <div class="d-flex flex-wrap gap-2 mb-2">
                    <VTextField
                      v-model="replacementSearch"
                      placeholder="Buscar serial o modelo disponible de reemplazo..."
                      density="compact"
                      hide-details
                      class="flex-grow-1"
                      @keyup.enter="searchReplacementUnits"
                    />
                    <VBtn size="small" color="info" variant="tonal" :loading="isSearchingReplacement" @click="searchReplacementUnits">
                      Buscar
                    </VBtn>
                  </div>
                  <VSelect
                    v-model="deliverForm.replacement_unit_id"
                    :items="replacementCandidates"
                    item-title="label"
                    item-value="id"
                    label="Equipo Reemplazo Disponible *"
                    density="compact"
                    no-data-text="Busca arriba un serial disponible aprobado"
                  />
                </VCol>
                <VCol cols="12" sm="6">
                  <VSelect
                    v-model="deliverForm.defective_unit_final_status"
                    :items="defectiveFinalStatusOptions"
                    item-title="title"
                    item-value="value"
                    label="Destino del equipo defectuoso *"
                    density="compact"
                  />
                </VCol>
                <VCol cols="12" sm="6">
                  <VSelect
                    v-model="deliverForm.defective_unit_branch_id"
                    :items="branches"
                    item-title="name"
                    item-value="id"
                    label="Almacén donde queda el defectuoso *"
                    density="compact"
                  />
                </VCol>
              </template>

              <template v-if="deliverForm.resolution === 'APROBADO_UPGRADE'">
                <VCol cols="12" sm="6">
                  <VTextField
                    v-model.number="deliverForm.upgrade_credit_amount"
                    type="number"
                    min="0"
                    :prefix="currencySymbol"
                    label="Monto Nota de Crédito (Precio pagado originalmente) *"
                    density="compact"
                  />
                </VCol>
                <VCol cols="12" sm="6">
                  <VSelect
                    v-model="deliverForm.upgrade_return_branch_id"
                    :items="branches"
                    item-title="name"
                    item-value="id"
                    label="Tienda / Almacén de reingreso (entra DISPONIBLE) *"
                    density="compact"
                  />
                </VCol>
                <VCol cols="12">
                  <VAlert type="info" variant="tonal" density="compact">
                    Al confirmar, el equipo reingresará directamente como <strong>DISPONIBLE</strong> (listo para venta en la tienda/almacén elegido, salida de efectivo {{ currencySymbol }} 0) y se emitirá la Nota de Crédito <strong>DEV-XXXX</strong> lista para aplicar en el POS manteniendo al vendedor original.
                  </VAlert>
                </VCol>
              </template>

              <template v-if="!['ENTREGADO_REPARADO', 'APROBADO_UPGRADE'].includes(deliverForm.resolution)">
                <VCol cols="12" sm="5">
                  <VTextField
                    v-model.number="deliverForm.service_cost"
                    type="number"
                    :prefix="currencySymbol"
                    :label="serviceCostLabel"
                    density="compact"
                  />
                </VCol>
                <VCol v-if="Number(deliverForm.service_cost || 0) !== 0" cols="12" sm="4">
                  <VSelect
                    v-model="deliverForm.payment_method"
                    :items="paymentMethods"
                    item-title="title"
                    item-value="value"
                    label="Método de Pago"
                    density="compact"
                  />
                </VCol>
                <VCol v-if="Number(deliverForm.service_cost || 0) !== 0 && deliverForm.payment_method !== 'EFECTIVO'" cols="12" sm="3">
                  <VTextField
                    v-model="deliverForm.payment_reference"
                    label="Ref. / Comprobante"
                    density="compact"
                  />
                </VCol>
              </template>

              <VCol cols="12">
                <VTextarea
                  v-model="deliverForm.resolution_notes"
                  label="Notas de entrega / acta"
                  rows="2"
                  density="compact"
                />
              </VCol>
            </VRow>
            <div class="d-flex justify-end gap-2 mt-2">
              <VBtn size="small" variant="text" @click="showDeliverBox = false">Cancelar</VBtn>
              <VBtn color="success" :loading="isDelivering" prepend-icon="ri-check-double-line" @click="confirmDeliver">
                Confirmar Salida por Garantía
              </VBtn>
            </div>
          </VCard>
        </VExpandTransition>
      </VCardText>

      <VDivider />
      <VCardActions class="pa-3 d-flex flex-wrap justify-space-between gap-2">
        <div class="d-flex flex-wrap gap-2">
          <VBtn variant="tonal" color="success" size="small" prepend-icon="ri-whatsapp-line" @click="sendWhatsapp">
            WhatsApp
          </VBtn>
          <VBtn variant="tonal" color="primary" size="small" prepend-icon="ri-printer-line" @click="printDocument">
            {{ isClaimOpen ? 'Constancia Recepción' : 'Acta Entrega' }}
          </VBtn>
        </div>

        <div class="d-flex flex-wrap gap-2">
          <VBtn
            v-if="isClaimOpen && canManage && claim.status === 'RECIBIDO'"
            variant="text"
            color="error"
            size="small"
            :loading="isCancelling"
            @click="cancelClaim"
          >
            Anular Caso
          </VBtn>
          <VBtn
            v-if="isClaimOpen && canManage && !showDeliverBox"
            color="success"
            size="small"
            prepend-icon="ri-logout-box-r-line"
            @click="showDeliverBox = true"
          >
            Entregar / Cerrar Garantía
          </VBtn>
          <VBtn variant="text" size="small" @click="isOpen = false">Cerrar</VBtn>
        </div>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
