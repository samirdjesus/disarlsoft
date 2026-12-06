<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http, { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { formatoMoneda, formatoNumero } from '@/utils/formato'
import SelectorAlmacen from '@/modules/inventario/SelectorAlmacen.vue'
import { FAMILIA_POR_RUTA, INFORMES, aCsv, nombreCsv, ordenar, rangoMesActual, textoCelda, totalesDe } from './informes'

// Una sola pantalla para todas las familias de informes (ventas, compras, devoluciones, traslados,
// inventario): la familia sale de la ruta del menú y su configuración está en informes.js.
// La pestaña elegida queda en la dirección (?vista=), así se puede compartir o volver a ella.

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const clave = computed(() => FAMILIA_POR_RUTA[route.path])
const familia = computed(() => INFORMES[clave.value])
const vistas = computed(() => (familia.value?.vistas ?? []).filter((v) => auth.can(v.modulo ?? familia.value.modulo, 'ver')))
const vista = computed(() => vistas.value.find((v) => v.clave === route.query.vista) ?? vistas.value[0] ?? null)
const puedeExportar = computed(() => vista.value && auth.can(vista.value.modulo ?? familia.value.modulo, 'exportar'))

const filtros = reactive({ ...rangoMesActual(), id_almacen: '', texto: '' })

const resumen = ref(null)
const filas = ref([])
const cargando = ref(false)
const error = ref('')
const errorResumen = ref('')
let consulta = 0
let temporizador = null
onBeforeUnmount(() => clearTimeout(temporizador))

function parametros(conFechas = true) {
  const p = {}
  if (conFechas) {
    if (filtros.fecha_desde) p.fecha_desde = filtros.fecha_desde
    if (filtros.fecha_hasta) p.fecha_hasta = filtros.fecha_hasta
  }
  if (filtros.id_almacen) p.id_almacen = filtros.id_almacen
  return p
}

async function cargar() {
  const mia = ++consulta
  const v = vista.value
  if (!v) return
  cargando.value = true
  error.value = ''
  errorResumen.value = ''

  const params = { ...parametros(!v.sinFechas), ...(v.params ?? {}) }
  if (v.filtroTexto && filtros.texto.trim()) params[v.filtroTexto.param] = filtros.texto.trim()

  const pedidos = [http.get(v.ruta, { params })]
  if (familia.value.resumen) pedidos.push(http.get(familia.value.resumen.ruta, { params: parametros() }))

  const [datos, res] = await Promise.allSettled(pedidos)
  if (mia !== consulta) return

  if (datos.status === 'fulfilled') {
    const d = datos.value.data
    filas.value = v.extraer ? d[v.extraer] : d
  } else {
    filas.value = []
    error.value = mensajeError(datos.reason)
  }
  if (res) {
    if (res.status === 'fulfilled') resumen.value = res.value.data
    else errorResumen.value = mensajeError(res.reason)
  }
  cargando.value = false
}

// Al cambiar de familia (otra opción del menú) se empieza de cero
watch(clave, () => {
  Object.assign(filtros, { ...rangoMesActual(), id_almacen: '', texto: '' })
  resumen.value = null
  orden.columna = null
})
watch([clave, () => vista.value?.clave, () => filtros.fecha_desde, () => filtros.fecha_hasta, () => filtros.id_almacen], () => cargar(), { immediate: true })
watch(() => filtros.texto, () => {
  clearTimeout(temporizador)
  temporizador = setTimeout(cargar, 400)
})

const elegirVista = (v) => router.replace({ query: { ...route.query, vista: v.clave } })

// ── Orden y totales ──
const orden = reactive({ columna: null, ascendente: false })
watch(() => vista.value?.clave, () => (orden.columna = null))

function ordenarPor(c) {
  if (orden.columna?.campo === c.campo) orden.ascendente = !orden.ascendente
  else Object.assign(orden, { columna: c, ascendente: c.tipo === 'texto' })
}

const visibles = computed(() => ordenar(filas.value, orden.columna, orden.ascendente))
const totales = computed(() => (vista.value ? totalesDe(vista.value.columnas, filas.value) : {}))

function formato(c, valor) {
  if (c.tipo === 'texto') return textoCelda(c, valor)
  if (valor === null || valor === undefined || valor === '') return '—'
  if (c.tipo === 'moneda') return formatoMoneda(valor)
  if (c.tipo === 'porcentaje') return `${formatoNumero(valor)} %`
  return formatoNumero(valor)
}

function ordenAria(c) {
  if (orden.columna?.campo !== c.campo) return 'none'
  return orden.ascendente ? 'ascending' : 'descending'
}

// ── Exportar ──
function exportar() {
  const contenido = aCsv(vista.value.columnas, visibles.value)
  const url = URL.createObjectURL(new Blob([contenido], { type: 'text/csv;charset=utf-8' }))
  const enlace = Object.assign(document.createElement('a'), { href: url, download: nombreCsv(clave.value, vista.value, filtros) })
  document.body.appendChild(enlace)
  enlace.click()
  enlace.remove()
  URL.revokeObjectURL(url)
}
</script>

<template>
  <div v-if="familia">
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">{{ familia.titulo }}</h1>
        <p class="mt-1.5 max-w-3xl text-mist-600">{{ familia.descripcion }}</p>
      </div>
      <button v-if="puedeExportar" type="button" class="btn-secundario" :disabled="cargando || !filas.length" @click="exportar">Exportar CSV</button>
    </div>

    <!-- Filtros -->
    <form class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" role="search" @submit.prevent="cargar">
      <template v-if="!vista?.sinFechas || familia.resumen">
        <div>
          <label for="inf-desde" class="mb-1.5 block text-sm font-semibold">Desde</label>
          <input id="inf-desde" v-model="filtros.fecha_desde" type="date" class="campo" :max="filtros.fecha_hasta || undefined" />
        </div>
        <div>
          <label for="inf-hasta" class="mb-1.5 block text-sm font-semibold">Hasta</label>
          <input id="inf-hasta" v-model="filtros.fecha_hasta" type="date" class="campo" :min="filtros.fecha_desde || undefined" />
        </div>
      </template>
      <SelectorAlmacen v-if="auth.almacenes.length > 1" id="inf-almacen" v-model="filtros.id_almacen" todos />
      <div v-if="vista?.filtroTexto">
        <label for="inf-texto" class="mb-1.5 block text-sm font-semibold">{{ vista.filtroTexto.etiqueta }}</label>
        <input id="inf-texto" v-model="filtros.texto" type="search" class="campo" autocomplete="off" />
      </div>
    </form>
    <p v-if="vista?.sinFechas" class="mt-2 text-sm text-mist-600">Este informe muestra las existencias de hoy; no depende de las fechas.</p>

    <!-- Resumen -->
    <p v-if="errorResumen" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorResumen }}</p>
    <dl v-else-if="familia.resumen && resumen" class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
      <div v-for="t in familia.resumen.tarjetas" :key="t.campo" class="rounded-xl border border-mist-200 bg-white px-4 py-3">
        <dt class="text-sm text-mist-600">{{ t.texto }}</dt>
        <dd class="mt-0.5 text-xl font-bold">{{ t.tipo === 'moneda' ? formatoMoneda(resumen[t.campo]) : formatoNumero(resumen[t.campo]) }}</dd>
      </div>
    </dl>

    <!-- Pestañas -->
    <div class="mt-6 flex flex-wrap gap-2" role="tablist" aria-label="Agrupar el informe">
      <button
        v-for="v in vistas"
        :key="v.clave"
        type="button"
        role="tab"
        :aria-selected="v.clave === vista?.clave"
        class="rounded-full px-4 py-2 text-sm font-semibold"
        :class="v.clave === vista?.clave ? 'bg-plum-600 text-white' : 'bg-mist-100 text-ink-900 hover:bg-mist-200'"
        @click="elegirVista(v)"
      >{{ v.texto }}</button>
    </div>

    <!-- Tabla -->
    <p v-if="error" role="alert" class="mt-4 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>
    <div v-else-if="!cargando && !filas.length" class="mt-4 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <p class="font-semibold">No hay datos para estos filtros.</p>
    </div>
    <div v-else-if="vista" class="mt-4 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': cargando }" :aria-busy="cargando" role="tabpanel">
      <table class="w-full text-left text-sm">
        <caption class="sr-only">{{ familia.titulo }}: {{ vista.texto }}. Pulsa el título de una columna para ordenar.</caption>
        <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
          <tr>
            <th v-for="c in vista.columnas" :key="c.campo" scope="col" :aria-sort="ordenAria(c)" class="px-4 py-3 font-semibold" :class="{ 'text-right': c.tipo !== 'texto' }">
              <button type="button" class="inline-flex items-center gap-1 font-semibold hover:text-ink-900" @click="ordenarPor(c)">
                {{ c.texto }}
                <span v-if="orden.columna?.campo === c.campo" aria-hidden="true">{{ orden.ascendente ? '↑' : '↓' }}</span>
              </button>
            </th>
          </tr>
        </thead>
        <tbody class="divide-y divide-mist-100">
          <tr v-for="(f, i) in visibles" :key="i">
            <td
              v-for="c in vista.columnas"
              :key="c.campo"
              class="px-4 py-2.5"
              :class="[c.tipo !== 'texto' ? 'whitespace-nowrap text-right' : '', c.campo === 'utilidad' && Number(f[c.campo]) < 0 ? 'font-semibold text-crimson-700' : '']"
            >{{ formato(c, f[c.campo]) }}</td>
          </tr>
        </tbody>
        <tfoot v-if="filas.length > 1">
          <tr class="border-t-2 border-mist-200 font-bold">
            <th scope="row" class="px-4 py-3">Total ({{ filas.length }})</th>
            <td v-for="c in vista.columnas.slice(1)" :key="c.campo" class="whitespace-nowrap px-4 py-3 text-right">
              {{ c.campo in totales ? formato(c, totales[c.campo]) : '' }}
            </td>
          </tr>
        </tfoot>
      </table>
    </div>
  </div>
</template>
