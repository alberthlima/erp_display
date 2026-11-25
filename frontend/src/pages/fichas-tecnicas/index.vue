<script setup>
import ProductAddDialog from '@/components/system/fichas/ProductAddDialog.vue'
import ProductEditDialog from '@/components/system/fichas/ProductEditDialog.vue'
import ProductDeleteDialog from '@/components/system/fichas/ProductDeleteDialog.vue'
import ProductVariantsDrawer from '@/components/system/fichas/ProductVariantsDrawer.vue'

const headers = [
  { title: 'Foto', key: 'cover_image_url', sortable: false, width: '80px' },
  { title: 'Modelo Master (Chasis)', key: 'model_name' },
  { title: 'Marca', key: 'brand', width: '120px' },
  { title: 'Tipo / Categoría', key: 'category', width: '150px' },
  { title: 'Especificaciones Chasis', key: 'specs', sortable: false },
  { title: 'Variantes', key: 'variants', width: '130px' },
  { title: 'Estado', key: 'is_active', width: '100px' },
  { title: 'Acciones', key: 'action', sortable: false, width: '130px' },
]

const isProductAddDialog = ref(false)
const isProductEditDialog = ref(false)
const isProductDeleteDialog = ref(false)
const isVariantsDrawerVisible = ref(false)
const isLoading = ref(false)

const list_products = ref([])
const list_brands = ref([])
const list_categories = ref([])

const buscar = ref('')
const selectedBrand = ref(null)
const selectedCategory = ref(null)

const product_edit = ref(null)
const product_delete = ref(null)
const product_variants = ref(null)

const loadDependencies = async () => {
  try {
    const [brandsRes, categoriesRes] = await Promise.all([
      $api('/brands?per_page=100', { method: 'GET' }),
      $api('/categories?per_page=100', { method: 'GET' }),
    ])

    const rawBrands = brandsRes.data
    list_brands.value = (rawBrands && Array.isArray(rawBrands.data)) ? rawBrands.data : (Array.isArray(rawBrands) ? rawBrands : [])

    const rawCats = categoriesRes.data
    list_categories.value = (rawCats && Array.isArray(rawCats.data)) ? rawCats.data : (Array.isArray(rawCats) ? rawCats : [])
  } catch (error) {
    console.error('Error cargando marcas o categorías:', error)
  }
}

const list = async () => {
  try {
    isLoading.value = true
    let query = '/products?per_page=100'
    if (buscar.value) query += '&search=' + encodeURIComponent(buscar.value)
    if (selectedBrand.value) query += '&brand_id=' + selectedBrand.value
    if (selectedCategory.value) query += '&category_id=' + selectedCategory.value

    const response = await $api(query, {
      method: 'GET',
      onResponseError({ response }) {
        console.error(response._data?.error)
      },
    })

    const rawData = response.data
    if (rawData && Array.isArray(rawData.data)) {
      list_products.value = rawData.data
    } else if (Array.isArray(rawData)) {
      list_products.value = rawData
    } else {
      list_products.value = []
    }
  } catch (error) {
    console.error(error)
  } finally {
    isLoading.value = false
  }
}

const openVariants = item => {
  product_variants.value = item
  isVariantsDrawerVisible.value = true
}

const editItem = item => {
  product_edit.value = item
  isProductEditDialog.value = true
}

const deleteItem = item => {
  product_delete.value = item
  isProductDeleteDialog.value = true
}

const avatarText = value => {
  if (!value) return ''
  return value.substring(0, 2).toUpperCase()
}

onMounted(() => {
  loadDependencies()
  list()
})

definePage({
  meta: {
    permission: 'listar_ficha_tecnica',
  },
})
</script>

