// Las ventas que el cajero tiene abiertas a la vez (las "pestañas" de la pantalla de ventas).
//
// Une tres piezas: carrito.js (qué lleva cada venta), autoguardado.js (que llegue a la base de
// datos sola) y la API. La pantalla solo pinta y llama a estas funciones.
//
// `api` se recibe de afuera para poder probar todo con un servidor falso.

import { computed, reactive, ref } from 'vue'
import { aPayload, desdeBorrador, nuevaVenta } from './carrito.js'
import { crearAutoguardado } from './autoguardado.js'

const LOTE_PRODUCTOS = 100 // el servidor atiende hasta 100 productos por consulta (ids=...)

export function useVentasAbiertas({ api, idAlmacen, idVendedorPorDefecto = () => null, espera }) {
  const entradas = ref([]) // cada una: { venta, numero, estado, detalle, bajoMinimo, perdida, esperando }
  const claveActiva = ref(null)
  const avisosRecuperacion = ref([]) // productos que ya no se pueden vender en borradores recuperados
  const autos = new Map() // clave de la venta → su guardado automático (no necesita ser reactivo)
  let contador = 0

  const activa = computed(() => entradas.value.find((e) => e.venta.clave === claveActiva.value) ?? null)
  const hayPendientes = computed(() => entradas.value.some((e) => e.estado !== 'guardado'))

  // ─── Alta y baja de pestañas ────────────────────────────────────

  // esperando: el pago por transferencia que la venta espera (null si es una venta normal). Una venta
  // que espera no se puede modificar: no tiene guardado automático.
  function registrar(venta, { esperando = null } = {}) {
    // reactive(): los avisos del guardado automático modifican esta misma entrada y la pantalla se entera
    const entrada = reactive({
      venta,
      numero: ++contador,
      estado: 'guardado',
      detalle: null,
      bajoMinimo: [], // ids de productos por debajo del valor mínimo (lo informa el servidor al guardar)
      perdida: false,
      esperando,
    })

    if (!esperando) activarGuardado(entrada)
    entradas.value.push(entrada)
    return entrada
  }

  function activarGuardado(entrada) {
    const { venta } = entrada
    autos.set(
      venta.clave,
      crearAutoguardado({
        guardar: api.guardarBorrador,
        eliminar: api.eliminarBorrador,
        idVenta: venta.id_venta,
        espera,
        alCambiarEstado: (estado, detalle) => {
          entrada.estado = estado
          entrada.detalle = detalle ?? null
        },
        alGuardar: (respuesta) => {
          entrada.bajoMinimo = respuesta.productos_bajo_minimo ?? []
        },
        alPerderse: () => {
          entrada.perdida = true
        },
      }),
    )
  }

  function abrirNueva() {
    const entrada = registrar(nuevaVenta({ idAlmacen: idAlmacen(), idVendedor: idVendedorPorDefecto() }))
    claveActiva.value = entrada.venta.clave
    return entrada
  }

  function quitar(entrada) {
    const { clave } = entrada.venta
    autos.get(clave)?.cancelar()
    autos.delete(clave)

    const indice = entradas.value.findIndex((e) => e.venta.clave === clave)
    entradas.value.splice(indice, 1)

    if (claveActiva.value === clave) {
      const vecina = entradas.value[Math.min(indice, entradas.value.length - 1)]
      claveActiva.value = vecina?.venta.clave ?? null
    }
    if (entradas.value.length === 0) abrirNueva() // siempre hay una venta lista para atender
  }

  function elegir(entrada) {
    claveActiva.value = entrada.venta.clave
  }

  // ─── Recuperar lo que quedó guardado (cierre del navegador, corte de luz) ────

  async function productosDe(borradores) {
    const ids = [...new Set(borradores.flatMap((b) => (b.detalles ?? []).map((d) => d.id_producto)))]
    const productos = []
    for (let i = 0; i < ids.length; i += LOTE_PRODUCTOS) {
      const lote = ids.slice(i, i + LOTE_PRODUCTOS)
      productos.push(...(await api.buscarProductos({ ids: lote.join(','), id_almacen: idAlmacen() })))
    }
    return productos
  }

  async function recuperar() {
    for (const e of [...entradas.value]) quitarSinReponer(e)
    avisosRecuperacion.value = []

    const todos = await api.listarBorradores()
    const borradores = todos.filter((b) => Number(b.id_almacen) === Number(idAlmacen()))
    const productos = borradores.length ? await productosDe(borradores) : []

    // Del más antiguo al más nuevo: las pestañas quedan en el orden en que se empezaron
    for (const borrador of [...borradores].reverse()) {
      const { venta, perdidos } = desdeBorrador(borrador, productos)
      // La que espera una transferencia vuelve en espera (sin guardado: ya no se puede modificar)
      registrar(venta, { esperando: borrador.estado === 'por_validar' ? (borrador.pago_transferencia ?? { estado: 'pendiente' }) : null })
      for (const p of perdidos) {
        avisosRecuperacion.value.push(
          `${p.nombre_producto ?? `El producto ${p.id_producto}`} ya no está disponible y se quitó de la venta.`,
        )
      }
    }

    if (entradas.value.length === 0) abrirNueva()
    else claveActiva.value = entradas.value.at(-1).venta.clave
  }

  function quitarSinReponer(entrada) {
    autos.get(entrada.venta.clave)?.cancelar()
    autos.delete(entrada.venta.clave)
    entradas.value.splice(entradas.value.indexOf(entrada), 1)
  }

  // ─── Cambios en la venta ────────────────────────────────────────

  // cambio: función de carrito.js (agregarProducto, cambiarCantidad, ...) ya con sus argumentos puestos.
  // inmediato: para agregar o quitar productos, que se guarden sin esperar.
  function cambiar(entrada, cambio, { inmediato = false } = {}) {
    entrada.venta = cambio(entrada.venta)
    autos.get(entrada.venta.clave)?.programar(entrada.venta, { inmediato })
  }

  async function guardarTodasYa() {
    const resultados = await Promise.all([...autos.values()].map((a) => a.guardarYa()))
    return resultados.every(Boolean)
  }

  // ─── Cobrar y descartar ─────────────────────────────────────────

  // Guarda lo último, cobra y cierra la pestaña. Si algo falla, la venta sigue abierta y el error sube.
  // Con transferencia (toda o parte), el servidor deja la venta "por validar": la pestaña queda
  // abierta, en espera, hasta que el pago se valide (o el cajero cambie la forma de pago).
  async function cobrar(entrada, { pago = null, autorizacion = null, medioPago = 'efectivo', valorTransferencia = null, canalTransferencia = null } = {}) {
    const auto = autos.get(entrada.venta.clave)

    const guardada = await auto.guardarYa()
    if (!guardada) {
      throw new Error(
        entrada.detalle?.mensaje ?? 'La venta no se pudo guardar. Revisa la conexión e intenta de nuevo.',
      )
    }

    const datos = { ...aPayload(entrada.venta), id_venta: auto.idVenta() }
    if (pago !== null && pago !== '') datos.pago = Number(pago)
    if (autorizacion) datos.autorizacion = autorizacion
    if (medioPago !== 'efectivo') datos.medio_pago = medioPago
    if (medioPago === 'mixto') datos.valor_transferencia = Number(valorTransferencia)
    if (medioPago !== 'efectivo') datos.canal_transferencia = canalTransferencia

    const resultado = await api.cobrarVenta(datos)
    if (resultado.estado === 'por_validar') {
      auto.cancelar()
      autos.delete(entrada.venta.clave)
      entrada.venta = { ...entrada.venta, id_venta: resultado.id_venta }
      entrada.esperando = resultado.pago_transferencia
    } else {
      quitar(entrada)
    }
    return resultado
  }

  // Lo que informa el servidor sobre el pago que espera una venta (la pantalla lo consulta seguido)
  function actualizarEspera(entrada, pago) {
    if (entrada.esperando) entrada.esperando = { ...entrada.esperando, ...pago }
  }

  // El cajero cambió la forma de pago: la venta volvió a ser un borrador y se puede modificar
  function reanudar(entrada) {
    entrada.esperando = null
    activarGuardado(entrada)
  }

  // Descarta la venta completa, también en el servidor
  async function descartar(entrada) {
    if (entrada.esperando) throw new Error('Esta venta espera una transferencia: primero cámbiale la forma de pago.')
    const auto = autos.get(entrada.venta.clave)
    await auto.guardarYa() // si había un guardado en marcha, que termine para conocer el id
    const id = auto.idVenta()

    if (id !== null) {
      try {
        await api.eliminarBorrador(id)
      } catch (e) {
        if (e?.response?.status !== 404) throw e
      }
    }
    quitar(entrada)
  }

  // Al salir de la pantalla: nada de lo pendiente se pierde y se liberan los temporizadores
  function cerrarTodas() {
    for (const auto of autos.values()) auto.cancelar()
    autos.clear()
    entradas.value = []
    claveActiva.value = null
  }

  return {
    entradas, activa, claveActiva, hayPendientes, avisosRecuperacion,
    abrirNueva, elegir, recuperar, cambiar, cobrar, descartar, quitar, guardarTodasYa, cerrarTodas,
    actualizarEspera, reanudar,
  }
}