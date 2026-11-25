<script setup>
import { requiredValidator } from '@/utils/validators'

const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  ruleSelected: {
    type: Object,
    required: true,
  },
  categories: {
    type: Array,
    required: true,
  },
  products: {
    type: Array,
    default: () => [],
  },
})

const emit = defineEmits([
  'update:isDialogVisible',
  'editRule',
])

const toast = useMaterializeToast()
const isLoading = ref(false)

const id = ref(null)
const form = ref({
  category_id: null,
  product_id: null,
  condition_grade: 'A',
  min_price: null,
  max_price: null,
  hardware_months: 24,
  battery_months: 1,
  battery_override_only: false,
  observations: '',
  priority: 0,
  is_active: true,
})

const gradeOptions = [
  { value: 'ALL', title: 'Todos los Grados (A, B, C, D)' },
  { value: 'A', title: 'CAT A' },
  { value: 'B', title: 'CAT B' },
  { value: 'A_B', title: 'CAT A y B (Gama Alta / Media)' },
  { value: 'C+', title: 'CAT C+ (Grado Especial)' },
  { value: 'C', title: 'CAT C' },
  { value: 'C_D', title: 'CAT C y D' },
  { value: 'D', title: 'CAT D (Outlet / Falla)' },
]

const batteryOptions = [
  { value: null, title: 'No aplica (Sin batería / No cubre)' },
  { value: 0, title: '0 meses (Pierde cobertura de batería)' },
  { value: 1, title: '1 mes de cobertura' },
  { value: 2, title: '2 meses de cobertura' },
  { value: 3, title: '3 meses de cobertura' },
  { value: 6, title: '6 meses de cobertura' },
]

watch(
  () => props.ruleSelected,
  newVal => {
    if (newVal) {
      id.value = newVal.id
      form.value = {
        category_id: newVal.category_id || null,
        product_id: newVal.product_id || null,
        condition_grade: newVal.condition_grade || 'ALL',
        min_price: newVal.min_price,
        max_price: newVal.max_price,
        hardware_months: newVal.hardware_months ?? 0,
        battery_months: newVal.battery_months !== undefined ? newVal.battery_months : null,
        battery_override_only: Boolean(newVal.battery_override_only),
        observations: newVal.observations || '',
        priority: newVal.priority || 0,
        is_active: Boolean(newVal.is_active),
      }
    }
  },
  { immediate: true },
)

const update = async () => {
  if (form.value.hardware_months === null || form.value.hardware_months === '') {
    toast.showError('Los meses de garantía de hardware son obligatorios', 'Validación')
    return
  }

  try {
    isLoading.value = true
    await $api('/warranty-rules/' + id.value, {
      method: 'PUT',
      body: {
        category_id: form.value.category_id || null,
        product_id: form.value.product_id || null,
        condition_grade: form.value.condition_grade,
        min_price: form.value.min_price !== null && form.value.min_price !== '' ? Number(form.value.min_price) : null,
        max_price: form.value.max_price !== null && form.value.max_price !== '' ? Number(form.value.max_price) : null,
        hardware_months: Number(form.value.hardware_months),
        battery_months: form.value.battery_months !== null && form.value.battery_months !== '' ? Number(form.value.battery_months) : null,
        battery_override_only: Boolean(form.value.battery_override_only),
        observations: form.value.observations ? form.value.observations.trim() : null,
        priority: Number(form.value.priority || 0),
        is_active: Boolean(form.value.is_active),
      },
      onResponse({ response }) {
        if (response.status === 200) {
          toast.showSuccess(response._data.message || 'Regla de garantía actualizada correctamente', 'Éxito')
          emit('update:isDialogVisible', false)
          emit('editRule', response._data.data)
        } else {
          toast.showError(response._data.message || 'Error al actualizar regla de garantía', 'Error')
        }
      },
    })
  } catch (error) {
    console.error(error)
    toast.showError('Error de conexión con el servidor', 'Error')
  } finally {
    isLoading.value = false
  }
}

const onFormReset = () => {
  emit('update:isDialogVisible', false)
}

const dialogVisibleUpdate = val => {
  emit('update:isDialogVisible', val)
}
</script>

