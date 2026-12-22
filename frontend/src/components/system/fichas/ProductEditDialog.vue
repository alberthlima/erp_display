<script setup>
import { requiredValidator, optionalImageValidator } from "@/utils/validators";
import DynamicFieldsForm from "@/components/system/shared/DynamicFieldsForm.vue";
import {
  filterSpecsToSchema,
  normalizeAiSpecsToSchema,
} from "@/utils/aiSpecsNormalizer";

const props = defineProps({
  isDialogVisible: {
    type: Boolean,
    required: true,
  },
  productSelected: {
    type: Object,
    default: null,
  },
  brands: {
    type: Array,
    required: true,
  },
  categories: {
    type: Array,
    required: true,
  },
});

const emit = defineEmits(["update:isDialogVisible", "editProduct"]);

const formRef = ref(null);
const id = ref(null);
const brand_id = ref(null);
const category_id = ref(null);
const model_name = ref(null);
const slug = ref(null);
const sku_base = ref(null);
const commercial_tier = ref("Media / Corporativa");
const specs = ref({});
const cover_image = ref(null);
const removeCover = ref(false);
const commercial_description = ref(null);
const warranty_override_months = ref(null);
const is_active = ref(true);
const isLoading = ref(false);
const previewUrl = ref(null);
const toast = useMaterializeToast();
const isHydrating = ref(false);

const onModelNameInput = (val) => {
  const upper = val ? val.toUpperCase() : "";
  model_name.value = upper;
};

const buildSkuFromBrandAndModel = (model, brandId) => {
  if (!model) return "";
  const brand = availableBrands.value.find((b) => b.id === brandId);
  const brandPrefix = brand
    ? brand.name
        .toUpperCase()
        .replace(/[^A-Z0-9]/g, "")
        .substring(0, 4) + "-"
    : "";
  const modelPart = model
    .toUpperCase()
    .trim()
    .replace(/[^A-Z0-9]+/g, "-")
    .replace(/^-|-$/g, "");
  return `${brandPrefix}${modelPart}`.substring(0, 50);
};

const buildSlugFromModel = (model) => {
  if (!model) return "";
  return model
    .toLowerCase()
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .trim()
    .replace(/[^a-z0-9]+/g, "-")
    .replace(/^-|-$/g, "")
    .substring(0, 180);
};

const regenerateSkuAndSlug = () => {
  if (!model_name.value || !model_name.value.trim()) {
    toast.showWarning(
      "Escribe primero el nombre del modelo para regenerar SKU y Slug",
      "Regenerar Código",
    );
    return;
  }
  sku_base.value = buildSkuFromBrandAndModel(model_name.value, brand_id.value);
  slug.value = buildSlugFromModel(model_name.value);
  toast.showSuccess(
    `SKU (${sku_base.value}) y Slug (${slug.value}) actualizados desde el modelo.`,
    "Códigos Regenerados",
  );
};

const onSkuBaseInput = (val) => {
  sku_base.value = val
    ? val
        .toUpperCase()
        .replace(/[^A-Z0-9\-_]/g, "-")
        .replace(/-{2,}/g, "-")
        .substring(0, 50)
    : "";
};

const onSlugInput = (val) => {
  slug.value = val
    ? val
        .toLowerCase()
        .replace(/[^a-z0-9-]/g, "-")
        .replace(/-{2,}/g, "-")
        .substring(0, 180)
    : "";
};

// Galería de fotos (separada: existentes en servidor vs nuevas locales)
const MAX_GALLERY_PHOTOS = 4;
const existingGalleryUrls = ref([]);
const deletedGalleryUrls = ref([]);
const newGalleryFiles = ref([]);
const newGalleryPreviews = ref([]);

const totalGalleryCount = computed(
  () => existingGalleryUrls.value.length + newGalleryFiles.value.length,
);

// Asistente IA
const isGeneratingAI = ref(false);
const aiResult = ref(null);
const aiError = ref(null);
const suggestedSpecs = ref(null);

const formatSchemaLabel = (key) => {
  const found = dynamicSchema.value.find(
    (s) => s.name === key || s.key === key,
  );
  return found?.label || found?.name || key;
};

