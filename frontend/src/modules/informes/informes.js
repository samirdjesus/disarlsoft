// Informes: configuración de cada familia y lógica pura (totales, orden, CSV), probada en tests/informes.test.js.
// Los datos los calcula el servidor; aquí solo se presentan.

import { CANALES_TRANSFERENCIA } from '../ventas/pagos.js'

// ── Columnas reutilizables ──
const col = (campo, texto, tipo = 'numero', extra = {}) => ({ campo, texto, tipo, ...extra })
const VENTAS = [
  col('total_unidades', 'Unidades'),
  col('unidades_devueltas', 'Devueltas'),
  col('total_valor', 'Vendido', 'moneda'),
  col('valor_devuelto', 'Devuelto', 'moneda'),
  col('valor_neto', 'Neto', 'moneda'),
]
const UTILIDAD = [
  col('total_documentos', 'Ventas'),
  col('ventas_con_iva', 'Ventas con IVA', 'moneda'),
  col('iva', 'IVA', 'moneda'),
  col('ventas_netas', 'Ventas sin IVA', 'moneda'),
  col('costo', 'Costo', 'moneda'),
  col('utilidad', 'Utilidad', 'moneda'),
  col('margen_porcentaje', 'Margen', 'porcentaje', { sinTotal: true }),
]
const COMPRAS = [
  col('total_facturas', 'Facturas', 'numero', { sinTotal: true }),
  col('total_unidades', 'Facturadas'),
  col('unidades_ingresadas', 'Ingresadas'),
  col('total_valor', 'Valor', 'moneda'),
]
const TRASLADOS = [
  col('total_traslados', 'Traslados', 'numero', { sinTotal: true }),
  col('total_unidades', 'Enviadas'),
  col('unidades_recibidas', 'Recibidas'),
  col('unidades_en_transito', 'En tránsito'),
  col('unidades_faltantes', 'Faltaron'),
]
const VALORIZADO = [
  col('productos', 'Productos'),
  col('unidades', 'Unidades'),
  col('valor', 'Valor a costo', 'moneda'),
  col('productos_negativos', 'Con existencias negativas'),
]
const MOVIMIENTOS = [col('movimientos', 'Movimientos'), col('unidades_entrada', 'Unidades que entraron'), col('unidades_salida', 'Unidades que salieron')]

const producto = [col('cod_producto', 'Código', 'texto'), col('nombre_producto', 'Producto', 'texto')]

const ESTADOS_TRANSFERENCIA = { validado: 'Validado', dudoso: 'Dudoso', pendiente: 'Pendiente', no_validado: 'No validado' }

