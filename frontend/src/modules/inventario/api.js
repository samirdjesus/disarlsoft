import http from '@/api/http'
import { hoyISO } from '@/modules/ventas/fechas'
import { nombreArchivo } from './inventario'

// Existencias (sin costos) y stock mínimo
export const buscarProductos = (params) => http.get('inventario/productos', { params }).then((r) => r.data)
export const guardarStockMinimo = (datos) => http.post('inventario/stock-minimo', datos).then((r) => r.data)

// Descarga el CSV con los filtros actuales. Va por axios para enviar el token.
export async function exportarExistencias(idAlmacen, params) {
  let respuesta
  try {
    respuesta = await http.get(`inventario/stock/${idAlmacen}/exportar`, { params, responseType: 'blob', timeout: 120000 })
  } catch (e) {
    // Con responseType blob el error también llega como blob: se lee para que mensajeError lo entienda
    if (e.response?.data instanceof Blob) {
      try {
        e.response.data = JSON.parse(await e.response.data.text())
      } catch {
        e.response.data = null
      }
    }
    throw e
  }
  // Content-Disposition solo llega si CORS la expone; si no, se arma el mismo nombre aquí
  const nombre = nombreArchivo(respuesta.headers['content-disposition'], `existencias-almacen-${idAlmacen}-${hoyISO()}.csv`)
  const url = URL.createObjectURL(respuesta.data)
  const enlace = Object.assign(document.createElement('a'), { href: url, download: nombre })
  document.body.appendChild(enlace)
  enlace.click()
  enlace.remove()
  URL.revokeObjectURL(url)
}

// Ajustes con aprobación
export const listarMotivosAjuste = () => http.get('inventario/ajustes/motivos').then((r) => r.data)
export const solicitarAjuste = (datos) => http.post('inventario/ajustes', datos).then((r) => r.data)
export const aprobarAjuste = (id, comentario) => http.post(`inventario/ajustes/${id}/aprobar`, { comentario }).then((r) => r.data)
export const rechazarAjuste = (id, comentario) => http.post(`inventario/ajustes/${id}/rechazar`, { comentario }).then((r) => r.data)
export const anularAjuste = (id) => http.post(`inventario/ajustes/${id}/anular`).then((r) => r.data)

// Tomas físicas
export const abrirToma = (datos) => http.post('inventario/tomas', datos).then((r) => r.data)
export const alcancesToma = () => http.get('inventario/tomas/alcances').then((r) => r.data)
export const consultarToma = (id) => http.get(`inventario/tomas/${id}`).then((r) => r.data)
export const registrarConteo = (id, datos) => http.post(`inventario/tomas/${id}/conteo`, datos).then((r) => r.data)
export const cerrarToma = (id) => http.post(`inventario/tomas/${id}/cerrar`).then((r) => r.data)
export const anularToma = (id, motivo) => http.post(`inventario/tomas/${id}/anular`, { motivo }).then((r) => r.data)