const applySuggestedSpecs = () => {
  if (suggestedSpecs.value) {
    specs.value = { ...specs.value, ...suggestedSpecs.value };
    toast.showSuccess(
      "Atributos sugeridos aplicados a los campos",
      "Ficha Actualizada",
    );
    suggestedSpecs.value = null;
  }
};

const tiers = [
  "Entrada / Económica",
  "Media / Corporativa",
  "Alta / Workstation",
  "Gamer",
];

// Carga de respaldo en caso de que el componente padre no tenga listas aún
const localBrands = ref([]);
const localCategories = ref([]);

const availableBrands = computed(() => {
  return props.brands?.length ? props.brands : localBrands.value;
});

const availableCategories = computed(() => {
  return props.categories?.length ? props.categories : localCategories.value;
});

const fetchDependenciesIfNeeded = async () => {
  if (!availableBrands.value.length || !availableCategories.value.length) {
    try {
      const [bRes, cRes] = await Promise.all([
        $api("/brands?per_page=100"),
        $api("/categories?per_page=100"),
      ]);
      const rawB = bRes?.data ?? bRes;
      localBrands.value = Array.isArray(rawB?.data)
        ? rawB.data
        : Array.isArray(rawB)
          ? rawB
          : [];
      const rawC = cRes?.data ?? cRes;
      localCategories.value = Array.isArray(rawC?.data)
        ? rawC.data
        : Array.isArray(rawC)
          ? rawC
          : [];
    } catch (e) {
      console.error(
        "Error cargando marcas/categorías en diálogo de edición:",
        e,
      );
    }
  }
};

watch(
  () => props.isDialogVisible,
  (visible) => {
    if (visible) {
      fetchDependenciesIfNeeded();
    }
  },
);

const selectedCategory = computed(() => {
  return (
    availableCategories.value.find((c) => c.id === category_id.value) || null
  );
});

const selectedBrandName = computed(() => {
  return availableBrands.value.find((b) => b.id === brand_id.value)?.name || "";
});

const dynamicSchema = computed(() => {
  return Array.isArray(selectedCategory.value?.attributes_schema)
    ? selectedCategory.value.attributes_schema
    : [];
});

const hasDynamicSchema = computed(() => dynamicSchema.value.length > 0);

const revokeNewGalleryPreviews = () => {
  newGalleryPreviews.value.forEach((url) => URL.revokeObjectURL(url));
  newGalleryPreviews.value = [];
  newGalleryFiles.value = [];
};

watch(
  () => props.productSelected,
  (newVal) => {
    if (newVal) {
      isHydrating.value = true;
      id.value = newVal.id;
      brand_id.value = newVal.brand_id;
      category_id.value = newVal.category_id;
      model_name.value = newVal.model_name;
      slug.value = newVal.slug;
      sku_base.value = newVal.sku_base;
      commercial_tier.value = newVal.commercial_tier || "Media / Corporativa";
      commercial_description.value = newVal.commercial_description;
      warranty_override_months.value = newVal.warranty_override_months;
      is_active.value = Boolean(newVal.is_active);
      previewUrl.value = newVal.cover_image_url || null;
      cover_image.value = null;
      removeCover.value = false;

      // Galería existente separada de nuevas fotos
      revokeNewGalleryPreviews();
      existingGalleryUrls.value = Array.isArray(newVal.official_images_urls)
        ? [...newVal.official_images_urls]
        : [];
      deletedGalleryUrls.value = [];

      // Cargar especificaciones dinámicas (sanitizadas si ya hay schema disponible)
      const initialSchema = Array.isArray(newVal.category?.attributes_schema)
        ? newVal.category.attributes_schema
        : dynamicSchema.value;
      specs.value = newVal.specs
        ? initialSchema.length
          ? filterSpecsToSchema(newVal.specs, initialSchema)
          : { ...newVal.specs }
        : {};
      suggestedSpecs.value = null;
      aiResult.value = null;
      aiError.value = null;
      nextTick(() => {
        isHydrating.value = false;
      });
    }
  },
  { immediate: true },
);

