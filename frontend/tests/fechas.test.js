import test from 'node:test'
import assert from 'node:assert/strict'
import { fechaCorta, horaCorta, hoyISO } from '../src/modules/ventas/fechas.js'

test('fechaCorta toma el día de la venta sin correrlo por la zona horaria', () => {
  assert.equal(fechaCorta('2026-11-28T00:00:00.000000Z'), '28/11/2026')
  assert.equal(fechaCorta('2026-01-05'), '05/01/2026')
})

test('fechaCorta devuelve vacío si no hay fecha', () => {
  assert.equal(fechaCorta(null), '')
  assert.equal(fechaCorta(''), '')
})

test('horaCorta deja horas y minutos', () => {
  assert.equal(horaCorta('14:05:33'), '14:05')
  assert.equal(horaCorta(undefined), '')
})

test('hoyISO usa la fecha local con ceros a la izquierda', () => {
  assert.equal(hoyISO(new Date(2026, 0, 5, 23, 59)), '2026-01-05')
  assert.equal(hoyISO(new Date(2026, 10, 28, 0, 1)), '2026-11-28')
})