<template>
  <div class="pa-4">
    <VRow>
      <VCol cols="12">
        <VCard>
          <VCardTitle class="d-flex align-center">
            <VIcon icon="ri-file-list-3-line" size="24" class="me-2 text-primary" />
            <span>Catálogo Master — Fichas Técnicas</span>
          </VCardTitle>

          <VCardText>
            <!-- Barra de Filtros -->
            <VRow class="align-center mb-2">
              <VCol cols="12" md="4">
                <VTextField
                  v-model="buscar"
                  placeholder="Buscar modelo o SKU base..."
                  density="compact"
                  prepend-inner-icon="ri-search-line"
                  clearable
                  @keyup.enter="list()"
                  @click:clear="buscar = ''; list()"
                />
              </VCol>

              <VCol cols="12" sm="6" md="3">
                <VSelect
                  v-model="selectedBrand"
                  :items="list_brands"
                  item-title="name"
                  item-value="id"
                  label="Filtrar Marca"
                  density="compact"
                  clearable
                  @update:model-value="list()"
                />
              </VCol>

              <VCol cols="12" sm="6" md="3">
                <VSelect
                  v-model="selectedCategory"
                  :items="list_categories"
                  item-title="name"
                  item-value="id"
                  label="Filtrar Tipo"
                  density="compact"
                  clearable
                  @update:model-value="list()"
                />
              </VCol>

              <VCol cols="12" md="2" class="text-md-end">
                <VBtn color="primary" block @click="isProductAddDialog = true">
                  <VIcon start icon="ri-add-line" />
                  Nueva Ficha
                </VBtn>
              </VCol>
            </VRow>

            <!-- Tabla de Modelos Master -->
            <VDataTable
              :headers="headers"
              :items="list_products"
              :loading="isLoading"
              loading-text="Cargando fichas técnicas..."
              no-data-text="No se encontraron modelos registrados"
              class="elevation-1 rounded"
              hover
            >
              <!-- Foto de Portada -->
              <template #[`item.cover_image_url`]="{ item }">
                <VAvatar
                  size="42"
                  rounded
                  color="primary"
                  variant="tonal"
                >
                  <VImg v-if="item.cover_image_url" :src="item.cover_image_url" cover />
                  <span v-else class="text-caption font-weight-bold">{{ avatarText(item.model_name) }}</span>
                </VAvatar>
              </template>

              <!-- Modelo y SKU Base -->
              <template #[`item.model_name`]="{ item }">
                <div class="d-flex flex-column py-1">
                  <span class="font-weight-bold text-body-1">{{ item.model_name }}</span>
                  <div class="d-flex gap-2 align-center">
                    <span v-if="item.sku_base" class="text-caption text-primary font-weight-medium">
                      {{ item.sku_base }}
                    </span>
                    <span v-if="item.commercial_tier" class="text-caption text-medium-emphasis">
                      • {{ item.commercial_tier }}
                    </span>
                  </div>
                </div>
              </template>

              <!-- Marca -->
              <template #[`item.brand`]="{ item }">
                <VChip size="small" variant="tonal" color="primary" class="font-weight-medium">
                  {{ item.brand?.name || '-' }}
                </VChip>
              </template>

              <!-- Tipo / Categoría -->
              <template #[`item.category`]="{ item }">
                <VChip size="small" variant="tonal" color="secondary">
                  {{ item.category?.name || '-' }}
                </VChip>
              </template>

              <!-- Especificaciones Chasis -->
              <template #[`item.specs`]="{ item }">
                <div class="d-flex flex-column text-caption py-1">
                  <span v-if="item.specs?.processor_model" class="font-weight-medium text-high-emphasis">
                    <VIcon icon="ri-cpu-line" size="14" class="me-1 text-primary" />
                    {{ item.specs.processor_model }}
                  </span>
                  <span v-if="item.specs?.screen_size || item.screen_size">
                    Pantalla: {{ item.specs?.screen_size || item.screen_size }} {{ item.specs?.screen_resolution || item.screen_resolution || '' }}
                    <strong v-if="item.specs?.is_touch ?? item.is_touch" class="text-primary">(Táctil)</strong>
                  </span>
                  <span v-if="item.specs?.panel_type || item.screen_type">
                    Panel: {{ item.specs?.panel_type || item.screen_type }}
                  </span>
                  <span v-if="item.specs?.power_supply">
                    Fuente: {{ item.specs.power_supply }}
                  </span>
                  <span v-if="item.keyboard_type && item.keyboard_type !== 'No Aplica' && !item.specs?.processor_model">
                    Teclado: {{ item.keyboard_type }}
                  </span>
                  <span v-if="item.form_factor && !item.screen_size && !item.specs?.screen_size">
                    Form Factor: {{ item.form_factor }}
                  </span>
                </div>
              </template>

              <!-- Variantes (CAT A/B/C/D) -->
              <template #[`item.variants`]="{ item }">
                <VBtn
                  size="small"
                  variant="tonal"
                  color="info"
                  class="text-none"
                  prepend-icon="ri-price-tag-3-line"
                  @click="openVariants(item)"
                >
                  {{ item.variants_count }} {{ item.variants_count === 1 ? 'Variante' : 'Variantes' }}
                </VBtn>
              </template>

              <!-- Estado -->
              <template #[`item.is_active`]="{ item }">
                <VChip
                  size="small"
                  :color="item.is_active ? 'success' : 'error'"
                  variant="tonal"
                >
                  {{ item.is_active ? 'Activo' : 'Inactivo' }}
                </VChip>
              </template>

              <!-- Acciones -->
              <template #[`item.action`]="{ item }">
                <div class="d-flex gap-1">
                  <VBtn
                    icon
                    size="x-small"
                    color="info"
                    variant="text"
                    title="Gestionar Variantes y Precios"
                    @click="openVariants(item)"
                  >
                    <VIcon icon="ri-cpu-line" size="18" />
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
            </VDataTable>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Diálogo Crear Ficha -->
    <ProductAddDialog
      v-model:is-dialog-visible="isProductAddDialog"
      :brands="list_brands"
      :categories="list_categories"
      @add-product="list"
    />

    <!-- Diálogo Editar Ficha -->
    <ProductEditDialog
      v-if="product_edit"
      v-model:is-dialog-visible="isProductEditDialog"
      :product-selected="product_edit"
      :brands="list_brands"
      :categories="list_categories"
      @edit-product="list"
    />

    <!-- Diálogo Eliminar Ficha -->
    <ProductDeleteDialog
      v-if="product_delete"
      v-model:is-dialog-visible="isProductDeleteDialog"
      :product-selected="product_delete"
      @delete-product="list"
    />

    <!-- Drawer / Modal de Variantes y Precios -->
    <ProductVariantsDrawer
      v-if="product_variants"
      v-model:is-drawer-visible="isVariantsDrawerVisible"
      :product="product_variants"
      @variants-updated="list"
    />
  </div>
</template>
