import { test, mock, beforeEach, afterEach } from 'node:test'
import assert from 'node:assert/strict'
import { useVentasAbiertas } from '../src/modules/ventas/useVentasAbiertas.js'
import { agregarProducto, cambiarCantidad, quitarProducto } from '../src/modules/ventas/carrito.js'

const shampoo = { id_producto: 1, cod_producto: '7701', nombre_producto: 'Shampoo', precio_unitario: 9880 }
const crema = { id_producto: 2, cod_producto: '7702', nombre_producto: 'Crema', precio_unitario: 5000 }

const soltar = () => new Promise((r) => setImmediate(r))
const errorHttp = (status, data = {}) => Object.assign(new Error(`HTTP ${status}`), { response: { status, data } })

// Servidor falso con todo lo que usa la pantalla
function servidor({ borradores = [], catalogo = [shampoo, crema] } = {}) {
  const s = {
    guardados: [], eliminados: [], cobros: [], consultasProductos: [],
    borradores, catalogo,
    fallarGuardado: null, respuestaCobro: null,
    siguienteId: 200,
  }
  s.api = {
    listarBorradores: async () => s.borradores,
    buscarProductos: async (params) => {
      s.consultasProductos.push(params)
      const ids = String(params.ids).split(',').map(Number)
      return s.catalogo.filter((p) => ids.includes(p.id_producto))
    },
    guardarBorrador: async (payload) => {
      s.guardados.push(payload)
      if (s.fallarGuardado) throw s.fallarGuardado
      return { id_venta: payload.id_venta ?? s.siguienteId++, productos_bajo_minimo: s.bajoMinimo ?? [] }
    },
    eliminarBorrador: async (id) => { s.eliminados.push(id) },
    cobrarVenta: async (datos) => {
      s.cobros.push(datos)
      if (s.respuestaCobro instanceof Error) throw s.respuestaCobro
      return s.respuestaCobro ?? { id_venta: datos.id_venta, doc_venta: 1001, total: 0, cambio: 0 }
    },
  }
  return s
}

const borrador = (id, idAlmacen, detalles) => ({
  id_venta: id, id_almacen: idAlmacen, id_vendedor: 4, cliente: null,
  descuento_porcentaje: '0.00', descuento_valor: '0.00',
  detalles: detalles.map(([id_producto, cantidad]) => ({ id_producto, cantidad: String(cantidad), descuento_porcentaje: '0.00', descuento_valor: '0.00' })),
})

const crear = (s, almacen = 1) =>
  useVentasAbiertas({ api: s.api, idAlmacen: () => almacen, idVendedorPorDefecto: () => 4, espera: 700 })

beforeEach(() => mock.timers.enable({ apis: ['setTimeout'] }))
afterEach(() => mock.timers.reset())

test('sin borradores guardados abre una venta nueva y vacía', async () => {
  const v = crear(servidor())
  await v.recuperar()

  assert.equal(v.entradas.value.length, 1)
  assert.equal(v.activa.value.venta.items.length, 0)
  assert.equal(v.activa.value.venta.id_almacen, 1)
  assert.equal(v.activa.value.venta.id_vendedor, 4)
})

test('recupera los borradores del almacén activo con los precios de hoy, e ignora los de otros almacenes', async () => {
  const s = servidor({
    borradores: [
      borrador(31, 1, [[1, 3]]), // el más reciente primero, como lo entrega el servidor
      borrador(30, 1, [[2, 1]]),
      borrador(29, 2, [[1, 5]]), // otro almacén
    ],
  })
  const v = crear(s)
  await v.recuperar()

  assert.equal(v.entradas.value.length, 2)
  assert.deepEqual(v.entradas.value.map((e) => e.venta.id_venta), [30, 31], 'del más antiguo al más nuevo')
  assert.equal(v.activa.value.venta.id_venta, 31)
  assert.equal(v.entradas.value[1].venta.items[0].cantidad, 3)
  assert.equal(v.entradas.value[1].venta.items[0].producto.precio_unitario, 9880)
  assert.deepEqual(s.consultasProductos[0].id_almacen, 1)
})

