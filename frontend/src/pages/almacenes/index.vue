<script setup>
import WarehouseAddDialog from "@/components/system/almacen/WarehouseAddDialog.vue";
import WarehouseEditDialog from "@/components/system/almacen/WarehouseEditDialog.vue";
import WarehouseDeleteDialog from "@/components/system/almacen/WarehouseDeleteDialog.vue";

const headers = [
  { title: "Código", key: "code", width: "120px" },
  { title: "Nombre del Almacén", key: "name" },
  { title: "Ciudad", key: "city", width: "140px" },
  { title: "Zona / Sector", key: "zone", width: "160px" },
  { title: "Dirección Física y Detalle Operativo", key: "address" },
  { title: "Estado", key: "is_active", width: "120px" },
  { title: "Acciones", key: "action", sortable: false, width: "120px" },
];

const isWarehouseAddDialog = ref(false);
const isWarehouseEditDialog = ref(false);
const isWarehouseDeleteDialog = ref(false);
const isLoading = ref(false);
const list_warehouses = ref([]);
const buscar = ref("");
const warehouse_edit = ref(null);
const warehouse_delete = ref(null);

const list = async () => {
  try {
    isLoading.value = true;
    // Filtrar estrictamente solo almacenes y depósitos (type=warehouse)
    let query = "/branches?type=warehouse&per_page=100";
    if (buscar.value) {
      query += "&search=" + encodeURIComponent(buscar.value);
    }

    const response = await $api(query, {
      method: "GET",
      onResponseError({ response }) {
        console.error(response._data?.error);
      },
    });

    const rawData = response.data;
    if (rawData && Array.isArray(rawData.data)) {
      list_warehouses.value = rawData.data;
    } else if (Array.isArray(rawData)) {
      list_warehouses.value = rawData;
    } else {
      list_warehouses.value = [];
    }
  } catch (error) {
    console.error(error);
  } finally {
    isLoading.value = false;
  }
};

const editItem = (item) => {
  warehouse_edit.value = item;
  isWarehouseEditDialog.value = true;
};

const deleteItem = (item) => {
  warehouse_delete.value = item;
  isWarehouseDeleteDialog.value = true;
};

onMounted(() => {
  list();
});

const { hasPermission } = usePermissions();

definePage({
  meta: {
    permission: "listar_almacen",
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
              icon="ri-building-line"
              size="24"
              class="me-2 text-primary"
            />
            <span>Gestión de Almacenes y Depósitos</span>
          </VCardTitle>

          <VCardText>
            <VRow class="justify-space-between align-center">
              <!-- Búsqueda -->
              <VCol cols="12" sm="5">
                <VTextField
                  v-model="buscar"
                  placeholder="Buscar almacén por código, nombre o ciudad..."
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

              <!-- Botón Agregar Almacén -->
              <VCol v-if="hasPermission('registrar_almacen')" cols="12" sm="4" class="text-sm-end">
                <VBtn color="success" @click="isWarehouseAddDialog = true">
                  <VIcon start icon="ri-add-circle-fill" />
                  Nuevo Almacén
                </VBtn>
              </VCol>
            </VRow>
          </VCardText>

          <VDataTable
            :headers="headers"
            :items="list_warehouses"
            :items-per-page="5"
            :loading="isLoading"
            loading-text="Cargando almacenes..."
            no-data-text="No hay almacenes ni depósitos registrados"
            class="text-no-wrap"
            :items-per-page-text="'Almacenes por página:'"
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
            <template #item.code="{ item }">
              <VChip
                size="small"
                color="warning"
                variant="tonal"
                class="font-weight-bold"
              >
                {{ item.code }}
              </VChip>
            </template>

            <!-- Nombre -->
            <template #item.name="{ item }">
              <div class="d-flex align-center">
                <VAvatar size="30" color="warning" variant="tonal" class="me-2">
                  <VIcon icon="ri-building-line" size="16" />
                </VAvatar>
                <span class="font-weight-bold text-high-emphasis">{{
                  item.name
                }}</span>
              </div>
            </template>

            <!-- Ciudad -->
            <template #item.city="{ item }">
              <span class="font-weight-medium">{{ item.city }}</span>
            </template>

            <!-- Zona -->
            <template #item.zone="{ item }">
              <span class="text-medium-emphasis">{{ item.zone || "-" }}</span>
            </template>

            <!-- Dirección / Detalle -->
            <template #item.address="{ item }">
              <span
                class="text-truncate"
                style="max-width: 320px; display: inline-block"
              >
                {{ item.address || item.street || "-" }}
              </span>
            </template>

            <!-- Estado -->
            <template #item.is_active="{ item }">
              <VChip
                :color="item.is_active ? 'success' : 'error'"
                size="small"
                class="text-capitalize"
              >
                {{ item.is_active ? "Operativo" : "Inactivo" }}
              </VChip>
            </template>

            <!-- Acciones -->
            <template #item.action="{ item }">
              <div class="d-flex gap-1">
                <IconBtn
                  v-if="hasPermission('editar_almacen')"
                  size="small"
                  color="info"
                  variant="tonal"
                  @click="editItem(item)"
                >
                  <VIcon icon="ri-pencil-line" size="20" />
                </IconBtn>
                <IconBtn
                  v-if="hasPermission('eliminar_almacen')"
                  size="small"
                  color="error"
                  variant="tonal"
                  @click="deleteItem(item)"
                >
                  <VIcon icon="ri-delete-bin-line" size="20" />
                </IconBtn>
              </div>
            </template>
          </VDataTable>
        </VCard>

        <!-- Modales -->
        <WarehouseAddDialog
          v-model:isDialogVisible="isWarehouseAddDialog"
          @addWarehouse="list()"
        />

        <WarehouseEditDialog
          v-if="warehouse_edit && isWarehouseEditDialog"
          v-model:isDialogVisible="isWarehouseEditDialog"
          :warehouseSelected="warehouse_edit"
          @editWarehouse="list()"
        />

        <WarehouseDeleteDialog
          v-if="warehouse_delete && isWarehouseDeleteDialog"
          v-model:isDialogVisible="isWarehouseDeleteDialog"
          :warehouseSelected="warehouse_delete"
          @deleteWarehouse="list()"
        />
      </VCol>
    </VRow>
  </div>
</template>
