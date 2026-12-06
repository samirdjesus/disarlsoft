import http from '@/api/http'

export const almacenesDestino = () => http.get('traslados/almacenes').then((r) => r.data)
export const consultarTraslado = (id) => http.get(`traslados/${id}`).then((r) => r.data)
export const misBorradores = () => http.get('traslados/borradores').then((r) => r.data)
export const guardarBorrador = (datos) => http.post('traslados/borrador', datos).then((r) => r.data)
export const eliminarBorrador = (id) => http.delete(`traslados/borrador/${id}`).then((r) => r.data)
export const despacharTraslado = (id) => http.post(`traslados/${id}/despachar`).then((r) => r.data)
export const recibirTraslado = (id, datos) => http.post(`traslados/${id}/recibir`, datos).then((r) => r.data)
export const anularTraslado = (id, motivo) => http.post(`traslados/${id}/anular`, { motivo }).then((r) => r.data)