<template>
  <VDialog
    :width="$vuetify.display.smAndDown ? 'auto' : 720"
    :model-value="props.isDialogVisible"
    @update:model-value="dialogVisibleUpdate"
  >
    <VCard class="pa-sm-11 pa-3">
      <DialogCloseBtn variant="text" size="default" @click="onFormReset" />
      <VCardText class="pt-5">
        <div class="text-center pb-8">
          <VIcon
            icon="ri-edit-box-line"
            size="48"
            color="primary"
            class="mb-3"
          />
          <h4 class="text-h4 font-weight-bold mb-2">Editar Regla de Garantía</h4>
          <p class="text-body-1 text-medium-emphasis mb-0">
            Ajusta los plazos de cobertura de hardware, batería o umbrales de precio.
          </p>
        </div>

        <VForm @submit.prevent="update">
          <VRow>
            <!-- Tipo de Producto / Categoría -->
            <VCol cols="12" sm="6">
              <VSelect
                v-model="form.category_id"
                :items="props.categories"
                item-title="name"
                item-value="id"
                label="Tipo de Producto (Categoría)"
                placeholder="Universal / Todas las categorías"
                prepend-inner-icon="ri-apps-2-line"
                clearable
              />
            </VCol>

            <!-- Grado / Condición -->
            <VCol cols="12" sm="6">
              <VSelect
                v-model="form.condition_grade"
                :items="gradeOptions"
                item-title="title"
                item-value="value"
                label="Grado / Condición *"
                prepend-inner-icon="ri-award-line"
                :rules="[requiredValidator]"
              />
            </VCol>

            <!-- Modelo Específico (Opcional) -->
            <VCol cols="12">
              <VAutocomplete
                v-model="form.product_id"
                :items="props.products"
                item-title="model_name"
                item-value="id"
                label="Modelo Específico (Opcional - Excepciones de Lote)"
                placeholder="Dejar vacío si aplica a toda la categoría..."
                prepend-inner-icon="ri-computer-line"
                clearable
              >
                <template #item="{ props: itemProps, item }">
                  <VListItem v-bind="itemProps" :subtitle="(item.raw.brand?.name || '') + ' • ' + (item.raw.sku_base || '')" />
                </template>
              </VAutocomplete>
            </VCol>

            <!-- Rango de Precios -->
            <VCol cols="12" sm="6">
              <VTextField
                v-model.number="form.min_price"
                label="Precio Mínimo (Bs)"
                placeholder="Ej: 2000"
                type="number"
                min="0"
                prefix="Bs"
                prepend-inner-icon="ri-money-dollar-circle-line"
                clearable
                hint="Dejar vacío si no tiene límite inferior"
                persistent-hint
              />
            </VCol>

            <VCol cols="12" sm="6">
              <VTextField
                v-model.number="form.max_price"
                label="Precio Máximo (Bs)"
                placeholder="Ej: 6999"
                type="number"
                min="0"
                prefix="Bs"
                prepend-inner-icon="ri-money-dollar-circle-line"
                clearable
                hint="Dejar vacío si no tiene límite superior"
                persistent-hint
              />
            </VCol>

            <!-- Garantía Hardware & Batería -->
            <VCol cols="12" sm="6">
              <VTextField
                v-model.number="form.hardware_months"
                label="Garantía de Hardware *"
                placeholder="24"
                type="number"
                min="0"
                max="120"
                suffix="meses"
                prepend-inner-icon="ri-cpu-line"
                :rules="[requiredValidator]"
              />
            </VCol>

            <VCol cols="12" sm="6">
              <VSelect
                v-model="form.battery_months"
                :items="batteryOptions"
                item-title="title"
                item-value="value"
                label="Garantía de Batería"
                prepend-inner-icon="ri-battery-charge-line"
              />
            </VCol>

            <!-- Switch Excepción solo batería -->
            <VCol v-if="form.product_id" cols="12">
              <VSwitch
                v-model="form.battery_override_only"
                label="Solo restringir batería (heredar el hardware del CAT / Precio)"
                color="warning"
                inset
              />
            </VCol>

            <!-- Observaciones -->
            <VCol cols="12">
              <VTextField
                v-model="form.observations"
                label="Observaciones y Excepciones"
                placeholder="Ej: Estándar gama alta/media, Restricción de lote de fábrica..."
                prepend-inner-icon="ri-information-line"
              />
            </VCol>

            <!-- Prioridad -->
            <VCol cols="12" sm="6">
              <VTextField
                v-model.number="form.priority"
                label="Prioridad de Evaluación"
                placeholder="0"
                type="number"
                prepend-inner-icon="ri-sort-asc"
                hint="Mayor número evalúa antes (ej: 10 para excepciones)"
                persistent-hint
              />
            </VCol>

            <!-- Estado -->
            <VCol cols="12" sm="6" class="d-flex align-center">
              <VSwitch
                v-model="form.is_active"
                label="Regla Activa"
                color="primary"
                inset
              />
            </VCol>

            <!-- Botones alineados con BrandEditDialog -->
            <VCol cols="12" class="d-flex flex-wrap justify-center gap-4 mt-6">
              <VBtn
                type="submit"
                color="success"
                class="px-8"
                :loading="isLoading"
                :disabled="isLoading"
              >
                <VIcon start icon="ri-save-3-fill" />
                <span class="font-weight-bold">{{
                  isLoading ? "Guardando..." : "Guardar Cambios"
                }}</span>
              </VBtn>

              <VBtn
                color="secondary"
                class="px-8"
                :disabled="isLoading"
                @click="onFormReset"
              >
                <VIcon start icon="ri-arrow-left-line" />
                <span class="font-weight-bold">Cancelar</span>
              </VBtn>
            </VCol>
          </VRow>
        </VForm>
      </VCardText>
    </VCard>
  </VDialog>
</template>
