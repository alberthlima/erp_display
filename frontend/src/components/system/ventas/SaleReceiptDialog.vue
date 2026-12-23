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

const isCancelling = ref(false)
const showCancelBox = ref(false)
const cancelReason = ref('')

watch(isOpen, val => {
  if (!val) {
    showCancelBox.value = false
    cancelReason.value = ''
  }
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

const paymentLabel = method => {
  const map = {
    EFECTIVO: 'Efectivo',
    QR: 'Pago QR',
    TRANSFERENCIA: 'Transferencia',
    TARJETA: 'Tarjeta',
    MIXTO: 'Pago Mixto',
  }
  return map[method] || method
}

const buildWhatsappText = () => {
  if (!props.sale) return ''
  const s = props.sale
  const lines = [
    `*DISPLAY IMPORTADORA*`,
    `*COMPROBANTE DE VENTA ${s.code}*`,
    `Fecha: ${formatDate(s.created_at)}`,
    `Sucursal: ${s.branch?.name || '—'}`,
    s.customer_name ? `Cliente: ${s.customer_name}` : null,
    s.customer_document ? `CI/NIT: ${s.customer_document}` : null,
    `Pago: ${paymentLabel(s.payment_method)}${s.payment_reference ? ` (${s.payment_reference})` : ''}`,
    ``,
    `*Equipos:*`,
    ...(s.items || []).map((item, idx) => {
      const unit = item.inventory_unit || {}
      const prod = unit.product || {}
      const brand = prod.brand?.name ? `${prod.brand.name} ` : ''
      const v = unit.variant
      const specs = v ? [v.cpu, v.ram, v.storage].filter(Boolean).join(' / ') : ''
      const war = item.warranty_months ? ` • Garantía: ${item.warranty_months} meses` : ''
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

const printTicket = () => {
  window.print()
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
    toast.error(err?.data?.message || 'Error al anular la venta')
  } finally {
    isCancelling.value = false
  }
}
</script>

<template>
  <VDialog
    v-model="isOpen"
    max-width="560"
    :fullscreen="$vuetify.display.xs"
    scrollable
  >
    <VCard v-if="sale" class="receipt-card">
      <VCardTitle class="d-flex align-center justify-space-between gap-2 pa-4 bg-primary text-white">
        <div class="d-flex align-center gap-2" style="min-width: 0; flex: 1;">
          <VIcon icon="ri-receipt-line" size="22" class="flex-shrink-0" />
          <div style="min-width: 0;">
            <div class="text-subtitle-1 font-weight-bold text-white text-truncate">
              {{ sale.code }}
            </div>
            <div class="text-caption text-white text-truncate" style="opacity: 0.85;">
              {{ sale.branch?.name }} • {{ formatDate(sale.created_at) }}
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

      <VCardText class="pa-4">
        <!-- Datos de cliente y pago -->
        <VSheet class="pa-3 rounded-lg mb-4" color="surface" border>
          <VRow dense>
            <VCol cols="6">
              <div class="text-caption text-medium-emphasis">Cliente</div>
              <div class="text-body-2 font-weight-medium">
                {{ sale.customer_name || 'Cliente Mostrador' }}
              </div>
              <div v-if="sale.customer_document" class="text-caption text-medium-emphasis">
                CI/NIT: {{ sale.customer_document }}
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
            </VCol>
            <VCol v-if="sale.customer_phone" cols="6" class="mt-2">
              <div class="text-caption text-medium-emphasis">WhatsApp</div>
              <div class="text-body-2">{{ sale.customer_phone }}</div>
            </VCol>
            <VCol cols="6" class="mt-2">
              <div class="text-caption text-medium-emphasis">Vendedor</div>
              <div class="text-body-2">
                {{ sale.user ? `${sale.user.name} ${sale.user.surname || ''}`.trim() : '—' }}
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
                    Garantía {{ item.warranty_months }}m
                  </VChip>
                </div>
                <div v-if="item.inventory_unit?.variant" class="text-caption text-medium-emphasis mt-1">
                  {{ [
                    item.inventory_unit.variant.cpu,
                    item.inventory_unit.variant.ram,
                    item.inventory_unit.variant.storage,
                    item.inventory_unit.variant.gpu,
                  ].filter(Boolean).join(' • ') }}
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
      </VCardText>

      <VDivider />

      <VCardActions class="pa-4 d-flex flex-wrap gap-2 justify-space-between">
        <div class="d-flex flex-wrap gap-2 flex-grow-1">
          <VBtn
            color="success"
            variant="elevated"
            prepend-icon="ri-whatsapp-line"
            class="flex-grow-1"
            @click="sendWhatsapp"
          >
            WhatsApp
          </VBtn>
          <VBtn
            color="secondary"
            variant="tonal"
            prepend-icon="ri-file-copy-line"
            @click="copySummary"
          >
            Copiar
          </VBtn>
          <VBtn
            color="primary"
            variant="tonal"
            prepend-icon="ri-printer-line"
            @click="printTicket"
          >
            Imprimir
          </VBtn>
        </div>
        <VBtn
          v-if="canCancel && sale.status === 'COMPLETADO' && !showCancelBox"
          color="error"
          variant="text"
          prepend-icon="ri-close-circle-line"
          @click="showCancelBox = true"
        >
          Anular
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