test('avisa de los productos que ya no se pueden vender', async () => {
  const s = servidor({ borradores: [borrador(31, 1, [[1, 1], [99, 2]])] })
  const v = crear(s)
  await v.recuperar()

  assert.equal(v.activa.value.venta.items.length, 1)
  assert.equal(v.avisosRecuperacion.value.length, 1)
  assert.match(v.avisosRecuperacion.value[0], /ya no está disponible/)
})

test('pide los productos en lotes de 100', async () => {
  const catalogo = Array.from({ length: 150 }, (_, i) => ({ id_producto: i + 1, precio_unitario: 1000 }))
  const s = servidor({ borradores: [borrador(31, 1, catalogo.map((p) => [p.id_producto, 1]))], catalogo })
  const v = crear(s)
  await v.recuperar()

  assert.equal(s.consultasProductos.length, 2)
  assert.equal(v.activa.value.venta.items.length, 150)
})

test('un cambio se guarda solo y envía producto y cantidad, sin precios', async () => {
  const s = servidor()
  const v = crear(s)
  await v.recuperar()

  v.cambiar(v.activa.value, (x) => agregarProducto(x, shampoo, 3), { inmediato: true })
  mock.timers.tick(0)
  await soltar()

  assert.equal(s.guardados.length, 1)
  assert.deepEqual(s.guardados[0].detalles, [{ id_producto: 1, cantidad: 3, descuento_porcentaje: 0, descuento_valor: 0 }])
  assert.equal(v.activa.value.estado, 'guardado')
  assert.equal(v.hayPendientes.value, false)
})

test('hayPendientes es verdadero entre el cambio y el guardado', async () => {
  const v = crear(servidor())
  await v.recuperar()

  v.cambiar(v.activa.value, (x) => agregarProducto(x, shampoo, 1))
  assert.equal(v.hayPendientes.value, true)
  assert.equal(v.activa.value.estado, 'pendiente')

  mock.timers.tick(700)
  await soltar()
  assert.equal(v.hayPendientes.value, false)
})

test('el servidor informa los productos bajo el mínimo y se guardan en la entrada', async () => {
  const s = servidor()
  s.bajoMinimo = [1]
  const v = crear(s)
  await v.recuperar()

  v.cambiar(v.activa.value, (x) => agregarProducto(x, shampoo, 1), { inmediato: true })
  mock.timers.tick(0)
  await soltar()

  assert.deepEqual(v.activa.value.bajoMinimo, [1])
})

test('varias ventas simultáneas se guardan cada una en su propio borrador', async () => {
  const s = servidor()
  const v = crear(s)
  await v.recuperar()

  const primera = v.activa.value
  v.cambiar(primera, (x) => agregarProducto(x, shampoo, 1), { inmediato: true })
  const segunda = v.abrirNueva()
  v.cambiar(segunda, (x) => agregarProducto(x, crema, 2), { inmediato: true })
  mock.timers.tick(0)
  await soltar()

  assert.equal(v.entradas.value.length, 2)
  const ids = s.guardados.map((g) => g.detalles[0].id_producto).sort()
  assert.deepEqual(ids, [1, 2])
  assert.notEqual(primera.venta.clave, segunda.venta.clave)
})

test('cobrar guarda lo último, envía el id del borrador y el pago, y cierra la pestaña', async () => {
  const s = servidor()
  const v = crear(s)
  await v.recuperar()

  const entrada = v.activa.value
  v.cambiar(entrada, (x) => agregarProducto(x, shampoo, 3)) // sin avanzar el reloj: cobrar fuerza el guardado

  const resultado = await v.cobrar(entrada, { pago: '30000' })

  assert.equal(resultado.doc_venta, 1001)
  assert.equal(s.guardados.length, 1, 'se guardó antes de cobrar')
  assert.equal(s.cobros[0].id_venta, 200)
  assert.equal(s.cobros[0].pago, 30000)
  assert.equal(s.cobros[0].autorizacion, undefined)
  assert.equal(JSON.stringify(s.cobros[0]).includes('precio'), false, 'el cobro no lleva precios')

  assert.equal(v.entradas.value.length, 1, 'quedó una venta nueva y vacía')
  assert.notEqual(v.activa.value.venta.clave, entrada.venta.clave)
  assert.equal(v.activa.value.venta.items.length, 0)

  mock.timers.tick(5000)
  await soltar()
  assert.equal(s.guardados.length, 1, 'la venta cobrada no se vuelve a guardar')
})

