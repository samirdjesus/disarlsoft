import test from 'node:test'
import assert from 'node:assert/strict'
import { calcularPago } from '../src/modules/ventas/pagos.js'

test('efectivo: cambio y pago insuficiente', () => {
  assert.deepEqual(calcularPago({ medio: 'efectivo', total: 49500, efectivo: '50000' }),
    { transferencia: 0, efectivoNecesario: 49500, efectivoRecibido: 50000, cambio: 500, error: '' })
  assert.match(calcularPago({ medio: 'efectivo', total: 49500, efectivo: 40000 }).error, /menor al total/)
  assert.match(calcularPago({ medio: 'efectivo', total: 49500, efectivo: '' }).error, /menor al total/)
})

test('transferencia: todo va por transferencia, sin efectivo ni cambio', () => {
  assert.deepEqual(calcularPago({ medio: 'transferencia', total: 299000, efectivo: '' }),
    { transferencia: 299000, efectivoNecesario: 0, efectivoRecibido: 0, cambio: 0, error: '' })
})

test('mixto: el efectivo cubre el resto y da cambio', () => {
  const r = calcularPago({ medio: 'mixto', total: 100000, transferencia: '60000', efectivo: 50000 })
  assert.deepEqual(r, { transferencia: 60000, efectivoNecesario: 40000, efectivoRecibido: 50000, cambio: 10000, error: '' })
})

test('mixto: transferencia fuera de rango o efectivo insuficiente', () => {
  assert.match(calcularPago({ medio: 'mixto', total: 100000, transferencia: 0, efectivo: 100000 }).error, /mayor que cero/)
  assert.match(calcularPago({ medio: 'mixto', total: 100000, transferencia: 100000, efectivo: 0 }).error, /menor que el total/)
  assert.match(calcularPago({ medio: 'mixto', total: 100000, transferencia: 60000, efectivo: 30000 }).error, /parte en efectivo/)
})
