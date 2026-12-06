import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import assert from 'node:assert/strict'
import { precioUnitario, venta } from '../src/modules/ventas/precios.js'

// Los mismos casos que usa el backend (CalculadoraPrecioTest). Se ejecuta con: npm run test:precios
const casos = JSON.parse(readFileSync(new URL('../../backend/tests/fixtures/precios.json', import.meta.url), 'utf-8'))

const casiIgual = (obtenido, esperado, mensaje) =>
  assert.ok(Math.abs(obtenido - esperado) <= 0.01, `${mensaje}: esperado ${esperado}, obtenido ${obtenido}`)

for (const caso of casos) {
  test(caso.nombre, () => {
    const r = venta(caso.items, caso.carrito.pct, caso.carrito.valor)

    casiIgual(r.total, caso.esperado.total, 'total del carrito')

    caso.esperado.lineas.forEach((esperada, i) => {
      casiIgual(r.lineas[i].total_final, esperada.total_final, `total de la línea ${i}`)
      casiIgual(r.lineas[i].iva, esperada.iva, `IVA de la línea ${i}`)
      casiIgual(r.lineas[i].utilidad, esperada.utilidad, `utilidad de la línea ${i}`)
      assert.equal(r.lineas[i].bajo_minimo, esperada.bajo_minimo, `valor mínimo de la línea ${i}`)
    })

    const suma = r.lineas.reduce((s, l) => s + l.total_final, 0)
    casiIgual(suma, r.total, 'la suma de líneas debe cuadrar con el total')
  })
}

// La pantalla de ventas trabaja con el precio que calcula el servidor: debe dar los mismos totales
test('con el precio unitario del servidor, los totales son los mismos', () => {
  for (const caso of casos) {
    const items = caso.items.map((item) => ({
      ...item,
      producto: { precio_unitario: precioUnitario(item.producto), impuesto: item.producto.impuesto },
    }))
    const r = venta(items, caso.carrito.pct, caso.carrito.valor)
    casiIgual(r.total, caso.esperado.total, `${caso.nombre}: total`)
    caso.esperado.lineas.forEach((esperada, i) => casiIgual(r.lineas[i].total_final, esperada.total_final, `${caso.nombre}: línea ${i}`))
  }
})

// La pantalla de ventas no conoce costos: recibe del servidor solo precio_unitario e impuesto.
// Con ese precio, los totales deben ser exactamente los mismos que calculando desde el costo.
for (const caso of casos) {
  test(`con el precio del servidor: ${caso.nombre}`, () => {
    const items = caso.items.map((item) => ({
      ...item,
      producto: { precio_unitario: precioUnitario(item.producto), impuesto: item.producto.impuesto },
    }))
    const r = venta(items, caso.carrito.pct, caso.carrito.valor)

    casiIgual(r.total, caso.esperado.total, 'total del carrito')
    caso.esperado.lineas.forEach((esperada, i) => {
      casiIgual(r.lineas[i].total_final, esperada.total_final, `total de la línea ${i}`)
      casiIgual(r.lineas[i].iva, esperada.iva, `IVA de la línea ${i}`)
    })
  })
}