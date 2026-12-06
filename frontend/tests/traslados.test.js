import test from 'node:test'
import assert from 'node:assert/strict'
import { aPayloadTraslado, agregarRenglon, detallesTraslado, renglonesDeBorrador, resumenRecepcion, trasladoVacio } from '../src/modules/traslados/traslados.js'

const producto = (id, stock = 10) => ({ id_producto: id, cod_producto: `C${id}`, nombre_producto: `P${id}`, stock_actual: stock })

test('agregarRenglon suma en el mismo renglón y lo sube al principio', () => {
  let lista = agregarRenglon([], producto(1))
  lista = agregarRenglon(lista, producto(2), 3)
  lista = agregarRenglon(lista, producto(1, 8), 0.5)
  assert.deepEqual(lista.map((r) => [r.id_producto, r.cantidad]), [[1, 1.5], [2, 3]])
  assert.equal(lista[0].stock_actual, 8)
})

test('agregarRenglon no modifica la lista original', () => {
  const original = [{ ...producto(1), cantidad: 1 }]
  agregarRenglon(original, producto(1))
  assert.equal(original[0].cantidad, 1)
})

test('detallesTraslado arma lo que se envía y valida cantidades y existencias', () => {
  assert.deepEqual(detallesTraslado([{ ...producto(1), cantidad: '2.5' }]), { detalles: [{ id_producto: 1, cantidad: 2.5 }] })
  assert.match(detallesTraslado([]).error, /al menos un producto/)
  assert.match(detallesTraslado([{ ...producto(1), cantidad: 0 }]).error, /mayor que cero/)
  assert.match(detallesTraslado([{ ...producto(1), cantidad: '' }]).error, /mayor que cero/)
  assert.match(detallesTraslado([{ ...producto(1, 2), cantidad: 3 }]).error, /solo hay 2/)
})

test('resumenRecepcion: vacío es completo; menos es faltante; más o negativo es error', () => {
  const enviados = [{ id_producto: 1, nombre_producto: 'P1', cantidad: '5.00' }, { id_producto: 2, nombre_producto: 'P2', cantidad: '0.30' }]
  assert.deepEqual(resumenRecepcion(enviados, {}), { conDiferencia: 0, faltantes: 0, error: null })
  assert.deepEqual(resumenRecepcion(enviados, { 1: '4', 2: 0.1 }), { conDiferencia: 2, faltantes: 1.2, error: null })
  assert.match(resumenRecepcion(enviados, { 1: 6 }).error, /más de lo enviado/)
  assert.match(resumenRecepcion(enviados, { 2: -1 }).error, /no es válida/)
})

test('aPayloadTraslado arma el borrador; la cantidad vacía viaja como null', () => {
  const t = { id_almacen_origen: 2, id_almacen_destino: '', observaciones: '  ', renglones: [{ ...producto(1), cantidad: '2.5' }, { ...producto(2), cantidad: '' }] }
  assert.deepEqual(aPayloadTraslado(t, 7), {
    id_traslado: 7,
    id_almacen_origen: 2,
    id_almacen_destino: null,
    observaciones: null,
    detalles: [{ id_producto: 1, cantidad: 2.5 }, { id_producto: 2, cantidad: null }],
  })
  assert.equal(aPayloadTraslado(t).id_traslado, null)
})

test('trasladoVacio: sin productos no se guarda', () => {
  assert.equal(trasladoVacio({ renglones: [] }), true)
  assert.equal(trasladoVacio({ id_almacen_destino: 3 }), true)
  assert.equal(trasladoVacio({ renglones: [producto(1)] }), false)
})

test('renglonesDeBorrador convierte lo guardado en el servidor', () => {
  const [r] = renglonesDeBorrador([{ id_producto: 1, nombre_producto: 'P1', cantidad: '0.00', stock_actual: 4, producto: { cod_producto: 'C1' } }])
  assert.deepEqual(r, { id_producto: 1, cod_producto: 'C1', nombre_producto: 'P1', tam_producto: null, stock_actual: 4, cantidad: '' })
})
