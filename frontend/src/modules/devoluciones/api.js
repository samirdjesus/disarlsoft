import http from '@/api/http'

// De cliente
export const buscarVenta = (docVenta) => http.get('devoluciones-cliente/venta', { params: { doc_venta: docVenta } }).then((r) => r.data)
export const calcularDevolucion = (datos) => http.post('devoluciones-cliente/calcular', datos).then((r) => r.data)
export const registrarDevolucionCliente = (datos) => http.post('devoluciones-cliente', datos).then((r) => r.data)
export const consultarDevolucionCliente = (id) => http.get(`devoluciones-cliente/${id}`).then((r) => r.data)

// A proveedor
export const listarMotivos = (incluirInactivos = false) =>
  http.get('motivos-devolucion', { params: incluirInactivos ? { incluir_inactivos: 1 } : {} }).then((r) => r.data)
export const crearMotivo = (nombre) => http.post('motivos-devolucion', { nombre }).then((r) => r.data)
export const editarMotivo = (id, datos) => http.put(`motivos-devolucion/${id}`, datos).then((r) => r.data)
export const registrarDevolucionProveedor = (datos) => http.post('devoluciones-proveedor', datos).then((r) => r.data)
export const consultarDevolucionProveedor = (id) => http.get(`devoluciones-proveedor/${id}`).then((r) => r.data)
