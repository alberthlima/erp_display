<script setup>
import BrandAddDialog from "@/components/system/marca/BrandAddDialog.vue";
import BrandEditDialog from "@/components/system/marca/BrandEditDialog.vue";
import BrandDeleteDialog from "@/components/system/marca/BrandDeleteDialog.vue";

const headers = [
  { title: "ID", key: "id", width: "80px" },
  { title: "Logo", key: "logo_url", sortable: false, width: "100px" },
  { title: "Nombre de la Marca", key: "name" },
  { title: "Slug", key: "slug" },
  { title: "Estado", key: "is_active", width: "120px" },
  { title: "Acciones", key: "action", sortable: false, width: "120px" },
];

const isBrandAddDialog = ref(false);
const isBrandEditDialog = ref(false);
const isBrandDeleteDialog = ref(false);
const isLoading = ref(false);
const list_brands = ref([]);
const buscar = ref("");
const brand_edit = ref(null);
const brand_delete = ref(null);

const list = async () => {
  try {
    isLoading.value = true;
    let query = "/brands?per_page=100";
    if (buscar.value && buscar.value.trim()) {
      query += "&search=" + encodeURIComponent(buscar.value.trim());
    }

    const response = await $api(query, {
      method: "GET",
      onResponseError({ response }) {
        console.error(response._data?.error);
      },
    });

    // Normalizar si viene paginado como { data: { data: [...] } } o { data: [...] }
    const rawData = response.data;
    if (rawData && Array.isArray(rawData.data)) {
      list_brands.value = rawData.data;
    } else if (Array.isArray(rawData)) {
      list_brands.value = rawData;
    } else {
      list_brands.value = [];
    }
  } catch (error) {
    console.error(error);
  } finally {
    isLoading.value = false;
  }
};

const editItem = (item) => {
  isBrandEditDialog.value = true;
  brand_edit.value = item;
};

const deleteItem = (item) => {
  isBrandDeleteDialog.value = true;
  brand_delete.value = item;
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
    permission: "listar_marca",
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
              icon="ri-price-tag-3-line"
              size="24"
              class="me-2 text-primary"
            />
            <span>Gestión de Marcas</span>
          </VCardTitle>

          <VCardText>
            <VRow class="justify-space-between align-center">
              <VCol cols="12" sm="4">
                <VTextField
                  v-model="buscar"
                  placeholder="Buscar Marca..."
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
              <VCol v-if="hasPermission('registrar_marca')" cols="12" sm="3" class="text-sm-end">
                <VBtn color="success" @click="isBrandAddDialog = true">
                  <VIcon start icon="ri-add-circle-fill" />
                  Agregar Marca
                </VBtn>
              </VCol>
            </VRow>
          </VCardText>

          <VDataTable
            :headers="headers"
            :items="list_brands"
            :items-per-page="10"
            :loading="isLoading"
            loading-text="Cargando marcas..."
            no-data-text="No hay marcas registradas"
            class="text-no-wrap"
            :items-per-page-text="'Marcas por página:'"
            :page-text="'{0}-{1} de {2}'"
            :items-per-page-options="[
              { value: 5, title: '5' },
              { value: 10, title: '10' },
              { value: 25, title: '25' },
              { value: 50, title: '50' },
              { value: -1, title: 'Todo' },
            ]"
          >
            <!-- ID -->
            <template #[`item.id`]="{ item }">
              <span class="font-weight-medium">#{{ item.id }}</span>
            </template>

            <!-- Logo -->
            <template #[`item.logo_url`]="{ item }">
              <VAvatar size="36" color="primary" variant="tonal" rounded>
                <VImg v-if="item.logo_url" :src="item.logo_url" cover />
                <span v-else class="text-xs font-weight-bold">{{
                  avatarText(item.name)
                }}</span>
              </VAvatar>
            </template>

            <!-- Nombre -->
            <template #[`item.name`]="{ item }">
              <span class="font-weight-bold text-high-emphasis">{{
                item.name
              }}</span>
            </template>

            <!-- Slug -->
            <template #[`item.slug`]="{ item }">
              <code class="text-caption text-primary">{{ item.slug }}</code>
            </template>

            <!-- Estado -->
            <template #[`item.is_active`]="{ item }">
              <VChip
                :color="item.is_active ? 'success' : 'error'"
                size="small"
                variant="tonal"
                class="text-capitalize"
              >
                {{ item.is_active ? "Activa" : "Inactiva" }}
              </VChip>
            </template>

            <!-- Acciones -->
            <template #[`item.action`]="{ item }">
              <div class="d-flex gap-1">
                <VBtn
                  v-if="hasPermission('editar_marca')"
                  icon
                  size="x-small"
                  color="info"
                  variant="tonal"
                  @click="editItem(item)"
                >
                  <VIcon icon="ri-pencil-line" size="18" />
                </VBtn>
                <VBtn
                  v-if="hasPermission('eliminar_marca')"
                  icon
                  size="x-small"
                  color="error"
                  variant="tonal"
                  @click="deleteItem(item)"
                >
                  <VIcon icon="ri-delete-bin-line" size="18" />
                </VBtn>
              </div>
            </template>
          </VDataTable>
        </VCard>

        <!-- Modales -->
        <BrandAddDialog
          v-model:isDialogVisible="isBrandAddDialog"
          @addBrand="list()"
        />

        <BrandEditDialog
          v-if="brand_edit && isBrandEditDialog"
          v-model:isDialogVisible="isBrandEditDialog"
          :brandSelected="brand_edit"
          @editBrand="list()"
        />

        <BrandDeleteDialog
          v-if="brand_delete && isBrandDeleteDialog"
          v-model:isDialogVisible="isBrandDeleteDialog"
          :brandSelected="brand_delete"
          @deleteBrand="list()"
        />
      </VCol>
    </VRow>
  </div>
</template>