watch(category_id, (newCatId, oldCatId) => {
  if (isHydrating.value || newCatId === oldCatId) return;
  const cat = availableCategories.value.find((c) => c.id === newCatId);
  if (!cat) return;

  const nextSchema = Array.isArray(cat.attributes_schema)
    ? cat.attributes_schema
    : [];
  const preserved = filterSpecsToSchema(specs.value, nextSchema);
  nextSchema.forEach((field) => {
    if (!(field.key in preserved)) {
      if (field.default !== undefined) preserved[field.key] = field.default;
      else if (field.type === "boolean") preserved[field.key] = false;
      else if (field.type === "multiselect") preserved[field.key] = [];
    }
  });
  specs.value = preserved;
  suggestedSpecs.value = null;
});

// Asistente IA para sugerir especificaciones, descripción y enlace oficial
const generateWithAI = async () => {
  if (!model_name.value || !model_name.value.trim()) {
    toast.showWarning(
      "Escribe primero el modelo para consultar con IA",
      "IA Asistente",
    );
    return;
  }

  try {
    isGeneratingAI.value = true;
    aiError.value = null;
    aiResult.value = null;
    suggestedSpecs.value = null;
    const res = await $api("/products/ai-suggest", {
      method: "POST",
      body: {
        model_name: model_name.value.trim(),
        brand_id: brand_id.value,
        category_id: category_id.value,
      },
    });

    const data = res?.data;
    if (data) {
      aiResult.value = data;

      // Si la IA determina que el modelo no existe o es genérico, NO modificar campos
      if (data.model_exists === false) {
        toast.showWarning(
          data.model_warning ||
            "El modelo ingresado no existe o es demasiado genérico. No se modificó la ficha.",
          "Modelo no verificado",
        );
        return;
      }

      if (
        data.canonical_model &&
        (!model_name.value ||
          model_name.value.length < data.canonical_model.length)
      ) {
        model_name.value = data.canonical_model.toUpperCase();
      }
      if (data.commercial_tier && tiers.includes(data.commercial_tier)) {
        commercial_tier.value = data.commercial_tier;
      }
      if (data.commercial_description) {
        commercial_description.value = data.commercial_description;
      }
      // Normalizar especificaciones contra el schema de la categoría para sugerencias comparativas
      const normalized = normalizeAiSpecsToSchema(
        data.specs || {},
        dynamicSchema.value,
        data.commercial_description || "",
      );
      suggestedSpecs.value = normalized;
      toast.showSuccess(
        "Descripción comercial generada. Revisa los atributos en el banner comparativo.",
        "✨ IA Asistente",
      );
    }
  } catch (error) {
    console.error("Error al generar con IA:", error);
    const msg =
      error?._data?.message ||
      "No se pudo conectar con el servicio de IA (n8n). Verifica que el servicio esté activo e intenta nuevamente.";
    aiError.value = msg;
    toast.showError(msg, "Error de conexión IA");
  } finally {
    isGeneratingAI.value = false;
  }
};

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
    removeCover.value = false;
  } else {
    previewUrl.value = removeCover.value
      ? null
      : props.productSelected?.cover_image_url || null;
  }
};

const clearImage = () => {
  if (previewUrl.value && !previewUrl.value.startsWith("http")) {
    URL.revokeObjectURL(previewUrl.value);
  }
  previewUrl.value = null;
  cover_image.value = null;
  removeCover.value = true;
};

const onGallerySelect = (files) => {
  const fileList = Array.isArray(files)
    ? files
    : files instanceof FileList
      ? Array.from(files)
      : files
        ? [files]
        : [];
  const remainingSlots = Math.max(
    0,
    MAX_GALLERY_PHOTOS - totalGalleryCount.value,
  );
  const toAdd = fileList.slice(0, remainingSlots);

  for (const f of toAdd) {
    if (f instanceof File) {
      newGalleryFiles.value.push(f);
      newGalleryPreviews.value.push(URL.createObjectURL(f));
    }
  }
};

const removeExistingGalleryItem = (url) => {
  existingGalleryUrls.value = existingGalleryUrls.value.filter(
    (u) => u !== url,
  );
  if (!deletedGalleryUrls.value.includes(url)) {
    deletedGalleryUrls.value.push(url);
  }
};

