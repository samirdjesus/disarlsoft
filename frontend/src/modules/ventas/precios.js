// Copia en JavaScript de backend/app/Services/CalculadoraPrecio.php.
// Sirve para mostrar el total mientras se arma la venta. El servidor vuelve a calcular todo
// al cobrar y su resultado es el que vale. Ambas copias se comprueban con los mismos casos
// (backend/tests/fixtures/precios.json): si cambias una fórmula, cambia la otra.
//
// Reglas:
//  - El precio de venta incluye el IVA: costo sin IVA × (1 + utilidad).
//  - El descuento en valor del producto y los de valor en pesos no incluyen IVA.
//  - Los descuentos en porcentaje multiplican por (1 − %).
//  - Con descuento en la línea, el total de la línea se redondea a la centena; el del carrito, al peso.
//  - La utilidad se calcula sobre la venta sin IVA.

// Porcentajes que ofrece la pantalla; el servidor no acepta otros
export const DESCUENTOS_LINEA = [3, 5, 8, 10, 12, 15, 20, 25, 30]
export const DESCUENTOS_CARRITO = [3, 5, 8, 10, 12, 15, 20]

const redondear = (valor, decimales = 0) => {
  const f = 10 ** decimales
  return Math.round((valor + Number.EPSILON) * f) / f
}
const num = (valor, porDefecto = 0) => (valor === null || valor === undefined || valor === '' ? porDefecto : Number(valor))

export function costoNeto(producto) {
  const docena = Math.max(1, num(producto.docena, 12)) // admite decimales (bonificaciones)
  const base = num(producto.precio_lista) * (12 / docena) * (1 - num(producto.descuentopf))
  return Math.max(0, base - num(producto.valor_descuento))
}

// La pantalla de ventas recibe el precio ya calculado por el servidor (precio_unitario) y no
// conoce los costos; los demás usos parten de los datos del producto.
export function precioUnitario(producto) {
  if (producto.precio_unitario !== undefined && producto.precio_unitario !== null) {
    return Number(producto.precio_unitario)
  }
  return costoNeto(producto) * (1 + num(producto.utilidad))
}

export function linea(producto, cantidad, descuentoPct = 0, descuentoValor = 0) {
  const precio = precioUnitario(producto)
  const subtotal = precio * cantidad

  const trasPorcentaje = subtotal * (1 - descuentoPct / 100)
  const valorAplicado = Math.min(Math.max(0, descuentoValor), trasPorcentaje)
  let total = trasPorcentaje - valorAplicado

  if (descuentoPct > 0 || valorAplicado > 0) {
    total = Math.max(0, Math.round(total / 100) * 100)
  }

  return {
    precio_unitario: precio,
    subtotal,
    descuento_pct_valor: subtotal - trasPorcentaje,
    descuento_valor: valorAplicado,
    total,
  }
}

export function carrito(totalesLinea, descuentoPct = 0, descuentoValor = 0) {
  const subtotal = totalesLinea.reduce((suma, t) => suma + t, 0)

  let crudo = descuentoPct > 0 ? subtotal * (1 - descuentoPct / 100) : subtotal
  crudo -= Math.max(0, descuentoValor)
  const total = Math.max(0, Math.round(crudo))

  // El descuento se reparte entre las líneas; la última absorbe la diferencia de redondeo
  const descuentoTotal = subtotal - total
  let acumulado = 0
  const reparto = totalesLinea.map((t, i) => {
    const parte =
      i === totalesLinea.length - 1
        ? redondear(descuentoTotal - acumulado, 2)
        : subtotal > 0
          ? redondear(descuentoTotal * (t / subtotal), 2)
          : 0
    acumulado += parte
    return parte
  })

  return { subtotal, total, descuento_total: descuentoTotal, reparto }
}

export function bajoMinimo(producto, totalFinalLinea, cantidad) {
  const minimo = num(producto.val_min)
  return minimo > 0 && cantidad > 0 && redondear(totalFinalLinea / cantidad, 2) < minimo
}

export function desglose(producto, totalFinalLinea, cantidad) {
  const neto = totalFinalLinea / (1 + num(producto.impuesto))
  return {
    iva: redondear(totalFinalLinea - neto, 2),
    venta_neta: redondear(neto, 2),
    utilidad: redondear(neto - costoNeto(producto) * cantidad, 2),
  }
}

// items: [{ producto, cantidad, descuento_pct?, descuento_valor? }]
export function venta(items, descuentoPctCarrito = 0, descuentoValorCarrito = 0) {
  const lineas = items.map((item) =>
    linea(item.producto, Number(item.cantidad), num(item.descuento_pct), num(item.descuento_valor)),
  )
  const totalCarrito = carrito(lineas.map((l) => l.total), descuentoPctCarrito, descuentoValorCarrito)

  const detalle = lineas.map((l, i) => {
    const { producto } = items[i]
    const cantidad = Number(items[i].cantidad)
    const descuentoCarrito = totalCarrito.reparto[i]
    const totalFinal = redondear(l.total - descuentoCarrito, 2)

    return {
      ...l,
      costo_neto_unitario: costoNeto(producto),
      descuento_carrito: descuentoCarrito,
      total_final: totalFinal,
      bajo_minimo: bajoMinimo(producto, totalFinal, cantidad),
      ...desglose(producto, totalFinal, cantidad),
    }
  })

  return {
    lineas: detalle,
    subtotal: redondear(totalCarrito.subtotal, 2),
    descuento_carrito: redondear(totalCarrito.descuento_total, 2),
    total: totalCarrito.total,
  }
}