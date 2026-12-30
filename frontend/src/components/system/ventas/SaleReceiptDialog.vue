<script setup>
const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  sale: {
    type: Object,
    default: null,
  },
  canCancel: {
    type: Boolean,
    default: false,
  },
})

const emit = defineEmits(['update:modelValue', 'cancelled'])

const toast = useMaterializeToast()

const isOpen = computed({
  get: () => props.modelValue,
  set: val => emit('update:modelValue', val),
})

const activeTab = ref('pdf')
const isCancelling = ref(false)
const showCancelBox = ref(false)
const cancelReason = ref('')

// Estado del Visor PDF
const isLoadingPdf = ref(false)
const pdfError = ref('')
const pdfBlob = ref(null)
const pdfBlobUrl = ref('')
const pdfIframeRef = ref(null)

const pdfFilename = computed(() => {
  const code = String(props.sale?.code || `venta-${props.sale?.id || ''}`).replace(/[^A-Za-z0-9_-]/g, '-')
  return `Boleta-Garantia-${code}.pdf`
})

const canNativeSharePdf = computed(() => {
  if (typeof navigator === 'undefined' || !navigator.share || !navigator.canShare || !pdfBlob.value)
    return false
  try {
    const file = new File([pdfBlob.value], pdfFilename.value, { type: 'application/pdf' })
    return navigator.canShare({ files: [file] })
  } catch {
    return false
  }
})

const revokePdfUrl = () => {
  if (pdfBlobUrl.value) {
    URL.revokeObjectURL(pdfBlobUrl.value)
    pdfBlobUrl.value = ''
  }
  pdfBlob.value = null
}

const loadPdf = async () => {
  if (!props.sale?.id) return
  revokePdfUrl()
  pdfError.value = ''
  isLoadingPdf.value = true

  try {
    const blob = await $api(`/sales/${props.sale.id}/pdf`, {
      method: 'GET',
      responseType: 'blob',
    })
    const typedBlob = blob instanceof Blob
      ? (blob.type === 'application/pdf' ? blob : new Blob([blob], { type: 'application/pdf' }))
      : new Blob([blob], { type: 'application/pdf' })

    pdfBlob.value = typedBlob
    pdfBlobUrl.value = URL.createObjectURL(typedBlob)
  } catch (err) {
    pdfError.value = err?._data?.message || err?.data?.message || 'No se pudo generar la boleta PDF.'
  } finally {
    isLoadingPdf.value = false
  }
}

watch(
  [isOpen, () => props.sale?.id, () => props.sale?.status],
  ([open, saleId]) => {
    if (open && saleId) {
      activeTab.value = 'pdf'
      loadPdf()
    } else if (!open) {
      showCancelBox.value = false
      cancelReason.value = ''
      revokePdfUrl()
    }
  },
  { immediate: true },
)

onBeforeUnmount(() => {
  revokePdfUrl()
})

const currencySymbol = computed(() => (props.sale?.currency === 'PEN' ? 'S/' : 'Bs.'))