const removeNewGalleryItem = (index) => {
  if (newGalleryPreviews.value[index]) {
    URL.revokeObjectURL(newGalleryPreviews.value[index]);
  }
  newGalleryFiles.value.splice(index, 1);
  newGalleryPreviews.value.splice(index, 1);
};

const update = async () => {
  const validation = await formRef.value?.validate();
  if (validation && !validation.valid) {
    toast.showWarning(
      "Revisa los campos obligatorios marcados en el formulario",
      "Validación",
    );
    return;
  }

  if (!brand_id.value || !category_id.value || !model_name.value) {
    toast.showError(
      "Marca, tipo de producto y modelo son obligatorios",
      "Validación",
    );
    return;
  }

  const formData = new FormData();
  formData.append("brand_id", brand_id.value);
  formData.append("category_id", category_id.value);
  formData.append("model_name", model_name.value.trim());
  if (slug.value) formData.append("slug", slug.value.trim());
  if (sku_base.value) formData.append("sku_base", sku_base.value.trim());
  if (commercial_tier.value)
    formData.append("commercial_tier", commercial_tier.value);

  // Enviar únicamente especificaciones válidas para la categoría seleccionada
  const cleanSpecs = filterSpecsToSchema(specs.value, dynamicSchema.value);
  formData.append("specs", JSON.stringify(cleanSpecs));

  if (commercial_description.value !== null) {
    formData.append(
      "commercial_description",
      commercial_description.value || "",
    );
  }

  // Enviar cadena vacía cuando se borra la excepción para que Laravel la convierta a null
  formData.append(
    "warranty_override_months",
    warranty_override_months.value !== null &&
      warranty_override_months.value !== ""
      ? String(warranty_override_months.value)
      : "",
  );
  formData.append("is_active", is_active.value ? "1" : "0");

  const file = extractFile(cover_image.value);
  if (file) {
    formData.append("cover_image", file);
  } else if (removeCover.value) {
    formData.append("remove_cover", "1");
  }

  deletedGalleryUrls.value.forEach((url) => {
    formData.append("delete_gallery_urls[]", url);
  });

  newGalleryFiles.value.forEach((f) => {
    formData.append("gallery[]", f);
  });

  try {
    isLoading.value = true;
    const response = await $api("/products/" + id.value, {
      method: "POST",
      body: formData,
    });

    toast.showSuccess(
      response?.message || "Ficha técnica actualizada correctamente",
      "Éxito",
    );
    revokeNewGalleryPreviews();
    emit("update:isDialogVisible", false);
    emit("editProduct", response?.data);
  } catch (error) {
    console.error(error);
    const msg = error?._data?.message || "Error al actualizar la ficha técnica";
    toast.showError(msg, "Error");
  } finally {
    isLoading.value = false;
  }
};

const onFormReset = () => {
  if (previewUrl.value && !previewUrl.value.startsWith("http")) {
    URL.revokeObjectURL(previewUrl.value);
  }
  revokeNewGalleryPreviews();
  emit("update:isDialogVisible", false);
};

const dialogVisibleUpdate = (val) => {
  if (!val) {
    if (previewUrl.value && !previewUrl.value.startsWith("http")) {
      URL.revokeObjectURL(previewUrl.value);
    }
    revokeNewGalleryPreviews();
  }
  emit("update:isDialogVisible", val);
};
</script>

