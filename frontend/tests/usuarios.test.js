import test from 'node:test'
import assert from 'node:assert/strict'
import { accionesSobre, alternarModulo, alternarPermiso, columnasAcciones, errorContrasena, estadoModulo, normalizarUsuario, usuarioValido } from '../src/modules/usuarios/usuarios.js'

test('errorContrasena: mismas reglas que el servidor', () => {
  assert.match(errorContrasena('abc123'), /8 caracteres/)
  assert.match(errorContrasena('12345678'), /letra/)
  assert.match(errorContrasena('abcdefgh'), /número/)
  assert.equal(errorContrasena('clave1234'), '')
  assert.equal(errorContrasena('contraseña1'), '') // la ñ cuenta como letra
  assert.match(errorContrasena('clave1234', 'clave12345'), /no coinciden/)
  assert.equal(errorContrasena('clave1234', 'clave1234'), '')
})

test('nombre de usuario', () => {
  assert.equal(normalizarUsuario('  Vende2 '), 'vende2')
  assert.equal(usuarioValido('Juan.Perez'), true)
  assert.equal(usuarioValido('juan perez'), false)
  assert.equal(usuarioValido('ab'), false)
})

test('accionesSobre: un administrador solo lo toca otro administrador; nadie se cambia rol ni estado a sí mismo', () => {
  const todo = { editar: true, eliminar: true }
  const admin = { id_usuario: 1, es_admin: true }
  const gestor = { id_usuario: 2, es_admin: false }
  const objetivoAdmin = { id_usuario: 9, rol: { codigo: 'admin' }, estado: true }
  const vendedor = { id_usuario: 3, rol: { codigo: 'vendedor' }, estado: true }

  assert.deepEqual(accionesSobre(objetivoAdmin, gestor, todo), { editar: false, cambiarRolYAlmacenes: false, contrasena: false, desactivar: false, activar: false })
  assert.equal(accionesSobre(objetivoAdmin, admin, todo).desactivar, true)
  assert.equal(accionesSobre(vendedor, gestor, todo).desactivar, true)
  assert.equal(accionesSobre({ ...vendedor, estado: false }, gestor, todo).activar, true)
  const yo = accionesSobre({ id_usuario: 2, rol: { codigo: 'cajero' }, estado: true }, gestor, todo)
  assert.equal(yo.editar, true)
  assert.equal(yo.cambiarRolYAlmacenes, false)
  assert.equal(yo.desactivar, false)
  assert.equal(accionesSobre(vendedor, gestor, { editar: true }).desactivar, false)
})

const modulo = { codigo: 'traslados', permisos: [{ id_permiso: 1, accion: 'ver' }, { id_permiso: 2, accion: 'crear' }, { id_permiso: 3, accion: 'editar' }] }

test('alternarPermiso: marcar una acción marca «ver»; quitar «ver» quita todas', () => {
  let s = alternarPermiso(new Set(), modulo, 'crear')
  assert.deepEqual([...s].sort(), [1, 2])
  s = alternarPermiso(s, modulo, 'editar')
  assert.deepEqual([...s].sort(), [1, 2, 3])
  assert.deepEqual([...alternarPermiso(s, modulo, 'crear')].sort(), [1, 3])
  assert.deepEqual([...alternarPermiso(s, modulo, 'ver')], [])
  assert.deepEqual([...alternarPermiso(s, modulo, 'aprobar')].sort(), [1, 2, 3]) // acción que el módulo no tiene
})

test('alternarModulo y estadoModulo', () => {
  assert.equal(estadoModulo(new Set(), modulo), 'ninguno')
  const todos = alternarModulo(new Set([2]), modulo)
  assert.equal(estadoModulo(todos, modulo), 'todos')
  assert.equal(estadoModulo(new Set([1]), modulo), 'algunos')
  assert.deepEqual([...alternarModulo(todos, modulo)], [])
})

test('columnasAcciones en orden fijo', () => {
  const catalogo = { Ventas: [{ permisos: [{ accion: 'aprobar' }, { accion: 'ver' }] }], Informes: [{ permisos: [{ accion: 'exportar' }, { accion: 'ver' }] }] }
  assert.deepEqual(columnasAcciones(catalogo), ['ver', 'aprobar', 'exportar'])
})
