import test from 'node:test'
import assert from 'node:assert/strict'
import { calcularConversion, describirRelacion, maximoConvertible } from '../src/modules/embalajes/embalajes.js'

// Mismos casos que backend/tests/Unit/EmbalajeTest.php
test('desarmar saca padres y mete hijos', () => {
  assert.deepEqual(calcularConversion('desarmar', 12, 2), { cantidad_padre: 2, cantidad_hijo: 24, delta_padre: -2, delta_hijo: 24 })
})

test('armar saca hijos y mete padres', () => {
  assert.deepEqual(calcularConversion('armar', 4, 3), { cantidad_padre: 3, cantidad_hijo: 12, delta_padre: 3, delta_hijo: -12 })
})

test('factor decimal redondea a dos decimales', () => {
  assert.equal(calcularConversion('desarmar', 3.785, 3).cantidad_hijo, 11.36)
  assert.equal(calcularConversion('desarmar', '1.5', '0.5').cantidad_hijo, 0.75)
})

test('datos inválidos devuelven null', () => {
  assert.equal(calcularConversion('otro', 12, 1), null)
  assert.equal(calcularConversion('desarmar', 0, 1), null)
  assert.equal(calcularConversion('armar', 12, ''), null)
  assert.equal(calcularConversion('armar', 12, -1), null)
})

test('maximoConvertible según las existencias', () => {
  const r = { factor_conversion: '4.00', stock_padre: 10, stock_hijo: 11 }
  assert.equal(maximoConvertible(r, 'desarmar'), 10)
  assert.equal(maximoConvertible(r, 'armar'), 2.75)
  assert.equal(maximoConvertible({ factor_conversion: 3, stock_hijo: 1 }, 'armar'), 0.33)
  assert.equal(maximoConvertible({ factor_conversion: 4, stock_padre: -2 }, 'desarmar'), 0)
})

test('describirRelacion', () => {
  assert.equal(describirRelacion({ factor_conversion: '12.00', producto_padre: { nombre_producto: 'Caja' }, producto_hijo: { nombre_producto: 'Jabón' } }), '1 Caja = 12 × Jabón')
})
