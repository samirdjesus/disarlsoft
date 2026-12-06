<script setup>
import { computed, nextTick, reactive, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import { formatoMoneda, formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import { analizarEntrada } from '@/modules/ventas/entrada'
import { fechaCorta, hoyISO } from '@/modules/ventas/fechas'
import { CLASES_TONO } from '@/modules/inventario/inventario'
import BuscadorProductoCompra from './BuscadorProductoCompra.vue'
import { anularFactura, consultarFactura, copiarOrden, editarFactura, editarRenglon, guardarRenglon, quitarRenglon } from './api'
import { ESTADOS_FACTURA } from './compras'

// Cargar los productos de una factura, tal como vienen en la factura física del proveedor.
// - Lector: cada lectura suma 1 ("12*código" suma 12).
// - En la tabla se escribe la cantidad total y el precio de cada renglón (reemplaza).
// Cada cambio se guarda en el servidor de inmediato.

const props = defineProps({ idFactura: { type: Number, required: true } })
const emit = defineEmits(['volver'])

const auth = useAuthStore()
const router = useRouter()
const { aviso, errorAccion, avisar } = useAvisos(6000)

const factura = ref(null)
const error = ref('')
const registrada = computed(() => factura.value?.estado === 'registrada')
const puedeCargar = computed(() => registrada.value && auth.can('compras.facturas', 'crear'))
const puedeEditarDatos = computed(() => registrada.value && auth.can('compras.facturas', 'editar'))
const puedeAnular = computed(() => registrada.value && auth.can('compras.facturas', 'eliminar'))
const puedeRecibir = computed(() => registrada.value && auth.can('compras.comparacion', 'ver'))

async function cargar() {
  try {
    factura.value = await consultarFactura(props.idFactura)
    error.value = ''
  } catch (e) {
    error.value = mensajeError(e)
  }
}
watch(() => props.idFactura, cargar, { immediate: true })

// Refleja en pantalla un renglón guardado y el nuevo total
function reflejar(renglon) {
  const lista = factura.value.detalles
  const i = lista.findIndex((d) => d.id_detalle === renglon.id_detalle)
  const fila = { ...renglon, producto: { cod_producto: renglon.cod_producto, tam_producto: renglon.tam_producto } }
  if (i >= 0) lista.splice(i, 1, { ...lista[i], ...renglon, producto: lista[i].producto })
  else lista.push(fila)
  Object.assign(factura.value, renglon.factura)
  delete borradores[renglon.id_detalle]
}

// ── Lector ──
const lector = ref(null)
const lectura = ref('')
const leyendo = ref(false)
const ultimas = ref([])

async function enfocarLector() {
  await nextTick()
  lector.value?.focus()
}

async function agregar(datos, etiqueta) {
  leyendo.value = true
  try {
    const r = await guardarRenglon(props.idFactura, { ...datos, sumar: true })
    reflejar(r)
    ultimas.value = [{ ...r, sumado: datos.cantidad_facturada, clave: Date.now() }, ...ultimas.value].slice(0, 5)
  } catch (e) {
    ultimas.value = [{ error: mensajeError(e), etiqueta, clave: Date.now() }, ...ultimas.value].slice(0, 5)
  } finally {
    leyendo.value = false
    enfocarLector()
  }
}

async function alLeer() {
  const { termino, cantidad } = analizarEntrada(lectura.value)
  lectura.value = ''
  if (!termino) return
  await agregar({ cod_producto: termino, cantidad_facturada: cantidad ?? 1 }, termino)
}

const alElegir = (p) => agregar({ id_producto: p.id_producto, cantidad_facturada: 1 }, p.nombre_producto)

// ── Edición de renglones ──
const borradores = reactive({}) // id_detalle → { cantidad_facturada?, precio_compra? } aún sin guardar
const errorFila = reactive({})
const guardandoFila = ref(null)

function escribir(d, campo, valor) {
  borradores[d.id_detalle] = { ...borradores[d.id_detalle], [campo]: valor }
}
const valor = (d, campo) => borradores[d.id_detalle]?.[campo] ?? Number(d[campo])

async function guardarFila(d) {
  const cambios = borradores[d.id_detalle]
  if (!cambios || guardandoFila.value === d.id_detalle) return
  const datos = {}
  for (const [campo, v] of Object.entries(cambios)) {
    if (v === '' || !Number.isFinite(Number(v))) {
      errorFila[d.id_detalle] = 'Escribe un número.'
      return
    }
    if (Number(v) !== Number(d[campo])) datos[campo] = Number(v)
  }
  if (!Object.keys(datos).length) {
    delete borradores[d.id_detalle]
    return
  }
  guardandoFila.value = d.id_detalle
  errorFila[d.id_detalle] = ''
  try {
    reflejar(await editarRenglon(props.idFactura, d.id_detalle, datos))
  } catch (e) {
    errorFila[d.id_detalle] = mensajeError(e)
  } finally {
    guardandoFila.value = null
  }
}

async function quitar(d) {
  errorAccion.value = ''
  try {
    const r = await quitarRenglon(props.idFactura, d.id_detalle)
    factura.value.detalles = factura.value.detalles.filter((x) => x.id_detalle !== d.id_detalle)
    Object.assign(factura.value, r.factura)
  } catch (e) {
    errorAccion.value = mensajeError(e)
  }
}

async function traerOrden() {
  errorAccion.value = ''
  try {
    const r = await copiarOrden(props.idFactura)
    factura.value = r
    avisar(r.copiados
      ? `Se copiaron ${r.copiados} producto(s) de la orden. Corrige cantidades y precios según la factura física.`
      : 'Todos los productos de la orden ya estaban en la factura.')
  } catch (e) {
    errorAccion.value = mensajeError(e)
  }
}

// ── Datos generales y anulación ──
const editandoDatos = ref(false)
const datos = reactive({ numero_factura: '', fecha_factura: '', observaciones: '' })
const anulando = ref(false)
const motivo = ref('')
const errorModal = ref('')
const enviando = ref(false)

function abrirDatos() {
  Object.assign(datos, {
    numero_factura: factura.value.numero_factura,
    fecha_factura: String(factura.value.fecha_factura).slice(0, 10),
    observaciones: factura.value.observaciones ?? '',
  })
  errorModal.value = ''
  editandoDatos.value = true
}

async function guardarDatos() {
  enviando.value = true
  errorModal.value = ''
  try {
    factura.value = await editarFactura(props.idFactura, { ...datos, observaciones: datos.observaciones.trim() || null })
    editandoDatos.value = false
    avisar('Datos de la factura actualizados.')
  } catch (e) {
    errorModal.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}

async function confirmarAnulacion() {
  if (motivo.value.trim().length < 5) {
    errorModal.value = 'Explica por qué se anula (al menos 5 caracteres).'
    return
  }
  enviando.value = true
  errorModal.value = ''
  try {
    factura.value = await anularFactura(props.idFactura, motivo.value.trim())
    anulando.value = false
    avisar('Factura anulada. El inventario no cambió.')
  } catch (e) {
    errorModal.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}

const unidades = computed(() => (factura.value?.detalles ?? []).reduce((s, d) => s + Number(d.cantidad_facturada), 0))
const recibir = () => router.push({ path: '/compras/recibir', query: { factura: props.idFactura } })
</script>

<template>
  <div>
    <button type="button" class="text-sm font-semibold text-plum-600 hover:text-plum-700" @click="emit('volver')">← Volver a las facturas</button>

    <p v-if="error" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <template v-if="factura">
      <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 class="flex flex-wrap items-center gap-3 text-3xl font-bold tracking-tight">
            Factura {{ factura.numero_factura }}
            <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[ESTADOS_FACTURA[factura.estado]?.tono]">{{ ESTADOS_FACTURA[factura.estado]?.texto }}</span>
          </h1>
          <p class="mt-1.5 text-mist-600">
            {{ factura.proveedor?.nombre_proveedor }} · {{ factura.almacen?.nombre }} · {{ fechaCorta(factura.fecha_factura) }} ·
            {{ factura.orden ? `Orden ${factura.orden.numero_orden}` : 'Compra directa' }}
          </p>
          <p v-if="factura.observaciones" class="text-sm text-mist-600">{{ factura.observaciones }}</p>
          <p v-if="factura.estado === 'procesada'" class="text-sm text-mist-600">
            Recibida por {{ factura.proceso?.nombre ?? '—' }}<template v-if="factura.novedades_count"> · {{ factura.novedades_count }} novedad(es)</template>
          </p>
          <p v-if="factura.estado === 'anulada'" class="text-sm text-mist-600">Anulada por {{ factura.anulo?.nombre ?? '—' }}: {{ factura.motivo_anulacion }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
          <button v-if="puedeAnular" type="button" class="btn-secundario" @click="(anulando = true), (motivo = ''), (errorModal = '')">Anular</button>
          <button v-if="puedeEditarDatos" type="button" class="btn-secundario" @click="abrirDatos">Editar datos</button>
          <button v-if="puedeRecibir" type="button" class="btn-primario" :disabled="!factura.detalles.length" @click="recibir">Recibir compra →</button>
        </div>
      </div>

      <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
      <p v-if="errorAccion" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorAccion }}</p>

      <!-- Carga de productos -->
      <section v-if="puedeCargar" class="mt-6 rounded-xl border border-plum-600/30 bg-plum-100 p-5" aria-labelledby="titulo-carga">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h2 id="titulo-carga" class="font-bold">Cargar productos</h2>
          <button v-if="factura.id_orden" type="button" class="text-sm font-semibold text-plum-600 hover:text-plum-700" @click="traerOrden">
            Copiar los productos de la orden
          </button>
        </div>
        <div class="mt-3 grid gap-4 lg:grid-cols-2">
          <form @submit.prevent="alLeer">
            <label for="lector-factura" class="mb-1.5 block text-sm font-semibold">Lector de código de barras</label>
            <div class="flex gap-2">
              <input
                id="lector-factura"
                ref="lector"
                v-model="lectura"
                type="text"
                class="campo min-w-0 flex-1"
                placeholder="Escanea (suma 1; «12*código» suma 12)"
                autocomplete="off"
                autofocus
                :disabled="leyendo"
              />
              <button type="submit" class="btn-primario" :disabled="leyendo">Sumar</button>
            </div>
          </form>
          <BuscadorProductoCompra :id-proveedor="factura.id_proveedor" :id-almacen="factura.id_almacen" @elegir="alElegir" />
        </div>

        <ul v-if="ultimas.length" class="mt-3 space-y-1 text-sm" aria-live="polite">
          <li v-for="u in ultimas" :key="u.clave" class="flex flex-wrap justify-between gap-2 rounded-lg bg-white px-3 py-2">
            <span v-if="u.error" class="font-semibold text-crimson-700">{{ u.etiqueta }}: {{ u.error }}</span>
            <template v-else>
              <span><span class="font-semibold">+{{ formatoNumero(u.sumado) }}</span> {{ u.nombre_producto }}</span>
              <span class="text-mist-600">Total en la factura: <span class="font-semibold text-ink-900">{{ formatoNumero(u.cantidad_facturada) }}</span></span>
            </template>
          </li>
        </ul>
      </section>

      <!-- Renglones -->
      <div v-if="!factura.detalles.length" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
        <p class="font-semibold">La factura todavía no tiene productos.</p>
        <p v-if="puedeCargar" class="mt-1 text-mist-600">Escanéalos o búscalos arriba.</p>
      </div>

      <div v-else class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
            <tr>
              <th scope="col" class="px-4 py-3 font-semibold">Producto</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Cantidad</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Precio unitario</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Total</th>
              <th v-if="factura.estado === 'procesada'" scope="col" class="px-4 py-3 text-right font-semibold">Entró</th>
              <th v-if="puedeCargar" scope="col" class="px-4 py-3"><span class="sr-only">Quitar</span></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-mist-100">
            <tr v-for="d in factura.detalles" :key="d.id_detalle">
              <td class="px-4 py-2.5">
                <p class="font-semibold">{{ d.nombre_producto }}</p>
                <p class="text-xs text-mist-600">{{ d.producto?.cod_producto }}<template v-if="d.producto?.tam_producto"> · {{ d.producto.tam_producto }}</template></p>
                <p v-if="errorFila[d.id_detalle]" class="mt-1 text-xs text-crimson-700" role="alert">{{ errorFila[d.id_detalle] }}</p>
              </td>
              <template v-if="puedeCargar">
                <td class="px-4 py-2.5 text-right">
                  <label :for="`cant-${d.id_detalle}`" class="sr-only">Cantidad de {{ d.nombre_producto }}</label>
                  <input
                    :id="`cant-${d.id_detalle}`"
                    :value="valor(d, 'cantidad_facturada')"
                    type="number" min="0.01" step="any" inputmode="decimal"
                    class="campo ml-auto w-24 py-1.5 text-right"
                    :disabled="guardandoFila === d.id_detalle"
                    @input="escribir(d, 'cantidad_facturada', $event.target.value)"
                    @keydown.enter.prevent="guardarFila(d)"
                    @blur="guardarFila(d)"
                  />
                </td>
                <td class="px-4 py-2.5 text-right">
                  <label :for="`precio-${d.id_detalle}`" class="sr-only">Precio de {{ d.nombre_producto }}</label>
                  <input
                    :id="`precio-${d.id_detalle}`"
                    :value="valor(d, 'precio_compra')"
                    type="number" min="0" step="any" inputmode="decimal"
                    class="campo ml-auto w-32 py-1.5 text-right"
                    :disabled="guardandoFila === d.id_detalle"
                    @input="escribir(d, 'precio_compra', $event.target.value)"
                    @keydown.enter.prevent="guardarFila(d)"
                    @blur="guardarFila(d)"
                  />
                </td>
              </template>
              <template v-else>
                <td class="whitespace-nowrap px-4 py-2.5 text-right">{{ formatoNumero(d.cantidad_facturada) }}</td>
                <td class="whitespace-nowrap px-4 py-2.5 text-right">{{ formatoMoneda(d.precio_compra) }}</td>
              </template>
              <td class="whitespace-nowrap px-4 py-2.5 text-right font-semibold">{{ formatoMoneda(d.total_linea) }}</td>
              <td v-if="factura.estado === 'procesada'" class="whitespace-nowrap px-4 py-2.5 text-right">{{ formatoNumero(d.cantidad_ingresada ?? 0) }}</td>
              <td v-if="puedeCargar" class="whitespace-nowrap px-4 py-2.5 text-right">
                <button type="button" class="font-semibold text-crimson-700 hover:opacity-80" @click="quitar(d)">
                  Quitar<span class="sr-only"> {{ d.nombre_producto }}</span>
                </button>
              </td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="border-t border-mist-200">
              <th scope="row" class="px-4 py-3 text-left font-semibold">{{ factura.detalles.length }} producto(s)</th>
              <td class="whitespace-nowrap px-4 py-3 text-right font-semibold">{{ formatoNumero(unidades) }}</td>
              <td></td>
              <td class="whitespace-nowrap px-4 py-3 text-right text-lg font-bold">{{ formatoMoneda(factura.total) }}</td>
              <td v-if="factura.estado === 'procesada' || puedeCargar"></td>
            </tr>
          </tfoot>
        </table>
      </div>
      <p v-if="puedeCargar && factura.detalles.length" class="mt-2 text-sm text-mist-600">
        Revisa que el total coincida con el de la factura física antes de recibirla.
      </p>
    </template>

    <ModalDialog :abierto="editandoDatos" titulo="Datos de la factura" ancho="max-w-md" @cerrar="!enviando && (editandoDatos = false)">
      <form id="form-datos-factura" class="space-y-4" @submit.prevent="guardarDatos">
        <p v-if="errorModal" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorModal }}</p>
        <FormField id="datos-numero" etiqueta="Número de la factura">
          <input id="datos-numero" v-model="datos.numero_factura" type="text" maxlength="60" class="campo" />
        </FormField>
        <FormField id="datos-fecha" etiqueta="Fecha">
          <input id="datos-fecha" v-model="datos.fecha_factura" type="date" :max="hoyISO()" class="campo" />
        </FormField>
        <FormField id="datos-obs" etiqueta="Observaciones">
          <textarea id="datos-obs" v-model="datos.observaciones" rows="2" maxlength="300" class="campo"></textarea>
        </FormField>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="editandoDatos = false">Cancelar</button>
        <button type="submit" form="form-datos-factura" class="btn-primario" :disabled="enviando">{{ enviando ? 'Guardando…' : 'Guardar' }}</button>
      </template>
    </ModalDialog>

    <ModalDialog :abierto="anulando" titulo="Anular la factura" ancho="max-w-md" @cerrar="!enviando && (anulando = false)">
      <form id="form-anular-factura" class="space-y-3" @submit.prevent="confirmarAnulacion">
        <p class="text-sm">La factura queda en el historial como anulada; el inventario no cambia. Su número se podrá volver a registrar.</p>
        <p v-if="errorModal" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorModal }}</p>
        <FormField id="motivo-factura" etiqueta="Motivo">
          <textarea id="motivo-factura" v-model="motivo" rows="3" maxlength="300" class="campo"></textarea>
        </FormField>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="anulando = false">Volver</button>
        <button
          type="submit"
          form="form-anular-factura"
          class="inline-flex items-center justify-center rounded-lg bg-crimson-700 px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="enviando"
        >{{ enviando ? 'Anulando…' : 'Sí, anular factura' }}</button>
      </template>
    </ModalDialog>
  </div>
</template>
