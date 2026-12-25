<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { onBeforeRouteLeave } from 'vue-router'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { formatoMoneda, formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import * as api from './api'
import {
  agregarProducto, cambiarCantidad, elegirCliente, elegirVendedor, estaVacia,
  ponerDescuentoCarrito, ponerDescuentoLinea, quitarProducto, totales,
} from './carrito'
import { DESCUENTOS_CARRITO, DESCUENTOS_LINEA } from './precios'
import { useVentasAbiertas } from './useVentasAbiertas'
import BuscadorProductos from './BuscadorProductos.vue'
import SelectorCliente from './SelectorCliente.vue'
import CobroModal from './CobroModal.vue'
import EsperaTransferencia from './EsperaTransferencia.vue'
import { ESTADOS_PAGO, recienValidado } from './pagos'
import { sonarPagoValidado } from '@/utils/sonido'

const auth = useAuthStore()
const idAlmacen = computed(() => auth.almacenActivo?.id_almacen ?? null)

const ventas = useVentasAbiertas({
  api,
  idAlmacen: () => idAlmacen.value,
  idVendedorPorDefecto: () => auth.usuario?.id_usuario ?? null,
})
const { entradas, activa, claveActiva, avisosRecuperacion } = ventas

const buscador = ref(null)
const vendedores = ref([])
const cargando = ref(true)
const errorCarga = ref('')
const errorAccion = ref('')

// ─── Carga inicial y cambio de almacén ───────────────────────────

async function cargar() {
  cargando.value = true
  errorCarga.value = ''
  if (!idAlmacen.value) {
    cargando.value = false
    return
  }

  try {
    vendedores.value = await api.listarVendedores(idAlmacen.value)
  } catch (e) {
    errorCarga.value = mensajeError(e)
  }

  try {
    await ventas.recuperar()
  } catch (e) {
    // Sin poder consultar los borradores igual se puede vender: se abre una venta limpia
    errorCarga.value = `No se pudieron recuperar las ventas guardadas. ${mensajeError(e)}`
    if (entradas.value.length === 0) ventas.abrirNueva()
  }

  cargando.value = false
  await nextTick()
  buscador.value?.enfocar()
}

onMounted(() => {
  cargar()
  window.addEventListener('keydown', atajos)
  window.addEventListener('beforeunload', avisarAntesDeSalir)
})

watch(idAlmacen, async () => {
  await ventas.guardarTodasYa()
  ventas.cerrarTodas()
  await cargar()
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', atajos)
  window.removeEventListener('beforeunload', avisarAntesDeSalir)
  ventas.cerrarTodas()
})

// Lo que aún no llegó al servidor no se pierde sin avisar
function avisarAntesDeSalir(evento) {
  if (ventas.hayPendientes.value) {
    evento.preventDefault()
    evento.returnValue = ''
  }
}

onBeforeRouteLeave(async () => {
  const guardado = await ventas.guardarTodasYa()
  return guardado || window.confirm('Hay cambios que no se pudieron guardar. ¿Salir de todos modos?')
})

// ─── Lo que se ve de la venta activa ─────────────────────────────

const resumen = computed(() => (activa.value ? totales(activa.value.venta) : null))
const vacia = computed(() => !activa.value || estaVacia(activa.value.venta))
const bloqueada = computed(() => !activa.value || activa.value.perdida || !!activa.value.esperando || cobrando.value)

const ESTADOS = {
  guardado: { texto: 'Guardado', clase: 'bg-jade-100 text-jade-700' },
  pendiente: { texto: 'Cambios sin guardar', clase: 'bg-honey-100 text-honey-700' },
  guardando: { texto: 'Guardando…', clase: 'bg-honey-100 text-honey-700' },
  error: { texto: 'Sin conexión. Reintentando…', clase: 'bg-crimson-100 text-crimson-700' },
  rechazado: { texto: 'El servidor rechazó la venta', clase: 'bg-crimson-100 text-crimson-700' },
  perdido: { texto: 'La venta ya no existe', clase: 'bg-crimson-100 text-crimson-700' },
}
const estadoActivo = computed(() => ESTADOS[activa.value?.estado] ?? ESTADOS.guardado)

const precioFinalUnitario = (linea, cantidad) => Math.round((linea.total_final / cantidad) * 100) / 100

// ─── Cambios en la venta ─────────────────────────────────────────

// Último producto agregado en cada venta abierta: a él se aplica la tarjeta de descuento por producto
const ultimoAgregado = new Map() // clave de la venta → id_producto

function agregar({ producto, cantidad }) {
  if (bloqueada.value) return
  ultimoAgregado.set(activa.value.venta.clave, producto.id_producto)
  ventas.cambiar(activa.value, (v) => agregarProducto(v, producto, cantidad), { inmediato: true })
}

// ─── Tarjetas de descuento (código de barras DTOL.. / DTOC..) ─────
const avisoDescuento = ref(null)
let temporizadorDescuento = null
onBeforeUnmount(() => clearTimeout(temporizadorDescuento))

function avisarDescuento(texto, error = false) {
  avisoDescuento.value = { texto, error }
  clearTimeout(temporizadorDescuento)
  temporizadorDescuento = setTimeout(() => (avisoDescuento.value = null), 5000)
}

function alLeerDescuento({ ambito, pct }) {
  if (bloqueada.value) return
  const venta = activa.value.venta

  if (ambito === 'venta') {
    if (!venta.items.length) return avisarDescuento('Agrega productos antes de aplicar un descuento a la venta.', true)
    alCambiarDescuentoCarrito({ pct })
    return avisarDescuento(pct ? `Descuento del ${pct} % aplicado a toda la venta.` : 'Se quitó el descuento de la venta.')
  }

  // Por producto: el último que se agregó (si ya no está en la venta, el último de la lista)
  const id = ultimoAgregado.get(venta.clave)
  const item = venta.items.find((i) => i.producto.id_producto === id) ?? venta.items.at(-1)
  if (!item) return avisarDescuento('Escanea primero el producto y luego la tarjeta de descuento.', true)
  alCambiarDescuentoLinea(item, { pct })
  avisarDescuento(pct
    ? `Descuento del ${pct} % aplicado a «${item.producto.nombre_producto}».`
    : `Se quitó el descuento de «${item.producto.nombre_producto}».`)
}

function alCambiarCantidad(item, evento) {
  const texto = evento.target.value
  if (texto === '' || Number(texto) < 0) {
    evento.target.value = item.cantidad // un campo vacío no debe borrar la línea
    return
  }
  if (!Number.isInteger(Number(texto))) {
    evento.target.value = item.cantidad
    avisarDescuento('Las cantidades van sin decimales.', true)
    return
  }
  ventas.cambiar(activa.value, (v) => cambiarCantidad(v, item.producto.id_producto, texto), { inmediato: true })
}

function alCambiarDescuentoLinea(item, { pct = item.descuento_pct, valor = item.descuento_valor }) {
  ventas.cambiar(activa.value, (v) => ponerDescuentoLinea(v, item.producto.id_producto, pct, valor))
}

function quitar(item) {
  ventas.cambiar(activa.value, (v) => quitarProducto(v, item.producto.id_producto), { inmediato: true })
  nextTick(() => buscador.value?.enfocar())
}

const alElegirVendedor = (evento) =>
  ventas.cambiar(activa.value, (v) => elegirVendedor(v, evento.target.value ? Number(evento.target.value) : null))
const alElegirCliente = (cliente) => ventas.cambiar(activa.value, (v) => elegirCliente(v, cliente))
const alCambiarDescuentoCarrito = ({ pct = activa.value.venta.descuento_porcentaje, valor = activa.value.venta.descuento_valor }) =>
  ventas.cambiar(activa.value, (v) => ponerDescuentoCarrito(v, pct, valor))

function nuevaVenta() {
  ventas.abrirNueva()
  nextTick(() => buscador.value?.enfocar())
}

function elegirPestana(entrada) {
  ventas.elegir(entrada)
  nextTick(() => buscador.value?.enfocar())
}

// ─── Descartar ───────────────────────────────────────────────────

const descartarAbierto = ref(false)
const descartando = ref(false)

async function confirmarDescarte() {
  descartando.value = true
  errorAccion.value = ''
  try {
    await ventas.descartar(activa.value)
    descartarAbierto.value = false
    nextTick(() => buscador.value?.enfocar())
  } catch (e) {
    errorAccion.value = `No se pudo descartar la venta. ${mensajeError(e)}`
    descartarAbierto.value = false
  } finally {
    descartando.value = false
  }
}

// La venta que ya no existe en el servidor (por ejemplo, cobrada desde otra pestaña) solo se cierra
function cerrarPerdida() {
  ventas.quitar(activa.value)
}

// ─── Cobro ───────────────────────────────────────────────────────

const cobroAbierto = ref(false)
const cobrando = ref(false)
const errorCobro = ref('')
const resultadoCobro = ref(null)
const exigirAutorizacion = ref(false) // el servidor lo pidió aunque la pantalla no lo hubiera previsto
const lineasServidor = ref(null)

const productosBajoMinimo = computed(() => {
  if (lineasServidor.value) return lineasServidor.value
  if (!activa.value || !resumen.value) return []
  return activa.value.venta.items.flatMap((item, i) =>
    activa.value.bajoMinimo.includes(item.producto.id_producto)
      ? [{
          id_producto: item.producto.id_producto,
          nombre_producto: item.producto.nombre_producto,
          precio_final_unitario: precioFinalUnitario(resumen.value.lineas[i], item.cantidad),
        }]
      : [],
  )
})
const requiereAutorizacion = computed(() => exigirAutorizacion.value || (activa.value?.bajoMinimo.length ?? 0) > 0)

function abrirCobro() {
  if (vacia.value || bloqueada.value) return
  errorCobro.value = ''
  resultadoCobro.value = null
  exigirAutorizacion.value = false
  lineasServidor.value = null
  cobroAbierto.value = true
}

async function confirmarCobro({ pago, autorizacion, medioPago, valorTransferencia, canalTransferencia, comprobante }) {
  cobrando.value = true
  errorCobro.value = ''
  const entrada = activa.value
  try {
    const resultado = await ventas.cobrar(entrada, { pago, autorizacion, medioPago, valorTransferencia, canalTransferencia })
    const idPago = resultado.pago_transferencia?.id_pago
    if (idPago && comprobante) {
      // La foto es obligatoria: sin ella el pago no se valida. Si no sube, la espera ofrece subirla de nuevo.
      try {
        await api.subirComprobante(idPago, comprobante) // si la notificación ya estaba, el servidor valida en el acto
        ventas.actualizarEspera(entrada, { tiene_comprobante: true })
      } catch (e) {
        errorEspera.value = `No se pudo guardar la foto del comprobante: súbela de nuevo. ${mensajeError(e)}`
      }
    }
    if (resultado.estado === 'por_validar') {
      cobroAbierto.value = false // la venta queda en espera en su pestaña
      revisarPagos()
    } else {
      resultadoCobro.value = resultado
    }
  } catch (e) {
    const datos = e.response?.data
    if (e.response?.status === 422 && datos?.requiere_autorizacion) {
      exigirAutorizacion.value = true
      lineasServidor.value = datos.lineas_bajo_minimo ?? null
      // El recuadro de autorización ya explica el motivo: no se repite como error
    } else {
      errorCobro.value = e.response ? mensajeError(e) : e.message
    }
  } finally {
    cobrando.value = false
  }
}

// ─── Ventas que esperan la validación de su transferencia ─────────
// Mientras haya alguna, se pide al servidor que lea el correo del banco (él limita a una lectura
// cada pocos segundos para todos) y se consulta el estado de cada pago.

const revisando = ref(false)
const procesandoEspera = ref(false)
const errorEspera = ref('')
const esperando = computed(() => entradas.value.filter((e) => e.esperando && e.esperando.id_pago && e.esperando.estado !== 'validado'))
let temporizadorEspera = null

async function revisarPagos({ leerCorreo = true } = {}) {
  if (revisando.value || !esperando.value.length) return
  revisando.value = true
  try {
    if (leerCorreo) await api.revisarTransferencias()
    for (const e of [...esperando.value]) {
      const antes = e.esperando.estado
      const pago = await api.consultarPagoTransferencia(e.esperando.id_pago)
      ventas.actualizarEspera(e, pago)
      if (recienValidado(antes, pago.estado)) sonarPagoValidado() // transferencia recibida y aprobada
    }
    errorEspera.value = ''
  } catch (e) {
    errorEspera.value = `No se pudo consultar el pago. ${mensajeError(e)}`
  } finally {
    revisando.value = false
  }
}

watch(() => esperando.value.length, (n) => {
  clearInterval(temporizadorEspera)
  temporizadorEspera = n ? setInterval(() => revisarPagos(), 8000) : null
})
onBeforeUnmount(() => clearInterval(temporizadorEspera))

// La foto no subió al cobrar (o el cajero la cambia): se sube desde la espera
const subiendoFoto = ref(false)
async function subirFotoEspera(archivo) {
  const entrada = activa.value
  subiendoFoto.value = true
  errorEspera.value = ''
  try {
    await api.subirComprobante(entrada.esperando.id_pago, archivo)
    ventas.actualizarEspera(entrada, { tiene_comprobante: true })
    revisarPagos({ leerCorreo: false }) // trae el estado (y suena si quedó validado)
  } catch (e) {
    errorEspera.value = `No se pudo guardar la foto del comprobante. ${mensajeError(e)}`
  } finally {
    subiendoFoto.value = false
  }
}

async function cambiarFormaPago() {
  const entrada = activa.value
  procesandoEspera.value = true
  errorEspera.value = ''
  try {
    await api.cancelarPagoTransferencia(entrada.esperando.id_pago)
    ventas.reanudar(entrada) // vuelve a ser editable y se puede cobrar de otra forma
  } catch (e) {
    errorEspera.value = mensajeError(e)
    revisarPagos({ leerCorreo: false }) // quizá ya se validó
  } finally {
    procesandoEspera.value = false
  }
}

function cerrarValidada() {
  ventas.quitar(activa.value)
  nextTick(() => buscador.value?.enfocar())
}

function cerrarCobro() {
  cobroAbierto.value = false
  resultadoCobro.value = null
  nextTick(() => buscador.value?.enfocar())
}

// ─── Atajos de teclado ───────────────────────────────────────────

function atajos(evento) {
  if (cobroAbierto.value || descartarAbierto.value) return
  if (evento.key === 'F2') {
    evento.preventDefault()
    buscador.value?.enfocar()
  } else if (evento.key === 'F9') {
    evento.preventDefault()
    abrirCobro()
  }
}
</script>

<template>
  <div class="space-y-4">
    <header class="flex flex-wrap items-center justify-between gap-3">
      <div>
        <h1 class="text-2xl font-bold">Vender</h1>
        <p v-if="auth.almacenActivo" class="text-sm text-mist-600">{{ auth.almacenActivo.nombre }}</p>
      </div>
      <p v-if="activa" class="rounded-full px-3 py-1 text-sm font-semibold" :class="estadoActivo.clase" role="status">
        {{ estadoActivo.texto }}
      </p>
    </header>

    <p v-if="!idAlmacen" class="rounded-xl bg-honey-100 p-4 font-semibold text-honey-700">
      Tu usuario no tiene un almacén asignado. Pídele al administrador que te asigne uno para poder vender.
    </p>

    <template v-else>
      <p v-if="errorCarga" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm font-semibold text-crimson-700">
        {{ errorCarga }}
      </p>
      <p v-if="errorAccion" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm font-semibold text-crimson-700">
        {{ errorAccion }}
      </p>
      <ul v-if="avisosRecuperacion.length" class="space-y-1 rounded-lg bg-honey-100 px-4 py-3 text-sm font-semibold text-honey-700">
        <li v-for="(a, i) in avisosRecuperacion" :key="i">{{ a }}</li>
      </ul>

      <p v-if="cargando" class="py-12 text-center text-mist-600">Recuperando tus ventas…</p>

      <template v-else-if="activa">
        <!-- Ventas abiertas -->
        <div class="flex items-center gap-2">
          <div role="tablist" aria-label="Ventas abiertas" class="flex min-w-0 flex-1 gap-2 overflow-x-auto pb-1">
            <button
              v-for="e in entradas"
              :key="e.venta.clave"
              type="button"
              role="tab"
              :aria-selected="e.venta.clave === claveActiva"
              :class="[
                'shrink-0 rounded-lg border px-4 py-2 text-left text-sm transition-colors',
                e.venta.clave === claveActiva
                  ? 'border-plum-600 bg-plum-100 font-semibold'
                  : 'border-mist-200 bg-white hover:bg-mist-100',
              ]"
              @click="elegirPestana(e)"
            >
              <span class="block">
                Venta {{ e.numero }}
                <span
                  v-if="e.esperando"
                  class="ml-1 rounded-full px-1.5 py-0.5 text-xs font-semibold"
                  :class="e.esperando.estado === 'validado' ? 'bg-jade-100 text-jade-700' : e.esperando.estado === 'pendiente' ? 'bg-honey-100 text-honey-700' : 'bg-crimson-100 text-crimson-700'"
                >{{ ESTADOS_PAGO[e.esperando.estado]?.corto ?? 'Esperando pago' }}</span>
              </span>
              <span class="block text-xs text-mist-600">
                {{ e.venta.items.length }} {{ e.venta.items.length === 1 ? 'producto' : 'productos' }}
                · {{ formatoMoneda(totales(e.venta).total) }}
              </span>
            </button>
          </div>
          <button type="button" class="btn-secundario shrink-0" @click="nuevaVenta">+ Nueva venta</button>
        </div>

        <!-- La venta ya no existe en el servidor -->
        <div v-if="activa.perdida" role="alert" class="space-y-3 rounded-xl bg-crimson-100 p-4 text-crimson-700">
          <p class="font-semibold">
            {{ activa.detalle?.mensaje ?? 'Esta venta ya no existe en el servidor.' }}
            Es posible que se haya cobrado o descartado desde otra ventana.
          </p>
          <button type="button" class="btn-secundario" @click="cerrarPerdida">Cerrar esta venta</button>
        </div>
        <p
          v-else-if="activa.estado === 'rechazado'"
          role="alert"
          class="rounded-lg bg-crimson-100 px-4 py-3 text-sm font-semibold text-crimson-700"
        >
          {{ activa.detalle?.mensaje }}
        </p>

        <div class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_20rem]">
          <!-- Productos -->
          <section class="min-w-0 space-y-4 rounded-2xl border border-mist-200 bg-white p-4" aria-label="Productos de la venta">
            <BuscadorProductos ref="buscador" :id-almacen="idAlmacen" :deshabilitado="bloqueada" @elegir="agregar" @descuento="alLeerDescuento" />
            <p v-if="avisoDescuento" role="status" class="mt-2 rounded-lg px-3 py-2 text-sm font-semibold" :class="avisoDescuento.error ? 'bg-crimson-100 text-crimson-700' : 'bg-jade-100 text-jade-700'">
              {{ avisoDescuento.texto }}
            </p>

            <p v-if="vacia" class="rounded-xl bg-mist-50 py-10 text-center text-mist-600">
              Aún no hay productos. Escanea un código o busca por nombre.
            </p>

            <div v-else class="overflow-x-auto">
              <table class="w-full min-w-[36rem] text-left">
                <caption class="sr-only">Productos de la venta {{ activa.numero }}</caption>
                <thead>
                  <tr class="border-b border-mist-200 text-sm text-mist-600">
                    <th scope="col" class="py-2 pr-3 font-semibold">Producto</th>
                    <th scope="col" class="px-1.5 py-2 font-semibold">Cant.</th>
                    <th scope="col" class="px-1.5 py-2 text-right font-semibold">Precio</th>
                    <th scope="col" class="px-1.5 py-2 font-semibold">Desc. %</th>
                    <th scope="col" class="px-1.5 py-2 font-semibold">Desc. $</th>
                    <th scope="col" class="px-1.5 py-2 text-right font-semibold">Total</th>
                    <th scope="col" class="py-2 pl-2"><span class="sr-only">Quitar</span></th>
                  </tr>
                </thead>
                <tbody>
                  <tr v-for="(item, i) in activa.venta.items" :key="item.producto.id_producto" class="border-b border-mist-100 align-top">
                    <td class="max-w-40 py-3 pr-2">
                      <p class="font-semibold">{{ item.producto.nombre_producto }}</p>
                      <p class="text-sm text-mist-600">
                        {{ item.producto.cod_producto }}<template v-if="item.producto.tam_producto"> · {{ item.producto.tam_producto }}</template>
                      </p>
                      <p
                        v-if="item.producto.existencias !== null && item.producto.existencias !== undefined && item.cantidad > item.producto.existencias"
                        class="mt-1 text-sm font-semibold text-honey-700"
                      >
                        Solo hay {{ formatoNumero(Math.max(0, item.producto.existencias)) }} disponibles
                      </p>
                      <p
                        v-if="activa.bajoMinimo.includes(item.producto.id_producto)"
                        class="mt-1 text-sm font-semibold text-honey-700"
                      >
                        Por debajo del valor mínimo: el cobro pedirá autorización
                      </p>
                    </td>
                    <td class="px-1.5 py-2">
                      <input
                        type="number"
                        min="1"
                        step="1"
                        inputmode="numeric"
                        class="campo w-[4.5rem] px-2 py-1.5"
                        :aria-label="`Cantidad de ${item.producto.nombre_producto}`"
                        :value="item.cantidad"
                        :disabled="bloqueada"
                        @change="alCambiarCantidad(item, $event)"
                      />
                    </td>
                    <td class="px-1.5 py-3 text-right">{{ formatoMoneda(item.producto.precio_unitario) }}</td>
                    <td class="px-1.5 py-2">
                      <select
                        class="campo w-[4.75rem] px-1.5 py-1.5"
                        :aria-label="`Descuento en porcentaje de ${item.producto.nombre_producto}`"
                        :value="item.descuento_pct"
                        :disabled="bloqueada"
                        @change="alCambiarDescuentoLinea(item, { pct: Number($event.target.value) })"
                      >
                        <option :value="0">—</option>
                        <option v-for="d in DESCUENTOS_LINEA" :key="d" :value="d">{{ d }} %</option>
                      </select>
                    </td>
                    <td class="px-1.5 py-2">
                      <input
                        type="number"
                        min="0"
                        step="any"
                        inputmode="decimal"
                        class="campo w-[4.75rem] px-2 py-1.5"
                        :aria-label="`Descuento en pesos de ${item.producto.nombre_producto}`"
                        :value="item.descuento_valor || ''"
                        placeholder="0"
                        :disabled="bloqueada"
                        @change="alCambiarDescuentoLinea(item, { valor: Number($event.target.value) || 0 })"
                      />
                    </td>
                    <td class="px-1.5 py-3 text-right font-semibold">{{ formatoMoneda(resumen.lineas[i].total) }}</td>
                    <td class="py-2 pl-2">
                      <button
                        type="button"
                        class="rounded-lg px-2 py-1.5 text-sm font-semibold text-crimson-700 hover:bg-crimson-100 disabled:opacity-60"
                        :aria-label="`Quitar ${item.producto.nombre_producto}`"
                        :disabled="bloqueada"
                        @click="quitar(item)"
                      >
                        Quitar
                      </button>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </section>

          <!-- Resumen y cobro -->
          <aside class="space-y-4 rounded-2xl border border-mist-200 bg-white p-5 lg:sticky lg:top-4" aria-label="Resumen de la venta">
            <div>
              <label for="vendedor" class="mb-1.5 block text-sm font-semibold">Vendedor</label>
              <select id="vendedor" class="campo" :value="activa.venta.id_vendedor ?? ''" :disabled="bloqueada" @change="alElegirVendedor">
                <option v-for="v in vendedores" :key="v.id_usuario" :value="v.id_usuario">{{ v.nombre }}</option>
              </select>
            </div>

            <SelectorCliente :model-value="activa.venta.cliente" :deshabilitado="bloqueada" @update:model-value="alElegirCliente" />

            <fieldset class="space-y-2">
              <legend class="mb-1 text-sm font-semibold">Descuento a toda la venta</legend>
              <div class="grid grid-cols-2 gap-2">
                <select
                  class="campo"
                  aria-label="Descuento en porcentaje"
                  :value="activa.venta.descuento_porcentaje"
                  :disabled="bloqueada"
                  @change="alCambiarDescuentoCarrito({ pct: Number($event.target.value) })"
                >
                  <option :value="0">Sin %</option>
                  <option v-for="d in DESCUENTOS_CARRITO" :key="d" :value="d">{{ d }} %</option>
                </select>
                <input
                  type="number"
                  min="0"
                  step="any"
                  inputmode="decimal"
                  class="campo"
                  aria-label="Descuento en pesos"
                  placeholder="$ 0"
                  :value="activa.venta.descuento_valor || ''"
                  :disabled="bloqueada"
                  @change="alCambiarDescuentoCarrito({ valor: Number($event.target.value) || 0 })"
                />
              </div>
            </fieldset>

            <dl class="space-y-1.5 border-t border-mist-100 pt-4">
              <div class="flex justify-between text-mist-600">
                <dt>Subtotal</dt>
                <dd>{{ formatoMoneda(resumen.subtotal) }}</dd>
              </div>
              <div v-if="resumen.descuento_carrito > 0" class="flex justify-between text-mist-600">
                <dt>Descuento</dt>
                <dd>− {{ formatoMoneda(resumen.descuento_carrito) }}</dd>
              </div>
              <div class="flex items-baseline justify-between pt-1">
                <dt class="text-lg font-bold">Total</dt>
                <dd class="text-3xl font-bold">{{ formatoMoneda(resumen.total) }}</dd>
              </div>
            </dl>

            <EsperaTransferencia
              v-if="activa.esperando"
              :esperando="activa.esperando"
              :revisando="revisando"
              :procesando="procesandoEspera"
              :error="errorEspera"
              :subiendo-foto="subiendoFoto"
              @subir-foto="subirFotoEspera"
              @revisar="revisarPagos()"
              @cambiar-pago="cambiarFormaPago"
              @cerrar="cerrarValidada"
            />
            <template v-else>
              <button type="button" class="btn-primario w-full py-3.5 text-base" :disabled="vacia || bloqueada" @click="abrirCobro">
                Cobrar <span class="text-sm font-normal opacity-80">(F9)</span>
              </button>
              <button
                type="button"
                class="w-full rounded-lg py-2 text-sm font-semibold text-crimson-700 hover:bg-crimson-100 disabled:opacity-60"
                :disabled="bloqueada"
                @click="descartarAbierto = true"
              >
                Descartar esta venta
              </button>
              <p class="text-center text-xs text-mist-600">F2 vuelve al buscador · La venta se guarda sola</p>
            </template>
          </aside>
        </div>
      </template>
    </template>

    <CobroModal
      :abierto="cobroAbierto"
      :total="resumen?.total ?? 0"
      :cobrando="cobrando"
      :error="errorCobro"
      :requiere-autorizacion="requiereAutorizacion"
      :productos-bajo-minimo="productosBajoMinimo"
      :resultado="resultadoCobro"
      @cerrar="cerrarCobro"
      @confirmar="confirmarCobro"
    />

    <ModalDialog :abierto="descartarAbierto" titulo="¿Descartar esta venta?" ancho="max-w-md" @cerrar="descartarAbierto = false">
      <p>Se borrarán los productos de la Venta {{ activa?.numero }} y no se podrá recuperar.</p>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="descartando" @click="descartarAbierto = false">Volver</button>
        <button type="button" class="btn-primario bg-crimson-700 hover:bg-crimson-700/90" :disabled="descartando" @click="confirmarDescarte">
          {{ descartando ? 'Descartando…' : 'Descartar' }}
        </button>
      </template>
    </ModalDialog>
  </div>
</template>