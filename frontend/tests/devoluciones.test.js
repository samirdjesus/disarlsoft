import test from 'node:test'
import assert from 'node:assert/strict'
import { detallesDevolucionProveedor, payloadDevolucionCliente, resultadoCompensacion } from '../src/modules/devoluciones/devoluciones.js'

const linea = (id, disponible, devolver, reingresa = true) => ({ id_venta_detalle: id, nombre_producto: `L${id}`, disponible, devolver, reingresa })

test('payloadDevolucionCliente envía solo cantidades, nunca valores', () => {
  const { datos } = payloadDevolucionCliente(6, [linea(20, 10, '3'), linea(21, 1, ''), linea(22, 2, 1, false)], [{ id_producto: 1, nombre_producto: 'P1', cantidad: '1' }], '  Talla  ')
  assert.deepEqual(datos, {
    id_venta: 6,
    devueltos: [{ id_venta_detalle: 20, cantidad: 3, reingresa: true }, { id_venta_detalle: 22, cantidad: 1, reingresa: false }],
    cambios: [{ id_producto: 1, cantidad: 1 }],
    observaciones: 'Talla',
  })
  assert.ok(!JSON.stringify(datos).includes('valor'))
})

test('payloadDevolucionCliente valida lo que queda por devolver y las cantidades', () => {
  assert.match(payloadDevolucionCliente(6, [linea(20, 2, 3)], []).error, /solo se pueden devolver 2/)
  assert.match(payloadDevolucionCliente(6, [linea(20, 2, '0.5')], []).error, /sin decimales/)
  assert.match(payloadDevolucionCliente(6, [linea(20, 2, 1)], [{ id_producto: 1, nombre_producto: 'P1', cantidad: '1,5' }]).error, /cantidad de «P1»/)
  assert.match(payloadDevolucionCliente(6, [linea(20, 2, 1)], [{ id_producto: 1, nombre_producto: 'P1', cantidad: 1.5 }]).error, /sin decimales/)
  assert.match(payloadDevolucionCliente(6, [linea(20, 2, '')], []).error, /al menos un producto/)
  assert.match(payloadDevolucionCliente(6, [linea(20, 2, -1)], []).error, /no es válida/)
  assert.match(payloadDevolucionCliente(6, [linea(20, 2, 1)], [{ id_producto: 1, nombre_producto: 'P1', cantidad: '' }]).error, /cantidad de «P1»/)
})

test('resultadoCompensacion: entregar, cobrar o nada', () => {
  assert.deepEqual(resultadoCompensacion({ valor_dinero_entregado: '140.00', valor_cobrado: '0.00' }), { accion: 'entregar', valor: 140, texto: 'Entregar al cliente' })
  assert.equal(resultadoCompensacion({ valor_dinero_entregado: 0, valor_cobrado: 4020 }).accion, 'cobrar')
  assert.equal(resultadoCompensacion({ valor_dinero_entregado: 0, valor_cobrado: 0 }).accion, 'nada')
  assert.equal(resultadoCompensacion(null), null)
})

test('detallesDevolucionProveedor exige cantidad, existencias y motivo', () => {
  const r = (cantidad, stock = 5, id_motivo = 1) => ({ id_producto: 1, nombre_producto: 'P1', cantidad, stock_actual: stock, id_motivo })
  assert.deepEqual(detallesDevolucionProveedor([r('2')]), { detalles: [{ id_producto: 1, cantidad: 2, id_motivo: 1 }] })
  assert.match(detallesDevolucionProveedor([]).error, /al menos un producto/)
  assert.match(detallesDevolucionProveedor([r(0)]).error, /mayor que cero/)
  assert.match(detallesDevolucionProveedor([r(6)]).error, /solo hay 5/)
  assert.match(detallesDevolucionProveedor([r(1, 5, '')]).error, /motivo/)
})
