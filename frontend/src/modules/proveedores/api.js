import http from '@/api/http'

// Desactivar y reactivar se hacen con actualizarProveedor(id, { activo: false | true }).
export const crearProveedor = (datos) => http.post('proveedores', datos).then((r) => r.data)
export const actualizarProveedor = (id, datos) => http.put(`proveedores/${id}`, datos).then((r) => r.data)