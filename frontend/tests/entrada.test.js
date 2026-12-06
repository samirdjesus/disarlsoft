import { test } from 'node:test'
import assert from 'node:assert/strict'
import { analizarEntrada } from '../src/modules/ventas/entrada.js'

const casos = [
  ['código de barras solo', '7701234567890', { cantidad: null, termino: '7701234567890', esCodigo: true }],
  ['con espacios alrededor', '  7701234567890  ', { cantidad: null, termino: '7701234567890', esCodigo: true }],
  ['cantidad con asterisco', '3*7701234567890', { cantidad: 3, termino: '7701234567890', esCodigo: true }],
  ['cantidad con x y espacios', '2 x shampoo', { cantidad: 2, termino: 'shampoo', esCodigo: false }],
  ['cantidad con X mayúscula', '4X crema', { cantidad: 4, termino: 'crema', esCodigo: false }],
  ['cantidad decimal con coma', '2,5*770123456789', { cantidad: 2.5, termino: '770123456789', esCodigo: true }],
  ['una palabra no es un código', 'shampoo', { cantidad: null, termino: 'shampoo', esCodigo: false }],
  ['pocos dígitos no es un código', '12345', { cantidad: null, termino: '12345', esCodigo: false }],
  ['cantidad cero se ignora', '0*7701234567890', { cantidad: null, termino: '7701234567890', esCodigo: true }],
  ['vacío', '', { cantidad: null, termino: '', esCodigo: false }],
  ['sin texto', undefined, { cantidad: null, termino: '', esCodigo: false }],
]

for (const [nombre, entrada, esperado] of casos) {
  test(nombre, () => assert.deepEqual(analizarEntrada(entrada), esperado))
}