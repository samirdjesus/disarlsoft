import http from '@/api/http'

// Usuarios
export const rolesAsignables = () => http.get('usuarios/roles').then((r) => r.data)
export const almacenesAsignables = () => http.get('usuarios/almacenes-disponibles').then((r) => r.data)
export const crearUsuario = (datos) => http.post('usuarios', datos).then((r) => r.data)
export const editarUsuario = (id, datos) => http.put(`usuarios/${id}`, datos).then((r) => r.data)
export const cambiarContrasena = (id, contrasena, confirmacion) =>
  http.put(`usuarios/${id}/contrasena`, { contrasena, contrasena_confirmation: confirmacion }).then((r) => r.data)
export const activarUsuario = (id) => http.post(`usuarios/${id}/activar`).then((r) => r.data)
export const desactivarUsuario = (id) => http.post(`usuarios/${id}/desactivar`).then((r) => r.data)

// Roles
export const listarRoles = () => http.get('roles').then((r) => r.data)
export const consultarRol = (id) => http.get(`roles/${id}`).then((r) => r.data)
export const catalogoPermisos = () => http.get('roles/catalogo-permisos').then((r) => r.data)
export const crearRol = (datos) => http.post('roles', datos).then((r) => r.data)
export const editarRol = (id, datos) => http.put(`roles/${id}`, datos).then((r) => r.data)
export const eliminarRol = (id) => http.delete(`roles/${id}`).then((r) => r.data)
export const guardarPermisosRol = (id, idPermisos) => http.put(`roles/${id}/permisos`, { id_permisos: idPermisos }).then((r) => r.data)

// Almacenes
export const listarAlmacenes = () => http.get('almacenes').then((r) => r.data)
export const crearAlmacen = (datos) => http.post('almacenes', datos).then((r) => r.data)
export const editarAlmacen = (id, datos) => http.put(`almacenes/${id}`, datos).then((r) => r.data)