test('cobrar con autorización de administrador la envía al servidor', async () => {
  const s = servidor()
  const v = crear(s)
  await v.recuperar()
  v.cambiar(v.activa.value, (x) => agregarProducto(x, shampoo, 1))

  await v.cobrar(v.activa.value, { autorizacion: { nom_usuario: 'admin', contrasena: 'secreta' } })

  assert.deepEqual(s.cobros[0].autorizacion, { nom_usuario: 'admin', contrasena: 'secreta' })
  assert.equal(s.cobros[0].pago, undefined, 'sin pago indicado, el servidor usa el total')
})

test('si el servidor pide autorización, el error sube y la venta sigue abierta', async () => {
  const s = servidor()
  s.respuestaCobro = errorHttp(422, { requiere_autorizacion: true, lineas_bajo_minimo: [{ id_producto: 1 }] })
  const v = crear(s)
  await v.recuperar()
  const entrada = v.activa.value
  v.cambiar(entrada, (x) => agregarProducto(x, shampoo, 1))

  await assert.rejects(() => v.cobrar(entrada), (e) => e.response.data.requiere_autorizacion === true)

  assert.equal(v.entradas.value.length, 1)
  assert.equal(v.activa.value, entrada)
  assert.equal(entrada.venta.items.length, 1, 'el carrito no se pierde')
})

test('si la venta no se pudo guardar, no se cobra', async () => {
  const s = servidor()
  s.fallarGuardado = new Error('Network Error')
  const v = crear(s)
  await v.recuperar()
  const entrada = v.activa.value
  v.cambiar(entrada, (x) => agregarProducto(x, shampoo, 1))

  await assert.rejects(() => v.cobrar(entrada), /no se pudo guardar/)

  assert.equal(s.cobros.length, 0)
  assert.equal(v.entradas.value.length, 1)
})

test('descartar elimina el borrador del servidor y deja una venta nueva', async () => {
  const s = servidor()
  const v = crear(s)
  await v.recuperar()
  const entrada = v.activa.value
  v.cambiar(entrada, (x) => agregarProducto(x, shampoo, 1))
  await v.guardarTodasYa()

  await v.descartar(entrada)

  assert.deepEqual(s.eliminados, [200])
  assert.equal(v.entradas.value.length, 1)
  assert.equal(v.activa.value.venta.items.length, 0)
})

test('descartar una venta que nunca se guardó no llama al servidor', async () => {
  const s = servidor()
  const v = crear(s)
  await v.recuperar()

  await v.descartar(v.activa.value)

  assert.equal(s.eliminados.length, 0)
})

test('quitar la pestaña activa activa la vecina', async () => {
  const s = servidor({ borradores: [borrador(31, 1, [[1, 1]]), borrador(30, 1, [[2, 1]])] })
  const v = crear(s)
  await v.recuperar()
  assert.deepEqual(v.entradas.value.map((e) => e.venta.id_venta), [30, 31])

  v.quitar(v.activa.value) // la activa era la 31
  assert.equal(v.activa.value.venta.id_venta, 30)
})

test('elegir cambia la pestaña activa', async () => {
  const v = crear(servidor())
  await v.recuperar()
  const primera = v.activa.value
  const segunda = v.abrirNueva()
  assert.equal(v.activa.value, segunda)

  v.elegir(primera)
  assert.equal(v.activa.value, primera)
})

