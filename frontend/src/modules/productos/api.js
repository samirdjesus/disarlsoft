import http from '@/api/http'

// El listado lo resuelve useListado('productos'); aquí van las operaciones de escritura.
export const crearProducto = (datos) => http.post('productos', datos).then((r) => r.data)
export const actualizarProducto = (id, datos) => http.put(`productos/${id}`, datos).then((r) => r.data)
export const desactivarProducto = (id) => http.delete(`productos/${id}`)
export const reactivarProducto = (id) => http.patch(`productos/${id}/reactivar`)