// Cada familia: permiso, resumen (tarjetas) y vistas (pestañas). Una vista puede pedir otro permiso
// (utilidad), no usar fechas (valorizado: es de hoy), traer parámetros fijos o un filtro de texto.
export const INFORMES = {
  ventas: {
    titulo: 'Informes de ventas',
    descripcion: 'Ventas pagadas por fecha de venta. «Devuelto» es lo que los clientes devolvieron de esas ventas; «Neto», lo que queda.',
    modulo: 'informes.ventas',
    resumen: {
      ruta: 'reportes/ventas/general',
      tarjetas: [
        { campo: 'total_documentos', texto: 'Ventas', tipo: 'numero' },
        { campo: 'total_valor', texto: 'Vendido', tipo: 'moneda' },
        { campo: 'valor_devuelto', texto: 'Devuelto', tipo: 'moneda' },
        { campo: 'valor_neto', texto: 'Neto', tipo: 'moneda' },
        { campo: 'ticket_promedio', texto: 'Venta promedio', tipo: 'moneda' },
      ],
    },
    vistas: [
      { clave: 'proveedor', texto: 'Por proveedor', ruta: 'reportes/ventas/proveedor', columnas: [col('nombre_proveedor', 'Proveedor', 'texto'), ...VENTAS] },
      { clave: 'marca', texto: 'Por marca', ruta: 'reportes/ventas/marca', columnas: [col('nombre_marca', 'Marca', 'texto'), ...VENTAS] },
      { clave: 'linea', texto: 'Por línea', ruta: 'reportes/ventas/linea', columnas: [col('nombre_linea', 'Línea', 'texto'), ...VENTAS] },
      { clave: 'codigo', texto: 'Por código', ruta: 'reportes/ventas/codigo', columnas: [...producto, ...VENTAS] },
      { clave: 'vendedor', texto: 'Por vendedor', ruta: 'reportes/ventas/vendedor', columnas: [col('nombre', 'Vendedor', 'texto'), col('total_documentos', 'Ventas'), ...VENTAS] },
      {
        clave: 'vendedor-codigo', texto: 'Vendedor por código', ruta: 'reportes/ventas/vendedor-codigo',
        filtroTexto: { param: 'cod_producto', etiqueta: 'Código del producto (opcional)' },
        columnas: [col('vendedor', 'Vendedor', 'texto'), ...producto, ...VENTAS],
      },
      { clave: 'utilidad-proveedor', texto: 'Utilidad por proveedor', modulo: 'informes.utilidad', ruta: 'reportes/ventas/utilidad', params: { agrupar: 'proveedor' }, extraer: 'filas', columnas: [col('nombre_proveedor', 'Proveedor', 'texto'), ...UTILIDAD] },
      { clave: 'utilidad-producto', texto: 'Utilidad por producto', modulo: 'informes.utilidad', ruta: 'reportes/ventas/utilidad', params: { agrupar: 'producto' }, extraer: 'filas', columnas: [...producto, ...UTILIDAD] },
      { clave: 'utilidad-vendedor', texto: 'Utilidad por vendedor', modulo: 'informes.utilidad', ruta: 'reportes/ventas/utilidad', params: { agrupar: 'vendedor' }, extraer: 'filas', columnas: [col('vendedor', 'Vendedor', 'texto'), ...UTILIDAD] },
    ],
  },
  compras: {
    titulo: 'Informes de compras',
    descripcion: 'Facturas recibidas, por fecha de la factura. «Ingresadas» es lo que entró al inventario; la diferencia quedó como novedad.',
    modulo: 'informes.compras',
    resumen: {
      ruta: 'reportes/compras/general',
      tarjetas: [
        { campo: 'total_facturas', texto: 'Facturas', tipo: 'numero' },
        { campo: 'total_unidades', texto: 'Unidades facturadas', tipo: 'numero' },
        { campo: 'unidades_ingresadas', texto: 'Unidades ingresadas', tipo: 'numero' },
        { campo: 'total_valor', texto: 'Valor comprado', tipo: 'moneda' },
      ],
    },
    vistas: [
      { clave: 'proveedor', texto: 'Por proveedor', ruta: 'reportes/compras/proveedor', columnas: [col('nombre_proveedor', 'Proveedor', 'texto'), ...COMPRAS] },
      { clave: 'producto', texto: 'Por producto', ruta: 'reportes/compras/producto', columnas: [...producto, ...COMPRAS, col('precio_promedio', 'Precio promedio', 'moneda', { sinTotal: true })] },
      { clave: 'tipo', texto: 'Con orden / directa', ruta: 'reportes/compras/tipo', columnas: [col('tipo_compra', 'Tipo', 'texto', { valores: { con_orden: 'Con orden de compra', directa: 'Compra directa' } }), ...COMPRAS] },
    ],
  },
  devoluciones: {
    titulo: 'Informes de devoluciones',
    descripcion: 'Devoluciones de clientes y a proveedores, por fecha de la devolución.',
    modulo: 'informes.devoluciones',
    vistas: [
      {
        clave: 'cliente-tipo', texto: 'Clientes por compensación', ruta: 'reportes/devoluciones/cliente', params: { agrupar: 'tipo' },
        columnas: [
          col('tipo_compensacion', 'Compensación', 'texto', { valores: { dinero: 'Dinero', cambio: 'Cambio', combinado: 'Mixto' } }),
          col('total_devoluciones', 'Devoluciones'), col('total_unidades', 'Unidades'), col('total_valor', 'Valor devuelto', 'moneda'),
          col('total_cambio', 'Entregado en cambio', 'moneda'), col('total_dinero', 'Dinero entregado', 'moneda'), col('total_cobrado', 'Cobrado', 'moneda'),
        ],
      },
      {
        clave: 'cliente-producto', texto: 'Clientes por producto', ruta: 'reportes/devoluciones/cliente', params: { agrupar: 'producto' },
        columnas: [col('nombre_producto', 'Producto', 'texto'), col('total_devoluciones', 'Devoluciones', 'numero', { sinTotal: true }), col('total_unidades', 'Unidades'), col('unidades_danadas', 'Dañadas'), col('total_valor', 'Valor devuelto', 'moneda')],
      },
      {
        clave: 'proveedor-motivo', texto: 'A proveedores por motivo', ruta: 'reportes/devoluciones/proveedor', params: { agrupar: 'motivo' },
        columnas: [col('nombre_proveedor', 'Proveedor', 'texto'), col('motivo', 'Motivo', 'texto'), col('total_devoluciones', 'Devoluciones', 'numero', { sinTotal: true }), col('total_unidades', 'Unidades'), col('total_costo', 'Costo de referencia', 'moneda')],
      },
      {
        clave: 'proveedor-producto', texto: 'A proveedores por producto', ruta: 'reportes/devoluciones/proveedor', params: { agrupar: 'producto' },
        columnas: [col('nombre_proveedor', 'Proveedor', 'texto'), col('nombre_producto', 'Producto', 'texto'), col('total_devoluciones', 'Devoluciones', 'numero', { sinTotal: true }), col('total_unidades', 'Unidades'), col('total_costo', 'Costo de referencia', 'moneda')],
      },
    ],
  },
  traslados: {
    titulo: 'Informes de traslados',
    descripcion: 'Traslados despachados (en tránsito o recibidos), por fecha de despacho. El filtro de almacén incluye lo que sale y lo que llega.',
    modulo: 'informes.traslados',
    vistas: [
      { clave: 'ruta', texto: 'Por ruta', ruta: 'reportes/traslados', params: { agrupar: 'ruta' }, columnas: [col('origen', 'Origen', 'texto'), col('destino', 'Destino', 'texto'), ...TRASLADOS] },
      { clave: 'producto', texto: 'Por producto', ruta: 'reportes/traslados', params: { agrupar: 'producto' }, columnas: [...producto, ...TRASLADOS] },
    ],
  },
  transferencias: {
    titulo: 'Pagos por transferencia',
    descripcion: 'Pagos por transferencia por fecha en que se registraron (sin los cancelados). Validado: confirmado con la notificación del banco o por una persona; dudoso: requiere revisión; no validado: vencido o rechazado. Todos los canales (Addi, BOLD, Bancolombia, Nequi, Davivienda, Daviplata) pagan a la llave de Bancolombia y se validan con su notificación; si no llega, los valida una persona.',
    modulo: 'pagos.transferencias',
    resumen: {
      ruta: 'reportes/transferencias/resumen',
      tarjetas: [
        { campo: 'total_pagos', texto: 'Pagos', tipo: 'numero' },
        { campo: 'valor_total', texto: 'Total', tipo: 'moneda' },
        { campo: 'valor_validado', texto: 'Validado', tipo: 'moneda' },
        { campo: 'valor_dudoso', texto: 'Dudoso', tipo: 'moneda' },
        { campo: 'valor_no_validado', texto: 'No validado', tipo: 'moneda' },
      ],
    },
    vistas: [
      {
        clave: 'estado', texto: 'Por estado', ruta: 'reportes/transferencias/estado',
        columnas: [
          col('estado', 'Estado', 'texto', { valores: ESTADOS_TRANSFERENCIA }),
          col('pagos', 'Pagos'), col('valor', 'Valor', 'moneda'), col('automaticos', 'Validados solos'), col('manuales', 'Resueltos a mano'),
        ],
      },
      {
        clave: 'canal', texto: 'Por canal', ruta: 'reportes/transferencias/canal',
        columnas: [
          col('canal', 'Pagó por', 'texto', { valores: CANALES_TRANSFERENCIA }),
          col('pagos', 'Pagos'), col('valor', 'Valor', 'moneda'), col('valor_validado', 'Validado', 'moneda'),
          col('valor_por_revisar', 'Por revisar', 'moneda'), col('valor_no_validado', 'No validado', 'moneda'),
        ],
      },
      {
        clave: 'detalle', texto: 'Detalle', ruta: 'reportes/transferencias/detalle',
        columnas: [
          col('registrado', 'Registrado', 'texto'), col('doc_venta', 'Venta', 'texto'), col('cliente', 'Cliente', 'texto'),
          col('canal', 'Pagó por', 'texto', { valores: CANALES_TRANSFERENCIA }),
          col('valor', 'Valor', 'moneda'), col('estado', 'Estado', 'texto', { valores: ESTADOS_TRANSFERENCIA }),
          col('forma_validacion', 'Cómo', 'texto', { valores: { automatica: 'Notificación del banco', manual: 'A mano' } }),
          col('pagador', 'Quién transfirió', 'texto'), col('cajero', 'Cajero', 'texto'), col('validado_por', 'Revisó', 'texto'),
          col('motivo', 'Motivo', 'texto'), col('almacen', 'Almacén', 'texto'),
        ],
      },
    ],
  },
  inventario: {
    titulo: 'Informes de inventario',
    descripcion: 'Valor de las existencias de hoy a costo de referencia (sin IVA) y resumen de movimientos del periodo.',
    modulo: 'informes.inventario',
    vistas: [
      { clave: 'valor-proveedor', texto: 'Valor por proveedor', ruta: 'reportes/inventario/valorizado', params: { agrupar: 'proveedor' }, extraer: 'filas', sinFechas: true, columnas: [col('grupo', 'Proveedor', 'texto'), ...VALORIZADO] },
      { clave: 'valor-marca', texto: 'Valor por marca', ruta: 'reportes/inventario/valorizado', params: { agrupar: 'marca' }, extraer: 'filas', sinFechas: true, columnas: [col('grupo', 'Marca', 'texto'), ...VALORIZADO] },
      { clave: 'valor-linea', texto: 'Valor por línea', ruta: 'reportes/inventario/valorizado', params: { agrupar: 'linea' }, extraer: 'filas', sinFechas: true, columnas: [col('grupo', 'Línea', 'texto'), ...VALORIZADO] },
      {
        clave: 'valor-producto', texto: 'Valor por producto', ruta: 'reportes/inventario/valorizado', params: { agrupar: 'producto' }, extraer: 'filas', sinFechas: true,
        columnas: [col('grupo', 'Código', 'texto'), col('nombre_producto', 'Producto', 'texto'), col('costo_unitario', 'Costo unitario', 'moneda', { sinTotal: true }), ...VALORIZADO.filter((c) => c.campo !== 'productos')],
      },
      {
        clave: 'mov-tipo', texto: 'Movimientos por tipo', ruta: 'reportes/inventario/movimientos', params: { agrupar: 'tipo' },
        columnas: [col('grupo', 'Tipo', 'texto', { valores: {
          entrada: 'Entrada', salida: 'Salida', traslado_entrada: 'Traslado recibido', traslado_salida: 'Traslado enviado',
          ajuste_positivo: 'Ajuste (suma)', ajuste_negativo: 'Ajuste (resta)', embalaje_entrada: 'Embalaje (entra)', embalaje_salida: 'Embalaje (sale)',
        } }), ...MOVIMIENTOS],
      },
      {
        clave: 'mov-documento', texto: 'Movimientos por documento', ruta: 'reportes/inventario/movimientos', params: { agrupar: 'documento' },
        columnas: [col('grupo', 'Documento', 'texto', { valores: {
          V: 'Ventas', ANULACION: 'Anulaciones de venta', FAC: 'Compras', NOV: 'Novedades de compra', TRAS: 'Traslados', AJ: 'Ajustes', TOMA: 'Tomas físicas',
          EMB: 'Cambio de embalaje', DEVCLI: 'Devoluciones de cliente', DEVPROV: 'Devoluciones a proveedor',
        } }), ...MOVIMIENTOS],
      },
    ],
  },
}

