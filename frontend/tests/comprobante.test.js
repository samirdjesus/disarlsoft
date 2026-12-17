import test from 'node:test'
import assert from 'node:assert/strict'
import { elegirInicial, formularioDesde, leerValor, prepararDatosManuales } from '../src/modules/ventas/comprobante.js'

const cand = (id, valor, firma = true) => ({ id, firma_valida: firma, notificacion: { valor } })

test('se marca la sugerida por el comprobante', () => {
  assert.equal(elegirInicial({ sugerida: 7, candidatas: [cand(5, '299000.00'), cand(7, '299000.00')] }, 299000), 7)
})

test('sin sugerida: la única firmada del valor exacto, o ninguna', () => {
  assert.equal(elegirInicial({ sugerida: null, candidatas: [cand(5, '299000.00'), cand(6, '290000.00')] }, '299000.00'), 5)
  assert.equal(elegirInicial({ sugerida: null, candidatas: [cand(5, '299000.00'), cand(6, '299000.00')] }, 299000), '', 'dos iguales: no se adivina')
  assert.equal(elegirInicial({ sugerida: null, candidatas: [cand(5, '299000.00', false)] }, 299000), '', 'sin firma nunca se marca sola')
  assert.equal(elegirInicial(null, 299000), '')
})

test('valor en formato colombiano', () => {
  assert.equal(leerValor('$ 299.000'), 299000)
  assert.equal(leerValor('299000'), 299000)
  assert.equal(leerValor('1.250.000,50'), 1250000.5)
  assert.equal(leerValor(''), null)
  assert.ok(Number.isNaN(leerValor('29.90.00')))
})

test('datos escritos a mano', () => {
  assert.deepEqual(prepararDatosManuales({ valor: '299.000', fecha: '2026-12-07', hora: '09:58', referencia: 'm-123 4567', cuenta: '**0331' }), {
    datos: { valor: 299000, fecha: '2026-12-07', hora: '09:58', referencia: 'M1234567', cuenta_destino: '0331' },
    error: '',
  })
  assert.deepEqual(prepararDatosManuales({ referencia: '482913' }).datos.referencia, '482913')
  assert.match(prepararDatosManuales({}).error, /al menos un dato/)
  assert.match(prepararDatosManuales({ valor: 'abc' }).error, /valor/)
  assert.match(prepararDatosManuales({ cuenta: '12' }).error, /últimos 3 a 6/)
  assert.match(prepararDatosManuales({ hora: '9:58 pm' }).error, /24 horas/)
  assert.match(prepararDatosManuales({ referencia: 'ab#12' }).error, /letras y números/)
})

test('el formulario parte de lo leído', () => {
  assert.deepEqual(formularioDesde({ valor: 299000, fecha: '2026-12-07', hora: null, referencia: 'X1', cuenta_destino: '0331' }),
    { valor: '299.000', fecha: '2026-12-07', hora: '', referencia: 'X1', cuenta: '0331' })
  assert.deepEqual(formularioDesde(null), { valor: '', fecha: '', hora: '', referencia: '', cuenta: '' })
})
