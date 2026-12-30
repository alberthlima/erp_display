<script setup>
const props = defineProps({
  modelValue: {
    type: Boolean,
    default: false,
  },
  customer: {
    type: Object,
    default: null,
  },
})

const emit = defineEmits(['update:modelValue', 'saved'])

const toast = useMaterializeToast()

const isOpen = computed({
  get: () => props.modelValue,
  set: val => emit('update:modelValue', val),
})

const isEdit = computed(() => Boolean(props.customer?.id))
const isSaving = ref(false)

const docTypes = [
  { value: 'CI', title: 'CI (Bolivia)' },
  { value: 'NIT', title: 'NIT (Bolivia)' },
  { value: 'DNI', title: 'DNI (Perú)' },
  { value: 'RUC', title: 'RUC (Perú)' },
  { value: 'PASAPORTE', title: 'Pasaporte' },
  { value: 'CEX', title: 'Carnet Extranjería' },
]

const boliviaExtensions = ['LP', 'CB', 'SC', 'OR', 'PT', 'TJ', 'CH', 'BE', 'PD']

const customerTypes = [
  { value: 'PERSONA', title: 'Persona Natural' },
  { value: 'EMPRESA', title: 'Empresa' },
  { value: 'REVENDEDOR', title: 'Revendedor / Mayorista' },
]

const countries = [
  { value: 'BO', title: 'Bolivia (BO)' },
  { value: 'PE', title: 'Perú (PE)' },
]

const defaultForm = () => ({
  document_type: 'CI',
  document_number: '',
  document_complement: '',
  document_extension: null,
  full_name: '',
  phone: '',
  email: '',
  country: 'BO',
  city: '',
  address: '',
  customer_type: 'PERSONA',
  requires_invoice: false,
  tax_id: '',
  business_name: '',
  tax_email: '',
  notes: '',
  is_active: true,
})

const form = ref(defaultForm())

watch(
  [isOpen, () => props.customer],
  ([open, cust]) => {
    if (!open) return
    if (cust?.id) {
      form.value = {
        document_type: cust.document_type || 'CI',
        document_number: cust.document_number || '',
        document_complement: cust.document_complement || '',
        document_extension: cust.document_extension || null,
        full_name: cust.full_name || '',
        phone: cust.phone || '',
        email: cust.email || '',
        country: cust.country || 'BO',
        city: cust.city || '',
        address: cust.address || '',
        customer_type: cust.customer_type || 'PERSONA',
        requires_invoice: Boolean(cust.requires_invoice),
        tax_id: cust.tax_id || '',
        business_name: cust.business_name || '',
        tax_email: cust.tax_email || '',
        notes: cust.notes || '',
        is_active: cust.is_active !== false,
      }
    } else {
      form.value = defaultForm()
    }
  },
  { immediate: true },
)

const copyIdentityToInvoice = () => {
  const doc = String(form.value.document_number || '').trim()
  const comp = String(form.value.document_complement || '').trim()
  form.value.tax_id = doc ? (comp ? `${doc}-${comp}` : doc) : ''
  form.value.business_name = String(form.value.full_name || '').trim()
  if (!form.value.tax_email && form.value.email) {
    form.value.tax_email = form.value.email
  }
}