// Ruta del menú → familia
export const FAMILIA_POR_RUTA = {
  '/informes/ventas': 'ventas',
  '/informes/compras': 'compras',
  '/informes/devoluciones': 'devoluciones',
  '/informes/traslados': 'traslados',
  '/informes/inventario': 'inventario',
  '/informes/transferencias': 'transferencias',
}

// ── Lógica pura ──

const redondear = (n) => Math.round((Number(n) || 0) * 100) / 100

// Del primer día del mes a hoy (en hora local)
export function rangoMesActual(hoy = new Date()) {
  const dos = (n) => String(n).padStart(2, '0')
  const base = `${hoy.getFullYear()}-${dos(hoy.getMonth() + 1)}`
  return { fecha_desde: `${base}-01`, fecha_hasta: `${base}-${dos(hoy.getDate())}` }
}

// Texto de una celda: traduce los códigos conocidos (con_orden → Con orden de compra)
export function textoCelda(columna, valor) {
  if (valor === null || valor === undefined || valor === '') return ''
  return columna.valores?.[valor] ?? String(valor)
}

// Suma de las columnas numéricas (no las marcadas sinTotal: precios, márgenes, conteos que se repiten)
export function totalesDe(columnas, filas) {
  const totales = {}
  for (const c of columnas) {
    if (c.tipo === 'texto' || c.sinTotal) continue
    totales[c.campo] = redondear((filas ?? []).reduce((s, f) => s + (Number(f[c.campo]) || 0), 0))
  }
  return totales
}