const formatMoney = value => {
  const num = Number(value || 0)
  return `${currencySymbol.value} ${num.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

const formatDate = dateStr => {
  if (!dateStr) return '—'
  const d = new Date(dateStr)
  return d.toLocaleString('es-BO', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

const formatDateOnly = (dateStr, fallbackIso = null) => {
  if (typeof dateStr === 'string' && /^\d{4}-\d{2}-\d{2}/.test(dateStr)) {
    const [y, m, d] = dateStr.slice(0, 10).split('-')
    return `${d}/${m}/${y}`
  }
  return fallbackIso ? formatDate(fallbackIso) : '—'
}

const formatVariantSpecs = v => {
  if (!v) return ''
  const ram = v.ram_gb ? `${v.ram_gb}GB RAM` : v.ram
  const storage = v.storage_capacity
    ? [v.storage_capacity, v.storage_type].filter(Boolean).join(' ')
    : v.storage
  return [v.cpu, ram, storage, v.gpu].filter(Boolean).join(' • ')
}

const paymentLabel = method => {
  const map = {
    EFECTIVO: 'Efectivo',
    QR: 'Pago QR',
    TRANSFERENCIA: 'Transferencia',
    TARJETA: 'Tarjeta',
    MIXTO: 'Pago Mixto',
    NOTA_CREDITO: 'Nota de Crédito',
  }
  return map[method] || method
}

const sellerDisplay = computed(() => {
  const u = props.sale?.seller || props.sale?.user
  return u ? `${u.name} ${u.surname || ''}`.trim() : '—'
})

const openPdfInNewTab = () => {
  if (!pdfBlobUrl.value) return
  const win = window.open(pdfBlobUrl.value, '_blank', 'noopener,noreferrer')
  if (!win) {
    downloadPdf()
  }
}

const printPdf = () => {
  if (!pdfBlobUrl.value) return
  // En escritorio intentar imprimir directamente desde el iframe del visor
  try {
    const iframeWin = pdfIframeRef.value?.contentWindow
    if (iframeWin) {
      iframeWin.focus()
      iframeWin.print()
      return
    }
  } catch {
    // Fallback a nueva pestaña nativa (móvil / Safari)
  }
  openPdfInNewTab()
}

const downloadPdf = () => {
  if (!pdfBlobUrl.value) return
  const link = document.createElement('a')
  link.href = pdfBlobUrl.value
  link.download = pdfFilename.value
  document.body.appendChild(link)
  link.click()
  document.body.removeChild(link)
}

const sharePdfNative = async () => {
  if (!pdfBlob.value) return
  try {
    const file = new File([pdfBlob.value], pdfFilename.value, { type: 'application/pdf' })
    await navigator.share({
      title: `Boleta de Garantía ${props.sale?.code || ''}`,
      text: `Boleta de Venta y Garantía ${props.sale?.code || ''} — Display Importadora`,
      files: [file],
    })
  } catch (err) {
    if (err?.name !== 'AbortError') {
      downloadPdf()
    }
  }
}

const buildWhatsappText = () => {
  if (!props.sale) return ''
  const s = props.sale
  const lines = [
    `*DISPLAY IMPORTADORA*`,
    `*BOLETA DE VENTA Y GARANTÍA ${s.code}*`,
    `Fecha: ${formatDateOnly(s.sale_date, s.created_at)}`,
    `Sucursal: ${s.branch?.name || '—'}`,
    s.customer_name ? `Cliente: ${s.customer_name}` : null,
    s.customer_document ? `CI/Doc: ${s.customer_document}` : null,
    s.requires_invoice ? `*Factura:* ${s.currency === 'PEN' ? 'RUC' : 'NIT'} ${s.invoice_tax_id || '—'} • ${s.invoice_business_name || '—'}${s.invoice_email ? ` (${s.invoice_email})` : ''}` : null,
    `Vendedor: ${sellerDisplay.value}`,
    `Pago: ${paymentLabel(s.payment_method)}${s.payment_reference ? ` (${s.payment_reference})` : ''}`,
    ...(Array.isArray(s.payment_breakdown) && s.payment_breakdown.length > 0
      ? s.payment_breakdown.map(b => `  • ${paymentLabel(b.method)}: ${formatMoney(b.amount)}${b.reference ? ` (${b.reference})` : ''}`)
      : []),
    ``,
    `*Equipos:*`,
    ...(s.items || []).map((item, idx) => {
      const unit = item.inventory_unit || {}
      const prod = unit.product || {}
      const brand = prod.brand?.name ? `${prod.brand.name} ` : ''
      const specs = formatVariantSpecs(unit.variant)
      const war = item.warranty_months
        ? ` • Garantía: ${item.warranty_months}m HW${item.battery_warranty_months > 0 ? ` / ${item.battery_warranty_months}m Bat` : ''}${item.warranty_expires_at ? ` (hasta ${formatDateOnly(item.warranty_expires_at)})` : ''}`
        : ''
      return `${idx + 1}. *${brand}${prod.model_name || 'Equipo'}*${specs ? ` (${specs})` : ''}\n   S/N: \`${unit.serial || '—'}\` • CAT ${unit.condition_grade || '—'}${war}\n   Precio: *${formatMoney(item.sale_price)}*`
    }),
    ``,
    s.discount > 0 ? `Subtotal: ${formatMoney(s.subtotal)}` : null,
    s.discount > 0 ? `Descuento: -${formatMoney(s.discount)}` : null,
    `*TOTAL PAGADO: ${formatMoney(s.total)}*`,
    ``,
    `¡Gracias por su compra en Display Importadora!`,
  ].filter(Boolean)

  return lines.join('\n')
}

