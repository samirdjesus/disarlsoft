import http from '@/api/http'

// Productos del proveedor con costo de referencia y existencias del almacén
export const productosProveedor = (params) => http.get('compras/productos', { params }).then((r) => r.data)

// Órdenes de compra
export const consultarOrden = (id) => http.get(`ordenes-compra/${id}`).then((r) => r.data)
export const listarOrdenesAbiertas = (params) =>
  http.get('ordenes-compra', { params: { ...params, estado: 'abierta', sin_factura: 1, per_page: 100 } }).then((r) => r.data.data)
export const crearOrden = (datos) => http.post('ordenes-compra', datos).then((r) => r.data)
export const editarOrden = (id, datos) => http.put(`ordenes-compra/${id}`, datos).then((r) => r.data)
export const anularOrden = (id, motivo) => http.post(`ordenes-compra/${id}/anular`, { motivo }).then((r) => r.data)

// El PDF va por axios para enviar el token; se abre en una pestaña nueva
export async function abrirPdfOrden(id) {
  const ventana = window.open('', '_blank') // se abre ya, con el clic, para que el navegador no la bloquee
  try {
    const { data } = await http.get(`ordenes-compra/${id}/pdf`, { responseType: 'blob', timeout: 60000 })
    const url = URL.createObjectURL(data)
    if (ventana) ventana.location.href = url
    else window.location.href = url
    setTimeout(() => URL.revokeObjectURL(url), 60000)
  } catch (e) {
    ventana?.close()
    if (e.response?.data instanceof Blob) {
      try {
        e.response.data = JSON.parse(await e.response.data.text())
      } catch {
        e.response.data = null
      }
    }
    throw e
  }
}

// Facturas
export const consultarFactura = (id) => http.get(`facturas/${id}`).then((r) => r.data)
export const registrarFactura = (datos) => http.post('facturas', datos).then((r) => r.data)
export const editarFactura = (id, datos) => http.put(`facturas/${id}`, datos).then((r) => r.data)
export const anularFactura = (id, motivo) => http.post(`facturas/${id}/anular`, { motivo }).then((r) => r.data)
export const guardarRenglon = (id, datos) => http.post(`facturas/${id}/detalles`, datos).then((r) => r.data)
export const editarRenglon = (id, idDetalle, datos) => http.put(`facturas/${id}/detalles/${idDetalle}`, datos).then((r) => r.data)
export const quitarRenglon = (id, idDetalle) => http.delete(`facturas/${id}/detalles/${idDetalle}`).then((r) => r.data)
export const copiarOrden = (id) => http.post(`facturas/${id}/copiar-orden`).then((r) => r.data)

// Recibir compra
export const comparativo = (id) => http.get(`facturas/${id}/comparativo`).then((r) => r.data)
export const procesarFactura = (id) => http.post(`facturas/${id}/procesar`).then((r) => r.data)

// Novedades
export const resolverNovedad = (id, accion, nota) => http.post(`novedades/${id}/resolver`, { accion, nota }).then((r) => r.data)

// Proveedores activos (catálogo propio de compras; no exige el permiso de Administración)
export const listarProveedores = () => http.get('compras/proveedores').then((r) => r.data)