// Ordena por una columna (texto: alfabético sin importar tildes; números: de mayor a menor por defecto)
export function ordenar(filas, columna, ascendente) {
  if (!columna) return [...(filas ?? [])]
  const factor = ascendente ? 1 : -1
  return [...(filas ?? [])].sort((a, b) => {
    if (columna.tipo === 'texto') {
      return factor * textoCelda(columna, a[columna.campo]).localeCompare(textoCelda(columna, b[columna.campo]), 'es', { sensitivity: 'base' })
    }
    return factor * ((Number(a[columna.campo]) || 0) - (Number(b[columna.campo]) || 0))
  })
}

// Celda de CSV para Excel en español: decimales con coma, texto protegido contra fórmulas, comillas escapadas
function celdaCsv(columna, valor) {
  let texto
  if (columna.tipo === 'texto') {
    texto = textoCelda(columna, valor)
    if (texto && '=+-@\t\r'.includes(texto[0])) texto = `'${texto}`
  } else {
    texto = valor === null || valor === undefined || valor === '' ? '' : redondear(valor).toFixed(2).replace('.', ',')
  }
  return /[";\n\r]/.test(texto) ? `"${texto.replace(/"/g, '""')}"` : texto
}

// CSV completo (con BOM para que Excel lea las tildes), separado por punto y coma, con fila de totales
export function aCsv(columnas, filas, conTotales = true) {
  const lineas = [columnas.map((c) => celdaCsv({ tipo: 'texto' }, c.texto)).join(';')]
  for (const f of filas ?? []) lineas.push(columnas.map((c) => celdaCsv(c, f[c.campo])).join(';'))
  if (conTotales && filas?.length) {
    const t = totalesDe(columnas, filas)
    lineas.push(columnas.map((c, i) => (i === 0 ? 'Total' : c.campo in t ? celdaCsv(c, t[c.campo]) : '')).join(';'))
  }
  return '﻿' + lineas.join('\r\n') + '\r\n'
}

// Nombre del archivo: informe-ventas-por-proveedor-2026-12-01-a-2026-12-04.csv
export function nombreCsv(familia, vista, filtros) {
  const limpio = (t) => String(t).normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '')
  const fechas = vista.sinFechas ? 'hoy' : [filtros.fecha_desde, filtros.fecha_hasta].filter(Boolean).join('-a-') || 'todo'
  return `informe-${limpio(familia)}-${limpio(vista.texto)}-${fechas}.csv`
}
