// Lógica pura del módulo de Compras (sin Vue ni red), probada en tests/compras.test.js.
// Los totales que se guardan los calcula el servidor; aquí solo se calculan para mostrarlos.

export const ESTADOS_ORDEN = {
  abierta: { texto: 'Abierta', tono: 'honey' },
  cerrada: { texto: 'Cerrada', tono: 'jade' },
  anulada: { texto: 'Anulada', tono: 'mist' },
}

export const ESTADOS_FACTURA = {
  registrada: { texto: 'Por recibir', tono: 'honey' },
  comparada: { texto: 'Comparada', tono: 'honey' },
  procesada: { texto: 'Recibida', tono: 'jade' },
  anulada: { texto: 'Anulada', tono: 'mist' },
}

export const ESTADOS_NOVEDAD = {
  pendiente: { texto: 'Pendiente', tono: 'honey' },
  ingresada: { texto: 'Ingresada', tono: 'jade' },
  descartada: { texto: 'Descartada', tono: 'mist' },
}

export const TIPOS_NOVEDAD = {
  sobrante: { texto: 'Sobrante', ayuda: 'Facturado de más o no pedido', tono: 'honey' },
  faltante: { texto: 'Faltante', ayuda: 'Pedido y no facturado', tono: 'crimson' },
}

// Qué significa "ingresar" o "descartar" según el tipo de novedad
export function accionesNovedad(tipo) {
  return tipo === 'faltante'
    ? { ingresar: 'Llegó: sumar al inventario', descartar: 'No llegará: cerrar' }
    : { ingresar: 'Aceptar: sumar al inventario', descartar: 'No se recibe: descartar' }
}

const redondear = (n) => Math.round((Number(n) || 0) * 100) / 100

export function totalLinea(precio, cantidad) {
  return redondear((Number(precio) || 0) * (Number(cantidad) || 0))
}

// Renglones de la orden que se van a pedir (cantidad mayor que cero) y sus totales
export function resumenOrden(filas) {
  const pedidas = (filas ?? []).filter((f) => Number(f.cantidad) > 0)
  return {
    productos: pedidas.length,
    unidades: redondear(pedidas.reduce((s, f) => s + Number(f.cantidad), 0)),
    total: redondear(pedidas.reduce((s, f) => s + totalLinea(f.precio, f.cantidad), 0)),
  }
}

// Lo que se envía al servidor al guardar la orden. Devuelve { lineas } o { error }.
export function lineasOrden(filas) {
  const lineas = []
  for (const f of filas ?? []) {
    const cantidad = f.cantidad === '' || f.cantidad === null || f.cantidad === undefined ? 0 : Number(f.cantidad)
    if (!Number.isFinite(cantidad) || cantidad < 0) return { error: `La cantidad de «${f.nombre_producto}» no es válida.` }
    if (cantidad === 0) continue
    const precio = Number(f.precio)
    if (f.precio === '' || !Number.isFinite(precio) || precio < 0) return { error: `Escribe el precio de «${f.nombre_producto}».` }
    lineas.push({ id_producto: f.id_producto, cantidad_pedida: redondear(cantidad), precio_cotizado: redondear(precio) })
  }
  if (!lineas.length) return { error: 'Escribe la cantidad de al menos un producto.' }
  return { lineas }
}

// Situación de un renglón del comparativo factura/orden, para su etiqueta
export function situacionRenglon(f, directa) {
  if (directa) return { tono: 'jade', texto: 'Entra completo' }
  const pedida = Number(f.pedida) || 0
  const facturada = Number(f.facturada) || 0
  if (pedida === 0) return { tono: 'honey', texto: 'No estaba en la orden' }
  if (facturada === 0) return { tono: 'crimson', texto: 'No llegó' }
  if (Number(f.sobrante) > 0) return { tono: 'honey', texto: `Sobran ${redondear(f.sobrante)}` }
  if (Number(f.faltante) > 0) return { tono: 'crimson', texto: `Faltan ${redondear(f.faltante)}` }
  return { tono: 'jade', texto: 'Coincide' }
}
