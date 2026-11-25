<script setup>
import { requiredValidator } from "@/utils/validators";

const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  warehouseSelected: {
    type: Object,
    required: true,
  },
});

const emit = defineEmits(["update:isDialogVisible", "editWarehouse"]);

const id = ref(null);
const code = ref("");
const name = ref("");
const type = "warehouse";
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

watch(
  () => props.warehouseSelected,
  (newVal) => {
    if (newVal) {
      id.value = newVal.id;
      code.value = newVal.code || "";
      name.value = newVal.name || "";
      city.value = newVal.city || "La Paz";
      zone.value = newVal.zone || "";
      address.value = newVal.address || newVal.street || "";
      is_active.value = Boolean(newVal.is_active);
    }
  },
  { immediate: true },
);

const update = async () => {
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
    allows_sales: false,
    is_public: false,
    is_active: Boolean(is_active.value),
  };

  try {
    isLoading.value = true;
    const response = await $api("/branches/" + props.warehouseSelected.id, {
      method: "POST",
      body: payload,
      onResponse({ response }) {
        if (response.status === 200) {
          toast.showSuccess(
            response._data.message || "Almacén actualizado correctamente",
            "Éxito",
          );
          emit("update:isDialogVisible", false);
          emit("editWarehouse", response._data.data);
        } else {
          toast.showError(
            response._data.message || "Error al actualizar el almacén",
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

const onFormReset = () => {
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
          <h4 class="text-h4 font-weight-bold mb-2">
            Actualizar Almacén: {{ warehouseSelected.name }}
          </h4>
        </div>
        <VForm @submit.prevent="update">
          <VRow>
            <!-- Código -->
            <VCol cols="12" sm="4">
              <VTextField
                v-model="code"
                label="Código de Almacén *"
                :rules="[requiredValidator]"
                prepend-inner-icon="ri-barcode-line"
              />
            </VCol>

            <!-- Nombre -->
            <VCol cols="12" sm="8">
              <VTextField
                v-model="name"
                label="Nombre del Almacén *"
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
                prepend-inner-icon="ri-map-2-line"
              />
            </VCol>

            <!-- Dirección / Detalle -->
            <VCol cols="12">
              <VTextField
                v-model="address"
                label="Dirección Física y Detalle Operativo"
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
                color="info"
                class="px-8"
                :loading="isLoading"
                :disabled="isLoading"
              >
                <VIcon start icon="ri-refresh-line" />
                <span class="font-weight-bold">{{
                  isLoading ? "Actualizando..." : "Actualizar Almacén"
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
