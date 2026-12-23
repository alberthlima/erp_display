<script setup>
import { requiredValidator, optionalImageValidator } from "@/utils/validators";

const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  brandSelected: {
    type: Object,
    required: true,
  },
});

const emit = defineEmits(["update:isDialogVisible", "editBrand"]);

const id = ref(null);
const name = ref(null);
const slug = ref(null);
const isSlugManual = ref(false);
const logo = ref(null);
const is_active = ref(true);
const isLoading = ref(false);
const previewUrl = ref(null);
const toast = useMaterializeToast();

const slugify = (text) => {
  if (!text) return "";
  return text
    .toString()
    .toLowerCase()
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .trim()
    .replace(/[^a-z0-9\s-]/g, "")
    .replace(/[\s_]+/g, "-")
    .replace(/-+/g, "-");
};

const onNameInput = (val) => {
  const upper = val ? val.toUpperCase() : "";
  name.value = upper;
  if (!isSlugManual.value) {
    slug.value = slugify(upper);
  }
};

const onSlugInput = (val) => {
  isSlugManual.value = Boolean(val && val.trim().length > 0);
  slug.value = val ? slugify(val) : "";
};

watch(
  () => props.brandSelected,
  (newVal) => {
    if (newVal) {
      id.value = newVal.id;
      name.value = newVal.name;
      slug.value = newVal.slug;
      is_active.value = Boolean(newVal.is_active);
      previewUrl.value = newVal.logo_url || null;
      logo.value = null;
    }
  },
  { immediate: true },
);

const extractFile = (val) => {
  if (!val) return null;
  if (Array.isArray(val)) return val[0] || null;
  if (typeof FileList !== "undefined" && val instanceof FileList)
    return val.item(0) || null;
  if (typeof File !== "undefined" && val instanceof File) return val;
  return null;
};

// Manejo reactivo de selección de nueva imagen
const onImageSelect = (files) => {
  if (previewUrl.value && !previewUrl.value.startsWith("http")) {
    URL.revokeObjectURL(previewUrl.value);
  }
  const file = extractFile(files);
  if (file) {
    previewUrl.value = URL.createObjectURL(file);
  } else {
    previewUrl.value = props.brandSelected.logo_url || null;
  }
};

// Limpiar imagen y volver a la original o vacía
const clearImage = () => {
  if (previewUrl.value && !previewUrl.value.startsWith("http")) {
    URL.revokeObjectURL(previewUrl.value);
  }
  previewUrl.value = null;
  logo.value = null;
};

const update = async () => {
  if (!name.value) {
    toast.showError("El nombre de la marca es obligatorio", "Validación");
    return;
  }

  let formData = new FormData();
  formData.append("name", name.value);
  if (slug.value) {
    formData.append("slug", slug.value);
  }
  formData.append("is_active", is_active.value ? "1" : "0");
  const file = extractFile(logo.value);
  if (file) {
    formData.append("logo", file);
  }

  try {
    isLoading.value = true;
    const response = await $api("/brands/" + props.brandSelected.id, {
      method: "POST",
      body: formData,
      onResponse({ response }) {
        if (response.status === 200) {
          toast.showSuccess(
            response._data.message || "Marca actualizada correctamente",
            "Éxito",
          );
          emit("update:isDialogVisible", false);
          emit("editBrand", response._data.data);
        } else {
          toast.showError(
            response._data.message || "Error al actualizar la marca",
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

onUnmounted(() => {
  if (previewUrl.value && !previewUrl.value.startsWith("http")) {
    URL.revokeObjectURL(previewUrl.value);
  }
});
</script>

<template>
  <VDialog
    :width="$vuetify.display.smAndDown ? 'auto' : 650"
    :model-value="props.isDialogVisible"
    @update:model-value="dialogVisibleUpdate"
  >
    <VCard class="pa-sm-8 pa-4">
      <DialogCloseBtn variant="text" size="default" @click="onFormReset" />
      <VCardText class="pt-5">
        <div class="text-center pb-8">
          <VIcon
            icon="ri-price-tag-3-line"
            size="48"
            color="primary"
            class="mb-3"
          />
          <h4 class="text-h4 font-weight-bold mb-2">
            Actualizar Marca: {{ brandSelected.name }}
          </h4>
        </div>
        <VForm @submit.prevent="update">
          <VRow>
            <!-- Nombre -->
            <VCol cols="12" sm="6">
              <VTextField
                :model-value="name"
                label="Nombre de la Marca *"
                placeholder="Ej: DELL, HP, LENOVO, APPLE"
                :rules="[requiredValidator]"
                prepend-inner-icon="ri-price-tag-3-line"
                @update:model-value="onNameInput"
              />
            </VCol>

            <!-- Slug -->
            <VCol cols="12" sm="6">
              <VTextField
                :model-value="slug"
                label="Slug (Autocompletado)"
                placeholder="Ej: dell, hp, lenovo, apple"
                prepend-inner-icon="ri-link"
                hint="Se autocompleta en minúsculas a partir del nombre"
                persistent-hint
                @update:model-value="onSlugInput"
              />
            </VCol>

            <!-- File Input para Logo -->
            <VCol cols="12" md="7">
              <VFileInput
                v-model="logo"
                label="Cambiar Logo"
                placeholder="Seleccionar nueva imagen"
                accept="image/*"
                prepend-icon=""
                prepend-inner-icon="ri-image-line"
                :rules="[optionalImageValidator]"
                show-size
                clearable
                @update:model-value="onImageSelect"
                @click:clear="clearImage"
              />
              <p class="text-caption text-medium-emphasis mt-2 mb-0">
                Deja este campo vacío si deseas mantener el logo actual.
              </p>
            </VCol>

            <!-- Previsualizador de Logo -->
            <VCol
              cols="12"
              md="5"
              class="d-flex flex-column align-center justify-center"
            >
              <div
                class="d-flex flex-column align-center justify-center border border-dashed rounded pa-3 w-100"
                style="
                  min-height: 140px;
                  background-color: rgba(var(--v-theme-on-surface), 0.02);
                "
              >
                <div v-if="previewUrl" class="text-center w-100">
                  <VImg
                    :src="previewUrl"
                    height="100"
                    class="mx-auto"
                    style="object-fit: contain; max-width: 100%"
                  />
                  <div class="mt-2 d-flex justify-center">
                    <VBtn
                      size="x-small"
                      color="error"
                      variant="text"
                      @click="clearImage"
                    >
                      <VIcon start icon="ri-close-circle-line" />
                      Quitar logo
                    </VBtn>
                  </div>
                </div>
                <div v-else class="text-center pa-2 text-medium-emphasis">
                  <VIcon
                    icon="ri-image-line"
                    size="42"
                    class="mb-1 text-disabled"
                  />
                  <div class="text-caption">Sin logo cargado</div>
                </div>
              </div>
            </VCol>

            <!-- Estado -->
            <VCol cols="12">
              <VSwitch
                v-model="is_active"
                label="Marca Activa"
                color="primary"
                inset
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
                  isLoading ? "Actualizando..." : "Actualizar Marca"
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
