<script setup>
const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  customerId: {
    type: [Number, String],
    default: null,
  },
})

const emit = defineEmits(['update:modelValue', 'edit'])

const isOpen = computed({
  get: () => props.modelValue,
  set: val => emit('update:modelValue', val),
})

const activeTab = ref('general')
const isLoading = ref(false)
const detail = ref(null)

const fetchDetail = async () => {
  if (!props.customerId) return
  try {
    isLoading.value = true
    const res = await $api(`/customers/${props.customerId}`, { method: 'GET' })
    detail.value = res.data || null
  } catch (err) {
    console.error('Error cargando detalle de cliente:', err)
  } finally {
    isLoading.value = false
  }
}

watch(
  [isOpen, () => props.customerId],
  ([open, id]) => {
    if (open && id) {
      activeTab.value = 'general'
      fetchDetail()
    } else if (!open) {
      detail.value = null
    }
  },
  { immediate: true },
)

const formatMoney = (value, currency = 'BOB') => {
  const sym = String(currency).toUpperCase() === 'PEN' ? 'S/' : 'Bs.'
  const num = Number(value || 0)
  return `${sym} ${num.toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

const formatDateOnly = dateStr => {
  if (typeof dateStr === 'string' && /^\d{4}-\d{2}-\d{2}/.test(dateStr)) {
    const [y, m, d] = dateStr.slice(0, 10).split('-')
    return `${d}/${m}/${y}`
  }
  return dateStr || '—'
}
</script>

<template>
  <VDialog
    v-model="isOpen"
    max-width="860"
    :fullscreen="$vuetify.display.xs"
    scrollable
  >
    <VCard>
      <VCardTitle class="d-flex align-center justify-space-between pa-4 bg-primary text-white">
        <div class="d-flex align-center gap-2" style="min-width: 0;">
          <VIcon icon="ri-contacts-book-2-line" size="22" />
          <div style="min-width: 0;">
            <div class="text-subtitle-1 font-weight-bold text-white text-truncate">
              {{ detail?.full_name || 'Detalle del Cliente' }}
            </div>
            <div v-if="detail" class="text-caption text-white" style="opacity: 0.85;">
              {{ detail.document_type }}: {{ detail.formatted_document || detail.document_number }} • {{ detail.customer_type }}
            </div>
          </div>
        </div>
        <VBtn icon="ri-close-line" variant="text" color="white" size="small" @click="isOpen = false" />
      </VCardTitle>

      <VTabs v-model="activeTab" color="primary" grow density="compact" class="border-b">
        <VTab value="general" prepend-icon="ri-user-line">Datos y Factura</VTab>
        <VTab value="sales" prepend-icon="ri-shopping-bag-3-line">
          Compras ({{ detail?.sales?.length || 0 }})
        </VTab>
        <VTab value="returns" prepend-icon="ri-refund-2-line">
          Devoluciones ({{ detail?.returns?.length || 0 }})
        </VTab>
        <VTab value="warranties" prepend-icon="ri-shield-check-line">
          Garantías ({{ detail?.warranties?.length || 0 }})
        </VTab>
      </VTabs>

      <VCardText class="pa-4">
        <div v-if="isLoading" class="d-flex justify-center py-8">
          <VProgressCircular indeterminate color="primary" />
        </div>

        <VWindow v-else-if="detail" v-model="activeTab">
          <!-- Datos Generales y Fiscales -->
          <VWindowItem value="general">
            <VRow dense>
              <VCol cols="12" md="6">
                <VSheet class="pa-3 rounded-lg h-100" border>
                  <div class="text-caption font-weight-bold text-primary text-uppercase mb-2">
                    Identidad y Contacto
                  </div>
                  <div class="text-body-2 mb-1"><strong>Documento:</strong> {{ detail.document_type }} {{ detail.formatted_document || detail.document_number }}</div>
                  <div class="text-body-2 mb-1"><strong>Nombre:</strong> {{ detail.full_name }}</div>
                  <div class="text-body-2 mb-1"><strong>WhatsApp:</strong> {{ detail.phone || '—' }}</div>
                  <div class="text-body-2 mb-1"><strong>Correo:</strong> {{ detail.email || '—' }}</div>
                  <div class="text-body-2 mb-1"><strong>País / Ciudad:</strong> {{ detail.country }} {{ detail.city ? `• ${detail.city}` : '' }}</div>
                  <div v-if="detail.address" class="text-body-2"><strong>Dirección:</strong> {{ detail.address }}</div>
                </VSheet>
              </VCol>
              <VCol cols="12" md="6">
                <VSheet class="pa-3 rounded-lg h-100" border>
                  <div class="text-caption font-weight-bold text-primary text-uppercase mb-2">
                    Datos de Facturación
                  </div>
                  <div class="mb-2">
                    <VChip size="small" :color="detail.requires_invoice ? 'success' : 'default'" variant="tonal">
                      {{ detail.requires_invoice ? 'Requiere Factura' : 'Sin factura habitual' }}
                    </VChip>
                  </div>
                  <div class="text-body-2 mb-1"><strong>{{ detail.country === 'PE' ? 'RUC' : 'NIT / CI Factura' }}:</strong> {{ detail.tax_id || '—' }}</div>
                  <div class="text-body-2 mb-1"><strong>Razón Social:</strong> {{ detail.business_name || '—' }}</div>
                  <div class="text-body-2 mb-1"><strong>Correo Factura:</strong> {{ detail.tax_email || '—' }}</div>
                  <div v-if="detail.notes" class="text-caption text-medium-emphasis mt-2 pt-2 border-t">
                    <strong>Notas:</strong> {{ detail.notes }}
                  </div>
                </VSheet>
              </VCol>
            </VRow>
          </VWindowItem>

          <!-- Historial de Compras POS -->
          <VWindowItem value="sales">
            <div v-if="!detail.sales?.length" class="text-center py-8 text-medium-emphasis">
              Sin compras registradas en POS.
            </div>
            <div v-else class="d-flex flex-column gap-2">
              <VSheet v-for="sale in detail.sales" :key="sale.id" class="pa-3 rounded-lg" border>
                <div class="d-flex justify-space-between align-start flex-wrap gap-2">
                  <div>
                    <div class="d-flex align-center gap-2">
                      <span class="font-weight-bold text-primary">{{ sale.code }}</span>
                      <VChip size="x-small" :color="sale.status === 'COMPLETADO' ? 'success' : 'warning'" variant="tonal">
                        {{ sale.status }}
                      </VChip>
                      <VChip v-if="sale.requires_invoice" size="x-small" color="info" variant="tonal">
                        Factura: {{ sale.invoice_tax_id }}
                      </VChip>
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      {{ formatDateOnly(sale.sale_date) }} • {{ sale.branch?.name }} • {{ sale.payment_method }}
                    </div>
                    <div class="mt-1 d-flex flex-wrap gap-1">
                      <VChip
                        v-for="item in sale.items"
                        :key="item.id"
                        size="x-small"
                        variant="outlined"
                      >
                        {{ item.inventory_unit?.product?.brand?.name }} {{ item.inventory_unit?.product?.model_name }} ({{ item.inventory_unit?.serial }})
                      </VChip>
                    </div>
                  </div>
                  <div class="text-subtitle-1 font-weight-bold text-success">
                    {{ formatMoney(sale.total, sale.currency) }}
                  </div>
                </div>
              </VSheet>
            </div>
          </VWindowItem>

          <!-- Devoluciones -->
          <VWindowItem value="returns">
            <div v-if="!detail.returns?.length" class="text-center py-8 text-medium-emphasis">
              Sin devoluciones registradas.
            </div>
            <div v-else class="d-flex flex-column gap-2">
              <VSheet v-for="ret in detail.returns" :key="ret.id" class="pa-3 rounded-lg" border>
                <div class="d-flex justify-space-between align-start gap-2">
                  <div>
                    <div class="font-weight-bold text-primary">{{ ret.code }} • {{ ret.refund_method }}</div>
                    <div class="text-caption text-medium-emphasis">
                      {{ formatDateOnly(ret.return_date) }} • {{ ret.branch?.name }} • {{ ret.reason }}
                    </div>
                  </div>
                  <div class="font-weight-bold text-error">
                    {{ formatMoney(ret.refund_amount, ret.currency) }}
                  </div>
                </div>
              </VSheet>
            </div>
          </VWindowItem>

          <!-- Garantías -->
          <VWindowItem value="warranties">
            <div v-if="!detail.warranties?.length" class="text-center py-8 text-medium-emphasis">
              Sin casos de garantía registrados.
            </div>
            <div v-else class="d-flex flex-column gap-2">
              <VSheet v-for="wc in detail.warranties" :key="wc.id" class="pa-3 rounded-lg" border>
                <div class="d-flex justify-space-between align-start gap-2">
                  <div>
                    <div class="d-flex align-center gap-2">
                      <span class="font-weight-bold text-primary">{{ wc.code }}</span>
                      <VChip size="x-small" color="info" variant="tonal">{{ wc.status }}</VChip>
                    </div>
                    <div class="text-caption text-medium-emphasis">
                      Ingreso: {{ formatDateOnly(wc.received_date) }} • S/N: {{ wc.inventory_unit?.serial }} • {{ wc.reported_issue }}
                    </div>
                  </div>
                  <div v-if="wc.service_cost" class="font-weight-bold text-info">
                    {{ formatMoney(wc.service_cost, wc.currency) }}
                  </div>
                </div>
              </VSheet>
            </div>
          </VWindowItem>
        </VWindow>
      </VCardText>

      <VDivider />
      <VCardActions class="pa-4 d-flex justify-space-between">
        <VBtn
          v-if="detail"
          color="primary"
          variant="tonal"
          prepend-icon="ri-edit-line"
          @click="isOpen = false; emit('edit', detail)"
        >
          Editar Ficha
        </VBtn>
        <VBtn variant="tonal" color="default" @click="isOpen = false">
          Cerrar
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
