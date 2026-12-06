import test from 'node:test'
import assert from 'node:assert/strict'
import {
  avanceToma,
  describirAlcance,
  cantidadConSigno,
  diferenciaConteo,
  nombreArchivo,
  origenMovimiento,
  puedeResolverAjuste,
  situacionExistencia,
  stockTrasAjuste,
  tipoMovimiento,
} from '../src/modules/inventario/inventario.js'

test('situacionExistencia distingue negativo, agotado, bajo el mínimo y disponible', () => {
  assert.equal(situacionExistencia(-2, 0).clave, 'negativo')
  assert.equal(situacionExistencia('0.00', '5.00').clave, 'agotado')
  assert.equal(situacionExistencia(5, 5).clave, 'bajo_minimo')
  assert.equal(situacionExistencia(3, 5).clave, 'bajo_minimo')
  assert.equal(situacionExistencia(6, 5).clave, 'disponible')
  // Sin mínimo definido, cualquier existencia positiva está disponible
  assert.equal(situacionExistencia(1, 0).clave, 'disponible')
})

test('cantidadConSigno suma entradas y resta salidas', () => {
  assert.equal(cantidadConSigno('entrada', '5.00'), 5)
  assert.equal(cantidadConSigno('traslado_salida', 3), -3)
  assert.equal(cantidadConSigno('ajuste_negativo', 1.5), -1.5)
  assert.equal(cantidadConSigno('desconocido', 4), 0)
  assert.equal(tipoMovimiento('desconocido').texto, 'desconocido')
})

test('origenMovimiento reconoce el documento por su referencia', () => {
  assert.equal(origenMovimiento('TOMA-4'), 'Toma física')
  assert.equal(origenMovimiento('AJ-12'), 'Ajuste')
  assert.equal(origenMovimiento('V-125'), 'Venta')
  assert.equal(origenMovimiento('FAC-7'), 'Compra')
  assert.equal(origenMovimiento('TRAS-2'), 'Traslado')
  assert.equal(origenMovimiento('ANULACION-V-7'), 'Anulación de venta')
  assert.equal(origenMovimiento('EMB-5'), 'Cambio de embalaje')
  assert.equal(origenMovimiento('DEVCLI-3'), 'Devolución de cliente')
  assert.equal(origenMovimiento('DEVPROV-1'), 'Devolución a proveedor')
  assert.equal(origenMovimiento('NOV-3'), 'Novedad de compra')
  assert.equal(origenMovimiento('OC-DIS-1'), 'Documento')
  assert.equal(origenMovimiento(null), '')
})

test('avanceToma da el porcentaje entero contado', () => {
  assert.equal(avanceToma({ total_productos: 3, contados: 2 }), 66)
  assert.equal(avanceToma({ total_productos: 0, contados: 0 }), 0)
  assert.equal(avanceToma(null), 0)
})

test('diferenciaConteo describe sobrantes, faltantes y lo que cuadra', () => {
  assert.deepEqual(diferenciaConteo(null), { tono: 'mist', texto: 'Sin contar' })
  assert.deepEqual(diferenciaConteo('2.00'), { tono: 'jade', texto: 'Sobran 2' })
  assert.deepEqual(diferenciaConteo('-1.5'), { tono: 'crimson', texto: 'Faltan 1.5' })
  assert.deepEqual(diferenciaConteo('0.00'), { tono: 'mist', texto: 'Cuadra' })
})

test('stockTrasAjuste suma o resta sin ruido de coma flotante', () => {
  assert.equal(stockTrasAjuste('0.1', 'positivo', '0.2'), 0.3)
  assert.equal(stockTrasAjuste(10, 'negativo', 2.5), 7.5)
})

test('puedeResolverAjuste: nadie resuelve su propia solicitud salvo un administrador', () => {
  const ajuste = { estado: 'pendiente', id_usuario_solicita: 7 }
  assert.equal(puedeResolverAjuste(ajuste, { id_usuario: 7 }, true), false)
  assert.equal(puedeResolverAjuste(ajuste, { id_usuario: 8 }, true), true)
  assert.equal(puedeResolverAjuste(ajuste, { id_usuario: 7, es_admin: true }, true), true)
  assert.equal(puedeResolverAjuste(ajuste, { id_usuario: 8 }, false), false)
  assert.equal(puedeResolverAjuste({ ...ajuste, estado: 'aprobado' }, { id_usuario: 8 }, true), false)
})

test('nombreArchivo lee Content-Disposition', () => {
  assert.equal(nombreArchivo('attachment; filename=existencias-almacen-1-2026-12-04.csv', 'x.csv'), 'existencias-almacen-1-2026-12-04.csv')
  assert.equal(nombreArchivo('attachment; filename="a b.csv"', 'x.csv'), 'a b.csv')
  assert.equal(nombreArchivo(undefined, 'x.csv'), 'x.csv')
})

test('describirAlcance: completa o parcial con sus filtros', () => {
  assert.equal(describirAlcance({}), 'Completa')
  assert.equal(describirAlcance({ linea: { nombre_linea: 'Capilar' } }), 'Parcial: línea Capilar')
  assert.equal(describirAlcance({ marca: { nombre_marca: 'X' }, proveedor: { nombre_proveedor: 'Y' } }), 'Parcial: marca X · proveedor Y')
})
