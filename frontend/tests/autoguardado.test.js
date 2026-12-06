import { test, mock, beforeEach, afterEach } from 'node:test'
import assert from 'node:assert/strict'
import { nuevaVenta, agregarProducto, quitarProducto } from '../src/modules/ventas/carrito.js'
import { crearAutoguardado, clasificarError } from '../src/modules/ventas/autoguardado.js'

const shampoo = { id_producto: 1, precio_unitario: 9880 }
const crema = { id_producto: 2, precio_unitario: 5000 }

const venta = (...productos) => productos.reduce((v, p) => agregarProducto(v, p, 1), nuevaVenta({ idAlmacen: 1 }))

// Deja correr las promesas pendientes (los temporizadores falsos no las afectan)
const soltar = () => new Promise((r) => setImmediate(r))

const errorHttp = (status, data = {}) => Object.assign(new Error(`HTTP ${status}`), { response: { status, data } })
const errorDeRed = () => new Error('Network Error') // sin response

// Servidor falso: cada guardado queda en `llamadas` y se resuelve a mano o solo
function servidor({ manual = false } = {}) {
  const llamadas = []
  const eliminadas = []
  let siguienteId = 100
  let fallos = []

  const s = {
    llamadas,
    eliminadas,
    fallarCon: (...errores) => { fallos = errores },
    guardar: (payload) => {
      llamadas.push(payload)
      if (fallos.length) return Promise.reject(fallos.shift())
      const id = payload.id_venta ?? siguienteId++
      const respuesta = { id_venta: id, total: 0, requiere_autorizacion: false }
      if (!manual) return Promise.resolve(respuesta)
      return new Promise((resolve) => { s.resolverUltimo = () => resolve(respuesta) })
    },
    eliminar: (id) => { eliminadas.push(id); return Promise.resolve() },
  }
  return s
}

const crear = (s, extra = {}) => {
  const estados = []
  const a = crearAutoguardado({
    guardar: s.guardar,
    eliminar: s.eliminar,
    espera: 700,
    alCambiarEstado: (e) => estados.push(e),
    ...extra,
  })
  return { a, estados }
}

beforeEach(() => mock.timers.enable({ apis: ['setTimeout'] }))
afterEach(() => mock.timers.reset())

test('varios cambios seguidos se juntan en un solo guardado con el último estado', async () => {
  const s = servidor()
  const { a } = crear(s)

  a.programar(venta(shampoo))
  mock.timers.tick(300)
  a.programar(venta(shampoo, crema))
  mock.timers.tick(300)
  assert.equal(s.llamadas.length, 0, 'aún no pasó la espera completa')

  mock.timers.tick(700)
  await soltar()

  assert.equal(s.llamadas.length, 1)
  assert.deepEqual(s.llamadas[0].detalles.map((d) => d.id_producto), [1, 2])
})

test('el primer guardado crea el borrador y el siguiente lo actualiza con su id', async () => {
  const s = servidor()
  const { a } = crear(s)

  a.programar(venta(shampoo))
  mock.timers.tick(700)
  await soltar()
  assert.equal(s.llamadas[0].id_venta, null)
  assert.equal(a.idVenta(), 100)

  a.programar(venta(shampoo, crema))
  mock.timers.tick(700)
  await soltar()
  assert.equal(s.llamadas[1].id_venta, 100, 'no debe crear un segundo borrador')
})

test('nunca hay dos peticiones a la vez: un cambio durante el guardado espera y usa el id ya conocido', async () => {
  const s = servidor({ manual: true })
  const { a } = crear(s)

  a.programar(venta(shampoo))
  mock.timers.tick(700)
  await soltar()
  assert.equal(s.llamadas.length, 1) // primera petición en vuelo, sin respuesta todavía

  a.programar(venta(shampoo, crema), { inmediato: true })
  mock.timers.tick(0)
  await soltar()
  assert.equal(s.llamadas.length, 1, 'la segunda debe esperar a que termine la primera')

  s.resolverUltimo() // llega la respuesta de la primera: id 100
  await soltar()
  assert.equal(s.llamadas.length, 2)
  assert.equal(s.llamadas[1].id_venta, 100, 'la segunda ya conoce el id de la primera')
  assert.equal(s.llamadas[1].detalles.length, 2)

  s.resolverUltimo()
  await soltar()
  assert.equal(a.estado(), 'guardado')
})

