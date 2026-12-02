<script setup>
import ProductAddDialog from "@/components/system/fichas/ProductAddDialog.vue";
import ProductEditDialog from "@/components/system/fichas/ProductEditDialog.vue";
import ProductDeleteDialog from "@/components/system/fichas/ProductDeleteDialog.vue";
import ProductVariantsDrawer from "@/components/system/fichas/ProductVariantsDrawer.vue";
import ProductGalleryDialog from "@/components/system/fichas/ProductGalleryDialog.vue";
import ProductImportExcelDialog from "@/components/system/fichas/ProductImportExcelDialog.vue";

const headers = [
  { title: "Foto", key: "cover_image_url", sortable: false, width: "80px" },
  { title: "Modelo Master", key: "model_name" },
  { title: "Marca", key: "brand", width: "120px" },
  { title: "Tipo de Producto", key: "category", width: "150px" },
  { title: "Especificaciones Chasis", key: "specs", sortable: false },
  { title: "Tarifario / Precios", key: "variants", width: "150px" },
  { title: "Estado", key: "is_active", width: "100px" },
  { title: "Acciones", key: "action", sortable: false, width: "130px" },
];

const isProductAddDialog = ref(false);
const isProductEditDialog = ref(false);
const isProductDeleteDialog = ref(false);
const isVariantsDrawerVisible = ref(false);
const isProductGalleryDialog = ref(false);
const isImportExcelDialog = ref(false);
const isLoading = ref(false);
const isExportingAudit = ref(false);
const toast = useMaterializeToast();

const downloadAuditExcel = async () => {
  try {
    isExportingAudit.value = true;
    const blob = await $api("/products/export-audit", {
      method: "GET",
      responseType: "blob",
    });
    const url = URL.createObjectURL(blob);
    const link = document.createElement("a");
    link.href = url;
    link.download = `auditoria_fichas_tecnicas_${new Date().toISOString().slice(0, 10)}.xlsx`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);
    toast.showSuccess("Excel de auditoría descargado", "Auditoría");
  } catch (error) {
    console.error("Error exportando auditoría de fichas:", error);
    toast.showError("No se pudo generar el Excel de auditoría", "Error");
  } finally {
    isExportingAudit.value = false;
  }
};

const list_products = ref([]);
const list_brands = ref([]);
const list_categories = ref([]);

const page = ref(1);
const itemsPerPage = ref(15);
const totalItems = ref(0);

const buscar = ref("");
const selectedBrand = ref(null);
const selectedCategory = ref(null);

const product_edit = ref(null);
const product_delete = ref(null);
const product_variants = ref(null);
const product_gallery = ref(null);

const openGallery = (item) => {
  product_gallery.value = item;
  isProductGalleryDialog.value = true;
};

const loadDependencies = async () => {
  try {
    const [brandsRes, categoriesRes] = await Promise.all([
      $api("/brands?per_page=100", { method: "GET" }).catch((err) => {
        console.error("Error cargando marcas:", err);
        return null;
      }),
      $api("/categories?per_page=100", { method: "GET" }).catch((err) => {
        console.error("Error cargando tipos de producto:", err);
        return null;
      }),
    ]);

    if (brandsRes) {
      const rawBrands = brandsRes?.data ?? brandsRes;
      list_brands.value = Array.isArray(rawBrands?.data)
        ? rawBrands.data
        : Array.isArray(rawBrands)
          ? rawBrands
          : [];
    }

    if (categoriesRes) {
      const rawCats = categoriesRes?.data ?? categoriesRes;
      list_categories.value = Array.isArray(rawCats?.data)
        ? rawCats.data
        : Array.isArray(rawCats)
          ? rawCats
          : [];
    }
  } catch (error) {
    console.error(
      "Error inesperado cargando dependencias de fichas técnicas:",
      error,
    );
  }
};

const list = async (resetPage = false) => {
  if (resetPage) {
    page.value = 1;
  }
  try {
    isLoading.value = true;
    const perPage = itemsPerPage.value === -1 ? 100 : itemsPerPage.value;
    let query = `/products?page=${page.value}&per_page=${perPage}`;
    if (buscar.value) query += "&search=" + encodeURIComponent(buscar.value);
    if (selectedBrand.value) query += "&brand_id=" + selectedBrand.value;
    if (selectedCategory.value)
      query += "&category_id=" + selectedCategory.value;

    const response = await $api(query, {
      method: "GET",
      onResponseError({ response }) {
        console.error(response._data?.error);
      },
    });

    const rawData = response?.data;
    if (rawData && Array.isArray(rawData.data)) {
      list_products.value = rawData.data;
      totalItems.value = Number(rawData.total ?? rawData.data.length);
    } else if (Array.isArray(rawData)) {
      list_products.value = rawData;
      totalItems.value = rawData.length;
    } else {
      list_products.value = [];
      totalItems.value = 0;
    }
  } catch (error) {
    console.error(error);
  } finally {
    isLoading.value = false;
  }
};

const onTableOptionsUpdate = (options) => {
  page.value = options.page;
  itemsPerPage.value = options.itemsPerPage;
  list();
};

