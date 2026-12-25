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

test('canal y comprobante obligatorios con transferencia o mixto', async () => {
  const { faltaParaTransferencia } = await import('../src/modules/ventas/pagos.js')
  const foto = { name: 'comprobante.jpg' }
  assert.equal(faltaParaTransferencia({ medio: 'efectivo' }), '')
  assert.match(faltaParaTransferencia({ medio: 'transferencia', canal: '', comprobante: foto }), /por dónde pagó/)
  assert.match(faltaParaTransferencia({ medio: 'mixto', canal: 'paypal', comprobante: foto }), /por dónde pagó/)
  assert.match(faltaParaTransferencia({ medio: 'transferencia', canal: 'nequi', comprobante: null }), /foto del comprobante/)
  assert.equal(faltaParaTransferencia({ medio: 'mixto', canal: 'addi', comprobante: foto }), '')
})

test('solo Bancolombia se valida solo; la lista de canales es la acordada', async () => {
  const { CANALES_TRANSFERENCIA, validaSolo } = await import('../src/modules/ventas/pagos.js')
  assert.deepEqual(Object.values(CANALES_TRANSFERENCIA), ['Addi', 'BOLD', 'Bancolombia', 'Nequi', 'Davivienda'])
  assert.equal(validaSolo('bancolombia'), true)
  for (const c of ['addi', 'bold', 'nequi', 'davivienda']) assert.equal(validaSolo(c), false, c)
})

test('el sonido suena una sola vez, cuando el pago pasa a validado', async () => {
  const { recienValidado } = await import('../src/modules/ventas/pagos.js')
  assert.equal(recienValidado('pendiente', 'validado'), true)
  assert.equal(recienValidado('dudoso', 'validado'), true)
  assert.equal(recienValidado('validado', 'validado'), false)
  assert.equal(recienValidado('pendiente', 'dudoso'), false)
})
