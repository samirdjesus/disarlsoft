<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import SelectorAlmacen from '@/modules/inventario/SelectorAlmacen.vue'
import BuscadorProducto from '@/modules/inventario/BuscadorProducto.vue'
import { crearAutoguardado } from '@/modules/ventas/autoguardado'
import { almacenesDestino, consultarTraslado, despacharTraslado, eliminarBorrador, guardarBorrador } from './api'
import { aPayloadTraslado, agregarRenglon, detallesTraslado, renglonesDeBorrador, trasladoVacio } from './traslados'

// Armar y despachar un traslado. Lo que se arma es un borrador en la base de datos que se guarda
// solo en cada cambio (sobrevive a recargar, a cerrar el navegador o a un corte de luz) y que solo ve
// quien lo creó. No toca existencias hasta despacharlo: entonces sale del origen y queda en tránsito.

const props = defineProps({ idBorrador: { type: Number, default: null } })
const emit = defineEmits(['volver', 'despachado', 'creado'])
const auth = useAuthStore()

const origen = ref(auth.almacenActivo?.id_almacen ?? '')
const destino = ref('')
const observaciones = ref('')
const renglones = ref([])

const destinos = ref([])
const cargando = ref(!!props.idBorrador)
const error = ref('')
const errorEnvio = ref('')
const confirmando = ref(false)
const enviando = ref(false)

// ── Guardado automático en el servidor ──
const estadoGuardado = ref('guardado')
const detalleGuardado = ref(null)
let auto = null
// auto no es reactivo: este indicador sí, para que la pantalla se habilite al quedar listo el guardado
const listo = ref(false)
const detener = [] // observadores creados tras cargar: se detienen a mano al salir

function iniciarAutoguardado(idInicial) {
  auto = crearAutoguardado({
    guardar: guardarBorrador,
    eliminar: eliminarBorrador,
    idVenta: idInicial,
    serializar: aPayloadTraslado,
    vacio: trasladoVacio,
    idDe: (r) => r.id_traslado,
    alCambiarEstado: (estado, detalle) => {
      estadoGuardado.value = estado
      detalleGuardado.value = detalle ?? null
    },
    alGuardar: (r) => emit('creado', r.id_traslado),
  })

  // Los observadores se crean después de cargar el borrador, para no guardar ni vaciar lo recién cargado
  detener.push(watch([origen, destino, observaciones, renglones], () => {
    auto.programar({
      id_almacen_origen: origen.value,
      id_almacen_destino: destino.value,
      observaciones: observaciones.value,
      renglones: renglones.value,
    })
  }, { deep: true }))

  // Las existencias mostradas son del origen: si cambia, la lista se vacía
  detener.push(watch(origen, (nuevo) => {
    renglones.value = []
    if (destino.value === nuevo) destino.value = ''
  }))
}

const textoGuardado = computed(() => ({
  guardado: auto?.idVenta() ? 'Guardado' : '',
  pendiente: 'Cambios sin guardar…',
  guardando: 'Guardando…',
  error: 'Sin conexión: se reintentará solo. No cierres esta pantalla.',
  rechazado: detalleGuardado.value?.mensaje ?? 'El servidor rechazó el cambio.',
  perdido: 'Este borrador ya fue despachado o descartado (quizá en otra pestaña).',
}[estadoGuardado.value]))

onMounted(async () => {
  try {
    destinos.value = await almacenesDestino()
  } catch (e) {
    error.value = mensajeError(e)
  }

  if (props.idBorrador) {
    try {
      const t = await consultarTraslado(props.idBorrador)
      if (t.estado !== 'borrador') {
        error.value = `Este traslado ya está ${t.estado === 'en_transito' ? 'en tránsito' : t.estado}; no se puede editar.`
        cargando.value = false
        return
      }
      origen.value = t.id_almacen_origen
      destino.value = t.id_almacen_destino ?? ''
      observaciones.value = t.observaciones ?? ''
      renglones.value = renglonesDeBorrador(t.detalles)
    } catch (e) {
      error.value = mensajeError(e)
      cargando.value = false
      return
    }
  }
  cargando.value = false
  iniciarAutoguardado(props.idBorrador)
  listo.value = true
})

// Al salir de la pantalla, lo pendiente se guarda de una vez
onBeforeUnmount(() => {
  detener.forEach((parar) => parar())
  auto?.guardarYa()
  window.removeEventListener('beforeunload', avisarSalida)
})

