<script setup>
import { requiredValidator } from "@/utils/validators";

const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
});

const emit = defineEmits(["update:isDialogVisible", "addWarehouse"]);

const code = ref("");
const name = ref("");
const type = "warehouse"; // Fijo como almacén
const city = ref("La Paz");
const zone = ref("");
const address = ref("");
const is_active = ref(true);

const isLoading = ref(false);
const toast = useMaterializeToast();

const cityOptions = [
  "La Paz",
  "Cochabamba",
  "Santa Cruz",
  "El Alto",
  "Oruro",
  "Potosí",
  "Sucre",
  "Tarija",
  "Beni",
  "Pando",
];

const store = async () => {
  if (!code.value || !name.value || !city.value) {
    toast.showError(
      "El código, nombre y ciudad son obligatorios",
      "Validación",
    );
    return;
  }

  const payload = {
    code: code.value.trim().toUpperCase(),
    name: name.value.trim(),
    type: type,
    city: city.value,
    zone: zone.value || null,
    address: address.value || null,
    allows_sales: false, // Almacenes no tienen venta directa
    is_public: false, // No se publican en web
    is_active: Boolean(is_active.value),
  };

  try {
    isLoading.value = true;
    const response = await $api("/branches", {
      method: "POST",
      body: payload,
      onResponse({ response }) {
        if (response.status === 201 || response.status === 200) {
          toast.showSuccess(
            response._data.message || "Almacén creado correctamente",
            "Éxito",
          );
          resetForm();
          emit("update:isDialogVisible", false);
          emit("addWarehouse", response._data.data);
        } else {
          toast.showError(
            response._data.message || "Error al guardar el almacén",
            "Error",
          );
        }
      },
    });
  } catch (error) {
    console.error(error);
    toast.showError("Error de conexión con el servidor", "Error");
  } finally {
    isLoading.value = false;
  }
};

const resetForm = () => {
  code.value = "";
  name.value = "";
  city.value = "La Paz";
  zone.value = "";
  address.value = "";
  is_active.value = true;
};

const onFormReset = () => {
  resetForm();
  emit("update:isDialogVisible", false);
};

const dialogVisibleUpdate = (val) => {
  emit("update:isDialogVisible", val);
};
</script>

<template>
  <VDialog
    :width="$vuetify.display.smAndDown ? 'auto' : 650"
    :model-value="props.isDialogVisible"
    @update:model-value="dialogVisibleUpdate"
  >
    <VCard class="pa-sm-8 pa-4">
      <DialogCloseBtn variant="text" size="default" @click="onFormReset" />

      <VCardText>
        <div class="text-center pb-8">
          <VIcon
            icon="ri-building-line"
            size="48"
            color="primary"
            class="mb-3"
          />
          <h4 class="text-h4 font-weight-bold mb-2">Agregar Nuevo Almacén</h4>
        </div>
        <VForm @submit.prevent="store">
          <VRow>
            <!-- Código -->
            <VCol cols="12" sm="4">
              <VTextField
                v-model="code"
                label="Código de Almacén *"
                placeholder="Ej: DEP-C, DEP-K, DEP-3"
                :rules="[requiredValidator]"
                prepend-inner-icon="ri-barcode-line"
              />
            </VCol>

            <!-- Nombre -->
            <VCol cols="12" sm="8">
              <VTextField
                v-model="name"
                label="Nombre del Almacén *"
                placeholder="Ej: Depósito Calatayud (C)"
                :rules="[requiredValidator]"
                prepend-inner-icon="ri-building-line"
              />
            </VCol>

            <!-- Ciudad -->
            <VCol cols="12" sm="6">
              <VCombobox
                v-model="city"
                :items="cityOptions"
                label="Ciudad *"
                :rules="[requiredValidator]"
                prepend-inner-icon="ri-map-pin-line"
              />
            </VCol>

            <!-- Zona -->
            <VCol cols="12" sm="6">
              <VTextField
                v-model="zone"
                label="Zona / Sector"
                placeholder="Ej: Callampaya, Kollasuyo"
                prepend-inner-icon="ri-map-2-line"
              />
            </VCol>

            <!-- Dirección / Detalle Operativo -->
            <VCol cols="12">
              <VTextField
                v-model="address"
                label="Dirección Física y Detalle Operativo"
                placeholder="Ej: Calle Calatayud N° 660 (Área de Testeo y Reparaciones)"
                prepend-inner-icon="ri-road-map-line"
              />
            </VCol>

            <!-- Estado -->
            <VCol cols="12">
              <VSwitch
                v-model="is_active"
                label="Almacén Operativo / Activo"
                color="primary"
                inset
                hint="Permite que el almacén reciba lotes y custodie equipos"
                persistent-hint
              />
            </VCol>

            <!-- Botones -->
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
                  isLoading ? "Guardando..." : "Guardar Almacén"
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
