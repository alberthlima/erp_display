<script setup>
import BranchAddDialog from "@/components/system/sucursal/BranchAddDialog.vue";
import BranchEditDialog from "@/components/system/sucursal/BranchEditDialog.vue";
import BranchDeleteDialog from "@/components/system/sucursal/BranchDeleteDialog.vue";

const headers = [
  { title: "Código", key: "code", width: "110px" },
  { title: "Nombre de Sucursal", key: "name" },
  { title: "Ciudad", key: "city", width: "130px" },
  { title: "Dirección / Centro Comercial", key: "address" },
  { title: "WhatsApp / Teléfono", key: "phone", width: "140px" },
  { title: "Horario L-V", key: "scheduleWeekdays", width: "130px" },
  { title: "Web / IA", key: "is_public", width: "110px" },
  { title: "Estado", key: "is_active", width: "110px" },
  { title: "Acciones", key: "action", sortable: false, width: "110px" },
];

const isBranchAddDialog = ref(false);
const isBranchEditDialog = ref(false);
const isBranchDeleteDialog = ref(false);
const isLoading = ref(false);
const list_branches = ref([]);
const buscar = ref("");
const branch_edit = ref(null);
const branch_delete = ref(null);

const list = async () => {
  try {
    isLoading.value = true;
    // Filtrar estrictamente solo tiendas comerciales (type=store)
    let query = "/branches?type=store&per_page=100";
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
      list_branches.value = rawData.data;
    } else if (Array.isArray(rawData)) {
      list_branches.value = rawData;
    } else {
      list_branches.value = [];
    }
  } catch (error) {
    console.error(error);
  } finally {
    isLoading.value = false;
  }
};

const editItem = (item) => {
  isBranchEditDialog.value = true;
  branch_edit.value = item;
};

const deleteItem = (item) => {
  isBranchDeleteDialog.value = true;
  branch_delete.value = item;
};

onMounted(() => {
  list();
});

const { hasPermission } = usePermissions();

definePage({
  meta: {
    permission: "listar_sucursal",
  },
});
</script>

<template>
  <div class="pa-4">
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center">
            <VIcon icon="ri-store-2-line" size="24" class="me-2 text-primary" />
            <span>Gestión de Sucursales Comerciales (Tiendas)</span>
          </VCardTitle>

          <VCardText>
            <VRow class="justify-space-between align-center">
              <!-- Búsqueda -->
              <VCol cols="12" sm="5">
                <VTextField
                  v-model="buscar"
                  placeholder="Buscar sucursal por código, nombre o ciudad..."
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

              <!-- Botón Agregar Sucursal -->
              <VCol v-if="hasPermission('registrar_sucursal')" cols="12" sm="4" class="text-sm-end">
                <VBtn color="success" @click="isBranchAddDialog = true">
                  <VIcon start icon="ri-add-circle-fill" />
                  Nueva Sucursal
                </VBtn>
              </VCol>
            </VRow>
          </VCardText>

          <VDataTable
            :headers="headers"
            :items="list_branches"
            :items-per-page="5"
            :loading="isLoading"
            loading-text="Cargando sucursales..."
            no-data-text="No hay sucursales comerciales registradas"
            class="text-no-wrap"
            :items-per-page-text="'Sucursales por página:'"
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
                color="primary"
                variant="tonal"
                class="font-weight-bold"
              >
                {{ item.code }}
              </VChip>
            </template>

            <!-- Nombre -->
            <template #item.name="{ item }">
              <div class="d-flex flex-column">
                <span class="font-weight-bold text-high-emphasis">{{
                  item.name
                }}</span>
                <span
                  v-if="item.email"
                  class="text-caption text-medium-emphasis"
                  >{{ item.email }}</span
                >
              </div>
            </template>

            <!-- Ciudad -->
            <template #item.city="{ item }">
              <span class="font-weight-medium">{{ item.city }}</span>
            </template>

            <!-- Dirección / Zona -->
            <template #item.address="{ item }">
              <div class="d-flex flex-column" style="max-width: 280px">
                <span class="text-truncate">{{
                  item.address || item.street || "-"
                }}</span>
                <span
                  v-if="item.zone"
                  class="text-caption text-medium-emphasis text-truncate"
                  >{{ item.zone }}</span
                >
              </div>
            </template>

            <!-- Teléfono -->
            <template #item.phone="{ item }">
              <div v-if="item.phone" class="d-flex align-center">
                <VIcon
                  icon="ri-whatsapp-line"
                  size="16"
                  color="success"
                  class="me-1"
                />
                <span>{{ item.phone }}</span>
              </div>
              <span v-else class="text-disabled">-</span>
            </template>

            <!-- Horario -->
            <template #item.scheduleWeekdays="{ item }">
              <span class="text-caption">{{
                item.scheduleWeekdays || "09:00 - 19:00"
              }}</span>
            </template>

            <!-- Web / IA -->
            <template #item.is_public="{ item }">
              <VChip
                :color="item.is_public ? 'info' : 'default'"
                size="small"
                variant="tonal"
              >
                {{ item.is_public ? "Publicada" : "Privada" }}
              </VChip>
            </template>

            <!-- Estado -->
            <template #item.is_active="{ item }">
              <VChip
                :color="item.is_active ? 'success' : 'error'"
                size="small"
                class="text-capitalize"
              >
                {{ item.is_active ? "Activa" : "Inactiva" }}
              </VChip>
            </template>

            <!-- Acciones -->
            <template #item.action="{ item }">
              <div class="d-flex gap-1">
                <IconBtn
                  v-if="hasPermission('editar_sucursal')"
                  size="small"
                  color="info"
                  variant="tonal"
                  @click="editItem(item)"
                >
                  <VIcon icon="ri-pencil-line" size="20" />
                </IconBtn>
                <IconBtn
                  v-if="hasPermission('eliminar_sucursal')"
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
        <BranchAddDialog
          v-model:isDialogVisible="isBranchAddDialog"
          @addBranch="list()"
        />

        <BranchEditDialog
          v-if="branch_edit && isBranchEditDialog"
          v-model:isDialogVisible="isBranchEditDialog"
          :branchSelected="branch_edit"
          @editBranch="list()"
        />

        <BranchDeleteDialog
          v-if="branch_delete && isBranchDeleteDialog"
          v-model:isDialogVisible="isBranchDeleteDialog"
          :branchSelected="branch_delete"
          @deleteBranch="list()"
        />
      </VCol>
    </VRow>
  </div>
</template>
