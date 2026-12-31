<script setup>
const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  reservation: {
    type: Object,
    default: null,
  },
  canManage: {
    type: Boolean,
    default: false,
  },
  canCancel: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:modelValue', 'updated'])

const router = useRouter()
const toast = useMaterializeToast()

const isOpen = computed({
  get: () => props.modelValue,
  set: val => emit('update:modelValue', val),
})

const activeTab = ref('pdf')
const isLoadingPdf = ref(false)
const pdfError = ref('')
const pdfBlob = ref(null)
const pdfBlobUrl = ref('')
const pdfIframeRef = ref(null)

// Extender plazo
const showExtendBox = ref(false)
const newExpiresAt = ref('')
const isExtending = ref(false)

// Cancelar y devolver adelanto
const showCancelBox = ref(false)
const refundMethod = ref('EFECTIVO')
const cancelReason = ref('')
const isCancelling = ref(false)

const refundMethods = [
  { value: 'EFECTIVO', title: 'Efectivo' },
  { value: 'QR', title: 'Pago QR' },
  { value: 'TRANSFERENCIA', title: 'Transferencia' },
  { value: 'TARJETA', title: 'Tarjeta' },
]

const currencySymbol = computed(() => (props.reservation?.currency === 'PEN' ? 'S/' : 'Bs.'))
const formatMoney = val =>
  `${currencySymbol.value} ${Number(val || 0).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`

const formatDateOnly = dateStr => {
  if (typeof dateStr === 'string' && /^\d{4}-\d{2}-\d{2}/.test(dateStr)) {
    const [y, m, d] = dateStr.slice(0, 10).split('-')
    return `${d}/${m}/${y}`
  }
  return dateStr || '—'
}

const revokePdfUrl = () => {
  if (pdfBlobUrl.value) {
    URL.revokeObjectURL(pdfBlobUrl.value)
    pdfBlobUrl.value = ''
  }
  pdfBlob.value = null
}

const loadPdf = async () => {
  if (!props.reservation?.id) return
  revokePdfUrl()
  pdfError.value = ''
  isLoadingPdf.value = true
  try {
    const blob = await $api(`/reservations/${props.reservation.id}/pdf`, {
      method: 'GET',
      responseType: 'blob',
    })
    const typed = blob instanceof Blob ? blob : new Blob([blob], { type: 'application/pdf' })
    pdfBlob.value = typed
    pdfBlobUrl.value = URL.createObjectURL(typed)
  } catch (err) {
    pdfError.value = 'No se pudo cargar la boleta de reserva PDF.'
  } finally {
    isLoadingPdf.value = false
  }
}

