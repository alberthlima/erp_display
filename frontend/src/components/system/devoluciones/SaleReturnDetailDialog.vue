<script setup>
const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  saleReturn: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['update:modelValue'])

const isOpen = computed({
  get: () => props.modelValue,
  set: val => emit('update:modelValue', val),
})

const currencySymbol = computed(() =>
  String(props.saleReturn?.currency || 'BOB').toUpperCase() === 'PEN' ? 'S/' : 'Bs.',
)

const formatMoney = value => {
  const num = Number(value || 0)
  return `${currencySymbol.value} ${num.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

const formatDateOnly = (dateStr, fallbackIso = null) => {
  if (typeof dateStr === 'string' && /^\d{4}-\d{2}-\d{2}/.test(dateStr)) {
    const [y, m, d] = dateStr.slice(0, 10).split('-')
    return `${d}/${m}/${y}`
  }
  return fallbackIso ? new Date(fallbackIso).toLocaleDateString('es-BO') : '—'
}

const methodLabel = m => ({
  EFECTIVO: 'Efectivo',
  QR: 'QR',
  TRANSFERENCIA: 'Transferencia',
  NOTA_CREDITO: 'Nota de Crédito / Cambio',
  SIN_REEMBOLSO: 'Sin Reembolso Económico',
}[m] || m)

const statusLabel = s => ({
  EN_TESTEO: 'En Testeo',
  DISPONIBLE: 'Disponible / Listo',
  DISPONIBLE_CON_DETALLE: 'Con Detalle Estético',
  EN_REPARACION: 'No Enciende / Taller',
  FALLA_SISTEMA: 'Falla de Sistema / SO',
}[s] || s)

const originCode = computed(() =>
  props.saleReturn?.source_type === 'SALE'
    ? props.saleReturn?.sale?.code
    : props.saleReturn?.inventory_exit?.code,
)

const printVoucher = () => {
  if (!props.saleReturn) return
  const r = props.saleReturn
  const rowsHtml = (r.items || []).map((item, idx) => `
    <tr>
      <td>${idx + 1}</td>
      <td>
        <strong>${item.inventory_unit?.product?.brand?.name || ''} ${item.inventory_unit?.product?.model_name || 'Equipo'}</strong><br/>
        <small>S/N: <strong>${item.inventory_unit?.serial || '—'}</strong> • CAT ${item.inventory_unit?.condition_grade || '—'}</small>
      </td>
      <td>${item.return_branch?.name || '—'}</td>
      <td>${statusLabel(item.reentry_status)}</td>
      <td style="text-align:right;font-weight:bold;">${formatMoney(item.refund_amount)}</td>
    </tr>
  `).join('')

  const win = window.open('', '_blank', 'width=820,height=700')
  if (!win) return
  win.document.write(`
    <!DOCTYPE html>
    <html><head><title>Constancia de Devolución ${r.code}</title>
    <style>
      body { font-family: Arial, sans-serif; padding: 24px; color: #111; max-width: 740px; margin: 0 auto; }
      h1 { margin: 0 0 4px; font-size: 19px; }
      .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; border: 1px solid #cbd5e1; padding: 10px 12px; border-radius: 6px; margin: 12px 0; font-size: 13px; }
      table { width: 100%; border-collapse: collapse; margin-top: 10px; font-size: 12.5px; }
      th, td { border: 1px solid #cbd5e1; padding: 7px 8px; text-align: left; vertical-align: top; }
      th { background: #0f172a; color: #fff; }
      .total { margin-top: 12px; text-align: right; font-size: 17px; font-weight: bold; }
      .signs { display: grid; grid-template-columns: 1fr 1fr; gap: 40px; margin-top: 56px; text-align: center; font-size: 12.5px; }
      .line { border-top: 1px solid #334155; padding-top: 6px; }
    </style></head><body>
      <h1>RGM DISPLAY S.R.L. — CONSTANCIA DE DEVOLUCIÓN</h1>
      <div style="font-size:13px;"><strong>N°:</strong> ${r.code} &nbsp;|&nbsp; <strong>Venta origen:</strong> ${originCode.value || '—'} &nbsp;|&nbsp; <strong>Fecha:</strong> ${formatDateOnly(r.return_date, r.created_at)}</div>
      <div class="meta">
        <div><strong>Cliente:</strong> ${r.customer_name || 'Cliente Mostrador'}</div>
        <div><strong>CI / NIT:</strong> ${r.customer_document || '—'}</div>
        <div><strong>Sucursal venta:</strong> ${r.branch?.name || '—'}</div>
        <div><strong>Registrado por:</strong> ${r.user ? `${r.user.name} ${r.user.surname || ''}`.trim() : '—'}</div>
        <div style="grid-column: 1 / -1;"><strong>Reembolso:</strong> ${methodLabel(r.refund_method)}${r.refund_reference ? ` (Ref: ${r.refund_reference})` : ''}</div>
        <div style="grid-column: 1 / -1;"><strong>Motivo:</strong> ${r.reason}</div>
      </div>
      <table>
        <thead><tr><th>#</th><th>Equipo / Serial</th><th>Reingresa a</th><th>Estado Reingreso</th><th style="text-align:right;">Monto Devuelto</th></tr></thead>
        <tbody>${rowsHtml}</tbody>
      </table>
      <div class="total">TOTAL REEMBOLSADO: ${formatMoney(r.refund_amount)}</div>
      ${r.notes ? `<p style="font-size:12.5px;margin-top:10px;"><strong>Observaciones:</strong> ${r.notes}</p>` : ''}
      <div class="signs">
        <div class="line">Recibido por (Display Importadora)</div>
        <div class="line">Conforme (Cliente)</div>
      </div>
      <script>window.onload = () => window.print();<\/script>
    </body></html>
  `)
  win.document.close()
}

const sendWhatsapp = () => {
  if (!props.saleReturn) return
  const r = props.saleReturn
  const lines = [
    `*DISPLAY IMPORTADORA*`,
    `*CONSTANCIA DE DEVOLUCIÓN ${r.code}*`,
    `Venta origen: ${originCode.value || '—'}`,
    `Fecha: ${formatDateOnly(r.return_date, r.created_at)}`,
    r.customer_name ? `Cliente: ${r.customer_name}` : null,
    `Reembolso: ${methodLabel(r.refund_method)}${r.refund_reference ? ` (${r.refund_reference})` : ''}`,
    `Motivo: ${r.reason}`,
    ``,
    `*Equipos devueltos:*`,
    ...(r.items || []).map((i, idx) =>
      `${idx + 1}. ${i.inventory_unit?.product?.model_name || 'Equipo'} (S/N: ${i.inventory_unit?.serial || '—'}) — *${formatMoney(i.refund_amount)}*`,
    ),
    ``,
    `*TOTAL REEMBOLSADO: ${formatMoney(r.refund_amount)}*`,
  ].filter(Boolean)

  const phone = String(r.customer_phone || '').replace(/\D+/g, '')
  const url = phone
    ? `https://wa.me/${phone}?text=${encodeURIComponent(lines.join('\n'))}`
    : `https://wa.me/?text=${encodeURIComponent(lines.join('\n'))}`
  window.open(url, '_blank', 'noopener,noreferrer')
}
</script>

<template>
  <VDialog
    v-model="isOpen"
    max-width="640"
    :fullscreen="$vuetify.display.xs"
    scrollable
  >
    <VCard v-if="saleReturn">
      <VCardTitle class="d-flex align-center justify-space-between pa-4 bg-primary text-white">
        <div>
          <div class="text-subtitle-1 font-weight-bold text-white">{{ saleReturn.code }}</div>
          <div class="text-caption text-white" style="opacity: 0.85;">
            Origen: {{ originCode || '—' }} • {{ formatDateOnly(saleReturn.return_date, saleReturn.created_at) }}
          </div>
        </div>
        <VBtn icon="ri-close-line" variant="text" color="white" size="small" @click="isOpen = false" />
      </VCardTitle>

      <VCardText class="pa-4">
        <VSheet class="pa-3 rounded-lg mb-3" border>
          <VRow dense>
            <VCol cols="6">
              <div class="text-caption text-medium-emphasis">Cliente</div>
              <div class="text-body-2 font-weight-medium">{{ saleReturn.customer_name || 'Cliente Mostrador' }}</div>
              <div v-if="saleReturn.customer_document" class="text-caption text-medium-emphasis">CI/NIT: {{ saleReturn.customer_document }}</div>
            </VCol>
            <VCol cols="6">
              <div class="text-caption text-medium-emphasis">Reembolso</div>
              <div class="text-body-2 font-weight-medium">{{ methodLabel(saleReturn.refund_method) }}</div>
              <div v-if="saleReturn.refund_reference" class="text-caption text-medium-emphasis">Ref: {{ saleReturn.refund_reference }}</div>
            </VCol>
            <VCol cols="12" class="mt-2">
              <div class="text-caption text-medium-emphasis">Motivo</div>
              <div class="text-body-2">{{ saleReturn.reason }}</div>
            </VCol>
          </VRow>
        </VSheet>

        <div class="text-subtitle-2 font-weight-bold mb-2">Equipos reingresados ({{ saleReturn.items?.length || 0 }})</div>
        <div class="d-flex flex-column gap-2 mb-3">
          <VSheet v-for="item in saleReturn.items" :key="item.id" class="pa-3 rounded-lg" border>
            <div class="d-flex justify-space-between align-start gap-2">
              <div>
                <div class="text-body-2 font-weight-bold">
                  {{ item.inventory_unit?.product?.brand?.name }} {{ item.inventory_unit?.product?.model_name }}
                </div>
                <div class="d-flex flex-wrap gap-1 mt-1">
                  <VChip size="x-small" color="primary" variant="tonal">S/N: {{ item.inventory_unit?.serial }}</VChip>
                  <VChip size="x-small" color="info" variant="tonal">Destino: {{ item.return_branch?.name }}</VChip>
                  <VChip size="x-small" color="warning" variant="tonal">{{ statusLabel(item.reentry_status) }}</VChip>
                </div>
              </div>
              <div class="text-body-1 font-weight-bold text-error text-no-wrap">
                {{ formatMoney(item.refund_amount) }}
              </div>
            </div>
          </VSheet>
        </div>

        <VSheet class="pa-3 rounded-lg bg-var-theme-background d-flex justify-space-between align-center" border>
          <span class="font-weight-bold">TOTAL REEMBOLSADO</span>
          <span class="text-h6 font-weight-bold text-error">{{ formatMoney(saleReturn.refund_amount) }}</span>
        </VSheet>

        <VAlert v-if="saleReturn.notes" type="info" variant="tonal" density="compact" class="mt-3">
          <strong>Observaciones:</strong> {{ saleReturn.notes }}
        </VAlert>
      </VCardText>

      <VDivider />
      <VCardActions class="pa-3 d-flex flex-wrap justify-space-between gap-2">
        <div class="d-flex gap-2">
          <VBtn variant="tonal" color="success" prepend-icon="ri-whatsapp-line" @click="sendWhatsapp">
            WhatsApp
          </VBtn>
          <VBtn variant="tonal" color="primary" prepend-icon="ri-printer-line" @click="printVoucher">
            Imprimir Constancia
          </VBtn>
        </div>
        <VBtn variant="text" @click="isOpen = false">Cerrar</VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
