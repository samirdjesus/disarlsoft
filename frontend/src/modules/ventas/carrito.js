// Estado de UNA venta en curso (una pestaña de la pantalla de ventas) y operaciones sobre ella.
//
// Todas las funciones son puras: reciben una venta y devuelven una venta nueva, sin tocar la
// original. Así el guardado automático puede guardar una "foto" exacta mientras el cajero sigue
// escribiendo, y deshacer o comparar cambios es sencillo.
//
// El navegador nunca envía precios ni totales: solo producto, cantidad y descuentos. El servidor
// lee el precio de la base de datos y calcula todo (ver aPayload).

import { venta as calcularVenta } from './precios.js'

let secuencia = 0
const nuevaClave = () => globalThis.crypto?.randomUUID?.() ?? `v-${Date.now().toString(36)}-${secuencia++}`

const numero = (valor, porDefecto = 0) => {
  const n = Number(valor)
  return Number.isFinite(n) ? n : porDefecto
}

// ─── Crear ───────────────────────────────────────────────────────

export function nuevaVenta({ idAlmacen, idVendedor = null } = {}) {
  return {
    clave: nuevaClave(), // identifica la pestaña en el navegador; id_venta solo existe tras guardar
    id_venta: null,
    id_almacen: idAlmacen,
    id_vendedor: idVendedor,
    cliente: null, // { id_cliente, nombre_cliente, ... } o null = consumidor final
    descuento_porcentaje: 0,
    descuento_valor: 0,
    items: [], // { producto, cantidad, descuento_pct, descuento_valor }
  }
}

export const estaVacia = (v) => v.items.length === 0

// ─── Cambios ─────────────────────────────────────────────────────

// En ventas las cantidades son enteras: con decimales no se agrega ni se cambia nada.
// Si el producto ya está en la venta se suma la cantidad (no se duplica la línea)
export function agregarProducto(v, producto, cantidad = 1) {
  const c = numero(cantidad)
  if (!producto || c <= 0 || !Number.isInteger(c)) return v

  const existe = v.items.some((i) => i.producto.id_producto === producto.id_producto)
  const items = existe
    ? v.items.map((i) => (i.producto.id_producto === producto.id_producto ? { ...i, cantidad: i.cantidad + c } : i))
    : [...v.items, { producto, cantidad: c, descuento_pct: 0, descuento_valor: 0 }]

  return { ...v, items }
}

// Cantidad 0 (o menos) quita la línea
export function cambiarCantidad(v, idProducto, cantidad) {
  const c = numero(cantidad, NaN)
  if (Number.isNaN(c) || !Number.isInteger(c)) return v
  if (c <= 0) return quitarProducto(v, idProducto)

  return { ...v, items: v.items.map((i) => (i.producto.id_producto === idProducto ? { ...i, cantidad: c } : i)) }
}

export function quitarProducto(v, idProducto) {
  return { ...v, items: v.items.filter((i) => i.producto.id_producto !== idProducto) }
}

export function ponerDescuentoLinea(v, idProducto, pct = 0, valor = 0) {
  return {
    ...v,
    items: v.items.map((i) =>
      i.producto.id_producto === idProducto
        ? { ...i, descuento_pct: numero(pct), descuento_valor: Math.max(0, numero(valor)) }
        : i,
    ),
  }
}

export const ponerDescuentoCarrito = (v, pct = 0, valor = 0) => ({
  ...v,
  descuento_porcentaje: numero(pct),
  descuento_valor: Math.max(0, numero(valor)),
})

export const elegirVendedor = (v, idVendedor) => ({ ...v, id_vendedor: idVendedor ?? null })
export const elegirCliente = (v, cliente) => ({ ...v, cliente: cliente ?? null })

// ─── Totales (solo para mostrar; el servidor vuelve a calcular) ──

export function totales(v) {
  return calcularVenta(
    v.items.map((i) => ({
      producto: i.producto,
      cantidad: i.cantidad,
      descuento_pct: i.descuento_pct,
      descuento_valor: i.descuento_valor,
    })),
    v.descuento_porcentaje,
    v.descuento_valor,
  )
}

// ─── Hacia y desde el servidor ───────────────────────────────────

// Exactamente lo que acepta POST ventas/borrador y ventas/cobrar. Ni precios ni totales.
export function aPayload(v) {
  return {
    id_venta: v.id_venta,
    id_almacen: v.id_almacen,
    id_vendedor: v.id_vendedor,
    id_cliente: v.cliente?.id_cliente ?? null,
    descuento_porcentaje: v.descuento_porcentaje,
    descuento_valor: v.descuento_valor,
    detalles: v.items.map((i) => ({
      id_producto: i.producto.id_producto,
      cantidad: i.cantidad,
      descuento_porcentaje: i.descuento_pct,
      descuento_valor: i.descuento_valor,
    })),
  }
}

// Reconstruye una venta desde un borrador guardado (GET ventas/borradores).
// `productos` viene de GET ventas/productos?ids=...&id_almacen=...: así los precios son los
// vigentes hoy y no los de cuando se guardó. Los productos que ya no se pueden vender
// (desactivados o eliminados) se devuelven en `perdidos` para avisar al cajero.
export function desdeBorrador(borrador, productos) {
  const porId = new Map(productos.map((p) => [p.id_producto, p]))
  const items = []
  const perdidos = []

  for (const d of borrador.detalles ?? []) {
    const producto = porId.get(d.id_producto)
    if (!producto) {
      perdidos.push({ id_producto: d.id_producto, nombre_producto: d.nombre_producto ?? null })
      continue
    }
    items.push({
      producto,
      cantidad: numero(d.cantidad),
      descuento_pct: numero(d.descuento_porcentaje),
      descuento_valor: numero(d.descuento_valor),
    })
  }

  return {
    venta: {
      clave: nuevaClave(),
      id_venta: borrador.id_venta,
      id_almacen: borrador.id_almacen,
      id_vendedor: borrador.id_vendedor ?? null,
      cliente: borrador.cliente ?? null,
      descuento_porcentaje: numero(borrador.descuento_porcentaje),
      descuento_valor: numero(borrador.descuento_valor),
      items,
    },
    perdidos,
  }
}