const openVariants = (item) => {
  product_variants.value = item;
  isVariantsDrawerVisible.value = true;
};

const editItem = (item) => {
  product_edit.value = item;
  isProductEditDialog.value = true;
};

const deleteItem = (item) => {
  product_delete.value = item;
  isProductDeleteDialog.value = true;
};

const avatarText = (value) => {
  if (!value) return "";
  return value.substring(0, 2).toUpperCase();
};

onMounted(() => {
  loadDependencies();
});

definePage({
  meta: {
    permission: "listar_ficha_tecnica",
  },
});
</script>

<template>
  <div class="pa-4">
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center">
            <VIcon
              icon="ri-file-list-3-line"
              size="24"
              class="me-2 text-primary"
            />
            <span class="font-weight-bold"
              >Catálogo Master — Fichas Técnicas</span
            >
          </VCardTitle>

          <VCardText>
            <!-- Barra de Filtros -->
            <VRow class="justify-space-between align-center mb-2">
              <VCol cols="12" sm="3">
                <VTextField
                  v-model="buscar"
                  placeholder="Buscar modelo..."
                  density="compact"
                  prepend-inner-icon="ri-search-line"
                  clearable
                  @keyup.enter="list(true)"
                  @click:clear="
                    buscar = '';
                    list(true);
                  "
                />
              </VCol>

              <VCol cols="12" sm="2">
                <VAutocomplete
                  v-model="selectedBrand"
                  :items="list_brands"
                  item-title="name"
                  item-value="id"
                  label="Filtrar Marca"
                  density="compact"
                  clearable
                  placeholder="Escribe o selecciona"
                  @update:model-value="list(true)"
                />
              </VCol>

              <VCol cols="12" sm="2">
                <VAutocomplete
                  v-model="selectedCategory"
                  :items="list_categories"
                  item-title="name"
                  item-value="id"
                  label="Filtrar Tipo"
                  density="compact"
                  clearable
                  placeholder="Escribe o selecciona"
                  @update:model-value="list(true)"
                />
              </VCol>

              <VCol cols="12" sm="5" class="text-sm-end d-flex flex-wrap justify-sm-end gap-2">
                <VBtn
                  color="warning"
                  variant="tonal"
                  :loading="isExportingAudit"
                  @click="downloadAuditExcel"
                >
                  <VIcon start icon="ri-file-search-line" />
                  Auditoría Excel
                </VBtn>

                <VBtn
                  color="primary"
                  variant="tonal"
                  @click="isImportExcelDialog = true"
                >
                  <VIcon start icon="ri-file-excel-2-line" />
                  Importar Excel
                </VBtn>

                <VBtn color="success" @click="isProductAddDialog = true">
                  <VIcon start icon="ri-add-circle-fill" />
                  Agregar Ficha Técnica
                </VBtn>
              </VCol>
            </VRow>

            <!-- Tabla de Modelos Master (Paginación Server-Side) -->
            <VDataTableServer
              v-model:page="page"
              v-model:items-per-page="itemsPerPage"
              :headers="headers"
              :items="list_products"
              :items-length="totalItems"
              :loading="isLoading"
              loading-text="Cargando fichas técnicas..."
              no-data-text="No se encontraron fichas técnicas registradas"
              class="text-no-wrap"
              :items-per-page-text="'Fichas por página:'"
              :page-text="'{0}-{1} de {2}'"
              :items-per-page-options="[
                { value: 10, title: '10' },
                { value: 15, title: '15' },
                { value: 25, title: '25' },
                { value: 50, title: '50' },
                { value: 100, title: '100' },
              ]"
              @update:options="onTableOptionsUpdate"
            >
              <!-- Foto de Portada (Clic para ver/editar galería) -->
              <template #[`item.cover_image_url`]="{ item }">
                <VAvatar
                  size="44"
                  rounded
                  color="primary"
                  variant="tonal"
                  class="cursor-pointer border elevation-1"
                  title="Clic para gestionar galería de imágenes"
                  @click="openGallery(item)"
                >
                  <VImg
                    v-if="item.cover_image_url"
                    :src="item.cover_image_url"
                    cover
                  />
                  <span v-else class="text-caption font-weight-bold">{{
                    avatarText(item.model_name)
                  }}</span>
                </VAvatar>
              </template>

              <!-- Modelo y SKU Base -->
              <template #[`item.model_name`]="{ item }">
                <div class="d-flex flex-column py-1">
                  <span class="font-weight-bold text-body-1">{{
                    item.model_name
                  }}</span>
                  <div class="d-flex gap-2 align-center">
                    <span
                      v-if="item.sku_base"
                      class="text-caption text-primary font-weight-medium"
                    >
                      {{ item.sku_base }}
                    </span>
                    <span
                      v-if="item.commercial_tier"
                      class="text-caption text-medium-emphasis"
                    >
                      • {{ item.commercial_tier }}
                    </span>
                  </div>
                </div>
              </template>

              <!-- Marca -->
              <template #[`item.brand`]="{ item }">
                <VChip
                  size="small"
                  variant="tonal"
                  color="primary"
                  class="font-weight-medium"
                >
                  {{ item.brand?.name || "-" }}
                </VChip>
              </template>

              <!-- Tipo / Categoría -->
              <template #[`item.category`]="{ item }">
                <VChip size="small" variant="tonal" color="secondary">
                  {{ item.category?.name || "-" }}
                </VChip>
              </template>

              <!-- Especificaciones Chasis -->
              <template #[`item.specs`]="{ item }">
                <div class="d-flex flex-column text-caption py-1">
                  <span v-if="item.specs?.screen_size">
                    Pantalla: {{ item.specs.screen_size }}
                    {{ item.specs?.screen_resolution || "" }}
                    <strong v-if="item.specs?.is_touch" class="text-primary">
                      (Táctil)
                    </strong>
                  </span>
                  <span v-if="item.specs?.panel_type || item.specs?.refresh_rate">
                    Panel: {{ item.specs?.panel_type || "-" }}
                    <template v-if="item.specs?.refresh_rate">
                      • {{ item.specs.refresh_rate }}
                    </template>
                  </span>
                  <span v-if="item.specs?.form_factor || item.form_factor">
                    Formato: {{ item.specs?.form_factor || item.form_factor }}
                  </span>
                  <span v-if="item.specs?.power_supply">
                    Fuente: {{ item.specs.power_supply }}
                  </span>
                  <span v-if="item.specs?.keyboard_type">
                    Teclado: {{ item.specs.keyboard_type }}
                  </span>
                  <span v-if="item.specs?.accessory_type">
                    Accesorio: {{ item.specs.accessory_type }}
                  </span>
                </div>
              </template>

              <!-- Tarifario de Precios (CAT A/B/C/D) -->
              <template #[`item.variants`]="{ item }">
                <VBtn
                  size="small"
                  variant="tonal"
                  color="primary"
                  class="text-none"
                  prepend-icon="ri-price-tag-3-line"
                  @click="openVariants(item)"
                >
                  Tarifario ({{ item.variants_count ?? 0 }})
                </VBtn>
              </template>

              <!-- Estado -->
              <template #[`item.is_active`]="{ item }">
                <VChip
                  size="small"
                  :color="item.is_active ? 'success' : 'error'"
                  variant="tonal"
                >
                  {{ item.is_active ? "Activo" : "Inactivo" }}
                </VChip>
              </template>

              <!-- Acciones -->
              <template #[`item.action`]="{ item }">
                <div class="d-flex gap-1">
                  <VBtn
                    icon
                    size="x-small"
                    color="primary"
                    variant="text"
                    title="Tarifario de Precios (Bs)"
                    @click="openVariants(item)"
                  >
                    <VIcon icon="ri-price-tag-3-line" size="18" />
                  </VBtn>
                  <VBtn
                    icon
                    size="x-small"
                    color="secondary"
                    variant="text"
                    title="Galería de Fotos"
                    @click="openGallery(item)"
                  >
                    <VIcon icon="ri-image-line" size="18" />
                  </VBtn>
                  <VBtn
                    icon
                    size="x-small"
                    color="primary"
                    variant="text"
                    title="Editar Ficha"
                    @click="editItem(item)"
                  >
                    <VIcon icon="ri-edit-line" size="18" />
                  </VBtn>
                  <VBtn
                    icon
                    size="x-small"
                    color="error"
                    variant="text"
                    title="Eliminar Ficha"
                    @click="deleteItem(item)"
                  >
                    <VIcon icon="ri-delete-bin-line" size="18" />
                  </VBtn>
                </div>
              </template>
            </VDataTableServer>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Diálogo Crear Ficha -->
    <ProductAddDialog
      v-model:is-dialog-visible="isProductAddDialog"
      :brands="list_brands"
      :categories="list_categories"
      @add-product="list(true)"
    />

    <!-- Diálogo Editar Ficha -->
    <ProductEditDialog
      v-if="product_edit"
      v-model:is-dialog-visible="isProductEditDialog"
      :product-selected="product_edit"
      :brands="list_brands"
      :categories="list_categories"
      @edit-product="list(false)"
    />

    <!-- Diálogo Eliminar Ficha -->
    <ProductDeleteDialog
      v-if="product_delete"
      v-model:is-dialog-visible="isProductDeleteDialog"
      :product-selected="product_delete"
      @delete-product="list(false)"
    />

    <!-- Drawer / Modal de Variantes y Precios -->
    <ProductVariantsDrawer
      v-if="product_variants"
      v-model:is-drawer-visible="isVariantsDrawerVisible"
      :product="product_variants"
      @variants-updated="list(false)"
    />

    <!-- Modal de Galería de Fotos -->
    <ProductGalleryDialog
      v-if="product_gallery"
      v-model:is-dialog-visible="isProductGalleryDialog"
      :product-selected="product_gallery"
      @updated="list(false)"
    />

    <!-- Diálogo de Importación y Staging de Excel -->
    <ProductImportExcelDialog
      v-model:is-dialog-visible="isImportExcelDialog"
      :brands="list_brands"
      :categories="list_categories"
      @imported="list(true)"
    />
  </div>
</template>
