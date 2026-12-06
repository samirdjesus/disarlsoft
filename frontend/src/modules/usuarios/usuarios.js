// Lógica pura de Usuarios, Roles y Almacenes (sin Vue ni red), probada en tests/usuarios.test.js.
// El servidor aplica las mismas reglas; aquí solo sirven para avisar antes y ocultar lo que no se puede hacer.

// Igual que el servidor: mínimo 8 caracteres, con letras y números. Devuelve el error o ''.
export function errorContrasena(clave, confirmacion) {
  const c = String(clave ?? '')
  if (c.length < 8) return 'La contraseña debe tener al menos 8 caracteres.'
  if (!/\p{L}/u.test(c)) return 'La contraseña debe tener al menos una letra.'
  if (!/\d/.test(c)) return 'La contraseña debe tener al menos un número.'
  if (confirmacion !== undefined && c !== confirmacion) return 'Las dos contraseñas no coinciden.'
  return ''
}

// Nombre de usuario como lo guarda el servidor: minúsculas, sin espacios a los lados
export const normalizarUsuario = (texto) => String(texto ?? '').trim().toLowerCase()
export const usuarioValido = (texto) => /^[a-z0-9._-]{3,60}$/.test(normalizarUsuario(texto))

// Qué puede hacer el usuario actual (actor) con otro usuario (objetivo)
export function accionesSobre(objetivo, actor, puede) {
  const esAdminObjetivo = objetivo?.rol?.codigo === 'admin'
  const tocable = !esAdminObjetivo || !!actor?.es_admin
  const esElMismo = objetivo?.id_usuario === actor?.id_usuario
  return {
    editar: tocable && !!puede.editar,
    cambiarRolYAlmacenes: tocable && !!puede.editar && !esElMismo,
    contrasena: tocable && !!puede.editar,
    desactivar: tocable && !!puede.eliminar && !esElMismo && objetivo?.estado,
    activar: tocable && !!puede.editar && !esElMismo && !objetivo?.estado,
  }
}

// ── Matriz de permisos de un rol ──

// Acciones que aparecen en el catálogo, en un orden fijo para las columnas
const ORDEN_ACCIONES = ['ver', 'crear', 'editar', 'eliminar', 'aprobar', 'exportar']
export function columnasAcciones(catalogo) {
  const presentes = new Set()
  for (const modulos of Object.values(catalogo ?? {})) for (const m of modulos) for (const p of m.permisos) presentes.add(p.accion)
  return ORDEN_ACCIONES.filter((a) => presentes.has(a)).concat([...presentes].filter((a) => !ORDEN_ACCIONES.includes(a)))
}

const idDe = (modulo, accion) => modulo.permisos.find((p) => p.accion === accion)?.id_permiso

// Marcar o desmarcar una acción. Marcar cualquier acción marca también «ver»; quitar «ver» quita todas.
// Devuelve un Set nuevo.
export function alternarPermiso(seleccion, modulo, accion) {
  const nueva = new Set(seleccion)
  const id = idDe(modulo, accion)
  if (id === undefined) return nueva
  const ver = idDe(modulo, 'ver')
  if (nueva.has(id)) {
    if (accion === 'ver') modulo.permisos.forEach((p) => nueva.delete(p.id_permiso))
    else nueva.delete(id)
  } else {
    nueva.add(id)
    if (ver !== undefined) nueva.add(ver)
  }
  return nueva
}

// Todo el módulo: si ya tiene todas, las quita; si no, las marca todas
export function alternarModulo(seleccion, modulo) {
  const nueva = new Set(seleccion)
  const ids = modulo.permisos.map((p) => p.id_permiso)
  const todas = ids.every((id) => nueva.has(id))
  ids.forEach((id) => (todas ? nueva.delete(id) : nueva.add(id)))
  return nueva
}

export function estadoModulo(seleccion, modulo) {
  const marcadas = modulo.permisos.filter((p) => seleccion.has(p.id_permiso)).length
  return marcadas === 0 ? 'ninguno' : marcadas === modulo.permisos.length ? 'todos' : 'algunos'
}
