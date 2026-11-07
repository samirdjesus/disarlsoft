import http from '@/api/http'

// Desactivar y reactivar se hacen con actualizarCliente(id, { activo: false | true }).
export const crearCliente = (datos) => http.post('clientes', datos).then((r) => r.data)
export const actualizarCliente = (id, datos) => http.put(`clientes/${id}`, datos).then((r) => r.data)