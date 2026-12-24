// Menú lateral. Cada entrada aparece solo si el usuario tiene el permiso
// (modulo + accion) que el backend envía al iniciar sesión.
// Para activar una pantalla real, se registra su componente en router/index.js.
// icono: nombre en components/ui/iconos.js · rapido: aparece como acceso rápido en Inicio.
// La lógica de abajo es pura (probada en tests/menu.test.js).
export const MENU = [
  {
    grupo: 'Ventas',
    icono: 'ventas',
    items: [
      { nombre: 'Vender', ruta: '/ventas/vender', modulo: 'ventas', accion: 'crear', icono: 'vender', rapido: true },
      { nombre: 'Ventas realizadas', ruta: '/ventas', modulo: 'ventas', icono: 'recibo', rapido: true },
      { nombre: 'Pagos por transferencia', ruta: '/ventas/transferencias', modulo: 'pagos.transferencias', icono: 'transferencia', rapido: true },
    ],
  },
  {
    grupo: 'Compras',
    icono: 'compras',
    items: [
      { nombre: 'Órdenes de compra', ruta: '/compras/ordenes', modulo: 'compras.ordenes', icono: 'orden' },
      { nombre: 'Facturas', ruta: '/compras/facturas', modulo: 'compras.facturas', icono: 'factura' },
      { nombre: 'Recibir compra', ruta: '/compras/recibir', modulo: 'compras.comparacion', icono: 'recibir', rapido: true },
      { nombre: 'Novedades', ruta: '/compras/novedades', modulo: 'compras.novedades', icono: 'alerta' },
    ],
  },
  {
    grupo: 'Inventario',
    icono: 'caja',
    items: [
      { nombre: 'Existencias', ruta: '/inventario', modulo: 'inventario.consulta', icono: 'caja', rapido: true },
      { nombre: 'Movimientos', ruta: '/inventario/movimientos', modulo: 'inventario.movimientos', icono: 'movimientos' },
      { nombre: 'Tomas de inventario', ruta: '/inventario/tomas', modulo: 'inventario.tomas', icono: 'escaner' },
      { nombre: 'Ajustes', ruta: '/inventario/ajustes', modulo: 'inventario.ajustes', icono: 'ajustes' },
      { nombre: 'Cambio de embalaje', ruta: '/inventario/embalajes', modulo: 'embalajes', icono: 'embalaje' },
      { nombre: 'Traslados', ruta: '/inventario/traslados', modulo: 'traslados', icono: 'traslado', rapido: true },
    ],
  },
  {
    grupo: 'Devoluciones',
    icono: 'devoluciones',
    items: [
      { nombre: 'A proveedores', ruta: '/devoluciones/proveedores', modulo: 'devoluciones.proveedor', icono: 'devolucionProveedor' },
      { nombre: 'De clientes', ruta: '/devoluciones/clientes', modulo: 'devoluciones.cliente', icono: 'devolucionCliente', rapido: true },
    ],
  },
  {
    grupo: 'Informes',
    icono: 'informes',
    items: [
      { nombre: 'Ventas', ruta: '/informes/ventas', modulo: 'informes.ventas', icono: 'tendencia', rapido: true },
      { nombre: 'Compras', ruta: '/informes/compras', modulo: 'informes.compras', icono: 'barras' },
      { nombre: 'Transferencias', ruta: '/informes/transferencias', modulo: 'pagos.transferencias', icono: 'transferencia' },
      { nombre: 'Devoluciones', ruta: '/informes/devoluciones', modulo: 'informes.devoluciones', icono: 'devoluciones' },
      { nombre: 'Traslados', ruta: '/informes/traslados', modulo: 'informes.traslados', icono: 'traslado' },
      { nombre: 'Inventario', ruta: '/informes/inventario', modulo: 'informes.inventario', icono: 'caja' },
    ],
  },
  {
    grupo: 'Administración',
    icono: 'administracion',
    items: [
      { nombre: 'Productos', ruta: '/admin/productos', modulo: 'productos', icono: 'etiqueta', rapido: true },
      { nombre: 'Marcas', ruta: '/admin/marcas', modulo: 'marcas', icono: 'marca' },
      { nombre: 'Líneas', ruta: '/admin/lineas', modulo: 'lineas', icono: 'capas' },
      { nombre: 'Proveedores', ruta: '/admin/proveedores', modulo: 'proveedores', icono: 'fabrica' },
      { nombre: 'Clientes', ruta: '/admin/clientes', modulo: 'clientes', icono: 'clientes' },
      { nombre: 'Almacenes', ruta: '/admin/almacenes', modulo: 'almacenes', icono: 'almacen' },
      { nombre: 'Usuarios', ruta: '/admin/usuarios', modulo: 'usuarios', icono: 'usuario' },
      { nombre: 'Roles y permisos', ruta: '/admin/roles', modulo: 'usuarios', icono: 'escudo' },
    ],
  },
]

/** Grupos con solo las entradas que el usuario puede abrir (y sin grupos vacíos). */
export function menuVisible(menu, can) {
  return menu
    .map((grupo) => ({ ...grupo, items: grupo.items.filter((item) => can(item.modulo, item.accion ?? 'ver')) }))
    .filter((grupo) => grupo.items.length > 0)
}

/** Grupo de la pantalla abierta (o null en Inicio y pantallas fuera del menú). */
export function grupoDeRuta(grupos, ruta) {
  return grupos.find((g) => g.items.some((item) => item.ruta === ruta))?.grupo ?? null
}

/**
 * Grupos abiertos al entrar. Si la persona ya eligió, se respeta lo guardado (solo grupos que aún ve);
 * si no, con pocos grupos se abren todos y con muchos solo el de la pantalla actual.
 * El grupo de la pantalla actual siempre se abre.
 */
export function abiertosIniciales(grupos, guardados, activo) {
  const nombres = grupos.map((g) => g.grupo)
  let abiertos = Array.isArray(guardados) ? guardados.filter((n) => nombres.includes(n)) : nombres.length <= 2 ? [...nombres] : []
  if (activo && !abiertos.includes(activo)) abiertos = [...abiertos, activo]
  return abiertos
}

/** Accesos rápidos de Inicio: las entradas marcadas que el usuario puede abrir, con su grupo. */
export function accesosRapidos(menu, can) {
  return menuVisible(menu, can).flatMap((g) => g.items.filter((item) => item.rapido).map((item) => ({ ...item, grupo: g.grupo })))
}
