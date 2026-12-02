export default [
  {
    title: 'Escritorio',
    to: { name: 'dashboard' },
    permission: 'all',
    icon: { icon: 'ri-pie-chart-box-line' },
  },

  // ==========================================
  // CATÁLOGO
  // ==========================================
  {
    heading: 'Catálogo',
    permissions: ['listar_marca', 'listar_categoria', 'listar_tipo_equipo', 'listar_ficha_tecnica', 'all'],
  },
  {
    title: 'Marcas',
    to: { name: 'marcas' },
    permission: 'listar_marca',
    icon: { icon: 'ri-price-tag-3-line' },
  },
  {
    title: 'Tipos de Producto',
    to: { name: 'tipos-producto' },
    permission: 'listar_categoria',
    icon: { icon: 'ri-apps-2-line' },
  },
  {
    title: 'Fichas Técnicas',
    to: { name: 'fichas-tecnicas' },
    permission: 'listar_ficha_tecnica',
    icon: { icon: 'ri-file-list-3-line' },
  },

  // ==========================================
  // INVENTARIOS
  // ==========================================
  {
    heading: 'Inventarios',
    permissions: ['listar_almacen', 'listar_lotes', 'all'],
  },
  {
    title: 'Almacenes',
    to: { name: 'almacenes' },
    permission: 'listar_almacen',
    icon: { icon: 'ri-building-line' },
  },
  {
    title: 'Stock por Serial',
    to: { name: 'inventario' },
    permission: 'all',
    icon: { icon: 'ri-barcode-box-line' },
  },
  {
    title: 'Ingresos',
    to: { name: 'ingresos' },
    permission: 'listar_lotes',
    icon: { icon: 'ri-inbox-archive-line' },
  },
  {
    title: 'Testing',
    to: { name: 'testing' },
    permission: 'all',
    icon: { icon: 'ri-check-double-line' },
  },
  {
    title: 'Traspasos',
    to: { name: 'traspasos' },
    permission: 'all',
    icon: { icon: 'ri-truck-line' },
  },
  {
    title: 'Salidas Físicas',
    to: { name: 'salidas' },
    permission: 'all',
    icon: { icon: 'ri-logout-box-r-line' },
  },

  // ==========================================
  // CONFIGURACIÓN
  // ==========================================
  {
    heading: 'Config',
    permissions: ['listar_sucursal', 'listar_rol', 'listar_usuario', 'all'],
  },
  {
    title: 'Garantías',
    to: { name: 'garantias' },
    permission: 'all',
    icon: { icon: 'ri-shield-check-line' },
  },
  {
    title: 'Sucursales',
    to: { name: 'sucursales' },
    permission: 'listar_sucursal',
    icon: { icon: 'ri-store-2-line' },
  },
  {
    title: 'Roles',
    to: { name: 'roles-permisos' },
    permission: 'listar_rol',
    icon: { icon: 'ri-shield-user-line' },
  },
  {
    title: 'Usuarios',
    to: { name: 'usuarios' },
    permission: 'listar_usuario',
    icon: { icon: 'ri-user-settings-line' },
  },
  {
    title: 'Permisos',
    to: { name: 'roles-permisos' },
    permission: 'listar_rol',
    icon: { icon: 'ri-lock-password-line' },
  },
]