const sendWhatsapp = () => {
  const text = encodeURIComponent(buildWhatsappText())
  const rawPhone = String(props.sale?.customer_phone || '').replace(/\D+/g, '')
  const url = rawPhone
    ? `https://wa.me/${rawPhone}?text=${text}`
    : `https://wa.me/?text=${text}`
  window.open(url, '_blank', 'noopener,noreferrer')
}

const copySummary = async () => {
  try {
    await navigator.clipboard.writeText(buildWhatsappText())
    toast.success('Comprobante copiado al portapapeles')
  } catch {
    toast.error('No se pudo copiar al portapapeles')
  }
}

const confirmCancelSale = async () => {
  if (!props.sale?.id) return
  try {
    isCancelling.value = true
    const res = await $api(`/sales/${props.sale.id}/cancel`, {
      method: 'POST',
      body: {
        cancel_reason: cancelReason.value.trim() || 'Anulación solicitada desde POS',
      },
    })
    toast.success(res.message || 'Venta anulada correctamente')
    emit('cancelled', res.data)
    showCancelBox.value = false
    isOpen.value = false
  } catch (err) {
    toast.error(err?._data?.message || err?.data?.message || 'Error al anular la venta')
  } finally {
    isCancelling.value = false
  }
}
</script>

<template>
  <VDialog
    v-model="isOpen"
    :max-width="activeTab === 'pdf' ? 920 : 600"
    :fullscreen="$vuetify.display.xs"
    scrollable
  >
    <VCard v-if="sale" class="receipt-card">
      <!-- Cabecera -->
      <VCardTitle class="d-flex align-center justify-space-between gap-2 pa-4 bg-primary text-white">
        <div class="d-flex align-center gap-2" style="min-width: 0; flex: 1;">
          <VIcon icon="ri-file-pdf-2-line" size="22" class="flex-shrink-0" />
          <div style="min-width: 0;">
            <div class="text-subtitle-1 font-weight-bold text-white text-truncate">
              Boleta {{ sale.code }}
            </div>
            <div class="text-caption text-white text-truncate" style="opacity: 0.85;">
              {{ sale.branch?.name }} • {{ formatDateOnly(sale.sale_date, sale.created_at) }}
            </div>
          </div>
        </div>
        <div class="d-flex align-center gap-1 flex-shrink-0">
          <VChip
            size="small"
            :color="sale.status === 'COMPLETADO' ? 'success' : 'error'"
            variant="elevated"
          >
            {{ sale.status }}
          </VChip>
          <VBtn
            icon="ri-close-line"
            variant="text"
            color="white"
            size="small"
            @click="isOpen = false"
          />
        </div>
      </VCardTitle>

      <!-- Pestañas: Visor PDF / Resumen -->
      <VTabs v-model="activeTab" color="primary" grow density="compact" class="border-b">
        <VTab value="pdf" prepend-icon="ri-file-pdf-2-line">
          Boleta PDF
        </VTab>
        <VTab value="summary" prepend-icon="ri-receipt-line">
          Resumen y Acciones
        </VTab>
      </VTabs>

      <VCardText class="pa-3 pa-sm-4">
        <VWindow v-model="activeTab">
          <!-- PESTAÑA 1: VISOR PDF -->
          <VWindowItem value="pdf">
            <!-- Barra de acciones rápidas del PDF -->
            <div class="d-flex flex-wrap align-center justify-space-between gap-2 mb-3">
              <div class="d-flex flex-wrap gap-2 flex-grow-1">
                <VBtn
                  color="primary"
                  variant="elevated"
                  prepend-icon="ri-printer-line"
                  :disabled="!pdfBlobUrl"
                  :block="$vuetify.display.xs"
                  @click="$vuetify.display.xs ? openPdfInNewTab() : printPdf()"
                >
                  {{ $vuetify.display.xs ? 'Abrir Visor PDF / Imprimir' : 'Imprimir PDF' }}
                </VBtn>
                <VBtn
                  color="secondary"
                  variant="tonal"
                  prepend-icon="ri-download-2-line"
                  :disabled="!pdfBlobUrl"
                  @click="downloadPdf"
                >
                  Descargar PDF
                </VBtn>
                <VBtn
                  v-if="canNativeSharePdf"
                  color="info"
                  variant="tonal"
                  prepend-icon="ri-share-forward-line"
                  @click="sharePdfNative"
                >
                  Compartir PDF
                </VBtn>
                <VBtn
                  v-if="!$vuetify.display.xs"
                  color="default"
                  variant="text"
                  prepend-icon="ri-external-link-line"
                  :disabled="!pdfBlobUrl"
                  @click="openPdfInNewTab"
                >
                  Nueva pestaña
                </VBtn>
              </div>
              <VBtn
                color="success"
                variant="tonal"
                prepend-icon="ri-whatsapp-line"
                @click="sendWhatsapp"
              >
                WhatsApp
              </VBtn>
            </div>

            <!-- Estado cargando -->
            <VSheet
              v-if="isLoadingPdf"
              class="d-flex flex-column align-center justify-center rounded-lg pa-8"
              border
              style="min-height: 360px;"
            >
              <VProgressCircular indeterminate color="primary" size="42" class="mb-3" />
              <div class="text-body-2 font-weight-medium">
                Generando Boleta de Venta y Garantía en PDF...
              </div>
            </VSheet>

            <!-- Estado error -->
            <VAlert
              v-else-if="pdfError"
              type="error"
              variant="tonal"
              class="my-2"
            >
              <div class="d-flex align-center justify-space-between flex-wrap gap-2">
                <span>{{ pdfError }}</span>
                <VBtn size="small" color="error" variant="elevated" @click="loadPdf">
                  Reintentar
                </VBtn>
              </div>
            </VAlert>

            <!-- Visor PDF en escritorio / tablet -->
            <div v-else-if="pdfBlobUrl && !$vuetify.display.xs" class="pdf-viewer-wrap">
              <iframe
                ref="pdfIframeRef"
                :src="pdfBlobUrl"
                title="Boleta de Venta y Garantía PDF"
                class="pdf-viewer-frame"
              />
            </div>

            <!-- Vista optimizada para celular (Android/iOS no renderizan PDF dentro de iframes blob:) -->
            <div v-else-if="pdfBlobUrl && $vuetify.display.xs">
              <VSheet class="pa-4 rounded-lg border mobile-boleta-preview" color="surface">
                <div class="d-flex align-center justify-space-between mb-3 pb-3 border-b">
                  <div class="d-flex align-center gap-2">
                    <img src="/favicon.svg" alt="Display" style="width: 34px; height: 34px;">
                    <div>
                      <div class="text-subtitle-2 font-weight-bold">DISPLAY IMPORTADORA</div>
                      <div class="text-caption text-medium-emphasis">{{ sale.branch?.name }}</div>
                    </div>
                  </div>
                  <div class="text-right">
                    <VChip size="x-small" color="primary" variant="flat" class="font-weight-bold">
                      PDF LISTO
                    </VChip>
                    <div class="text-caption font-weight-bold mt-1">{{ sale.code }}</div>
                  </div>
                </div>

                <div class="text-body-2 mb-2">
                  <strong>Cliente:</strong> {{ sale.customer_name || 'Cliente Mostrador' }}
                  <span v-if="sale.customer_document" class="text-medium-emphasis"> • CI: {{ sale.customer_document }}</span>
                </div>
                <div class="text-body-2 mb-3">
                  <strong>Vendedor:</strong> {{ sellerDisplay }} • <strong>Fecha:</strong> {{ formatDateOnly(sale.sale_date, sale.created_at) }}
                </div>

                <div
                  v-for="item in sale.items"
                  :key="item.id"
                  class="pa-2 rounded border mb-2 bg-var-theme-background"
                >
                  <div class="d-flex justify-space-between align-start gap-2">
                    <div>
                      <div class="text-body-2 font-weight-bold">
                        {{ item.inventory_unit?.product?.brand?.name }} {{ item.inventory_unit?.product?.model_name }}
                      </div>
                      <div class="text-caption text-primary font-weight-bold">
                        S/N: {{ item.inventory_unit?.serial }} • CAT {{ item.inventory_unit?.condition_grade || '—' }}
                      </div>
                      <div v-if="item.warranty_months" class="text-caption text-success">
                        Garantía: {{ item.warranty_months }}m HW{{ item.battery_warranty_months > 0 ? ` / ${item.battery_warranty_months}m Bat` : '' }}
                        <span v-if="item.warranty_expires_at"> (Vence {{ formatDateOnly(item.warranty_expires_at) }})</span>
                      </div>
                    </div>
                    <div class="text-body-2 font-weight-bold text-no-wrap">
                      {{ formatMoney(item.sale_price) }}
                    </div>
                  </div>
                </div>

                <div class="d-flex justify-space-between align-center pt-2 mt-2 border-t">
                  <span class="text-subtitle-2 font-weight-bold">TOTAL</span>
                  <span class="text-h6 font-weight-bold text-success">{{ formatMoney(sale.total) }}</span>
                </div>

                <VAlert type="info" variant="tonal" density="compact" class="mt-3 text-caption">
                  Pulsa <strong>Abrir Visor PDF / Imprimir</strong> arriba para ver el documento completo con código de barras y póliza de garantía o enviarlo directo a tu impresora.
                </VAlert>
              </VSheet>
            </div>
          </VWindowItem>

          <!-- PESTAÑA 2: RESUMEN Y ANULACIÓN -->
          <VWindowItem value="summary">
            <!-- Datos de cliente y pago -->
            <VSheet class="pa-3 rounded-lg mb-4" color="surface" border>
              <VRow dense>
                <VCol cols="6">
                  <div class="text-caption text-medium-emphasis">Cliente</div>
                  <div class="text-body-2 font-weight-medium">
                    {{ sale.customer_name || 'Cliente Mostrador' }}
                  </div>
                  <div v-if="sale.customer_document" class="text-caption text-medium-emphasis">
                    CI/Doc: {{ sale.customer_document }}
                  </div>
                  <div v-if="sale.requires_invoice" class="text-caption text-primary font-weight-medium mt-1">
                    Factura: {{ sale.currency === 'PEN' ? 'RUC' : 'NIT' }} {{ sale.invoice_tax_id }} • {{ sale.invoice_business_name }}
                  </div>
                </VCol>
                <VCol cols="6">
                  <div class="text-caption text-medium-emphasis">Pago</div>
                  <div class="text-body-2 font-weight-medium">
                    {{ paymentLabel(sale.payment_method) }}
                  </div>
                  <div v-if="sale.payment_reference" class="text-caption text-medium-emphasis">
                    Ref: {{ sale.payment_reference }}
                  </div>
                  <div v-if="Array.isArray(sale.payment_breakdown) && sale.payment_breakdown.length > 0" class="text-caption text-medium-emphasis mt-1">
                    <div v-for="(b, bIdx) in sale.payment_breakdown" :key="bIdx">
                      • {{ paymentLabel(b.method) }}: <strong>{{ formatMoney(b.amount) }}</strong>
                    </div>
                  </div>
                </VCol>
                <VCol v-if="sale.customer_phone" cols="6" class="mt-2">
                  <div class="text-caption text-medium-emphasis">WhatsApp</div>
                  <div class="text-body-2">{{ sale.customer_phone }}</div>
                </VCol>
                <VCol cols="6" class="mt-2">
                  <div class="text-caption text-medium-emphasis">Vendedor (Comisión)</div>
                  <div class="text-body-2 font-weight-medium">
                    {{ sellerDisplay }}
                  </div>
                  <div v-if="sale.source_return" class="text-caption text-primary">
                    NC: {{ sale.source_return.code }}<span v-if="sale.warranty_claim"> • {{ sale.warranty_claim.code }}</span>
                  </div>
                </VCol>
              </VRow>
            </VSheet>

            <!-- Equipos vendidos -->
            <div class="text-subtitle-2 font-weight-bold mb-2">
              Equipos ({{ sale.items?.length || 0 }})
            </div>

            <div class="d-flex flex-column gap-2 mb-4">
              <VSheet
                v-for="item in sale.items"
                :key="item.id"
                class="pa-3 rounded-lg"
                border
              >
                <div class="d-flex justify-space-between align-start gap-2">
                  <div class="flex-grow-1">
                    <div class="text-body-2 font-weight-bold">
                      {{ item.inventory_unit?.product?.brand?.name }}
                      {{ item.inventory_unit?.product?.model_name || 'Equipo' }}
                    </div>
                    <div class="d-flex flex-wrap align-center gap-1 mt-1">
                      <VChip size="x-small" color="primary" variant="tonal" class="font-weight-bold">
                        S/N: {{ item.inventory_unit?.serial }}
                      </VChip>
                      <VChip size="x-small" color="secondary" variant="tonal">
                        CAT {{ item.inventory_unit?.condition_grade || '—' }}
                      </VChip>
                      <VChip v-if="item.warranty_months" size="x-small" color="info" variant="tonal">
                        Garantía {{ item.warranty_months }}m HW{{ item.battery_warranty_months > 0 ? ` / ${item.battery_warranty_months}m Bat` : '' }}
                      </VChip>
                      <VChip v-if="item.warranty_expires_at" size="x-small" color="success" variant="tonal">
                        Vence: {{ formatDateOnly(item.warranty_expires_at) }}
                      </VChip>
                    </div>
                    <div v-if="item.inventory_unit?.variant" class="text-caption text-medium-emphasis mt-1">
                      {{ formatVariantSpecs(item.inventory_unit.variant) }}
                    </div>
                  </div>
                  <div class="text-right font-weight-bold text-body-1 text-no-wrap">
                    {{ formatMoney(item.sale_price) }}
                  </div>
                </div>
              </VSheet>
            </div>

            <!-- Totales -->
            <VSheet class="pa-3 rounded-lg bg-var-theme-background" border>
              <div class="d-flex justify-space-between text-body-2 mb-1">
                <span class="text-medium-emphasis">Subtotal</span>
                <span>{{ formatMoney(sale.subtotal) }}</span>
              </div>
              <div v-if="sale.discount > 0" class="d-flex justify-space-between text-body-2 text-error mb-1">
                <span>Descuento</span>
                <span>-{{ formatMoney(sale.discount) }}</span>
              </div>
              <VDivider class="my-2" />
              <div class="d-flex justify-space-between text-h6 font-weight-bold">
                <span>TOTAL</span>
                <span class="text-success">{{ formatMoney(sale.total) }}</span>
              </div>
            </VSheet>

            <VAlert
              v-if="sale.notes"
              type="info"
              variant="tonal"
              density="compact"
              class="mt-3"
            >
              <strong>Nota:</strong> {{ sale.notes }}
            </VAlert>

            <VAlert
              v-if="sale.status === 'ANULADO'"
              type="error"
              variant="tonal"
              density="compact"
              class="mt-3"
            >
              <strong>Venta Anulada:</strong> {{ sale.cancel_reason || 'Sin motivo especificado' }}
            </VAlert>

            <!-- Cuadro de anulación -->
            <VExpandTransition>
              <VSheet v-if="showCancelBox" class="pa-3 rounded-lg mt-3" color="error" variant="tonal" border>
                <div class="text-body-2 font-weight-bold mb-2">
                  ¿Anular venta {{ sale.code }}?
                </div>
                <div class="text-caption mb-2">
                  Los equipos volverán automáticamente a estado disponible en {{ sale.branch?.name }}.
                </div>
                <VTextField
                  v-model="cancelReason"
                  label="Motivo de anulación"
                  placeholder="Ej: Cliente desistió de la compra / error de cobro"
                  density="compact"
                  hide-details
                  class="mb-3"
                />
                <div class="d-flex justify-end gap-2">
                  <VBtn size="small" variant="text" @click="showCancelBox = false">
                    Cancelar
                  </VBtn>
                  <VBtn
                    size="small"
                    color="error"
                    :loading="isCancelling"
                    @click="confirmCancelSale"
                  >
                    Confirmar Anulación
                  </VBtn>
                </div>
              </VSheet>
            </VExpandTransition>
          </VWindowItem>
        </VWindow>
      </VCardText>

      <VDivider />

      <VCardActions class="pa-3 pa-sm-4 d-flex flex-wrap gap-2 justify-space-between">
        <div class="d-flex flex-wrap gap-2">
          <VBtn
            color="secondary"
            variant="tonal"
            size="small"
            prepend-icon="ri-file-copy-line"
            @click="copySummary"
          >
            Copiar texto
          </VBtn>
          <VBtn
            v-if="canCancel && sale.status === 'COMPLETADO' && !showCancelBox"
            color="error"
            variant="text"
            size="small"
            prepend-icon="ri-close-circle-line"
            @click="activeTab = 'summary'; showCancelBox = true"
          >
            Anular venta
          </VBtn>
        </div>
        <VBtn variant="tonal" color="default" @click="isOpen = false">
          Cerrar
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>

<style scoped>
.pdf-viewer-wrap {
  width: 100%;
  height: 64vh;
  min-height: 460px;
  border-radius: 8px;
  overflow: hidden;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  background: #525659;
}

.pdf-viewer-frame {
  width: 100%;
  height: 100%;
  border: none;
  display: block;
}
</style>
