<script setup>
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import { useListado } from '@/composables/useListado'
import { formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import { analizarEntrada } from '@/modules/ventas/entrada'
import { fechaCorta, hoyISO } from '@/modules/ventas/fechas'
import { anularToma, cerrarToma, consultarToma, registrarConteo } from './api'
import { CLASES_TONO, ESTADOS_TOMA, avanceToma, describirAlcance, diferenciaConteo } from './inventario'

// Conteo de una toma física.
// - Lector de código de barras: cada lectura suma 1 (o "12*código" suma 12).
// - En la tabla se escribe el total contado de un producto (reemplaza lo anterior).
// - Cerrar aplica las diferencias a las existencias; anular la descarta sin tocar nada.

const props = defineProps({ idToma: { type: Number, required: true } })
const emit = defineEmits(['volver', 'cambio'])

const auth = useAuthStore()
const { aviso, errorAccion, avisar } = useAvisos(6000)

const toma = ref(null)
const errorToma = ref('')
const abierta = computed(() => toma.value?.estado === 'abierta')
const puedeContar = computed(() => abierta.value && auth.can('inventario.tomas', 'crear'))
const puedeCerrar = computed(() => abierta.value && auth.can('inventario.tomas', 'editar'))
const resumen = computed(() => toma.value?.resumen ?? {})
const avance = computed(() => avanceToma(resumen.value))

async function cargarToma() {
  try {
    toma.value = await consultarToma(props.idToma)
    errorToma.value = ''
  } catch (e) {
    errorToma.value = mensajeError(e)
  }
}

const listado = useListado(() => `inventario/tomas/${props.idToma}/detalles`, { estado: '', buscar: '' }, 50)
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado

onMounted(cargarToma)
watch(() => props.idToma, () => {
  cargarToma()
  listado.aplicarFiltros()
})

// Al contar, se actualiza el renglón en pantalla con lo que respondió el servidor
function reflejar(detalle) {
  const fila = filas.value.find((f) => f.id_producto === detalle.id_producto)
  if (fila) Object.assign(fila, detalle, { contado_por: auth.usuario?.nombre })
  else if (detalle.agregado) listado.cargar() // producto nuevo en la toma: se recarga la página
  borradores[detalle.id_producto] = undefined
  cargarToma()
}

// ── Lector de código de barras ──
const escaner = ref(null)
const lectura = ref('')
const leyendo = ref(false)
const ultimas = ref([]) // últimas lecturas, para confirmar en pantalla lo que se contó

async function alLeer() {
  const { termino, esCodigo, cantidad } = analizarEntrada(lectura.value)
  if (!termino) return

  if (!esCodigo) {
    // No es un código: se usa como búsqueda en la tabla para contar a mano
    filtros.buscar = termino
    lectura.value = ''
    listado.aplicarFiltros()
    return
  }

  leyendo.value = true
  try {
    const detalle = await registrarConteo(props.idToma, { cod_producto: termino, cantidad: cantidad ?? 1, sumar: true })
    ultimas.value = [{ ...detalle, sumado: cantidad ?? 1, clave: Date.now() }, ...ultimas.value].slice(0, 5)
    reflejar(detalle)
  } catch (e) {
    ultimas.value = [{ error: mensajeError(e), cod_producto: termino, clave: Date.now() }, ...ultimas.value].slice(0, 5)
  } finally {
    lectura.value = ''
    leyendo.value = false
    await nextTick()
    escaner.value?.focus()
  }
}

// ── Conteo manual en la tabla ──
const borradores = reactive({}) // id_producto → valor escrito y aún no guardado
const guardandoFila = ref(null)
const errorFila = reactive({})

async function guardarFila(fila) {
  const valor = borradores[fila.id_producto]
  if (guardandoFila.value === fila.id_producto || valor === undefined || valor === '') return
  if (fila.stock_contado !== null && Number(valor) === Number(fila.stock_contado)) {
    borradores[fila.id_producto] = undefined
    return
  }
  if (!(Number(valor) >= 0)) {
    errorFila[fila.id_producto] = 'Escribe cero o más.'
    return
  }
  guardandoFila.value = fila.id_producto
  errorFila[fila.id_producto] = ''
  try {
    reflejar(await registrarConteo(props.idToma, { id_producto: fila.id_producto, cantidad: Number(valor), sumar: false }))
  } catch (e) {
    errorFila[fila.id_producto] = mensajeError(e)
  } finally {
    guardandoFila.value = null
  }
}

// ── Cerrar y anular ──
const confirmandoCierre = ref(false)
const anulando = ref(false)
const motivoAnulacion = ref('')
const errorModal = ref('')
const procesando = ref(false)

async function confirmarCierre() {
  procesando.value = true
  errorModal.value = ''
  try {
    const r = await cerrarToma(props.idToma)
    confirmandoCierre.value = false
    avisar(r.productos_ajustados
      ? `Toma cerrada. Se ajustaron las existencias de ${r.productos_ajustados} producto(s).`
      : 'Toma cerrada. Todo cuadraba: no hubo que ajustar existencias.')
    await cargarToma()
    listado.cargar()
    emit('cambio')
  } catch (e) {
    errorModal.value = mensajeError(e)
  } finally {
    procesando.value = false
  }
}

async function confirmarAnulacion() {
  if (motivoAnulacion.value.trim().length < 5) {
    errorModal.value = 'Explica por qué se anula (al menos 5 caracteres).'
    return
  }
  procesando.value = true
  errorModal.value = ''
  try {
    await anularToma(props.idToma, motivoAnulacion.value.trim())
    anulando.value = false
    avisar('Toma anulada. Las existencias no cambiaron.')
    await cargarToma()
    emit('cambio')
  } catch (e) {
    errorModal.value = mensajeError(e)
  } finally {
    procesando.value = false
  }
}

function abrirModal(cual) {
  errorModal.value = ''
  motivoAnulacion.value = ''
  errorAccion.value = ''
  if (cual === 'cerrar') confirmandoCierre.value = true
  else anulando.value = true
}

const fecha = (valor) => {
  const d = new Date(valor)
  return Number.isNaN(d.getTime()) ? '' : `${fechaCorta(hoyISO(d))} ${d.toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' })}`
}
</script>

<template>
  <div>
    <button type="button" class="text-sm font-semibold text-plum-600 hover:text-plum-700" @click="emit('volver')">← Volver a las tomas</button>

    <p v-if="errorToma" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorToma }}</p>

    <template v-if="toma">
      <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 class="flex flex-wrap items-center gap-3 text-3xl font-bold tracking-tight">
            Toma N.º {{ toma.id_toma }}
            <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[ESTADOS_TOMA[toma.estado]?.tono]">{{ ESTADOS_TOMA[toma.estado]?.texto }}</span>
          </h1>
          <p class="mt-1.5 text-mist-600">
            {{ toma.almacen?.nombre }}<template v-if="toma.periodo"> · Periodo {{ toma.periodo }}</template> ·
            abierta el {{ fecha(toma.fecha_apertura) }} por {{ toma.usuario_apertura?.nombre ?? '—' }}
          </p>
          <p class="text-sm" :class="toma.linea || toma.marca || toma.proveedor ? 'font-semibold text-plum-700' : 'text-mist-600'">
            {{ describirAlcance(toma) }}<template v-if="toma.linea || toma.marca || toma.proveedor">: solo se cuentan y ajustan esos productos.</template>
          </p>
          <p v-if="toma.estado === 'cerrada'" class="text-mist-600">Cerrada el {{ fecha(toma.fecha_cierre) }} por {{ toma.usuario_cierre?.nombre ?? '—' }}</p>
          <p v-if="toma.estado === 'anulada'" class="text-mist-600">Anulada el {{ fecha(toma.fecha_cierre) }} por {{ toma.usuario_anula?.nombre ?? '—' }}: {{ toma.motivo_anulacion }}</p>
        </div>
        <div v-if="puedeCerrar" class="flex flex-wrap gap-2">
          <button type="button" class="btn-secundario" @click="abrirModal('anular')">Anular toma</button>
          <button type="button" class="btn-primario" @click="abrirModal('cerrar')">Cerrar y ajustar existencias</button>
        </div>
      </div>

      <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
      <p v-if="errorAccion" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorAccion }}</p>

      <!-- Avance -->
      <section class="mt-6 rounded-xl border border-mist-200 bg-white p-5" aria-labelledby="titulo-avance">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h2 id="titulo-avance" class="font-bold">Avance del conteo</h2>
          <p class="text-sm text-mist-600">{{ resumen.contados ?? 0 }} de {{ resumen.total_productos ?? 0 }} productos contados</p>
        </div>
        <div class="mt-3 h-2.5 overflow-hidden rounded-full bg-mist-100" role="progressbar" :aria-valuenow="avance" aria-valuemin="0" aria-valuemax="100" :aria-label="`Avance del conteo: ${avance} %`">
          <div class="h-full rounded-full bg-plum-600 transition-all" :style="{ width: `${avance}%` }"></div>
        </div>
        <dl class="mt-4 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
          <div class="rounded-lg bg-mist-50 px-3 py-2">
            <dt class="text-mist-600">Pendientes</dt>
            <dd class="text-xl font-bold">{{ resumen.pendientes ?? 0 }}</dd>
          </div>
          <div class="rounded-lg bg-mist-50 px-3 py-2">
            <dt class="text-mist-600">Cuadran</dt>
            <dd class="text-xl font-bold">{{ (resumen.contados ?? 0) - (resumen.con_diferencia ?? 0) }}</dd>
          </div>
          <div class="rounded-lg bg-jade-100 px-3 py-2 text-jade-700">
            <dt>Con sobrante</dt>
            <dd class="text-xl font-bold">{{ resumen.sobrantes ?? 0 }} <span class="text-sm font-semibold">(+{{ formatoNumero(resumen.unidades_sobrantes) }} u.)</span></dd>
          </div>
          <div class="rounded-lg bg-crimson-100 px-3 py-2 text-crimson-700">
            <dt>Con faltante</dt>
            <dd class="text-xl font-bold">{{ resumen.faltantes ?? 0 }} <span class="text-sm font-semibold">(−{{ formatoNumero(resumen.unidades_faltantes) }} u.)</span></dd>
          </div>
        </dl>
      </section>

      <!-- Lector -->
      <section v-if="puedeContar" class="mt-4 rounded-xl border border-plum-600/30 bg-plum-100 p-5" aria-labelledby="titulo-lector">
        <h2 id="titulo-lector" class="font-bold">Contar con el lector</h2>
        <form class="mt-3 flex flex-wrap gap-2" @submit.prevent="alLeer">
          <label for="lector" class="sr-only">Código de barras</label>
          <input
            id="lector"
            ref="escaner"
            v-model="lectura"
            type="text"
            class="campo min-w-0 flex-1"
            placeholder="Escanea el código (cada lectura suma 1; «12*código» suma 12)"
            autocomplete="off"
            autofocus
            :disabled="leyendo"
            aria-describedby="lector-ayuda"
          />
          <button type="submit" class="btn-primario" :disabled="leyendo">Sumar</button>
        </form>
        <p id="lector-ayuda" class="mt-2 text-sm text-mist-600">Si escribes un nombre en lugar de un código, se busca en la tabla para contarlo a mano.</p>

        <ul v-if="ultimas.length" class="mt-3 space-y-1 text-sm" aria-live="polite">
          <li v-for="u in ultimas" :key="u.clave" class="flex flex-wrap justify-between gap-2 rounded-lg bg-white px-3 py-2">
            <template v-if="u.error">
              <span class="font-semibold text-crimson-700">{{ u.cod_producto }}: {{ u.error }}</span>
            </template>
            <template v-else>
              <span><span class="font-semibold">+{{ formatoNumero(u.sumado) }}</span> {{ u.nombre_producto }} <span v-if="u.agregado" class="text-honey-700">(no estaba en la toma: se agregó)</span></span>
              <span class="text-mist-600">Total contado: <span class="font-semibold text-ink-900">{{ formatoNumero(u.stock_contado) }}</span></span>
            </template>
          </li>
        </ul>
      </section>

      <!-- Detalle -->
      <form class="mt-6 grid gap-3 sm:grid-cols-3" role="search" @submit.prevent="listado.aplicarFiltros">
        <div class="sm:col-span-2">
          <label for="f-buscar" class="mb-1.5 block text-sm font-semibold">Buscar en la toma</label>
          <input id="f-buscar" v-model="filtros.buscar" type="search" class="campo" placeholder="Nombre o código" autocomplete="off" @input="listado.buscarConRetraso" />
        </div>
        <div>
          <label for="f-estado" class="mb-1.5 block text-sm font-semibold">Mostrar</label>
          <select id="f-estado" v-model="filtros.estado" class="campo" @change="listado.aplicarFiltros">
            <option value="">Todos</option>
            <option value="pendiente">Sin contar</option>
            <option value="contado">Contados</option>
            <option value="diferencia">Con diferencia</option>
          </select>
        </div>
      </form>

      <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

      <div v-else-if="!cargando && filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
        <p class="font-semibold">{{ filtros.estado === 'pendiente' ? '¡No queda nada por contar!' : 'No hay productos con estos filtros.' }}</p>
      </div>

      <div v-else class="mt-4 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
            <tr>
              <th scope="col" class="px-4 py-3 font-semibold">Producto</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Sistema</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Contado</th>
              <th scope="col" class="px-4 py-3 font-semibold">Diferencia</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-mist-100">
            <tr v-for="f in filas" :key="f.id_detalle">
              <td class="px-4 py-3">
                <p class="font-semibold">{{ f.nombre_producto }}</p>
                <p class="text-xs text-mist-600">
                  {{ f.cod_producto }}<template v-if="f.tam_producto"> · {{ f.tam_producto }}</template>
                  <template v-if="f.contado_por"> · contó {{ f.contado_por }}</template>
                </p>
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-right">{{ formatoNumero(f.stock_sistema) }}</td>
              <td class="whitespace-nowrap px-4 py-3 text-right">
                <template v-if="puedeContar">
                  <label :for="`contado-${f.id_producto}`" class="sr-only">Cantidad contada de {{ f.nombre_producto }}</label>
                  <input
                    :id="`contado-${f.id_producto}`"
                    :value="borradores[f.id_producto] ?? (f.stock_contado === null ? '' : Number(f.stock_contado))"
                    type="number"
                    min="0"
                    step="any"
                    inputmode="decimal"
                    class="campo ml-auto w-28 py-1.5 text-right"
                    :disabled="guardandoFila === f.id_producto"
                    :aria-invalid="!!errorFila[f.id_producto]"
                    :aria-describedby="errorFila[f.id_producto] ? `contado-${f.id_producto}-error` : undefined"
                    placeholder="—"
                    @input="borradores[f.id_producto] = $event.target.value"
                    @keydown.enter.prevent="guardarFila(f)"
                    @blur="guardarFila(f)"
                  />
                  <p v-if="errorFila[f.id_producto]" :id="`contado-${f.id_producto}-error`" class="mt-1 text-xs text-crimson-700">{{ errorFila[f.id_producto] }}</p>
                </template>
                <span v-else class="font-semibold">{{ f.stock_contado === null ? '—' : formatoNumero(f.stock_contado) }}</span>
              </td>
              <td class="whitespace-nowrap px-4 py-3">
                <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[diferenciaConteo(f.diferencia).tono]">
                  {{ diferenciaConteo(f.diferencia).texto }}
                </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="!error && total > 0" class="mt-4">
        <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="productos" @cambiar="listado.irA" />
      </div>
    </template>

    <ModalDialog :abierto="confirmandoCierre" titulo="Cerrar la toma" ancho="max-w-md" @cerrar="!procesando && (confirmandoCierre = false)">
      <div class="space-y-3 text-sm">
        <p v-if="resumen.pendientes > 0" class="rounded-lg bg-honey-100 px-4 py-3 text-honey-700">
          Faltan {{ resumen.pendientes }} producto(s) por contar. Cuenta todos (escribe 0 si no hay) antes de cerrar.
        </p>
        <template v-else>
          <p>
            Se ajustarán las existencias de <span class="font-bold">{{ resumen.con_diferencia }}</span> producto(s):
            {{ resumen.sobrantes }} con sobrante y {{ resumen.faltantes }} con faltante.
          </p>
          <p class="text-mist-600">
            Las ventas y demás movimientos hechos mientras la toma estaba abierta se respetan. El cierre no se puede deshacer;
            cada ajuste queda en Movimientos con la referencia TOMA-{{ idToma }}.
          </p>
        </template>
        <p v-if="errorModal" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-crimson-700">{{ errorModal }}</p>
      </div>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="procesando" @click="confirmandoCierre = false">Volver</button>
        <button type="button" class="btn-primario" :disabled="procesando || resumen.pendientes > 0" @click="confirmarCierre">
          {{ procesando ? 'Cerrando…' : 'Sí, cerrar y ajustar' }}
        </button>
      </template>
    </ModalDialog>

    <ModalDialog :abierto="anulando" titulo="Anular la toma" ancho="max-w-md" @cerrar="!procesando && (anulando = false)">
      <form id="form-anular-toma" class="space-y-3" @submit.prevent="confirmarAnulacion">
        <p class="text-sm">Se descartan los conteos y las existencias no cambian. La toma queda en el historial como anulada.</p>
        <p v-if="errorModal" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorModal }}</p>
        <FormField id="motivo-anulacion" etiqueta="Motivo">
          <textarea id="motivo-anulacion" v-model="motivoAnulacion" rows="3" maxlength="300" class="campo"></textarea>
        </FormField>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="procesando" @click="anulando = false">Volver</button>
        <button
          type="submit"
          form="form-anular-toma"
          class="inline-flex items-center justify-center rounded-lg bg-crimson-700 px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="procesando"
        >
          {{ procesando ? 'Anulando…' : 'Sí, anular toma' }}
        </button>
      </template>
    </ModalDialog>
  </div>
</template>
