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