watch(
  [isOpen, () => props.reservation?.id],
  ([open, id]) => {
    if (open && id) {
      activeTab.value = 'pdf'
      showExtendBox.value = false
      showCancelBox.value = false
      newExpiresAt.value = props.reservation?.expires_at || ''
      refundMethod.value = props.reservation?.deposit_method || 'EFECTIVO'
      cancelReason.value = ''
      loadPdf()
    } else if (!open) {
      revokePdfUrl()
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => revokePdfUrl())

const openPdfNewTab = () => {
  if (!pdfBlobUrl.value) return
  window.open(pdfBlobUrl.value, '_blank', 'noopener,noreferrer')
}

const downloadPdf = () => {
  if (!pdfBlobUrl.value) return
  const a = document.createElement('a')
  a.href = pdfBlobUrl.value
  a.download = `Boleta-Reserva-${props.reservation?.code || 'RES'}.pdf`
  document.body.appendChild(a)
  a.click()
  document.body.removeChild(a)
}

const goToPosConvert = () => {
  if (!props.reservation?.id) return
  isOpen.value = false
  router.push({ name: 'ventas', query: { reservation: String(props.reservation.id) } })
}

const submitExtend = async () => {
  if (!newExpiresAt.value) return
  try {
    isExtending.value = true
    const res = await $api(`/reservations/${props.reservation.id}/extend`, {
      method: 'PATCH',
      body: { expires_at: newExpiresAt.value },
    })
    toast.success(res.message || 'Plazo extendido')
    showExtendBox.value = false
    emit('updated')
    isOpen.value = false
  } catch (err) {
    toast.error(err?._data?.message || err?.data?.message || 'Error al extender plazo')
  } finally {
    isExtending.value = false
  }
}

const submitCancel = async () => {
  if (!cancelReason.value.trim()) {
    toast.warning('Indica el motivo de cancelación')
    return
  }
  try {
    isCancelling.value = true
    const res = await $api(`/reservations/${props.reservation.id}/cancel`, {
      method: 'POST',
      body: {
        refund_method: refundMethod.value,
        cancel_reason: cancelReason.value.trim(),
      },
    })
    toast.success(res.message || 'Reserva cancelada y adelanto devuelto')
    showCancelBox.value = false
    emit('updated')
    isOpen.value = false
  } catch (err) {
    toast.error(err?._data?.message || err?.data?.message || 'Error al cancelar reserva')
  } finally {
    isCancelling.value = false
  }
}
</script>

<template>
  <VDialog v-model="isOpen" :max-width="activeTab === 'pdf' ? 920 : 620" :fullscreen="$vuetify.display.xs" scrollable>
    <VCard v-if="reservation">
      <VCardTitle class="d-flex align-center justify-space-between pa-4 bg-primary text-white">
        <div class="d-flex align-center gap-2">
          <VIcon icon="ri-bookmark-3-line" size="22" />
          <div>
            <div class="text-subtitle-1 font-weight-bold text-white">{{ reservation.code }}</div>
            <div class="text-caption text-white" style="opacity: 0.85;">
              {{ reservation.customer_name }} • Vence: {{ formatDateOnly(reservation.expires_at) }}
            </div>
          </div>
        </div>
        <VBtn icon="ri-close-line" variant="text" color="white" size="small" @click="isOpen = false" />
      </VCardTitle>

      <VTabs v-model="activeTab" color="primary" grow density="compact" class="border-b">
        <VTab value="pdf" prepend-icon="ri-file-pdf-2-line">Boleta PDF</VTab>
        <VTab value="actions" prepend-icon="ri-settings-3-line">Seguimiento y Acciones</VTab>
      </VTabs>

      <VCardText class="pa-3 pa-sm-4">
        <VWindow v-model="activeTab">
          <VWindowItem value="pdf">
            <div class="d-flex flex-wrap gap-2 mb-3">
              <VBtn
                v-if="reservation.status === 'ACTIVA'"
                color="success"
                variant="elevated"
                prepend-icon="ri-shopping-bag-3-line"
                @click="goToPosConvert"
              >
                Cobrar Saldo en POS ({{ formatMoney(reservation.balance_due) }})
              </VBtn>
              <VBtn color="primary" variant="tonal" prepend-icon="ri-printer-line" :disabled="!pdfBlobUrl" @click="openPdfNewTab">
                Abrir / Imprimir PDF
              </VBtn>
              <VBtn color="secondary" variant="tonal" prepend-icon="ri-download-2-line" :disabled="!pdfBlobUrl" @click="downloadPdf">
                Descargar PDF
              </VBtn>
            </div>

            <div v-if="isLoadingPdf" class="d-flex justify-center py-10">
              <VProgressCircular indeterminate color="primary" />
            </div>
            <VAlert v-else-if="pdfError" type="error" variant="tonal">{{ pdfError }}</VAlert>
            <div v-else-if="pdfBlobUrl && !$vuetify.display.xs" style="height: 62vh; min-height: 440px; border-radius: 8px; overflow: hidden; border: 1px solid #cbd5e1;">
              <iframe ref="pdfIframeRef" :src="pdfBlobUrl" style="width: 100%; height: 100%; border: none;" />
            </div>
            <VAlert v-else-if="pdfBlobUrl" type="info" variant="tonal">
              Boleta PDF lista. Pulsa <strong>Abrir / Imprimir PDF</strong> arriba para visualizarla o imprimirla desde tu celular.
            </VAlert>
          </VWindowItem>

          <VWindowItem value="actions">
            <VAlert v-if="reservation.is_expired" type="error" variant="tonal" class="mb-3">
              <strong>Reserva vencida</strong> (límite {{ formatDateOnly(reservation.expires_at) }}). Por seguridad del adelanto recibido ({{ formatMoney(reservation.deposit_amount) }}), decide si extender el plazo o cancelar devolviendo el dinero al cliente.
            </VAlert>

            <VSheet class="pa-3 rounded-lg mb-3" border>
              <div class="d-flex justify-space-between text-body-2 mb-1">
                <span>Precio Total Acordado</span>
                <strong>{{ formatMoney(reservation.total_agreed_price) }}</strong>
              </div>
              <div class="d-flex justify-space-between text-body-2 text-success mb-1">
                <span>Adelanto ({{ reservation.deposit_method }})</span>
                <strong>- {{ formatMoney(reservation.deposit_amount) }}</strong>
              </div>
              <div class="d-flex justify-space-between text-h6 font-weight-bold">
                <span>Saldo Pendiente</span>
                <span class="text-primary">{{ formatMoney(reservation.balance_due) }}</span>
              </div>
            </VSheet>

            <div v-if="reservation.status === 'ACTIVA'" class="d-flex flex-wrap gap-2 mb-3">
              <VBtn color="success" variant="elevated" prepend-icon="ri-shopping-bag-3-line" @click="goToPosConvert">
                Cobrar Saldo en POS
              </VBtn>
              <VBtn v-if="canManage" color="info" variant="tonal" prepend-icon="ri-calendar-event-line" @click="showExtendBox = !showExtendBox; showCancelBox = false">
                Extender Plazo
              </VBtn>
              <VBtn v-if="canCancel" color="error" variant="tonal" prepend-icon="ri-refund-2-line" @click="showCancelBox = !showCancelBox; showExtendBox = false">
                Cancelar y Devolver Adelanto
              </VBtn>
            </div>

            <VSheet v-if="showExtendBox" class="pa-3 rounded-lg mb-3" color="info" variant="tonal" border>
              <div class="text-subtitle-2 font-weight-bold mb-2">Extender Fecha Límite</div>
              <VTextField v-model="newExpiresAt" type="date" label="Nueva fecha límite" density="compact" class="mb-2" />
              <VBtn color="info" size="small" :loading="isExtending" @click="submitExtend">Guardar Nuevo Plazo</VBtn>
            </VSheet>

            <VSheet v-if="showCancelBox" class="pa-3 rounded-lg mb-3" color="error" variant="tonal" border>
              <div class="text-subtitle-2 font-weight-bold mb-1">Cancelar Reserva y Devolver {{ formatMoney(reservation.deposit_amount) }}</div>
              <div class="text-caption mb-2">Los equipos volverán automáticamente a estado disponible y se registrará el egreso en caja hoy.</div>
              <VSelect v-model="refundMethod" :items="refundMethods" label="Método de devolución del adelanto" density="compact" class="mb-2" />
              <VTextField v-model="cancelReason" label="Motivo de cancelación *" placeholder="Ej: Cliente desistió de la compra" density="compact" class="mb-2" />
              <VBtn color="error" size="small" :loading="isCancelling" @click="submitCancel">Confirmar Cancelación y Devolución</VBtn>
            </VSheet>
          </VWindowItem>
        </VWindow>
      </VCardText>

      <VDivider />
      <VCardActions class="pa-3 justify-end">
        <VBtn variant="tonal" @click="isOpen = false">Cerrar</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