test('los estados pasan por pendiente, guardando y guardado', async () => {
  const s = servidor()
  const { a, estados } = crear(s)

  a.programar(venta(shampoo))
  assert.equal(a.estado(), 'pendiente')
  mock.timers.tick(700)
  await soltar()

  assert.deepEqual(estados, ['pendiente', 'guardando', 'guardado'])
})

test('un carrito que queda vacío elimina el borrador del servidor', async () => {
  const s = servidor()
  const { a } = crear(s)

  const v = venta(shampoo)
  a.programar(v)
  mock.timers.tick(700)
  await soltar()
  assert.equal(a.idVenta(), 100)

  a.programar(quitarProducto(v, 1))
  mock.timers.tick(700)
  await soltar()

  assert.deepEqual(s.eliminadas, [100])
  assert.equal(a.idVenta(), null)
  assert.equal(a.estado(), 'guardado')
})

test('un carrito vacío que nunca se guardó no llama al servidor', async () => {
  const s = servidor()
  const { a } = crear(s)

  a.programar(nuevaVenta({ idAlmacen: 1 }))
  mock.timers.tick(700)
  await soltar()

  assert.equal(s.llamadas.length, 0)
  assert.equal(s.eliminadas.length, 0)
  assert.equal(a.estado(), 'guardado')
})

test('sin conexión reintenta solo y no pierde el cambio', async () => {
  const s = servidor()
  s.fallarCon(errorDeRed(), errorHttp(503))
  const { a, estados } = crear(s)

  a.programar(venta(shampoo))
  mock.timers.tick(700)
  await soltar()
  assert.equal(a.estado(), 'error')
  assert.equal(s.llamadas.length, 1)

  mock.timers.tick(2000) // primer reintento: sigue fallando (503)
  await soltar()
  assert.equal(s.llamadas.length, 2)
  assert.equal(a.estado(), 'error')

  mock.timers.tick(5000) // segundo reintento: ya hay servidor
  await soltar()
  assert.equal(s.llamadas.length, 3)
  assert.equal(a.estado(), 'guardado')
  assert.equal(a.idVenta(), 100)
  assert.deepEqual(s.llamadas[2].detalles, s.llamadas[0].detalles, 'se reintentó con la misma venta')
  assert.ok(estados.includes('error'))
})

test('si el cajero cambia algo mientras reintenta, se envía lo más nuevo', async () => {
  const s = servidor()
  s.fallarCon(errorDeRed())
  const { a } = crear(s)

  a.programar(venta(shampoo))
  mock.timers.tick(700)
  await soltar()
  assert.equal(a.estado(), 'error')

  a.programar(venta(shampoo, crema))
  mock.timers.tick(700)
  await soltar()

  assert.equal(s.llamadas.length, 2)
  assert.equal(s.llamadas[1].detalles.length, 2)
  assert.equal(a.estado(), 'guardado')
})

test('un rechazo de validación (422 con errores) no reintenta; el siguiente cambio sí lo intenta', async () => {
  const s = servidor()
  s.fallarCon(errorHttp(422, { message: 'Datos inválidos', errors: { detalles: ['Hay productos desactivados en la venta: Crema.'] } }))
  const { a, estados } = crear(s)

  a.programar(venta(shampoo, crema))
  mock.timers.tick(700)
  await soltar()
  assert.equal(a.estado(), 'rechazado')
  assert.ok(estados.includes('rechazado'))

  mock.timers.tick(60000)
  await soltar()
  assert.equal(s.llamadas.length, 1, 'no debe insistir con datos que el servidor rechaza')

  a.programar(venta(shampoo)) // el cajero quita el producto problemático
  mock.timers.tick(700)
  await soltar()
  assert.equal(s.llamadas.length, 2)
  assert.equal(a.estado(), 'guardado')
})

