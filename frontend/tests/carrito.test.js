import { test } from 'node:test'
import assert from 'node:assert/strict'
import {
  nuevaVenta, agregarProducto, cambiarCantidad, quitarProducto, ponerDescuentoLinea,
  ponerDescuentoCarrito, elegirCliente, totales, aPayload, desdeBorrador, estaVacia,
} from '../src/modules/ventas/carrito.js'

const shampoo = { id_producto: 1, cod_producto: '7701', nombre_producto: 'Shampoo', precio_unitario: 9880, impuesto: 0.19 }
const crema = { id_producto: 2, cod_producto: '7702', nombre_producto: 'Crema', precio_unitario: 5000, impuesto: 0 }

const base = () => nuevaVenta({ idAlmacen: 1 })

test('una venta nueva está vacía y tiene clave propia', () => {
  const a = base()
  const b = base()
  assert.equal(estaVacia(a), true)
  assert.equal(a.id_venta, null)
  assert.notEqual(a.clave, b.clave)
})

test('agregar el mismo producto suma la cantidad, no duplica la línea', () => {
  let v = agregarProducto(base(), shampoo, 1)
  v = agregarProducto(v, shampoo, 2)
  assert.equal(v.items.length, 1)
  assert.equal(v.items[0].cantidad, 3)
})

test('cantidades inválidas se ignoran', () => {
  const v = base()
  assert.equal(agregarProducto(v, shampoo, 0), v)
  assert.equal(agregarProducto(v, shampoo, -2), v)
  assert.equal(agregarProducto(v, shampoo, 'abc'), v)
  assert.equal(agregarProducto(v, null, 1), v)
  assert.equal(agregarProducto(v, shampoo, 1.5), v, 'las cantidades son enteras')
  assert.equal(agregarProducto(v, shampoo, '2').items[0].cantidad, 2)
})

test('cambiar a una cantidad con decimales no cambia nada', () => {
  const v = agregarProducto(base(), shampoo, 2)
  assert.equal(cambiarCantidad(v, 1, '1.5'), v)
  assert.equal(cambiarCantidad(v, 1, 0.25), v)
  assert.equal(cambiarCantidad(v, 1, '4').items[0].cantidad, 4)
})

test('cantidad 0 quita la línea; cantidad no numérica no cambia nada', () => {
  let v = agregarProducto(agregarProducto(base(), shampoo, 2), crema, 1)
  assert.equal(cambiarCantidad(v, 1, 'x'), v)
  v = cambiarCantidad(v, 1, 0)
  assert.deepEqual(v.items.map((i) => i.producto.id_producto), [2])
  v = quitarProducto(v, 2)
  assert.equal(estaVacia(v), true)
})

test('las operaciones no modifican la venta original', () => {
  const v = agregarProducto(base(), shampoo, 1)
  const copia = JSON.parse(JSON.stringify(v))
  agregarProducto(v, crema, 1)
  cambiarCantidad(v, 1, 9)
  ponerDescuentoLinea(v, 1, 10, 0)
  ponerDescuentoCarrito(v, 5, 0)
  quitarProducto(v, 1)
  assert.deepEqual(JSON.parse(JSON.stringify(v)), copia)
})

test('totales: 3 unidades de $9.880 = $29.640', () => {
  const v = agregarProducto(base(), shampoo, 3)
  assert.equal(totales(v).total, 29640)
})

test('totales: 10 % en la línea se redondea a la centena', () => {
  let v = agregarProducto(base(), shampoo, 3)
  v = ponerDescuentoLinea(v, 1, 10, 0)
  assert.equal(totales(v).total, 26700) // 29.640 × 0,9 = 26.676 → 26.700
})

test('totales: descuento del carrito en valor', () => {
  let v = agregarProducto(base(), shampoo, 3)
  v = ponerDescuentoCarrito(v, 0, 1000)
  assert.equal(totales(v).total, 28640)
})

test('el payload lleva solo producto, cantidad y descuentos: nunca precios ni totales', () => {
  let v = agregarProducto(agregarProducto(base(), shampoo, 3), crema, 1)
  v = ponerDescuentoLinea(v, 1, 10, 500)
  v = ponerDescuentoCarrito(v, 5, 0)
  v = elegirCliente(v, { id_cliente: 7, nombre_cliente: 'Ana' })
  v = { ...v, id_vendedor: 4, id_venta: 12 }

  const p = aPayload(v)

  assert.deepEqual(p, {
    id_venta: 12,
    id_almacen: 1,
    id_vendedor: 4,
    id_cliente: 7,
    descuento_porcentaje: 5,
    descuento_valor: 0,
    detalles: [
      { id_producto: 1, cantidad: 3, descuento_porcentaje: 10, descuento_valor: 500 },
      { id_producto: 2, cantidad: 1, descuento_porcentaje: 0, descuento_valor: 0 },
    ],
  })
  const texto = JSON.stringify(p)
  for (const prohibido of ['precio', 'total', 'costo', 'utilidad', 'nombre']) {
    assert.ok(!texto.includes(prohibido), `el payload no debe incluir "${prohibido}"`)
  }
})

test('sin cliente elegido, id_cliente es null (consumidor final)', () => {
  const p = aPayload(agregarProducto(base(), shampoo, 1))
  assert.equal(p.id_cliente, null)
})

test('desdeBorrador reconstruye la venta y convierte los decimales de Laravel a números', () => {
  const borrador = {
    id_venta: 31,
    id_almacen: 1,
    id_vendedor: 4,
    cliente: { id_cliente: 7, nombre_cliente: 'Ana' },
    descuento_porcentaje: '5.00',
    descuento_valor: '0.00',
    detalles: [
      { id_producto: 1, cantidad: '3.00', descuento_porcentaje: '10.00', descuento_valor: '500.00' },
      { id_producto: 2, cantidad: '1.00', descuento_porcentaje: '0.00', descuento_valor: '0.00' },
    ],
  }

  const { venta, perdidos } = desdeBorrador(borrador, [shampoo, crema])

  assert.deepEqual(perdidos, [])
  assert.equal(venta.id_venta, 31)
  assert.equal(venta.cliente.id_cliente, 7)
  assert.equal(venta.descuento_porcentaje, 5)
  assert.deepEqual(venta.items.map((i) => [i.producto.id_producto, i.cantidad, i.descuento_pct, i.descuento_valor]), [
    [1, 3, 10, 500],
    [2, 1, 0, 0],
  ])
  // y vuelve a producir el mismo payload que se había guardado
  assert.deepEqual(aPayload(venta).detalles, [
    { id_producto: 1, cantidad: 3, descuento_porcentaje: 10, descuento_valor: 500 },
    { id_producto: 2, cantidad: 1, descuento_porcentaje: 0, descuento_valor: 0 },
  ])
})

test('desdeBorrador avisa de los productos que ya no se pueden vender', () => {
  const borrador = {
    id_venta: 31,
    id_almacen: 1,
    detalles: [
      { id_producto: 1, cantidad: '1.00', nombre_producto: 'Shampoo' },
      { id_producto: 99, cantidad: '2.00', nombre_producto: 'Descontinuado' },
    ],
  }
  const { venta, perdidos } = desdeBorrador(borrador, [shampoo])
  assert.equal(venta.items.length, 1)
  assert.deepEqual(perdidos, [{ id_producto: 99, nombre_producto: 'Descontinuado' }])
})