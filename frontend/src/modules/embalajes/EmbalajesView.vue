<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import { useListado } from '@/composables/useListado'
import { formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import { fechaCorta, hoyISO } from '@/modules/ventas/fechas'
import SelectorAlmacen from '@/modules/inventario/SelectorAlmacen.vue'
import BuscadorProducto from '@/modules/inventario/BuscadorProducto.vue'
import { convertir, crearRelacion, editarRelacion, listarRelaciones } from './api'
import { SENTIDOS, calcularConversion, describirRelacion, maximoConvertible } from './embalajes'

// Cambio de embalaje: desarmar un empaque grande en unidades (1 caja → 12 jabones) o armarlo
// con unidades. Cada conversión queda registrada y sus movimientos llevan la referencia EMB-<n.º>.

const auth = useAuthStore()
const { aviso, errorAccion, avisar } = useAvisos(8000)
const puedeConvertir = computed(() => auth.can('embalajes', 'crear'))
const puedeConfigurar = computed(() => auth.can('embalajes', 'editar'))

const idAlmacen = ref(auth.almacenActivo?.id_almacen ?? '')
const buscar = ref('')
const verInactivas = ref(false)

// ── Relaciones ──
const relaciones = ref([])
const cargando = ref(false)
const error = ref('')
let temporizador = null
onBeforeUnmount(() => clearTimeout(temporizador))

async function cargarRelaciones() {
  if (!idAlmacen.value) return
  cargando.value = true
  error.value = ''
  try {
    relaciones.value = await listarRelaciones({
      id_almacen: idAlmacen.value,
      buscar: buscar.value.trim() || undefined,
      incluir_inactivas: verInactivas.value ? 1 : undefined,
    })
  } catch (e) {
    error.value = mensajeError(e)
  } finally {
    cargando.value = false
  }
}
watch([idAlmacen, verInactivas], cargarRelaciones, { immediate: true })
function alBuscar() {
  clearTimeout(temporizador)
  temporizador = setTimeout(cargarRelaciones, 350)
}

// ── Historial ──
const historial = useListado('embalajes/conversiones', { id_almacen: idAlmacen.value, sentido: '' }, 10)
watch(idAlmacen, (id) => {
  historial.filtros.id_almacen = id
  historial.aplicarFiltros()
})

const fecha = (valor) => {
  const d = new Date(valor)
  return Number.isNaN(d.getTime()) ? '' : `${fechaCorta(hoyISO(d))} ${d.toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' })}`
}

// ── Convertir ──
const convirtiendo = ref(null) // relación elegida
const conv = reactive({ sentido: 'desarmar', cantidad: '', observaciones: '' })
const errorConv = ref('')
const enviando = ref(false)
const vista = computed(() => convirtiendo.value && calcularConversion(conv.sentido, convirtiendo.value.factor_conversion, conv.cantidad))
const maximo = computed(() => maximoConvertible(convirtiendo.value, conv.sentido))

function abrirConversion(r, sentido = 'desarmar') {
  convirtiendo.value = r
  Object.assign(conv, { sentido, cantidad: '', observaciones: '' })
  errorConv.value = ''
}

async function confirmarConversion() {
  errorConv.value = ''
  if (!vista.value) {
    errorConv.value = 'Escribe una cantidad mayor que cero.'
    return
  }
  if (vista.value.cantidad_padre > maximo.value) {
    errorConv.value = `Con las existencias actuales se pueden ${conv.sentido} como máximo ${formatoNumero(maximo.value)}.`
    return
  }
  enviando.value = true
  try {
    const c = await convertir(convirtiendo.value.id_embalaje, {
      id_almacen: idAlmacen.value,
      sentido: conv.sentido,
      cantidad_padre: vista.value.cantidad_padre,
      observaciones: conv.observaciones.trim() || null,
    })
    convirtiendo.value = null
    avisar(conv.sentido === 'desarmar'
      ? `EMB-${c.id_conversion}: se desarmaron ${formatoNumero(c.cantidad_padre)} «${c.producto_padre?.nombre_producto}» en ${formatoNumero(c.cantidad_hijo)} «${c.producto_hijo?.nombre_producto}».`
      : `EMB-${c.id_conversion}: se armaron ${formatoNumero(c.cantidad_padre)} «${c.producto_padre?.nombre_producto}» con ${formatoNumero(c.cantidad_hijo)} «${c.producto_hijo?.nombre_producto}».`)
    cargarRelaciones()
    historial.aplicarFiltros()
  } catch (e) {
    errorConv.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}

// ── Configurar relaciones ──
const formRelacion = ref(false)
const nueva = reactive({ padre: null, hijo: null, factor: '' })
const errorRelacion = ref('')

function abrirNueva() {
  Object.assign(nueva, { padre: null, hijo: null, factor: '' })
  errorRelacion.value = ''
  formRelacion.value = true
}

async function guardarRelacion() {
  errorRelacion.value = ''
  if (!nueva.padre || !nueva.hijo) {
    errorRelacion.value = 'Elige los dos productos.'
    return
  }
  if (nueva.padre.id_producto === nueva.hijo.id_producto) {
    errorRelacion.value = 'Deben ser dos productos distintos.'
    return
  }
  if (!(Number(nueva.factor) > 0)) {
    errorRelacion.value = 'Escribe cuántas unidades salen de un empaque (mayor que cero).'
    return
  }
  enviando.value = true
  try {
    const r = await crearRelacion({ id_producto_padre: nueva.padre.id_producto, id_producto_hijo: nueva.hijo.id_producto, factor_conversion: Number(nueva.factor) })
    formRelacion.value = false
    avisar(`Relación creada: ${describirRelacion(r)}.`)
    cargarRelaciones()
  } catch (e) {
    errorRelacion.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}

const editandoFactor = ref(null)
const factorNuevo = ref('')
async function guardarFactor(r) {
  errorAccion.value = ''
  if (!(Number(factorNuevo.value) > 0)) {
    errorAccion.value = 'El factor debe ser mayor que cero.'
    return
  }
  try {
    await editarRelacion(r.id_embalaje, { factor_conversion: Number(factorNuevo.value) })
    editandoFactor.value = null
    avisar('Factor actualizado. Las conversiones ya hechas conservan el factor que usaron.')
    cargarRelaciones()
  } catch (e) {
    errorAccion.value = mensajeError(e)
  }
}

async function alternarActiva(r) {
  errorAccion.value = ''
  try {
    await editarRelacion(r.id_embalaje, { activo: !r.activo })
    avisar(r.activo ? 'Relación desactivada: ya no se puede usar para convertir.' : 'Relación activada.')
    cargarRelaciones()
  } catch (e) {
    errorAccion.value = mensajeError(e)
  }
}
</script>

<template>
  <div>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">Cambio de embalaje</h1>
        <p class="mt-1.5 max-w-2xl text-mist-600">
          Desarma un empaque grande en unidades (por ejemplo, 1 caja en 12 jabones) o arma el empaque con unidades. Las existencias de los dos productos cambian a la vez.
        </p>
      </div>
      <button v-if="puedeConfigurar" type="button" class="btn-secundario" @click="abrirNueva">Nueva relación</button>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
    <p v-if="errorAccion" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorAccion }}</p>

    <form class="mt-6 grid gap-3 sm:grid-cols-3" role="search" @submit.prevent="cargarRelaciones">
      <SelectorAlmacen v-if="auth.almacenes.length > 1" v-model="idAlmacen" />
      <div>
        <label for="f-buscar" class="mb-1.5 block text-sm font-semibold">Producto</label>
        <input id="f-buscar" v-model="buscar" type="search" class="campo" placeholder="Nombre o código" autocomplete="off" @input="alBuscar" />
      </div>
      <label v-if="puedeConfigurar" class="flex items-center gap-2 self-end pb-2.5 text-sm font-semibold">
        <input v-model="verInactivas" type="checkbox" class="size-4 accent-plum-600" /> Ver también las desactivadas
      </label>
    </form>

    <!-- Relaciones -->
    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>
    <div v-else-if="!cargando && !relaciones.length" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <p class="font-semibold">No hay relaciones de embalaje{{ buscar ? ' que coincidan' : '' }}.</p>
      <p v-if="puedeConfigurar" class="mt-1 text-mist-600">Crea una con «Nueva relación»: qué producto se desarma, en cuál y cuántas unidades salen.</p>
    </div>

    <ul v-else class="mt-6 grid gap-3 lg:grid-cols-2" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <li v-for="r in relaciones" :key="r.id_embalaje" class="rounded-xl border bg-white p-4" :class="r.activo ? 'border-mist-200' : 'border-dashed border-mist-200 opacity-70'">
        <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-3">
          <div>
            <p class="text-xs font-semibold uppercase text-mist-600">Empaque</p>
            <p class="font-bold">{{ r.producto_padre?.nombre_producto }}</p>
            <p class="text-xs text-mist-600">{{ r.producto_padre?.cod_producto }}</p>
            <p class="mt-1 text-sm">Existencias: <span class="font-semibold">{{ formatoNumero(r.stock_padre) }}</span></p>
          </div>
          <div class="text-center">
            <template v-if="editandoFactor === r.id_embalaje">
              <label :for="`factor-${r.id_embalaje}`" class="sr-only">Nuevo factor</label>
              <input :id="`factor-${r.id_embalaje}`" v-model="factorNuevo" type="number" min="0.01" step="any" class="campo w-20 py-1 text-center" @keydown.enter.prevent="guardarFactor(r)" />
              <div class="mt-1 flex justify-center gap-2 text-xs">
                <button type="button" class="font-semibold text-plum-600" @click="guardarFactor(r)">Guardar</button>
                <button type="button" class="text-mist-600" @click="editandoFactor = null">Cancelar</button>
              </div>
            </template>
            <template v-else>
              <p class="rounded-full bg-plum-100 px-3 py-1 text-sm font-bold text-plum-700">× {{ formatoNumero(r.factor_conversion) }}</p>
              <button v-if="puedeConfigurar" type="button" class="mt-1 text-xs font-semibold text-plum-600" @click="(editandoFactor = r.id_embalaje), (factorNuevo = Number(r.factor_conversion))">
                Cambiar<span class="sr-only"> el factor de {{ r.producto_padre?.nombre_producto }}</span>
              </button>
            </template>
          </div>
          <div class="text-right">
            <p class="text-xs font-semibold uppercase text-mist-600">Unidades</p>
            <p class="font-bold">{{ r.producto_hijo?.nombre_producto }}</p>
            <p class="text-xs text-mist-600">{{ r.producto_hijo?.cod_producto }}</p>
            <p class="mt-1 text-sm">Existencias: <span class="font-semibold">{{ formatoNumero(r.stock_hijo) }}</span></p>
          </div>
        </div>
        <div class="mt-4 flex flex-wrap items-center justify-end gap-2">
          <span v-if="!r.activo" class="mr-auto rounded-full bg-mist-100 px-2.5 py-1 text-xs font-semibold text-mist-600">Desactivada</span>
          <button v-if="puedeConfigurar" type="button" class="btn-secundario" @click="alternarActiva(r)">{{ r.activo ? 'Desactivar' : 'Activar' }}</button>
          <template v-if="r.activo && puedeConvertir">
            <button type="button" class="btn-secundario" @click="abrirConversion(r, 'armar')">Armar</button>
            <button type="button" class="btn-primario" @click="abrirConversion(r, 'desarmar')">Desarmar</button>
          </template>
        </div>
      </li>
    </ul>

    <!-- Historial -->
    <section class="mt-10" aria-labelledby="titulo-historial">
      <div class="flex flex-wrap items-end justify-between gap-3">
        <h2 id="titulo-historial" class="text-xl font-bold">Conversiones hechas</h2>
        <div>
          <label for="f-sentido" class="mb-1.5 block text-sm font-semibold">Tipo</label>
          <select id="f-sentido" v-model="historial.filtros.sentido" class="campo" @change="historial.aplicarFiltros">
            <option value="">Todas</option>
            <option v-for="(s, clave) in SENTIDOS" :key="clave" :value="clave">{{ s.texto }}</option>
          </select>
        </div>
      </div>

      <p v-if="historial.error.value" role="alert" class="mt-4 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ historial.error.value }}</p>
      <p v-else-if="!historial.cargando.value && !historial.filas.value.length" class="mt-4 text-mist-600">Todavía no hay conversiones en este almacén.</p>
      <div v-else class="mt-4 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': historial.cargando.value }">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
            <tr>
              <th scope="col" class="px-4 py-3 font-semibold">Referencia</th>
              <th scope="col" class="px-4 py-3 font-semibold">Salió</th>
              <th scope="col" class="px-4 py-3 font-semibold">Entró</th>
              <th scope="col" class="px-4 py-3 font-semibold">Quién</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-mist-100">
            <tr v-for="c in historial.filas.value" :key="c.id_conversion">
              <td class="whitespace-nowrap px-4 py-3">
                <p class="font-semibold">EMB-{{ c.id_conversion }} · {{ SENTIDOS[c.sentido]?.texto }}</p>
                <p class="text-xs text-mist-600">{{ fecha(c.created_at) }} · factor {{ formatoNumero(c.factor_conversion) }}</p>
              </td>
              <td class="px-4 py-3 text-crimson-700">
                −{{ formatoNumero(c.sentido === 'desarmar' ? c.cantidad_padre : c.cantidad_hijo) }}
                <span class="text-ink-900">{{ (c.sentido === 'desarmar' ? c.producto_padre : c.producto_hijo)?.nombre_producto }}</span>
              </td>
              <td class="px-4 py-3 text-jade-700">
                +{{ formatoNumero(c.sentido === 'desarmar' ? c.cantidad_hijo : c.cantidad_padre) }}
                <span class="text-ink-900">{{ (c.sentido === 'desarmar' ? c.producto_hijo : c.producto_padre)?.nombre_producto }}</span>
              </td>
              <td class="px-4 py-3">
                {{ c.usuario?.nombre }}
                <span v-if="c.observaciones" class="block text-xs text-mist-600">{{ c.observaciones }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
      <div v-if="!historial.error.value && historial.total.value > 0" class="mt-4">
        <PaginationBar :pagina="historial.pagina.value" :ultima="historial.ultimaPagina.value" :total="historial.total.value" nombre="conversiones" @cambiar="historial.irA" />
      </div>
    </section>

    <!-- Modal convertir -->
    <ModalDialog :abierto="!!convirtiendo" :titulo="convirtiendo ? `${SENTIDOS[conv.sentido].texto} empaque` : 'Convertir'" ancho="max-w-lg" @cerrar="!enviando && (convirtiendo = null)">
      <form v-if="convirtiendo" id="form-convertir" class="space-y-4" @submit.prevent="confirmarConversion">
        <fieldset>
          <legend class="mb-1.5 text-sm font-semibold">¿Qué vas a hacer?</legend>
          <div class="grid grid-cols-2 gap-2">
            <label v-for="(s, clave) in SENTIDOS" :key="clave" class="flex items-start gap-2 rounded-lg border px-3 py-2.5 text-sm" :class="conv.sentido === clave ? 'border-plum-600 bg-plum-100/40' : 'border-mist-200'">
              <input v-model="conv.sentido" type="radio" name="sentido" :value="clave" class="mt-0.5 size-4 accent-plum-600" />
              <span><span class="font-semibold">{{ s.texto }}</span><span class="block text-mist-600">{{ s.ayuda }}</span></span>
            </label>
          </div>
        </fieldset>
        <FormField id="conv-cantidad" :etiqueta="`¿Cuántos «${convirtiendo.producto_padre?.nombre_producto}»?`" :ayuda="`Máximo con las existencias actuales: ${formatoNumero(maximo)}`">
          <input id="conv-cantidad" v-model="conv.cantidad" type="number" min="0.01" step="any" inputmode="decimal" class="campo" aria-describedby="conv-cantidad-ayuda" />
        </FormField>
        <div v-if="vista" class="grid grid-cols-2 gap-2 text-sm" aria-live="polite">
          <div class="rounded-lg bg-crimson-100 px-3 py-2 text-crimson-700">
            <p>Sale</p>
            <p class="font-bold">{{ formatoNumero(conv.sentido === 'desarmar' ? vista.cantidad_padre : vista.cantidad_hijo) }} {{ (conv.sentido === 'desarmar' ? convirtiendo.producto_padre : convirtiendo.producto_hijo)?.nombre_producto }}</p>
          </div>
          <div class="rounded-lg bg-jade-100 px-3 py-2 text-jade-700">
            <p>Entra</p>
            <p class="font-bold">{{ formatoNumero(conv.sentido === 'desarmar' ? vista.cantidad_hijo : vista.cantidad_padre) }} {{ (conv.sentido === 'desarmar' ? convirtiendo.producto_hijo : convirtiendo.producto_padre)?.nombre_producto }}</p>
          </div>
        </div>
        <FormField id="conv-obs" etiqueta="Observaciones (opcional)">
          <input id="conv-obs" v-model="conv.observaciones" type="text" maxlength="300" class="campo" />
        </FormField>
        <p v-if="errorConv" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorConv }}</p>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="convirtiendo = null">Cancelar</button>
        <button type="submit" form="form-convertir" class="btn-primario" :disabled="enviando || !vista">{{ enviando ? 'Guardando…' : `Sí, ${conv.sentido}` }}</button>
      </template>
    </ModalDialog>

    <!-- Modal nueva relación -->
    <ModalDialog :abierto="formRelacion" titulo="Nueva relación de embalaje" ancho="max-w-lg" @cerrar="!enviando && (formRelacion = false)">
      <form id="form-relacion" class="space-y-4" @submit.prevent="guardarRelacion">
        <p class="text-sm text-mist-600">Una sola relación sirve para armar y para desarmar.</p>
        <div>
          <BuscadorProducto v-if="!nueva.padre" id="rel-padre" :id-almacen="Number(idAlmacen)" etiqueta="Empaque (lo que se desarma)" @elegir="(p) => (nueva.padre = p)" />
          <p v-else class="text-sm">
            <span class="font-semibold">Empaque:</span> {{ nueva.padre.nombre_producto }}
            <button type="button" class="ml-2 font-semibold text-plum-600" @click="nueva.padre = null">Cambiar</button>
          </p>
        </div>
        <div>
          <BuscadorProducto v-if="!nueva.hijo" id="rel-hijo" :id-almacen="Number(idAlmacen)" etiqueta="Unidad (lo que resulta)" @elegir="(p) => (nueva.hijo = p)" />
          <p v-else class="text-sm">
            <span class="font-semibold">Unidad:</span> {{ nueva.hijo.nombre_producto }}
            <button type="button" class="ml-2 font-semibold text-plum-600" @click="nueva.hijo = null">Cambiar</button>
          </p>
        </div>
        <FormField id="rel-factor" etiqueta="¿Cuántas unidades salen de un empaque?">
          <input id="rel-factor" v-model="nueva.factor" type="number" min="0.01" step="any" inputmode="decimal" class="campo" />
        </FormField>
        <p v-if="nueva.padre && nueva.hijo && Number(nueva.factor) > 0" class="rounded-lg bg-plum-100 px-3 py-2 text-sm">
          1 {{ nueva.padre.nombre_producto }} = {{ formatoNumero(nueva.factor) }} × {{ nueva.hijo.nombre_producto }}
        </p>
        <p v-if="errorRelacion" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorRelacion }}</p>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="formRelacion = false">Cancelar</button>
        <button type="submit" form="form-relacion" class="btn-primario" :disabled="enviando">{{ enviando ? 'Guardando…' : 'Crear relación' }}</button>
      </template>
    </ModalDialog>
  </div>
</template>
