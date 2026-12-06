import http from '@/api/http'

export const listarRelaciones = (params) => http.get('embalajes', { params }).then((r) => r.data)
export const crearRelacion = (datos) => http.post('embalajes', datos).then((r) => r.data)
export const editarRelacion = (id, datos) => http.put(`embalajes/${id}`, datos).then((r) => r.data)
export const convertir = (id, datos) => http.post(`embalajes/${id}/convertir`, datos).then((r) => r.data)