function avisarSalida(evento) {
  if (auto && estadoGuardado.value !== 'guardado' && estadoGuardado.value !== 'perdido') evento.preventDefault()
}
window.addEventListener('beforeunload', avisarSalida)

const opcionesDestino = computed(() => destinos.value.filter((a) => a.id_almacen !== Number(origen.value)))
const nombreAlmacen = (id) => destinos.value.find((a) => a.id_almacen === Number(id))?.nombre ?? auth.almacenes.find((a) => a.id_almacen === Number(id))?.nombre ?? ''
const unidades = computed(() => renglones.value.reduce((s, r) => s + (Number(r.cantidad) || 0), 0))
const bloqueado = computed(() => cargando.value || !listo.value || estadoGuardado.value === 'perdido')

const ultimo = ref(null)
function alElegir(producto) {
  renglones.value = agregarRenglon(renglones.value, producto, 1)
  ultimo.value = producto.id_producto
  errorEnvio.value = ''
}

const quitar = (id) => (renglones.value = renglones.value.filter((r) => r.id_producto !== id))

function revisar() {
  errorEnvio.value = ''
  if (!origen.value || !destino.value) {
    errorEnvio.value = 'Elige el almacén de origen y el de destino.'
    return
  }
  const { error: e } = detallesTraslado(renglones.value)
  if (e) {
    errorEnvio.value = e
    return
  }
  confirmando.value = true
}

async function despachar() {
  enviando.value = true
  errorEnvio.value = ''
  try {
    // Se despacha lo que está guardado en el servidor: primero se asegura que esté al día
    if (!(await auto.guardarYa()) || !auto.idVenta()) {
      errorEnvio.value = textoGuardado.value || 'No se pudo guardar el traslado. Intenta de nuevo.'
      confirmando.value = false
      return
    }
    const traslado = await despacharTraslado(auto.idVenta())
    auto.cancelar()
    confirmando.value = false
    emit('despachado', traslado)
  } catch (e) {
    errorEnvio.value = mensajeError(e)
    confirmando.value = false
  } finally {
    enviando.value = false
  }
}

