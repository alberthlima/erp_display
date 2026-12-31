export default [
  {
    title: 'Escritorio',
    to: { name: 'dashboard' },
    permission: 'escritorio',
    icon: { icon: 'ri-pie-chart-box-line' },
  },

  // ==========================================
  // VENTAS / POS
  // ==========================================
  {
    heading: 'Ventas',
    permissions: ['listar_ventas', 'listar_reservas', 'listar_clientes', 'listar_devoluciones'],
  },
  {
    title: 'Punto de Venta (POS)',
    to: { name: 'ventas' },
    permission: 'listar_ventas',
    icon: { icon: 'ri-shopping-bag-3-line' },
  },
  {
    title: 'Historial de Ventas',
    to: { name: 'historial-ventas' },
    permission: 'listar_ventas',
    icon: { icon: 'ri-bill-line' },
  },
  {
    title: 'Reservas',
    to: { name: 'reservas' },
    permission: 'listar_reservas',
    icon: { icon: 'ri-bookmark-3-line' },
  },
  {
    title: 'Clientes',
    to: { name: 'clientes' },
    permission: 'listar_clientes',
    icon: { icon: 'ri-contacts-book-2-line' },
  },
  {
    title: 'Devoluciones',
    to: { name: 'devoluciones' },
    permission: 'listar_devoluciones',
    icon: { icon: 'ri-refund-2-line' },
  },

  // ==========================================
  // CATÁLOGO
  // ==========================================
  {
    heading: 'Catálogo',
    permissions: ['listar_marca', 'listar_categoria', 'listar_ficha_tecnica'],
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
    permissions: ['listar_almacen', 'listar_inventario', 'listar_lotes', 'listar_testing', 'listar_traspasos', 'listar_salidas'],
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
    permission: 'listar_inventario',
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
    permission: 'listar_testing',
    icon: { icon: 'ri-check-double-line' },
  },
  {
    title: 'Traspasos',
    to: { name: 'traspasos' },
    permission: 'listar_traspasos',
    icon: { icon: 'ri-truck-line' },
  },
  {
    title: 'Salidas Físicas',
    to: { name: 'salidas' },
    permission: 'listar_salidas',
    icon: { icon: 'ri-logout-box-r-line' },
  },

  // ==========================================
  // CONFIGURACIÓN
  // ==========================================
  {
    heading: 'Config',
    permissions: ['listar_garantias', 'listar_sucursal', 'listar_rol', 'listar_usuario'],
  },
  {
    title: 'Garantías',
    to: { name: 'garantias' },
    permission: 'listar_garantias',
    icon: { icon: 'ri-shield-check-line' },
  },
  {
    title: 'Sucursales',
    to: { name: 'sucursales' },
    permission: 'listar_sucursal',
    icon: { icon: 'ri-store-2-line' },
  },
  {
    title: 'Roles y Permisos',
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
]
