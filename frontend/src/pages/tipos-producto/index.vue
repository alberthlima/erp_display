<script setup>
import CategoryAddDialog from "@/components/system/categoria/CategoryAddDialog.vue";
import CategoryEditDialog from "@/components/system/categoria/CategoryEditDialog.vue";
import CategoryDeleteDialog from "@/components/system/categoria/CategoryDeleteDialog.vue";

const headers = [
  { title: "Código", key: "code", width: "110px" },
  { title: "Icono", key: "image_url", sortable: false, width: "80px" },
  { title: "Tipo de Producto", key: "name" },
  {
    title: "Campos Dinámicos (CMS)",
    key: "attributes_schema",
    sortable: false,
    width: "240px",
  },
  { title: "Variantes (Testing)", key: "requires_specs", width: "180px" },
  { title: "Estado", key: "is_active", width: "100px" },
  { title: "Acciones", key: "action", sortable: false, width: "100px" },
];

const isCategoryAddDialog = ref(false);
const isCategoryEditDialog = ref(false);
const isCategoryDeleteDialog = ref(false);
const isLoading = ref(false);
const list_categories = ref([]);
const buscar = ref("");
const category_edit = ref(null);
const category_delete = ref(null);

const list = async () => {
  try {
    isLoading.value = true;
    const response = await $api(
      "/categories?per_page=100" +
        (buscar.value ? "&search=" + encodeURIComponent(buscar.value) : ""),
      {
        method: "GET",
        onResponseError({ response }) {
          console.error(response._data?.error);
        },
      },
    );

    const rawData = response.data;
    if (rawData && Array.isArray(rawData.data)) {
      list_categories.value = rawData.data;
    } else if (Array.isArray(rawData)) {
      list_categories.value = rawData;
    } else {
      list_categories.value = [];
    }
  } catch (error) {
    console.error(error);
  } finally {
    isLoading.value = false;
  }
};

const editItem = (item) => {
  isCategoryEditDialog.value = true;
  category_edit.value = item;
};

const deleteItem = (item) => {
  isCategoryDeleteDialog.value = true;
  category_delete.value = item;
};

const avatarText = (value) => {
  if (!value) return "";
  return value.substring(0, 2).toUpperCase();
};

onMounted(() => {
  list();
});

const { hasPermission } = usePermissions();

definePage({
  meta: {
    permission: "listar_categoria",
  },
});
</script>

