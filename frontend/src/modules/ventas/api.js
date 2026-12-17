import http from '@/api/http'

// Listas para vender: solo lo necesario, sin costos (ver VentaCatalogosController)
export const buscarProductos = (params) => http.get('ventas/productos', { params }).then((r) => r.data)
export const listarVendedores = (idAlmacen) => http.get('ventas/vendedores', { params: { id_almacen: idAlmacen } }).then((r) => r.data)
export const buscarClientes = (buscar) => http.get('ventas/clientes', { params: { buscar } }).then((r) => r.data)

// Ventas en curso (borradores) y cobro
export const listarBorradores = () => http.get('ventas/borradores').then((r) => r.data)
export const guardarBorrador = (datos) => http.post('ventas/borrador', datos).then((r) => r.data)
export const eliminarBorrador = (id) => http.delete(`ventas/borrador/${id}`)
export const cobrarVenta = (datos) => http.post('ventas/cobrar', datos).then((r) => r.data)

// Ventas ya cobradas: consulta, detalle y anulación (devuelve las existencias)
export const consultarVenta = (id) => http.get(`ventas/${id}`).then((r) => r.data)
export const anularVenta = (id) => http.post(`ventas/${id}/anular`).then((r) => r.data)

// Pagos por transferencia: la venta espera hasta que la notificación del banco (o una persona) lo valide
export const consultarPagoTransferencia = (id) => http.get(`pagos-transferencia/${id}`).then((r) => r.data)
export const revisarTransferencias = () => http.post('pagos-transferencia/revisar').then((r) => r.data)
export const cancelarPagoTransferencia = (id) => http.post(`pagos-transferencia/${id}/cancelar`).then((r) => r.data)
export function subirComprobante(id, archivo) {
  const datos = new FormData()
  datos.append('comprobante', archivo)
  return http.post(`pagos-transferencia/${id}/comprobante`, datos, { timeout: 60000 }).then((r) => r.data)
}
// El comprobante va por axios (lleva el token); se abre en una pestaña nueva
export async function abrirComprobante(id) {
  const ventana = window.open('', '_blank')
  try {
    const { data } = await http.get(`pagos-transferencia/${id}/comprobante`, { responseType: 'blob', timeout: 60000 })
    const url = URL.createObjectURL(data)
    if (ventana) ventana.location.href = url
    else window.location.href = url
    setTimeout(() => URL.revokeObjectURL(url), 60000)
  } catch (e) {
    ventana?.close()
    throw e
  }
}
export const candidatasPago = (id) => http.get(`pagos-transferencia/${id}/candidatas`).then((r) => r.data)
// Comprobante frente a las notificaciones candidatas (si no se ha leído, el servidor lo lee primero)
export const compararComprobante = (id) => http.get(`pagos-transferencia/${id}/comparacion`).then((r) => r.data)
export const leerComprobanteDeNuevo = (id) => http.post(`pagos-transferencia/${id}/comprobante/leer`).then((r) => r.data)
export const guardarDatosComprobante = (id, datos) => http.put(`pagos-transferencia/${id}/comprobante/datos`, datos).then((r) => r.data)
export const validarPago = (id, nota, idNotificacion) =>
  http.post(`pagos-transferencia/${id}/validar`, { nota, id_notificacion: idNotificacion || null }).then((r) => r.data)
export const rechazarPago = (id, nota) => http.post(`pagos-transferencia/${id}/rechazar`, { nota }).then((r) => r.data)
