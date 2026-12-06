import test from 'node:test'
import assert from 'node:assert/strict'
import { accionesNovedad, lineasOrden, resumenOrden, situacionRenglon, totalLinea } from '../src/modules/compras/compras.js'

const fila = (id, cantidad, precio = 1000) => ({ id_producto: id, nombre_producto: `P${id}`, cantidad, precio })

test('totalLinea redondea a dos decimales sin ruido', () => {
  assert.equal(totalLinea(0.1, 3), 0.3)
  assert.equal(totalLinea('2500.5', '4'), 10002)
  assert.equal(totalLinea('', 5), 0)
})

test('resumenOrden cuenta solo los renglones con cantidad', () => {
  assert.deepEqual(resumenOrden([fila(1, 10), fila(2, ''), fila(3, 0), fila(4, 2.5, 100)]), { productos: 2, unidades: 12.5, total: 10250 })
  assert.deepEqual(resumenOrden([]), { productos: 0, unidades: 0, total: 0 })
})

test('lineasOrden arma lo que se envía e ignora las cantidades vacías', () => {
  assert.deepEqual(lineasOrden([fila(1, '3'), fila(2, ''), fila(3, 1.005, '99.999')]), {
    lineas: [
      { id_producto: 1, cantidad_pedida: 3, precio_cotizado: 1000 },
      { id_producto: 3, cantidad_pedida: 1, precio_cotizado: 100 },
    ],
  })
})

test('lineasOrden rechaza una orden vacía, cantidades negativas y precios faltantes', () => {
  assert.match(lineasOrden([fila(1, '')]).error, /al menos un producto/)
  assert.match(lineasOrden([fila(1, -2)]).error, /no es válida/)
  assert.match(lineasOrden([fila(1, 2, '')]).error, /precio de «P1»/)
  assert.match(lineasOrden([fila(1, 2, -1)]).error, /precio/)
  // Un precio vacío no importa si el producto no se pide
  assert.deepEqual(lineasOrden([fila(1, '', ''), fila(2, 1)]).lineas.length, 1)
})

test('situacionRenglon describe cada caso del comparativo', () => {
  assert.equal(situacionRenglon({ pedida: 10, facturada: 10, sobrante: 0, faltante: 0 }).texto, 'Coincide')
  assert.equal(situacionRenglon({ pedida: 10, facturada: 12, sobrante: 2, faltante: 0 }).texto, 'Sobran 2')
  assert.equal(situacionRenglon({ pedida: 10, facturada: 7.5, sobrante: 0, faltante: 2.5 }).texto, 'Faltan 2.5')
  assert.equal(situacionRenglon({ pedida: 0, facturada: 3, sobrante: 3, faltante: 0 }).texto, 'No estaba en la orden')
  assert.equal(situacionRenglon({ pedida: 5, facturada: 0, sobrante: 0, faltante: 5 }).tono, 'crimson')
  assert.equal(situacionRenglon({ pedida: null, facturada: 3 }, true).texto, 'Entra completo')
})

test('accionesNovedad: ingresar siempre suma; el texto depende del tipo', () => {
  assert.match(accionesNovedad('faltante').ingresar, /Llegó/)
  assert.match(accionesNovedad('sobrante').ingresar, /Aceptar/)
})