<template>
  <VDialog
    :width="$vuetify.display.smAndDown ? 'auto' : 880"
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
          <h4 class="text-h4 font-weight-bold mb-2">Editar Ficha Técnica</h4>
          <p class="text-body-1 text-medium-emphasis mb-0">
            Modifica la ficha base y atributos de chasis para
            <strong>{{ props.productSelected?.model_name }}</strong
            >.
          </p>
        </div>

        <VForm ref="formRef" @submit.prevent="update">
          <VRow>
            <!-- 1. Clasificación Principal -->
            <VCol cols="12" sm="6">
              <VAutocomplete
                v-model="brand_id"
                :items="availableBrands"
                item-title="name"
                item-value="id"
                label="Marca *"
                density="compact"
                :rules="[requiredValidator]"
                placeholder="Escribe o selecciona Marca"
                clearable
              />
            </VCol>

            <VCol cols="12" sm="6">
              <VAutocomplete
                v-model="category_id"
                :items="availableCategories"
                item-title="name"
                item-value="id"
                label="Tipo de Producto (Categoría) *"
                density="compact"
                :rules="[requiredValidator]"
                placeholder="Escribe o selecciona Tipo"
                clearable
              />
            </VCol>

            <!-- 2. Identificación del Modelo y Asistente IA -->
            <VCol cols="12">
              <VTextField
                v-model="model_name"
                label="Modelo Master (Único) *"
                density="compact"
                :rules="[requiredValidator]"
                prepend-inner-icon="ri-computer-line"
                @update:model-value="onModelNameInput"
              >
                <template #append-inner>
                  <VBtn
                    size="small"
                    color="primary"
                    variant="tonal"
                    :loading="isGeneratingAI"
                    title="Autocompletar ficha técnica y buscar enlace oficial con IA"
                    @click="generateWithAI"
                  >
                    <VIcon start icon="ri-magic-line" />
                    Generar con IA
                  </VBtn>
                </template>
              </VTextField>
            </VCol>

            <VCol cols="12" sm="6">
              <VTextField
                :model-value="sku_base"
                label="SKU Base"
                density="compact"
                prepend-inner-icon="ri-barcode-line"
                hint="Editable o regenerable desde Marca + Modelo"
                persistent-hint
                @update:model-value="onSkuBaseInput"
              >
                <template #append-inner>
                  <VBtn
                    icon
                    size="x-small"
                    variant="text"
                    color="primary"
                    title="Regenerar SKU Base y Slug desde Marca y Modelo actual"
                    @click="regenerateSkuAndSlug"
                  >
                    <VIcon icon="ri-refresh-line" size="18" />
                  </VBtn>
                </template>
              </VTextField>
            </VCol>

            <VCol cols="12" sm="6">
              <VTextField
                :model-value="slug"
                label="Slug (Identificador único)"
                density="compact"
                prepend-inner-icon="ri-link-m"
                hint="Identificador URL / catálogo (se actualiza con 🔄)"
                persistent-hint
                @update:model-value="onSlugInput"
              />
            </VCol>

            <!-- Alerta de error de conexión con servicio IA (n8n) -->
            <VCol v-if="aiError" cols="12">
              <VAlert
                color="error"
                variant="tonal"
                density="compact"
                icon="ri-wifi-off-line"
                closable
                class="py-2"
                @click:close="aiError = null"
              >
                <div class="text-caption font-weight-medium">
                  <strong>Error de conexión IA:</strong> {{ aiError }}
                </div>
              </VAlert>
            </VCol>

            <!-- Alerta cuando la IA detecta que el modelo no existe o es genérico -->
            <VCol v-if="aiResult && aiResult.model_exists === false" cols="12">
              <VAlert
                color="warning"
                variant="tonal"
                density="compact"
                icon="ri-error-warning-line"
                class="py-2"
              >
                <div
                  class="d-flex flex-wrap align-center justify-space-between gap-2"
                >
                  <div>
                    <div class="text-caption font-weight-bold">
                      Modelo no encontrado o genérico — no se modificó la ficha
                    </div>
                    <div class="text-caption">
                      {{ aiResult.model_warning }}
                    </div>
                  </div>
                  <VBtn
                    size="x-small"
                    color="warning"
                    variant="flat"
                    :href="
                      aiResult.google_search_url ||
                      'https://www.google.com/search?q=' +
                        encodeURIComponent(
                          (
                            selectedBrandName +
                            ' ' +
                            (model_name || '')
                          ).trim(),
                        ) +
                        '&ie=UTF-8'
                    "
                    target="_blank"
                  >
                    <VIcon start icon="ri-search-line" size="14" />
                    Verificar en Google
                  </VBtn>
                </div>
              </VAlert>
            </VCol>

            <!-- Banner con enlaces oficiales generados por IA y comparador de atributos -->
            <VCol v-else-if="aiResult" cols="12">
              <VAlert
                color="info"
                variant="tonal"
                density="compact"
                icon="ri-sparkling-fill"
                class="py-3"
              >
                <div
                  class="d-flex flex-wrap align-center justify-space-between gap-2"
                >
                  <span class="text-caption font-weight-medium">
                    ✨ Información enriquecida para
                    <strong>{{ model_name }}</strong
                    >.
                  </span>
                  <div class="d-flex flex-wrap gap-2">
                    <VBtn
                      size="x-small"
                      color="info"
                      variant="flat"
                      :href="
                        aiResult.google_search_url ||
                        'https://www.google.com/search?q=' +
                          encodeURIComponent(
                            (
                              selectedBrandName +
                              ' ' +
                              (model_name || '')
                            ).trim(),
                          ) +
                          '&ie=UTF-8'
                      "
                      target="_blank"
                    >
                      <VIcon start icon="ri-search-line" size="14" />
                      Buscar Ficha en Google
                    </VBtn>
                    <VBtn
                      v-if="aiResult.image_search_url"
                      size="x-small"
                      color="secondary"
                      variant="outlined"
                      :href="aiResult.image_search_url"
                      target="_blank"
                    >
                      <VIcon start icon="ri-image-search-line" size="14" />
                      Buscar Fotos HD
                    </VBtn>
                    <VBtn
                      v-if="
                        aiResult.official_url &&
                        !aiResult.official_url.includes('google.com')
                      "
                      size="x-small"
                      color="primary"
                      variant="tonal"
                      :href="aiResult.official_url"
                      target="_blank"
                    >
                      <VIcon start icon="ri-external-link-line" size="14" />
                      Web Fabricante
                    </VBtn>
                  </div>
                </div>

                <!-- Comparador de Atributos Detectados por IA -->
                <div
                  v-if="
                    suggestedSpecs && Object.keys(suggestedSpecs).length > 0
                  "
                  class="mt-3 pt-2 border-t"
                >
                  <div
                    class="d-flex align-center justify-space-between flex-wrap gap-2 mb-2"
                  >
                    <span class="text-caption font-weight-bold text-primary">
                      Atributos detectados por IA (compara con tu ficha antes de
                      reemplazar):
                    </span>
                    <VBtn
                      size="x-small"
                      color="primary"
                      variant="elevated"
                      prepend-icon="ri-check-double-line"
                      @click="applySuggestedSpecs"
                    >
                      Copiar / Aplicar a los campos
                    </VBtn>
                  </div>
                  <div class="d-flex flex-wrap gap-1">
                    <VChip
                      v-for="(val, key) in suggestedSpecs"
                      :key="key"
                      size="x-small"
                      variant="outlined"
                      color="primary"
                    >
                      <strong>{{ formatSchemaLabel(key) }}:</strong>&nbsp;{{
                        Array.isArray(val) ? val.join(", ") : val
                      }}
                    </VChip>
                  </div>
                </div>
              </VAlert>
            </VCol>

            <VCol cols="12" sm="12">
              <VSelect
                v-model="commercial_tier"
                :items="tiers"
                label="Gama Comercial"
                density="compact"
              />
            </VCol>

            <!-- 3. Atributos Dinámicos CMS por Categoría -->
            <template v-if="hasDynamicSchema">
              <VCol cols="12">
                <div class="d-flex align-center gap-2 my-2">
                  <VIcon icon="ri-cpu-line" color="primary" size="20" />
                  <span
                    class="text-subtitle-2 font-weight-bold text-primary text-uppercase"
                  >
                    Ficha Técnica Dinámica &mdash; {{ selectedCategory.name }}
                  </span>
                  <VDivider class="flex-grow-1" />
                </div>
              </VCol>

              <VCol cols="12">
                <DynamicFieldsForm :schema="dynamicSchema" v-model="specs" />
              </VCol>
            </template>

            <!-- 4. Imagen Oficial y Galería Múltiple (Hasta 3 fotos de chasis) -->
            <VCol cols="12">
              <div class="border rounded pa-4 bg-var-theme-background">
                <h6
                  class="text-subtitle-2 font-weight-bold mb-3 d-flex align-center"
                >
                  <VIcon icon="ri-image-2-line" class="me-2 text-primary" />
                  Imágenes del Chasis (Portada y Galería Oficial)
                </h6>

                <!-- Foto Portada -->
                <div class="d-flex align-center gap-4 mb-4">
                  <VAvatar rounded size="60" color="secondary" variant="tonal">
                    <VImg v-if="previewUrl" :src="previewUrl" cover />
                    <VIcon v-else icon="ri-image-line" size="32" />
                  </VAvatar>
                  <div class="flex-grow-1">
                    <VFileInput
                      v-model="cover_image"
                      label="Foto Oficial del Chasis"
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
                      >Foto principal de catálogo (Fondo blanco recomendado,
                      máx. 10MB)</span
                    >
                  </div>
                </div>

                <!-- Galería adicional (hasta 4 fotos) -->
                <div>
                  <div class="d-flex align-center justify-space-between mb-2">
                    <span class="text-caption font-weight-bold">
                      Fotos adicionales del chasis (Teclado, laterales/puertos,
                      tapa): {{ totalGalleryCount }}/{{ MAX_GALLERY_PHOTOS }}
                    </span>
                  </div>

                  <VFileInput
                    v-if="totalGalleryCount < MAX_GALLERY_PHOTOS"
                    label="Agregar fotos a la galería (Máx. 4 fotos adicionales)"
                    accept="image/*"
                    density="compact"
                    prepend-icon=""
                    prepend-inner-icon="ri-camera-lens-line"
                    multiple
                    class="mb-3"
                    @update:model-value="onGallerySelect"
                  />

                  <!-- Miniaturas de Galería (existentes + nuevas) -->
                  <div
                    v-if="
                      existingGalleryUrls.length || newGalleryPreviews.length
                    "
                    class="d-flex flex-wrap gap-3"
                  >
                    <div
                      v-for="(imgSrc, idx) in existingGalleryUrls"
                      :key="'existing-' + idx"
                      class="position-relative border rounded pa-1"
                      style="width: 72px; height: 72px"
                    >
                      <VImg
                        :src="imgSrc"
                        cover
                        width="100%"
                        height="100%"
                        class="rounded"
                      />
                      <VBtn
                        icon
                        size="x-small"
                        color="error"
                        class="position-absolute"
                        style="
                          top: -6px;
                          right: -6px;
                          width: 20px;
                          height: 20px;
                        "
                        @click="removeExistingGalleryItem(imgSrc)"
                      >
                        <VIcon icon="ri-close-line" size="14" />
                      </VBtn>
                    </div>

                    <div
                      v-for="(imgSrc, idx) in newGalleryPreviews"
                      :key="'new-' + idx"
                      class="position-relative border border-primary rounded pa-1"
                      style="width: 72px; height: 72px"
                    >
                      <VImg
                        :src="imgSrc"
                        cover
                        width="100%"
                        height="100%"
                        class="rounded"
                      />
                      <VBtn
                        icon
                        size="x-small"
                        color="error"
                        class="position-absolute"
                        style="
                          top: -6px;
                          right: -6px;
                          width: 20px;
                          height: 20px;
                        "
                        @click="removeNewGalleryItem(idx)"
                      >
                        <VIcon icon="ri-close-line" size="14" />
                      </VBtn>
                    </div>
                  </div>
                </div>
              </div>
            </VCol>

            <VCol cols="12">
              <VTextarea
                v-model="commercial_description"
                label="Descripción Comercial Enriquecida"
                placeholder="Párrafo comercial destacando materiales, rendimiento y portabilidad..."
                rows="3"
                density="compact"
              />
            </VCol>

            <!-- Excepción de Garantía Opcional -->
            <VCol cols="12" sm="6">
              <VTextField
                v-model.number="warranty_override_months"
                label="Garantía Excepcional (Opcional)"
                type="number"
                min="0"
                max="120"
                density="compact"
                suffix="meses"
                persistent-hint
                hint="Dejar vacío para heredar los meses por grado de su categoría"
              />
            </VCol>

            <!-- Estado -->
            <VCol cols="12" sm="6" class="d-flex align-center">
              <VSwitch
                v-model="is_active"
                label="Modelo Activo en Catálogo"
                color="success"
                hide-details
              />
            </VCol>

            <!-- Botones Centrados como en Marcas -->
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
