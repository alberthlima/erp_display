<script setup>
import { requiredValidator } from "@/utils/validators";

const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
});

const emit = defineEmits(["update:isDialogVisible", "addBranch"]);

const code = ref("");
const name = ref("");
const type = "store"; // Fijo como tienda comercial
const city = ref("La Paz");
const zone = ref("");
const address = ref("");
const phone = ref("");
const email = ref("");
const google_maps_url = ref("");
const facebook_url = ref("");
const schedule_weekdays = ref("09:00 - 19:00");
const schedule_saturday = ref("09:00 - 19:00");
const schedule_sunday = ref("Cerrado");
const allows_sales = ref(true); // Tienda siempre permite ventas
const is_public = ref(true); // Tienda siempre visible en web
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
    toast.showError("Completa los campos obligatorios (*)", "Validación");
    return;
  }

  const payload = {
    code: code.value.trim().toUpperCase(),
    name: name.value.trim(),
    type: type,
    city: city.value,
    zone: zone.value || null,
    address: address.value || null,
    phone: phone.value || null,
    email: email.value || null,
    google_maps_url: google_maps_url.value || null,
    facebook_url: facebook_url.value || null,
    schedule_weekdays: schedule_weekdays.value || null,
    schedule_saturday: schedule_saturday.value || null,
    schedule_sunday: schedule_sunday.value || null,
    allows_sales: true,
    is_public: Boolean(is_public.value),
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
            response._data.message || "Sucursal creada correctamente",
            "Éxito",
          );
          resetForm();
          emit("update:isDialogVisible", false);
          emit("addBranch", response._data.data);
        } else {
          toast.showError(
            response._data.message || "Error al guardar la sucursal",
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
  phone.value = "";
  email.value = "";
  google_maps_url.value = "";
  facebook_url.value = "";
  schedule_weekdays.value = "09:00 - 19:00";
  schedule_saturday.value = "09:00 - 19:00";
  schedule_sunday.value = "Cerrado";
  allows_sales.value = true;
  is_public.value = true;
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
    :width="$vuetify.display.smAndDown ? 'auto' : 800"
    :model-value="props.isDialogVisible"
    @update:model-value="dialogVisibleUpdate"
  >
    <VCard class="pa-sm-8 pa-4">
      <DialogCloseBtn variant="text" size="default" @click="onFormReset" />

      <VCardText>
        <div class="text-center pb-8">
          <VIcon
            icon="ri-store-2-line"
            size="48"
            color="primary"
            class="mb-3"
          />
          <h4 class="text-h4 font-weight-bold mb-2">
            Nueva Sucursal Comercial
          </h4>
        </div>
        <VForm @submit.prevent="store">
          <VRow>
            <!-- 1. IDENTIFICACIÓN DE LA TIENDA -->
            <VCol cols="12">
              <span class="text-subtitle-1 font-weight-bold text-primary"
                >1. Datos de la Tienda</span
              >
              <VDivider class="mt-1 mb-2" />
            </VCol>

            <!-- Código -->
            <VCol cols="12" sm="4">
              <VTextField
                v-model="code"
                label="Código de Tienda *"
                placeholder="Ej: LPZ-1, SCZ-1"
                :rules="[requiredValidator]"
                prepend-inner-icon="ri-barcode-line"
              />
            </VCol>

            <!-- Nombre -->
            <VCol cols="12" sm="8">
              <VTextField
                v-model="name"
                label="Nombre de la Tienda *"
                placeholder="Ej: La Paz 1, Tienda Santa Cruz"
                :rules="[requiredValidator]"
                prepend-inner-icon="ri-store-2-line"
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
                label="Zona / Centro Comercial"
                placeholder="Ej: Callampaya, Comercial Chiriguano"
                prepend-inner-icon="ri-map-2-line"
              />
            </VCol>

            <!-- Dirección -->
            <VCol cols="12">
              <VTextField
                v-model="address"
                label="Dirección Física"
                placeholder="Ej: Calle Calatayud N° 660"
                prepend-inner-icon="ri-road-map-line"
              />
            </VCol>

            <!-- 2. CONTACTO COMERCIAL Y REDES -->
            <VCol cols="12" class="mt-2">
              <span class="text-subtitle-1 font-weight-bold text-primary"
                >2. Contacto y Atención</span
              >
              <VDivider class="mt-1 mb-2" />
            </VCol>

            <!-- Teléfono -->
            <VCol cols="12" sm="6">
              <VTextField
                v-model="phone"
                label="Teléfono / WhatsApp de Ventas"
                placeholder="Ej: 77716081"
                prepend-inner-icon="ri-phone-line"
              />
            </VCol>

            <!-- Email -->
            <VCol cols="12" sm="6">
              <VTextField
                v-model="email"
                label="Correo Electrónico"
                placeholder="Ej: ventas.lpz@displayimportador.com"
                prepend-inner-icon="ri-mail-line"
              />
            </VCol>

            <!-- Google Maps URL -->
            <VCol cols="12" sm="6">
              <VTextField
                v-model="google_maps_url"
                label="Enlace Google Maps"
                placeholder="https://maps.app.goo.gl/..."
                prepend-inner-icon="ri-google-line"
              />
            </VCol>

            <!-- Facebook URL -->
            <VCol cols="12" sm="6">
              <VTextField
                v-model="facebook_url"
                label="Facebook de la Tienda"
                placeholder="https://www.facebook.com/..."
                prepend-inner-icon="ri-facebook-box-line"
              />
            </VCol>

            <!-- Horarios -->
            <VCol cols="12" sm="4">
              <VTextField
                v-model="schedule_weekdays"
                label="Lunes a Viernes"
                placeholder="10:00 - 20:00"
              />
            </VCol>
            <VCol cols="12" sm="4">
              <VTextField
                v-model="schedule_saturday"
                label="Sábados"
                placeholder="10:00 - 20:00"
              />
            </VCol>
            <VCol cols="12" sm="4">
              <VTextField
                v-model="schedule_sunday"
                label="Domingos"
                placeholder="Cerrado"
              />
            </VCol>

            <!-- 3. CONFIGURACIÓN -->
            <VCol cols="12" class="mt-2">
              <span class="text-subtitle-1 font-weight-bold text-primary"
                >3. Configuración y Visibilidad</span
              >
              <VDivider class="mt-1 mb-2" />
            </VCol>

            <VCol cols="12" sm="6">
              <VSwitch
                v-model="is_public"
                label="Visible en Catálogo Web / Agentes IA"
                color="info"
                inset
                hint="Muestra la tienda en la web pública para clientes"
                persistent-hint
              />
            </VCol>

            <VCol cols="12" sm="6">
              <VSwitch
                v-model="is_active"
                label="Sucursal Activa"
                color="primary"
                inset
                hint="Habilita la tienda para ventas y traspasos"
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
                  isLoading ? "Guardando..." : "Guardar Sucursal"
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
