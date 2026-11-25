<script setup>
import { requiredValidator, optionalImageValidator } from "@/utils/validators";
import {
  normalizeSchema,
  sanitizeSchema,
  normalizeGradeRules,
  sanitizeGradeRules,
} from "@/utils/schema";
import SchemaFieldsEditor from "@/components/system/shared/SchemaFieldsEditor.vue";
import GradeRulesEditor from "@/components/system/shared/GradeRulesEditor.vue";

const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  categorySelected: {
    type: Object,
    required: true,
  },
});

const emit = defineEmits(["update:isDialogVisible", "editCategory"]);

const id = ref(null);
const code = ref(null);
const name = ref(null);
const slug = ref(null);
const description = ref(null);
const image = ref(null);
const requires_specs = ref(true);
const grade_rules = ref([]);
const is_active = ref(true);
const attributes_schema = ref([]);
const variant_schema = ref([]);
const activeTab = ref("attributes");
const isLoading = ref(false);
const previewUrl = ref(null);
const toast = useMaterializeToast();

watch(
  () => props.categorySelected,
  (newVal) => {
    if (newVal) {
      id.value = newVal.id;
      code.value = newVal.code;
      name.value = newVal.name;
      slug.value = newVal.slug;
      description.value = newVal.description || null;
      requires_specs.value = Boolean(newVal.requires_specs);
      is_active.value = Boolean(newVal.is_active);
      previewUrl.value = newVal.image_url || null;
      image.value = null;

      grade_rules.value = normalizeGradeRules(newVal.grade_rules);
      attributes_schema.value = normalizeSchema(newVal.attributes_schema);
      variant_schema.value = normalizeSchema(newVal.variant_schema);
      activeTab.value = "attributes";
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

const onImageSelect = (files) => {
  if (previewUrl.value && !previewUrl.value.startsWith("http")) {
    URL.revokeObjectURL(previewUrl.value);
  }
  const file = extractFile(files);
  if (file) {
    previewUrl.value = URL.createObjectURL(file);
  } else {
    previewUrl.value = props.categorySelected?.image_url || null;
  }
};

const clearImage = () => {
  if (previewUrl.value && !previewUrl.value.startsWith("http")) {
    URL.revokeObjectURL(previewUrl.value);
  }
  previewUrl.value = null;
  image.value = null;
};

const update = async () => {
  if (!name.value || !code.value) {
    toast.showError(
      "El código y el nombre de la categoría son obligatorios",
      "Validación",
    );
    return;
  }

  let formData = new FormData();
  formData.append("code", code.value.toUpperCase().trim());
  formData.append("name", name.value.trim());
  if (slug.value) {
    formData.append("slug", slug.value.trim());
  }
  if (description.value !== null) {
    formData.append(
      "description",
      description.value ? description.value.trim() : "",
    );
  }
  formData.append("requires_specs", requires_specs.value ? "1" : "0");
  formData.append("is_active", is_active.value ? "1" : "0");

  const cleanAttrSchema = sanitizeSchema(attributes_schema.value);
  formData.append("attributes_schema", JSON.stringify(cleanAttrSchema));

  const cleanVarSchema = sanitizeSchema(variant_schema.value);
  formData.append("variant_schema", JSON.stringify(cleanVarSchema));

  const cleanGradeRules = sanitizeGradeRules(grade_rules.value);
  formData.append("grade_rules", JSON.stringify(cleanGradeRules));

  const file = extractFile(image.value);
  if (file) {
    formData.append("image", file);
  }

  try {
    isLoading.value = true;
    await $api("/categories/" + id.value, {
      method: "POST",
      body: formData,
      onResponse({ response }) {
        if (response.status === 200) {
          toast.showSuccess(
            response._data.message || "Categoría actualizada correctamente",
            "Éxito",
          );
          emit("update:isDialogVisible", false);
          emit("editCategory", response._data.data);
        } else {
          toast.showError(
            response._data.message || "Error al actualizar la categoría",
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
  if (previewUrl.value && !previewUrl.value.startsWith("http")) {
    URL.revokeObjectURL(previewUrl.value);
  }
  emit("update:isDialogVisible", false);
};

const dialogVisibleUpdate = (val) => {
  if (!val && previewUrl.value && !previewUrl.value.startsWith("http")) {
    URL.revokeObjectURL(previewUrl.value);
  }
  emit("update:isDialogVisible", val);
};
</script>

<template>
  <VDialog
    :width="$vuetify.display.smAndDown ? '90%' : '80%'"
    :model-value="props.isDialogVisible"
    @update:model-value="dialogVisibleUpdate"
  >
    <VCard class="pa-sm-8 pa-4">
      <DialogCloseBtn variant="text" size="default" @click="onFormReset" />
      <VCardText class="pt-5">
        <div class="text-center pb-8">
          <VIcon icon="ri-edit-box-line" size="40" class="mb-2 text-primary" />
          <h4 class="text-h4 font-weight-bold mb-1">
            Editar Tipo de Producto: {{ props.categorySelected?.name }}
          </h4>
        </div>

        <VForm @submit.prevent="update">
          <VRow>
            <!-- Código -->
            <VCol cols="12" sm="4">
              <VTextField
                v-model="code"
                label="Código *"
                placeholder="Ej: LAPTOPS, MONITORES"
                density="compact"
                :rules="[requiredValidator]"
                @input="code = code ? code.toUpperCase() : ''"
              />
            </VCol>

            <!-- Nombre -->
            <VCol cols="12" sm="5">
              <VTextField
                v-model="name"
                label="Nombre de Categoría *"
                placeholder="Ej: Laptops / Portátiles"
                density="compact"
                :rules="[requiredValidator]"
              />
            </VCol>

            <!-- Slug Opcional -->
            <VCol cols="12" sm="3">
              <VTextField
                v-model="slug"
                label="Slug (Opcional)"
                placeholder="Auto"
                density="compact"
              />
            </VCol>

            <!-- Descripción -->
            <VCol cols="12">
              <VTextarea
                v-model="description"
                label="Descripción / Alcance"
                placeholder="Detalle de los equipos incluidos en este tipo de producto..."
                rows="2"
                density="compact"
              />
            </VCol>

            <!-- Imagen / Icono de la categoría -->
            <VCol cols="12">
              <div class="border rounded pa-4 bg-var-theme-background">
                <div class="d-flex align-center gap-4 mb-2">
                  <VAvatar rounded size="60" color="secondary" variant="tonal">
                    <VImg v-if="previewUrl" :src="previewUrl" cover />
                    <VIcon v-else icon="ri-image-line" size="32" />
                  </VAvatar>
                  <div class="flex-grow-1">
                    <VFileInput
                      v-model="image"
                      label="Imagen / Icono de Categoría"
                      accept="image/*"
                      density="compact"
                      prepend-icon=""
                      prepend-inner-icon="ri-upload-2-line"
                      clearable
                      :rules="[optionalImageValidator]"
                      @update:model-value="onImageSelect"
                      @click:clear="clearImage"
                    />
                    <span class="text-caption text-medium-emphasis"
                      >Formatos permitidos: JPG, PNG, WebP (Máx. 2MB)</span
                    >
                  </div>
                </div>
              </div>
            </VCol>

            <!-- Configuración de Hardware / Variantes en Testing -->
            <VCol cols="12">
              <div
                class="border rounded pa-3 d-flex align-center justify-space-between"
              >
                <div>
                  <div class="text-subtitle-2 font-weight-bold">
                    ¿Maneja Variantes de Hardware en Recepción / Testing?
                  </div>
                  <div class="text-caption text-medium-emphasis">
                    Habilita clasificación por CPU, Memoria RAM y Almacenamiento
                    u otros ejes técnicos configurables.
                  </div>
                </div>
                <VSwitch
                  v-model="requires_specs"
                  color="primary"
                  hide-details
                />
              </div>
            </VCol>

            <!-- PESTAÑAS CMS DE PLANTILLAS DINÁMICAS (NIVEL 1 & 2) -->
            <VCol cols="12">
              <VTabs v-model="activeTab" density="compact" class="mb-3">
                <VTab value="attributes">
                  <VIcon icon="ri-file-list-3-line" class="me-1" size="18" />
                  Plantilla Chasis / Ficha Técnica (Nivel 1)
                </VTab>
                <VTab value="variants" :disabled="!requires_specs">
                  <VIcon icon="ri-cpu-line" class="me-1" size="18" />
                  Ejes de Variantes Técnicas (Nivel 2)
                </VTab>
              </VTabs>

              <VWindow v-model="activeTab">
                <VWindowItem value="attributes">
                  <SchemaFieldsEditor
                    v-model="attributes_schema"
                    title="Campos de Ficha Técnica (Chasis Fijo)"
                    description="Define qué campos fijos de fábrica se pedirán al registrar una Ficha Técnica (ej: Pantalla, Teclado, Puertos)."
                    empty-hint="No has definido campos de chasis. Haz clic en 'Agregar campo'."
                  />
                </VWindowItem>
                <VWindowItem value="variants">
                  <SchemaFieldsEditor
                    v-model="variant_schema"
                    title="Ejes Dinámicos de Variación (Hardware)"
                    description="Ejes adicionales que cambian por equipo (ej: CPU, RAM, Disco o Tipo de Red). Dejar vacío si solo usa las columnas estándar."
                    empty-hint="Sin ejes personalizados de variante (se usarán solo las columnas estándar de hardware si aplica)."
                    icon="ri-tools-line"
                  />
                </VWindowItem>
              </VWindow>
            </VCol>

            <!-- Estado -->
            <VCol cols="12">
              <VSwitch
                v-model="is_active"
                label="Categoría Activa en el Catálogo"
                color="success"
                hide-details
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
                  isLoading ? "Actualizando..." : "Actualizar Categoria"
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
