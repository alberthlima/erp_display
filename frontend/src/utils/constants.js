export const COOKIE_MAX_AGE_1_YEAR = 365 * 24 * 60 * 60

export const PERMISOS = [
  {
    name: 'Dashboard',
    permisos: [
      { name: 'Listado', permiso: 'escritorio' },
    ],
  },
  {
    name: 'Usuarios',
    permisos: [
      { name: 'Listado', permiso: 'listar_usuario' },
      { name: 'Registrar', permiso: 'registrar_usuario' },
      { name: 'Editar', permiso: 'editar_usuario' },
      { name: 'Eliminar', permiso: 'eliminar_usuario' },
    ],
  },
  {
    name: 'Roles',
    permisos: [
      { name: 'Listado', permiso: 'listar_rol' },
      { name: 'Registrar', permiso: 'registrar_rol' },
      { name: 'Editar', permiso: 'editar_rol' },
      { name: 'Eliminar', permiso: 'eliminar_rol' },
    ],
  },
  {
    name: 'Marcas',
    permisos: [
      { name: 'Listado', permiso: 'listar_marca' },
      { name: 'Registrar', permiso: 'registrar_marca' },
      { name: 'Editar', permiso: 'editar_marca' },
      { name: 'Eliminar', permiso: 'eliminar_marca' },
    ],
  },
  {
    name: 'Tipos de Producto',
    permisos: [
      { name: 'Listado', permiso: 'listar_categoria' },
      { name: 'Registrar', permiso: 'registrar_categoria' },
      { name: 'Editar', permiso: 'editar_categoria' },
      { name: 'Eliminar', permiso: 'eliminar_categoria' },
    ],
  },
  {
    name: 'Fichas Técnicas',
    permisos: [
      { name: 'Listado', permiso: 'listar_ficha_tecnica' },
      { name: 'Registrar', permiso: 'registrar_ficha_tecnica' },
      { name: 'Editar', permiso: 'editar_ficha_tecnica' },
      { name: 'Eliminar', permiso: 'eliminar_ficha_tecnica' },
    ],
  },
  {
    name: 'Sucursales',
    permisos: [
      { name: 'Listado', permiso: 'listar_sucursal' },
      { name: 'Registrar', permiso: 'registrar_sucursal' },
      { name: 'Editar', permiso: 'editar_sucursal' },
      { name: 'Eliminar', permiso: 'eliminar_sucursal' },
    ],
  },
  {
    name: 'Almacenes',
    permisos: [
      { name: 'Listado', permiso: 'listar_almacen' },
      { name: 'Registrar', permiso: 'registrar_almacen' },
      { name: 'Editar', permiso: 'editar_almacen' },
      { name: 'Eliminar', permiso: 'eliminar_almacen' },
    ],
  },
  {
    name: 'Lotes de Ingreso',
    permisos: [
      { name: 'Listado', permiso: 'listar_lotes' },
      { name: 'Registrar', permiso: 'registrar_lotes' },
      { name: 'Editar', permiso: 'editar_lotes' },
    ],
  },
  {
    name: 'Testeo Técnico',
    permisos: [
      { name: 'Listado', permiso: 'listar_testing' },
      { name: 'Registrar', permiso: 'registrar_testing' },
    ],
  },
  {
    name: 'Inventario Físico',
    permisos: [
      { name: 'Listado', permiso: 'listar_inventario' },
    ],
  },
  {
    name: 'Traspasos',
    permisos: [
      { name: 'Listado', permiso: 'listar_traspasos' },
      { name: 'Registrar', permiso: 'registrar_traspasos' },
      { name: 'Recibir', permiso: 'recibir_traspasos' },
    ],
  },
  {
    name: 'Ventas / POS',
    permisos: [
      { name: 'Listado y POS', permiso: 'listar_ventas' },
      { name: 'Registrar Venta', permiso: 'registrar_ventas' },
      { name: 'Anular Venta', permiso: 'anular_ventas' },
    ],
  },
  {
    name: 'Reservas',
    permisos: [
      { name: 'Listado', permiso: 'listar_reservas' },
      { name: 'Registrar / Extender', permiso: 'registrar_reservas' },
      { name: 'Cancelar / Devolver Adelanto', permiso: 'cancelar_reservas' },
    ],
  },
  {
    name: 'Clientes',
    permisos: [
      { name: 'Listado', permiso: 'listar_clientes' },
      { name: 'Registrar', permiso: 'registrar_clientes' },
      { name: 'Editar', permiso: 'editar_clientes' },
      { name: 'Eliminar', permiso: 'eliminar_clientes' },
    ],
  },
  {
    name: 'Devoluciones',
    permisos: [
      { name: 'Listado', permiso: 'listar_devoluciones' },
      { name: 'Registrar Devolución', permiso: 'registrar_devoluciones' },
    ],
  },
  {
    name: 'Salidas Físicas',
    permisos: [
      { name: 'Listado', permiso: 'listar_salidas' },
      { name: 'Registrar', permiso: 'registrar_salidas' },
    ],
  },
  {
    name: 'Correcciones Definitivas (Gerencia)',
    permisos: [
      { name: 'Solicitar Corrección', permiso: 'solicitar_correcciones' },
      { name: 'Autorizar / Ejecutar (Exclusivo Gerencia)', permiso: 'aprobar_correcciones' },
    ],
  },
  {
    name: 'Costos y Adquisiciones',
    permisos: [
      { name: 'Ver Costos de Compra', permiso: 'ver_costos' },
    ],
  },
  {
    name: 'Garantías',
    permisos: [
      { name: 'Listado', permiso: 'listar_garantias' },
      { name: 'Gestionar', permiso: 'gestionar_garantias' },
    ],
  },
  {
    name: 'Reportes',
    permisos: [
      { name: 'Listado', permiso: 'reportes' },
    ],
  },
]