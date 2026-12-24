import { test } from 'node:test'
import assert from 'node:assert/strict'
import { ERROR_CANTIDAD, analizarEntrada } from '../src/modules/ventas/entrada.js'

const casos = [
  ['código de barras solo', '7701234567890', { cantidad: null, termino: '7701234567890', esCodigo: true }],
  ['con espacios alrededor', '  7701234567890  ', { cantidad: null, termino: '7701234567890', esCodigo: true }],
  ['cantidad con asterisco', '3*7701234567890', { cantidad: 3, termino: '7701234567890', esCodigo: true }],
  ['cantidad con x y espacios', '2 x shampoo', { cantidad: 2, termino: 'shampoo', esCodigo: false }],
  ['cantidad con X mayúscula', '4X crema', { cantidad: 4, termino: 'crema', esCodigo: false }],
  ['cantidad decimal con coma: aviso', '2,5*770123456789', { cantidad: null, error: ERROR_CANTIDAD, termino: '770123456789', esCodigo: true }],
  ['cantidad decimal con punto: aviso', '1.5 x crema', { cantidad: null, error: ERROR_CANTIDAD, termino: 'crema', esCodigo: false }],
  ['entero escrito con decimales cero vale', '2,0*770123456789', { cantidad: 2, termino: '770123456789', esCodigo: true }],
  ['una palabra no es un código', 'shampoo', { cantidad: null, termino: 'shampoo', esCodigo: false }],
  ['pocos dígitos no es un código', '12345', { cantidad: null, termino: '12345', esCodigo: false }],
  ['cantidad cero: aviso', '0*7701234567890', { cantidad: null, error: ERROR_CANTIDAD, termino: '7701234567890', esCodigo: true }],
  ['vacío', '', { cantidad: null, termino: '', esCodigo: false }],
  ['sin texto', undefined, { cantidad: null, termino: '', esCodigo: false }],
]

for (const [nombre, entrada, esperado] of casos) {
  test(nombre, () => assert.deepEqual(analizarEntrada(entrada), { error: '', ...esperado }))
}
test('analizarCodigoDescuento: línea, venta y quitar', async () => {
  const { analizarCodigoDescuento } = await import('../src/modules/ventas/entrada.js')
  assert.deepEqual(analizarCodigoDescuento('DTOL10'), { ambito: 'linea', pct: 10 })
  assert.deepEqual(analizarCodigoDescuento(' dtoc05 '), { ambito: 'venta', pct: 5 })
  assert.deepEqual(analizarCodigoDescuento('DTOL00'), { ambito: 'linea', pct: 0 })
  assert.deepEqual(analizarCodigoDescuento('DTOC00'), { ambito: 'venta', pct: 0 })
})

test('analizarCodigoDescuento: porcentajes no permitidos y textos que no son descuento', async () => {
  const { analizarCodigoDescuento } = await import('../src/modules/ventas/entrada.js')
  assert.match(analizarCodigoDescuento('DTOL07').error, /no es un descuento permitido/)
  assert.match(analizarCodigoDescuento('DTOC25').error, /para la venta/) // 25 % vale por producto, no para toda la venta
  assert.equal(analizarCodigoDescuento('DTOL25').error, undefined)
  for (const texto of ['7701234567890', '3*7701234567890', 'shampoo', 'DTOL1', 'DTOL100', 'DTO-L10', 'DTOX10', '']) {
    assert.equal(analizarCodigoDescuento(texto), null, texto)
  }
})

test('un código de descuento no se toma como producto', async () => {
  assert.equal(analizarEntrada('DTOL10').esCodigo, false)
})