const submit = async () => {
  if (!form.value.document_number.trim()) {
    toast.warning('Ingresa el número de documento')
    return
  }
  if (!form.value.full_name.trim()) {
    toast.warning('Ingresa el nombre completo del cliente')
    return
  }
  if (form.value.requires_invoice && (!form.value.tax_id.trim() || !form.value.business_name.trim())) {
    toast.warning(`Para facturación ingresa ${form.value.country === 'PE' ? 'RUC' : 'NIT'} y Razón Social`)
    return
  }

  try {
    isSaving.value = true
    const payload = {
      ...form.value,
      document_number: form.value.document_number.trim(),
      document_complement: form.value.document_complement.trim() || null,
      document_extension: form.value.document_extension || null,
      full_name: form.value.full_name.trim(),
      phone: form.value.phone.trim() || null,
      email: form.value.email.trim() || null,
      city: form.value.city.trim() || null,
      address: form.value.address.trim() || null,
      tax_id: form.value.tax_id.trim() || null,
      business_name: form.value.business_name.trim() || null,
      tax_email: form.value.tax_email.trim() || null,
      notes: form.value.notes.trim() || null,
    }

    const res = isEdit.value
      ? await $api(`/customers/${props.customer.id}`, { method: 'PUT', body: payload })
      : await $api('/customers', { method: 'POST', body: payload })

    toast.success(res.message || 'Cliente guardado correctamente')
    emit('saved', res.data)
    isOpen.value = false
  } catch (err) {
    const errors = Object.values(err?._data?.errors || err?.data?.errors || {}).flat().join(' • ')
    toast.error(errors || err?._data?.message || err?.data?.message || 'Error al guardar cliente')
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <VDialog
    v-model="isOpen"
    max-width="760"
    :fullscreen="$vuetify.display.xs"
    scrollable
  >
    <VCard>
      <VCardTitle class="d-flex align-center justify-space-between pa-4 bg-primary text-white">
        <div class="d-flex align-center gap-2">
          <VIcon :icon="isEdit ? 'ri-user-settings-line' : 'ri-user-add-line'" size="22" />
          <span class="text-subtitle-1 font-weight-bold text-white">
            {{ isEdit ? 'Editar Cliente' : 'Nuevo Cliente' }}
          </span>
        </div>
        <VBtn icon="ri-close-line" variant="text" color="white" size="small" @click="isOpen = false" />
      </VCardTitle>

      <VCardText class="pa-4">
        <!-- Sección Identidad -->
        <div class="text-subtitle-2 font-weight-bold text-primary mb-2 d-flex align-center gap-1">
          <VIcon icon="ri-id-card-line" size="18" />
          Identidad y Contacto
        </div>
        <VRow dense>
          <VCol cols="6" sm="3">
            <VSelect
              v-model="form.document_type"
              :items="docTypes"
              label="Tipo Doc."
              density="compact"
            />
          </VCol>
          <VCol cols="6" sm="4">
            <VTextField
              v-model="form.document_number"
              label="N° Documento *"
              placeholder="Ej: 6842145"
              density="compact"
            />
          </VCol>
          <VCol cols="6" sm="2">
            <VTextField
              v-model="form.document_complement"
              label="Comp."
              placeholder="1A"
              density="compact"
            />
          </VCol>
          <VCol cols="6" sm="3">
            <VSelect
              v-model="form.document_extension"
              :items="boliviaExtensions"
              label="Extensión (BO)"
              clearable
              density="compact"
            />
          </VCol>

          <VCol cols="12" sm="7">
            <VTextField
              v-model="form.full_name"
              label="Nombre completo *"
              placeholder="Ej: Juan Carlos Mamani"
              density="compact"
            />
          </VCol>
          <VCol cols="12" sm="5">
            <VSelect
              v-model="form.customer_type"
              :items="customerTypes"
              label="Tipo de cliente"
              density="compact"
            />
          </VCol>

          <VCol cols="12" sm="4">
            <VTextField
              v-model="form.phone"
              label="WhatsApp / Teléfono"
              placeholder="591..."
              prepend-inner-icon="ri-whatsapp-line"
              density="compact"
            />
          </VCol>
          <VCol cols="12" sm="5">
            <VTextField
              v-model="form.email"
              label="Correo electrónico"
              type="email"
              density="compact"
            />
          </VCol>
          <VCol cols="12" sm="3">
            <VSelect
              v-model="form.country"
              :items="countries"
              label="País"
              density="compact"
            />
          </VCol>

          <VCol cols="12" sm="5">
            <VTextField
              v-model="form.city"
              label="Ciudad"
              placeholder="La Paz, Santa Cruz, Lima..."
              density="compact"
            />
          </VCol>
          <VCol cols="12" sm="7">
            <VTextField
              v-model="form.address"
              label="Dirección (opcional)"
              density="compact"
            />
          </VCol>
        </VRow>

        <VDivider class="my-4" />

        <!-- Sección Facturación -->
        <div class="d-flex align-center justify-space-between flex-wrap gap-2 mb-2">
          <div class="text-subtitle-2 font-weight-bold text-primary d-flex align-center gap-1">
            <VIcon icon="ri-bill-line" size="18" />
            Datos de Facturación
          </div>
          <VBtn
            v-if="form.requires_invoice"
            size="x-small"
            variant="tonal"
            color="primary"
            @click="copyIdentityToInvoice"
          >
            Usar mismo Documento y Nombre
          </VBtn>
        </div>

        <VSheet class="pa-3 rounded-lg mb-3" color="surface" border>
          <VSwitch
            v-model="form.requires_invoice"
            label="Cliente requiere factura habitualmente"
            color="primary"
            density="compact"
            hide-details
          />
          <VRow v-if="form.requires_invoice" dense class="mt-2">
            <VCol cols="12" sm="4">
              <VTextField
                v-model="form.tax_id"
                :label="form.country === 'PE' ? 'RUC *' : 'NIT / CI Factura *'"
                density="compact"
              />
            </VCol>
            <VCol cols="12" sm="8">
              <VTextField
                v-model="form.business_name"
                label="Razón Social *"
                density="compact"
              />
            </VCol>
            <VCol cols="12">
              <VTextField
                v-model="form.tax_email"
                label="Correo para envío de factura (opcional)"
                type="email"
                density="compact"
                hide-details
              />
            </VCol>
          </VRow>
        </VSheet>

        <VRow dense>
          <VCol cols="12">
            <VTextarea
              v-model="form.notes"
              label="Notas internas (opcional)"
              rows="2"
              density="compact"
              hide-details
            />
          </VCol>
          <VCol v-if="isEdit" cols="12" class="mt-2">
            <VSwitch
              v-model="form.is_active"
              label="Cliente activo"
              color="success"
              density="compact"
              hide-details
            />
          </VCol>
        </VRow>
      </VCardText>

      <VDivider />
      <VCardActions class="pa-4 d-flex justify-end gap-2">
        <VBtn variant="tonal" color="default" @click="isOpen = false">
          Cancelar
        </VBtn>
        <VBtn color="primary" variant="elevated" :loading="isSaving" prepend-icon="ri-save-line" @click="submit">
          {{ isEdit ? 'Guardar Cambios' : 'Registrar Cliente' }}
        </VBtn>
      </VCardActions>
    </VCard>
  </VDialog>
</template>