test('si el borrador se cobró en otra pestaña del navegador, la entrada se marca como perdida', async () => {
  const s = servidor({ borradores: [borrador(31, 1, [[1, 1]])] })
  const v = crear(s)
  await v.recuperar()

  s.fallarGuardado = errorHttp(422, { message: 'Este borrador no existe o ya fue cobrado.' })
  v.cambiar(v.activa.value, (x) => cambiarCantidad(x, 1, 5))
  mock.timers.tick(700)
  await soltar()

  assert.equal(v.activa.value.perdida, true)
  assert.equal(v.activa.value.estado, 'perdido')
})

test('cerrarTodas detiene todo guardado pendiente', async () => {
  const s = servidor()
  const v = crear(s)
  await v.recuperar()
  v.cambiar(v.activa.value, (x) => quitarProducto(agregarProducto(x, shampoo, 1), 99))

  v.cerrarTodas()
  mock.timers.tick(5000)
  await soltar()

  assert.equal(s.guardados.length, 0)
  assert.equal(v.entradas.value.length, 0)
})
// ─── Pago por transferencia: la venta espera la validación ──────────

test('cobrar por transferencia deja la pestaña abierta en espera y sin guardado automático', async () => {
  const s = servidor()
  const v = crear(s)
  await v.recuperar()
  const entrada = v.activa.value
  v.cambiar(entrada, (x) => agregarProducto(x, shampoo, 1), { inmediato: true })
  await soltar()

  s.respuestaCobro = { id_venta: 200, estado: 'por_validar', pago_transferencia: { id_pago: 7, estado: 'pendiente' } }
  const r = await v.cobrar(entrada, { medioPago: 'transferencia' })

  assert.equal(r.estado, 'por_validar')
  assert.equal(s.cobros.at(-1).medio_pago, 'transferencia')
  assert.equal(v.entradas.value.length, 1)
  assert.deepEqual(entrada.esperando, { id_pago: 7, estado: 'pendiente' })

  const guardadosAntes = s.guardados.length
  v.cambiar(entrada, (x) => agregarProducto(x, crema, 1), { inmediato: true })
  mock.timers.tick(5000)
  await soltar()
  assert.equal(s.guardados.length, guardadosAntes) // ya no se guarda: está esperando
  await assert.rejects(() => v.descartar(entrada), /forma de pago/)
})

test('cobro mixto envía la parte transferida', async () => {
  const s = servidor()
  const v = crear(s)
  await v.recuperar()
  v.cambiar(v.activa.value, (x) => agregarProducto(x, shampoo, 1), { inmediato: true })
  await soltar()
  s.respuestaCobro = { id_venta: 200, estado: 'por_validar', pago_transferencia: { id_pago: 8, estado: 'pendiente' } }
  await v.cobrar(v.activa.value, { medioPago: 'mixto', valorTransferencia: '5000', pago: 6000 })

  assert.equal(s.cobros.at(-1).medio_pago, 'mixto')
  assert.equal(s.cobros.at(-1).valor_transferencia, 5000)
  assert.equal(s.cobros.at(-1).pago, 6000)
})

test('una venta que esperaba transferencia se recupera en espera; reanudar vuelve a guardar', async () => {
  const s = servidor({ borradores: [{ ...borrador(90, 1, [[1, 2]]), estado: 'por_validar', pago_transferencia: { id_pago: 3, estado: 'dudoso' } }] })
  const v = crear(s)
  await v.recuperar()
  const entrada = v.activa.value

  assert.equal(entrada.esperando.estado, 'dudoso')
  v.cambiar(entrada, (x) => cambiarCantidad(x, 1, 5))
  mock.timers.tick(5000)
  await soltar()
  assert.equal(s.guardados.length, 0)

  v.actualizarEspera(entrada, { estado: 'pendiente', motivo: null })
  assert.equal(entrada.esperando.estado, 'pendiente')

  v.reanudar(entrada)
  assert.equal(entrada.esperando, null)
  v.cambiar(entrada, (x) => cambiarCantidad(x, 1, 3))
  mock.timers.tick(5000)
  await soltar()
  assert.equal(s.guardados.at(-1).id_venta, 90)
})