// ── Descartar ──
const descartando = ref(false)
async function descartar() {
  enviando.value = true
  try {
    auto?.cancelar()
    const id = auto?.idVenta()
    if (id) await eliminarBorrador(id)
    descartando.value = false
    emit('volver')
  } catch (e) {
    errorEnvio.value = mensajeError(e)
    descartando.value = false
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div>
    <button type="button" class="text-sm font-semibold text-plum-600 hover:text-plum-700" @click="emit('volver')">← Volver a los traslados</button>
    <div class="mt-3 flex flex-wrap items-baseline justify-between gap-3">
      <h1 class="text-3xl font-bold tracking-tight">{{ idBorrador ? 'Traslado sin despachar' : 'Nuevo traslado' }}</h1>
      <p
        v-if="textoGuardado"
        role="status"
        class="text-sm font-semibold"
        :class="['error', 'rechazado', 'perdido'].includes(estadoGuardado) ? 'text-crimson-700' : 'text-mist-600'"
      >{{ textoGuardado }}</p>
    </div>
    <p class="mt-1.5 max-w-2xl text-mist-600">
      Se guarda solo mientras lo armas; puedes cerrar y seguir después. La mercancía sale del origen al despachar
      y entra al destino cuando allá confirmen que la recibieron.
    </p>

    <p v-if="error" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>
    <p v-if="cargando" role="status" class="mt-5 text-mist-600">Cargando…</p>

    <template v-if="!cargando && !error">
      <div class="mt-6 grid gap-3 sm:grid-cols-3">
        <SelectorAlmacen v-if="auth.almacenes.length > 1" id="traslado-origen" v-model="origen" />
        <div v-else>
          <p class="mb-1.5 text-sm font-semibold">Origen</p>
          <p class="campo bg-mist-50">{{ auth.almacenActivo?.nombre }}</p>
        </div>
        <FormField id="traslado-destino" etiqueta="Destino">
          <select id="traslado-destino" v-model="destino" class="campo" :disabled="bloqueado">
            <option value="">Elige el destino</option>
            <option v-for="a in opcionesDestino" :key="a.id_almacen" :value="a.id_almacen">{{ a.nombre }}</option>
          </select>
        </FormField>
        <FormField id="traslado-obs" etiqueta="Observaciones (opcional)">
          <input id="traslado-obs" v-model="observaciones" type="text" maxlength="300" class="campo" :disabled="bloqueado" />
        </FormField>
      </div>
      <p v-if="renglones.length && auth.almacenes.length > 1" class="mt-2 text-sm text-mist-600">Si cambias el origen, la lista de productos se vacía.</p>

      <section v-if="origen && !bloqueado" class="mt-6 rounded-xl border border-plum-600/30 bg-plum-100 p-5" aria-labelledby="titulo-productos">
        <h2 id="titulo-productos" class="font-bold">Agregar productos</h2>
        <p class="text-sm text-mist-600">Escanea el código (cada lectura suma 1) o busca por nombre. Las existencias son del origen.</p>
        <div class="mt-3 max-w-xl">
          <BuscadorProducto id="traslado-producto" :id-almacen="Number(origen)" etiqueta="Producto" @elegir="alElegir" />
        </div>
      </section>

      <div v-if="!renglones.length" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
        <p class="font-semibold">Todavía no hay productos en el traslado.</p>
      </div>

      <div v-else class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
            <tr>
              <th scope="col" class="px-4 py-3 font-semibold">Producto</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Existencias en origen</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Cantidad</th>
              <th scope="col" class="px-4 py-3"><span class="sr-only">Quitar</span></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-mist-100">
            <tr v-for="r in renglones" :key="r.id_producto" :class="{ 'bg-plum-100/40': r.id_producto === ultimo }">
              <td class="px-4 py-2.5">
                <p class="font-semibold">{{ r.nombre_producto }}</p>
                <p class="text-xs text-mist-600">{{ r.cod_producto }}<template v-if="r.tam_producto"> · {{ r.tam_producto }}</template></p>
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right" :class="{ 'font-semibold text-crimson-700': Number(r.cantidad) > Number(r.stock_actual) }">
                {{ formatoNumero(r.stock_actual) }}
              </td>
              <td class="px-4 py-2.5 text-right">
                <label :for="`cant-${r.id_producto}`" class="sr-only">Cantidad de {{ r.nombre_producto }}</label>
                <input :id="`cant-${r.id_producto}`" v-model="r.cantidad" type="number" min="0.01" step="any" inputmode="decimal" class="campo ml-auto w-24 py-1.5 text-right" :disabled="bloqueado" />
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right">
                <button type="button" class="font-semibold text-crimson-700 hover:opacity-80" :disabled="bloqueado" @click="quitar(r.id_producto)">
                  Quitar<span class="sr-only"> {{ r.nombre_producto }}</span>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="sticky bottom-0 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-mist-200 bg-white px-5 py-4 shadow-sm">
        <p class="text-sm" aria-live="polite">{{ renglones.length }} producto(s) · <span class="font-bold">{{ formatoNumero(unidades) }} unidades</span></p>
        <div class="flex flex-wrap items-center gap-3">
          <p v-if="errorEnvio" role="alert" class="text-sm font-semibold text-crimson-700">{{ errorEnvio }}</p>
          <button v-if="renglones.length && !bloqueado" type="button" class="btn-secundario" @click="descartando = true">Descartar</button>
          <button type="button" class="btn-primario" :disabled="!renglones.length || bloqueado" @click="revisar">Despachar</button>
        </div>
      </div>
    </template>

    <ModalDialog :abierto="confirmando" titulo="Despachar traslado" ancho="max-w-md" @cerrar="!enviando && (confirmando = false)">
      <div class="space-y-3 text-sm">
        <p>
          Salen <span class="font-bold">{{ formatoNumero(unidades) }}</span> unidades ({{ renglones.length }} producto(s)) de
          <span class="font-semibold">{{ nombreAlmacen(origen) }}</span> hacia <span class="font-semibold">{{ nombreAlmacen(destino) }}</span>.
        </p>
        <p class="text-mist-600">Quedan en tránsito: entrarán al destino cuando allá confirmen la recepción. Mientras tanto se puede anular.</p>
      </div>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="confirmando = false">Volver</button>
        <button type="button" class="btn-primario" :disabled="enviando" @click="despachar">{{ enviando ? 'Despachando…' : 'Sí, despachar' }}</button>
      </template>
    </ModalDialog>

    <ModalDialog :abierto="descartando" titulo="Descartar traslado" ancho="max-w-md" @cerrar="!enviando && (descartando = false)">
      <p class="text-sm">Se borra este traslado sin despachar. Las existencias no cambian.</p>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="descartando = false">Volver</button>
        <button
          type="button"
          class="inline-flex items-center justify-center rounded-lg bg-crimson-700 px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="enviando"
          @click="descartar"
        >{{ enviando ? 'Descartando…' : 'Sí, descartar' }}</button>
      </template>
    </ModalDialog>
  </div>
</template>
