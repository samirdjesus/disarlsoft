// Menú lateral. Cada entrada aparece solo si el usuario tiene el permiso
// (modulo + accion) que el backend envía al iniciar sesión.
// Para activar una pantalla real, se registra su componente en router/index.js.
export const MENU = [
  {
    grupo: 'Ventas',
    items: [
      { nombre: 'Vender', ruta: '/ventas/vender', modulo: 'ventas', accion: 'crear' },
      { nombre: 'Ventas realizadas', ruta: '/ventas', modulo: 'ventas' },
      { nombre: 'Pagos por transferencia', ruta: '/ventas/transferencias', modulo: 'pagos.transferencias' },
    ],
  },
  {
    grupo: 'Compras',
    items: [
      { nombre: 'Órdenes de compra', ruta: '/compras/ordenes', modulo: 'compras.ordenes' },
      { nombre: 'Facturas', ruta: '/compras/facturas', modulo: 'compras.facturas' },
      { nombre: 'Recibir compra', ruta: '/compras/recibir', modulo: 'compras.comparacion' },
      { nombre: 'Novedades', ruta: '/compras/novedades', modulo: 'compras.novedades' },
    ],
  },
  {
    grupo: 'Inventario',
    items: [
      { nombre: 'Existencias', ruta: '/inventario', modulo: 'inventario.consulta' },
      { nombre: 'Movimientos', ruta: '/inventario/movimientos', modulo: 'inventario.movimientos' },
      { nombre: 'Tomas de inventario', ruta: '/inventario/tomas', modulo: 'inventario.tomas' },
      { nombre: 'Ajustes', ruta: '/inventario/ajustes', modulo: 'inventario.ajustes' },
      { nombre: 'Cambio de embalaje', ruta: '/inventario/embalajes', modulo: 'embalajes' },
      { nombre: 'Traslados', ruta: '/inventario/traslados', modulo: 'traslados' },
    ],
  },
  {
    grupo: 'Devoluciones',
    items: [
      { nombre: 'A proveedores', ruta: '/devoluciones/proveedores', modulo: 'devoluciones.proveedor' },
      { nombre: 'De clientes', ruta: '/devoluciones/clientes', modulo: 'devoluciones.cliente' },
    ],
  },
  {
    grupo: 'Informes',
    items: [
      { nombre: 'Ventas', ruta: '/informes/ventas', modulo: 'informes.ventas' },
      { nombre: 'Compras', ruta: '/informes/compras', modulo: 'informes.compras' },
      { nombre: 'Transferencias', ruta: '/informes/transferencias', modulo: 'pagos.transferencias' },
      { nombre: 'Devoluciones', ruta: '/informes/devoluciones', modulo: 'informes.devoluciones' },
      { nombre: 'Traslados', ruta: '/informes/traslados', modulo: 'informes.traslados' },
      { nombre: 'Inventario', ruta: '/informes/inventario', modulo: 'informes.inventario' },
    ],
  },
  {
    grupo: 'Administración',
    items: [
      { nombre: 'Productos', ruta: '/admin/productos', modulo: 'productos' },
      { nombre: 'Marcas', ruta: '/admin/marcas', modulo: 'marcas' },
      { nombre: 'Líneas', ruta: '/admin/lineas', modulo: 'lineas' },
      { nombre: 'Proveedores', ruta: '/admin/proveedores', modulo: 'proveedores' },
      { nombre: 'Clientes', ruta: '/admin/clientes', modulo: 'clientes' },
      { nombre: 'Almacenes', ruta: '/admin/almacenes', modulo: 'almacenes' },
      { nombre: 'Usuarios', ruta: '/admin/usuarios', modulo: 'usuarios' },
      { nombre: 'Roles y permisos', ruta: '/admin/roles', modulo: 'usuarios' },
    ],
  },
]