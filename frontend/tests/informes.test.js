import test from 'node:test'
import assert from 'node:assert/strict'
import { INFORMES, aCsv, nombreCsv, ordenar, rangoMesActual, textoCelda, totalesDe } from '../src/modules/informes/informes.js'

const columnas = [
  { campo: 'nombre', texto: 'Nombre', tipo: 'texto' },
  { campo: 'unidades', texto: 'Unidades', tipo: 'numero' },
  { campo: 'valor', texto: 'Valor', tipo: 'moneda' },
  { campo: 'margen', texto: 'Margen', tipo: 'porcentaje', sinTotal: true },
]
const filas = [
  { nombre: 'Ébano', unidades: '2.50', valor: '1000.10', margen: 10 },
  { nombre: 'alfa', unidades: 1, valor: 0.2, margen: 30 },
  { nombre: '=SUMA(A1)', unidades: null, valor: '3', margen: 5 },
]

test('rangoMesActual: del día 1 a hoy', () => {
  assert.deepEqual(rangoMesActual(new Date(2026, 11, 4)), { fecha_desde: '2026-12-01', fecha_hasta: '2026-12-04' })
  assert.deepEqual(rangoMesActual(new Date(2027, 0, 31)), { fecha_desde: '2027-01-01', fecha_hasta: '2027-01-31' })
})

test('totalesDe suma solo columnas numéricas sin sinTotal y sin ruido de coma flotante', () => {
  assert.deepEqual(totalesDe(columnas, filas), { unidades: 3.5, valor: 1003.3 })
  assert.deepEqual(totalesDe(columnas, []), { unidades: 0, valor: 0 })
})

test('ordenar: números de mayor a menor y texto sin importar tildes ni mayúsculas', () => {
  assert.deepEqual(ordenar(filas, columnas[2], false).map((f) => f.nombre), ['Ébano', '=SUMA(A1)', 'alfa'])
  assert.deepEqual(ordenar(filas, columnas[0], true).map((f) => f.nombre), ['=SUMA(A1)', 'alfa', 'Ébano'])
  assert.notEqual(ordenar(filas, null), filas) // copia, no la misma lista
})

test('textoCelda traduce los códigos conocidos', () => {
  const c = { tipo: 'texto', valores: { directa: 'Compra directa' } }
  assert.equal(textoCelda(c, 'directa'), 'Compra directa')
  assert.equal(textoCelda(c, 'otra'), 'otra')
  assert.equal(textoCelda(c, null), '')
})

test('aCsv: BOM, punto y coma, coma decimal, protección contra fórmulas y fila de totales', () => {
  const csv = aCsv(columnas, filas)
  assert.ok(csv.startsWith('﻿Nombre;Unidades;Valor;Margen\r\n'))
  const lineas = csv.slice(1).trim().split('\r\n')
  assert.equal(lineas[1], 'Ébano;2,50;1000,10;10,00')
  assert.equal(lineas[3], "'=SUMA(A1);;3,00;5,00")
  assert.equal(lineas[4], 'Total;3,50;1003,30;')
})

test('aCsv escapa comillas y punto y coma', () => {
  const csv = aCsv([{ campo: 'n', texto: 'N', tipo: 'texto' }], [{ n: 'Caja "grande"; 12' }], false)
  assert.equal(csv.slice(1).trim().split('\r\n')[1], '"Caja ""grande""; 12"')
})

test('nombreCsv sin tildes ni espacios', () => {
  assert.equal(nombreCsv('ventas', { texto: 'Por línea' }, { fecha_desde: '2026-12-01', fecha_hasta: '2026-12-04' }), 'informe-ventas-por-linea-2026-12-01-a-2026-12-04.csv')
  assert.equal(nombreCsv('inventario', { texto: 'Valor por marca', sinFechas: true }, {}), 'informe-inventario-valor-por-marca-hoy.csv')
})

test('la configuración: cada vista tiene ruta, columnas y una clave única', () => {
  for (const [familia, f] of Object.entries(INFORMES)) {
    const claves = f.vistas.map((v) => v.clave)
    assert.equal(new Set(claves).size, claves.length, familia)
    for (const v of f.vistas) {
      assert.ok(v.ruta.startsWith('reportes/'), `${familia}/${v.clave}`)
      assert.ok(v.columnas.length > 1, `${familia}/${v.clave}`)
    }
  }
  // La utilidad (costos) exige su propio permiso
  assert.ok(INFORMES.ventas.vistas.filter((v) => v.ruta.endsWith('utilidad')).every((v) => v.modulo === 'informes.utilidad'))
})
