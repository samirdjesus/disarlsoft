// Lógica pura del módulo de Traslados (sin Vue ni red), probada en tests/traslados.test.js.

export const ESTADOS_TRASLADO = {
  borrador: { texto: 'Sin despachar', tono: 'mist' },
  en_transito: { texto: 'En tránsito', tono: 'honey' },
  recibido: { texto: 'Recibido', tono: 'jade' },
  anulado: { texto: 'Anulado', tono: 'mist' },
}

const redondear = (n) => Math.round((Number(n) || 0) * 100) / 100

// Agrega un producto al traslado; si ya está, suma la cantidad en el mismo renglón.
// Devuelve una lista nueva (no cambia la recibida).
export function agregarRenglon(renglones, producto, cantidad = 1) {
  const lista = [...(renglones ?? [])]
  const i = lista.findIndex((r) => r.id_producto === producto.id_producto)
  if (i >= 0) {
    lista[i] = { ...lista[i], cantidad: redondear(Number(lista[i].cantidad || 0) + Number(cantidad)), stock_actual: producto.stock_actual ?? lista[i].stock_actual }
    // El que se acaba de tocar sube al principio, para verlo al escanear
    lista.unshift(lista.splice(i, 1)[0])
  } else {
    lista.unshift({
      id_producto: producto.id_producto,
      cod_producto: producto.cod_producto,
      nombre_producto: producto.nombre_producto,
      tam_producto: producto.tam_producto ?? null,
      stock_actual: Number(producto.stock_actual) || 0,
      cantidad: redondear(cantidad),
    })
  }
  return lista
}

// Lo que se envía al despachar. Devuelve { detalles } o { error }.
export function detallesTraslado(renglones) {
  const detalles = []
  for (const r of renglones ?? []) {
    const cantidad = Number(r.cantidad)
    if (r.cantidad === '' || !Number.isFinite(cantidad) || cantidad <= 0) return { error: `Escribe una cantidad mayor que cero para «${r.nombre_producto}».` }
    if (cantidad > Number(r.stock_actual)) return { error: `De «${r.nombre_producto}» solo hay ${Number(r.stock_actual)} en el almacén de origen.` }
    detalles.push({ id_producto: r.id_producto, cantidad: redondear(cantidad) })
  }
  if (!detalles.length) return { error: 'Agrega al menos un producto.' }
  return { detalles }
}

// Comparación de lo enviado con lo que se escribe al recibir (vacío = llegó completo)
export function resumenRecepcion(detalles, recibidos) {
  let conDiferencia = 0
  let faltantes = 0
  let invalido = null
  for (const d of detalles ?? []) {
    const valor = recibidos?.[d.id_producto]
    const enviada = Number(d.cantidad)
    const recibida = valor === undefined || valor === null || valor === '' ? enviada : Number(valor)
    if (!Number.isFinite(recibida) || recibida < 0) invalido ??= `La cantidad recibida de «${d.nombre_producto}» no es válida.`
    else if (recibida > enviada) invalido ??= `De «${d.nombre_producto}» no se puede recibir más de lo enviado (${enviada}).`
    else if (recibida < enviada) {
      conDiferencia++
      faltantes = redondear(faltantes + enviada - recibida)
    }
  }
  return { conDiferencia, faltantes, error: invalido }
}

// Lo que se guarda como borrador en el servidor en cada cambio (el traslado que se está armando)
export function aPayloadTraslado(t, idTraslado) {
  return {
    id_traslado: idTraslado ?? null,
    id_almacen_origen: t.id_almacen_origen,
    id_almacen_destino: t.id_almacen_destino || null,
    observaciones: t.observaciones?.trim() || null,
    detalles: (t.renglones ?? []).map((r) => ({
      id_producto: r.id_producto,
      cantidad: r.cantidad === '' || r.cantidad === null || !Number.isFinite(Number(r.cantidad)) ? null : redondear(r.cantidad),
    })),
  }
}

// Sin productos no hay nada que guardar (y si ya había borrador en el servidor, se elimina)
export const trasladoVacio = (t) => !t?.renglones?.length

// Renglones de un borrador que llega del servidor, para la pantalla
export function renglonesDeBorrador(detalles) {
  return (detalles ?? []).map((d) => ({
    id_producto: d.id_producto,
    cod_producto: d.producto?.cod_producto ?? '',
    nombre_producto: d.nombre_producto,
    tam_producto: d.producto?.tam_producto ?? null,
    stock_actual: Number(d.stock_actual) || 0,
    cantidad: Number(d.cantidad) || '',
  }))
}