test('si el borrador ya no existe o fue cobrado, se detiene y avisa sin volver a crearlo', async () => {
  const s = servidor()
  let perdida = 0
  const { a } = crear(s, { idVenta: 55, alPerderse: () => perdida++ })

  s.fallarCon(errorHttp(422, { message: 'Este borrador no existe o ya fue cobrado.' }))
  a.programar(venta(shampoo))
  mock.timers.tick(700)
  await soltar()

  assert.equal(a.estado(), 'perdido')
  assert.equal(perdida, 1)
  assert.equal(a.idVenta(), null)

  mock.timers.tick(60000)
  await soltar()
  assert.equal(s.llamadas.length, 1, 'no reintenta')
})

test('borrador de otro usuario (403) también se trata como perdido', async () => {
  const s = servidor()
  s.fallarCon(errorHttp(403, { message: 'Este borrador pertenece a otro usuario.' }))
  const { a } = crear(s, { idVenta: 55 })

  a.programar(venta(shampoo))
  mock.timers.tick(700)
  await soltar()
  assert.equal(a.estado(), 'perdido')
})

test('guardarYa guarda de inmediato y espera: se usa antes de cobrar', async () => {
  const s = servidor()
  const { a } = crear(s)

  a.programar(venta(shampoo))
  const ok = await a.guardarYa() // sin avanzar el reloj
  assert.equal(ok, true)
  assert.equal(s.llamadas.length, 1)
  assert.equal(a.idVenta(), 100)
})

test('guardarYa devuelve false si no se pudo guardar', async () => {
  const s = servidor()
  s.fallarCon(errorDeRed())
  const { a } = crear(s)

  a.programar(venta(shampoo))
  assert.equal(await a.guardarYa(), false)
  assert.equal(a.estado(), 'error')
})

test('guardarYa espera a que termine el guardado que ya estaba en marcha', async () => {
  const s = servidor({ manual: true })
  const { a } = crear(s)

  a.programar(venta(shampoo))
  mock.timers.tick(700)
  await soltar()

  let termino = false
  const espera = a.guardarYa().then((ok) => { termino = ok })
  await soltar()
  assert.equal(termino, false)

  s.resolverUltimo()
  await espera
  assert.equal(termino, true)
  assert.equal(s.llamadas.length, 1, 'no repite un guardado que no tenía cambios nuevos')
})

test('cancelar impide cualquier guardado posterior (venta cobrada)', async () => {
  const s = servidor()
  const { a } = crear(s)

  a.programar(venta(shampoo))
  a.cancelar()
  mock.timers.tick(5000)
  await soltar()
  a.programar(venta(shampoo, crema))
  mock.timers.tick(5000)
  await soltar()

  assert.equal(s.llamadas.length, 0)
})

test('un borrador recuperado conserva su id y se actualiza, no se duplica', async () => {
  const s = servidor()
  const { a } = crear(s, { idVenta: 31 })

  a.programar({ ...venta(shampoo), id_venta: 31 })
  mock.timers.tick(700)
  await soltar()

  assert.equal(s.llamadas[0].id_venta, 31)
})

test('clasificación de errores', () => {
  assert.equal(clasificarError(errorDeRed()), 'transitorio')
  assert.equal(clasificarError(errorHttp(500)), 'transitorio')
  assert.equal(clasificarError(errorHttp(503)), 'transitorio')
  assert.equal(clasificarError(errorHttp(401)), 'transitorio') // token vencido: la sesión lo renueva
  assert.equal(clasificarError(errorHttp(429)), 'transitorio')
  assert.equal(clasificarError(errorHttp(422, { errors: { x: ['y'] } })), 'rechazado')
  assert.equal(clasificarError(errorHttp(422, { message: 'ya fue cobrado' })), 'perdido')
  assert.equal(clasificarError(errorHttp(403)), 'perdido')
})