<template>
  <div class="pa-4">
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center">
            <VIcon icon="ri-apps-2-line" size="24" class="me-2 text-primary" />
            <span class="font-weight-bold">Gestión de Tipos de Producto</span>
          </VCardTitle>

          <VCardText>
            <VRow class="justify-space-between align-center mb-2">
              <VCol cols="12" sm="5">
                <VTextField
                  v-model="buscar"
                  placeholder="Buscar tipo de producto por código, nombre o descripción..."
                  density="compact"
                  prepend-inner-icon="ri-search-line"
                  clearable
                  @keyup.enter="list()"
                  @click:clear="
                    buscar = '';
                    list();
                  "
                />
              </VCol>
              <VCol v-if="hasPermission('registrar_categoria')" cols="12" sm="3" class="text-sm-end">
                <VBtn color="success" @click="isCategoryAddDialog = true">
                  <VIcon start icon="ri-add-circle-fill" />
                  Nuevo Tipo de Producto
                </VBtn>
              </VCol>
            </VRow>

            <VDataTable
              :headers="headers"
              :items="list_categories"
              :items-per-page="10"
              :loading="isLoading"
              loading-text="Cargando tipos de producto..."
              no-data-text="No se encontraron tipos de producto registrados"
              class="text-no-wrap"
              :items-per-page-text="'Tipos de producto por página:'"
              :page-text="'{0}-{1} de {2}'"
              :items-per-page-options="[
                { value: 5, title: '5' },
                { value: 10, title: '10' },
                { value: 25, title: '25' },
                { value: 50, title: '50' },
                { value: -1, title: 'Todo' },
              ]"
            >
              <!-- Código -->
              <template #[`item.code`]="{ item }">
                <VChip
                  size="small"
                  variant="tonal"
                  color="primary"
                  class="font-weight-bold"
                >
                  {{ item.code }}
                </VChip>
              </template>

              <!-- Imagen / Icono -->
              <template #[`item.image_url`]="{ item }">
                <VAvatar size="38" rounded color="primary" variant="tonal">
                  <VImg v-if="item.image_url" :src="item.image_url" cover />
                  <span v-else class="text-caption font-weight-bold">{{
                    avatarText(item.name)
                  }}</span>
                </VAvatar>
              </template>

              <!-- Nombre y Descripción -->
              <template #[`item.name`]="{ item }">
                <div class="d-flex flex-column py-1">
                  <span class="font-weight-bold text-body-1">{{
                    item.name
                  }}</span>
                  <span
                    class="text-caption text-medium-emphasis text-truncate"
                    style="max-width: 280px"
                  >
                    {{ item.description || item.slug }}
                  </span>
                </div>
              </template>

              <!-- Campos Dinámicos (CMS) -->
              <template #[`item.attributes_schema`]="{ item }">
                <div class="d-flex flex-column py-1">
                  <div class="d-flex align-center gap-1">
                    <VChip
                      size="small"
                      :color="
                        item.attributes_schema?.length ? 'primary' : 'secondary'
                      "
                      variant="tonal"
                      :class="hasPermission('editar_categoria') ? 'cursor-pointer' : ''"
                      @click="hasPermission('editar_categoria') && editItem(item)"
                    >
                      <VIcon start icon="ri-list-settings-line" size="14" />
                      {{ item.attributes_schema?.length || 0 }}
                      {{
                        item.attributes_schema?.length === 1
                          ? "campo"
                          : "campos"
                      }}
                    </VChip>
                  </div>
                  <span
                    v-if="item.attributes_schema?.length"
                    class="text-caption text-medium-emphasis text-truncate mt-1"
                    style="max-width: 200px"
                    :title="
                      item.attributes_schema.map((f) => f.label).join(', ')
                    "
                  >
                    {{
                      item.attributes_schema
                        .slice(0, 3)
                        .map((f) => f.label)
                        .join(", ")
                    }}{{ item.attributes_schema.length > 3 ? "..." : "" }}
                  </span>
                </div>
              </template>

              <!-- Hardware Specs (CPU/RAM/Disco) -->
              <template #[`item.requires_specs`]="{ item }">
                <VChip
                  v-if="item.requires_specs"
                  size="small"
                  color="info"
                  variant="tonal"
                >
                  <VIcon start icon="ri-cpu-line" size="14" />
                  Con Specs (Hardware)
                </VChip>
                <VChip v-else size="small" color="secondary" variant="tonal">
                  <VIcon start icon="ri-subtract-line" size="14" />
                  Estándar / Fijo
                </VChip>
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
                    v-if="hasPermission('editar_categoria')"
                    icon
                    size="x-small"
                    color="primary"
                    variant="text"
                    @click="editItem(item)"
                  >
                    <VIcon icon="ri-edit-line" size="18" />
                  </VBtn>
                  <VBtn
                    v-if="hasPermission('eliminar_categoria')"
                    icon
                    size="x-small"
                    color="error"
                    variant="text"
                    @click="deleteItem(item)"
                  >
                    <VIcon icon="ri-delete-bin-line" size="18" />
                  </VBtn>
                </div>
              </template>
            </VDataTable>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Diálogo Crear -->
    <CategoryAddDialog
      v-model:is-dialog-visible="isCategoryAddDialog"
      @add-category="list"
    />

    <!-- Diálogo Editar -->
    <CategoryEditDialog
      v-if="category_edit"
      v-model:is-dialog-visible="isCategoryEditDialog"
      :category-selected="category_edit"
      @edit-category="list"
    />

    <!-- Diálogo Eliminar -->
    <CategoryDeleteDialog
      v-if="category_delete"
      v-model:is-dialog-visible="isCategoryDeleteDialog"
      :category-selected="category_delete"
      @delete-category="list"
    />
  </div>
</template>
