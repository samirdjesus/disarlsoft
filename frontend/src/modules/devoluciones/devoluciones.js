// Lógica pura de Devoluciones (sin Vue ni red), probada en tests/devoluciones.test.js.
// Los valores en dinero los calcula el servidor; aquí solo se arma lo que se envía y se describe.

export const TIPOS_COMPENSACION = {
  dinero: { texto: 'Dinero', tono: 'honey' },
  cambio: { texto: 'Cambio', tono: 'jade' },
  combinado: { texto: 'Mixto', tono: 'plum' },
}

const redondear = (n) => Math.round((Number(n) || 0) * 100) / 100
const vacio = (v) => v === '' || v === null || v === undefined

// Devolución de cliente: lo que se envía (sin precios ni valores). Devuelve { datos } o { error }.
// Como en ventas, las cantidades son enteras (lo devuelto y lo que se entrega a cambio).
// lineas: [{ id_venta_detalle, nombre_producto, disponible, devolver, reingresa }]
// cambios: [{ id_producto, nombre_producto, cantidad }]
export function payloadDevolucionCliente(idVenta, lineas, cambios, observaciones = '') {
  const devueltos = []
  for (const l of lineas ?? []) {
    if (vacio(l.devolver) || Number(l.devolver) === 0) continue
    const cantidad = Number(l.devolver)
    if (!Number.isFinite(cantidad) || cantidad < 0) return { error: `La cantidad de «${l.nombre_producto}» no es válida.` }
    if (!Number.isInteger(cantidad)) return { error: `La cantidad de «${l.nombre_producto}» va sin decimales.` }
    if (cantidad > Number(l.disponible)) return { error: `De «${l.nombre_producto}» solo se pueden devolver ${Number(l.disponible)}.` }
    devueltos.push({ id_venta_detalle: l.id_venta_detalle, cantidad: redondear(cantidad), reingresa: l.reingresa !== false })
  }
  if (!devueltos.length) return { error: 'Escribe cuánto devuelve el cliente de al menos un producto.' }

  const enviados = []
  for (const c of cambios ?? []) {
    const cantidad = Number(c.cantidad)
    if (vacio(c.cantidad) || !Number.isFinite(cantidad) || cantidad <= 0) return { error: `Escribe la cantidad de «${c.nombre_producto}» que se entrega.` }
    if (!Number.isInteger(cantidad)) return { error: `La cantidad de «${c.nombre_producto}» va sin decimales.` }
    enviados.push({ id_producto: c.id_producto, cantidad: redondear(cantidad) })
  }

  return { datos: { id_venta: idVenta, devueltos, cambios: enviados, observaciones: String(observaciones ?? '').trim() || null } }
}

// Qué se le dice al cajero según lo que calculó el servidor
export function resultadoCompensacion(calculo) {
  if (!calculo) return null
  const dinero = Number(calculo.valor_dinero_entregado) || 0
  const cobro = Number(calculo.valor_cobrado) || 0
  if (cobro > 0) return { accion: 'cobrar', valor: cobro, texto: 'El cliente paga la diferencia' }
  if (dinero > 0) return { accion: 'entregar', valor: dinero, texto: 'Entregar al cliente' }
  return { accion: 'nada', valor: 0, texto: 'Cambio exacto: no hay dinero de por medio' }
}

// Devolución a proveedor: lo que se envía. Devuelve { detalles } o { error }.
export function detallesDevolucionProveedor(renglones) {
  const detalles = []
  for (const r of renglones ?? []) {
    const cantidad = Number(r.cantidad)
    if (vacio(r.cantidad) || !Number.isFinite(cantidad) || cantidad <= 0) return { error: `Escribe una cantidad mayor que cero para «${r.nombre_producto}».` }
    if (cantidad > Number(r.stock_actual)) return { error: `De «${r.nombre_producto}» solo hay ${Number(r.stock_actual)} en el almacén.` }
    if (!r.id_motivo) return { error: `Elige el motivo de «${r.nombre_producto}».` }
    detalles.push({ id_producto: r.id_producto, cantidad: redondear(cantidad), id_motivo: Number(r.id_motivo) })
  }
  if (!detalles.length) return { error: 'Agrega al menos un producto.' }
  return { detalles }
}
