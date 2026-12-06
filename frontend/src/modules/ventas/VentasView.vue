<script setup>
import { computed, ref, watch } from 'vue'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import { useListado } from '@/composables/useListado'
import { formatoMoneda } from '@/utils/formato'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import DetalleVentaModal from './DetalleVentaModal.vue'
import { fechaCorta, hoyISO, horaCorta } from './fechas'

const auth = useAuthStore()
const { aviso, avisar } = useAvisos()

const idAlmacen = computed(() => auth.almacenActivo?.id_almacen ?? null)

// Por defecto: las ventas de hoy en el almacén en el que se está trabajando
const hoy = hoyISO()
const listado = useListado('ventas', {
  id_almacen: idAlmacen.value ?? '',
  doc_venta: '',
  fecha_desde: hoy,
  fecha_hasta: hoy,
  estado: 'pagada',
})
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado

watch(idAlmacen, (id) => {
  filtros.id_almacen = id ?? ''
  listado.aplicarFiltros()
})

const hayFiltros = computed(() => !!(filtros.doc_venta || filtros.estado !== 'pagada' || filtros.fecha_desde !== hoy || filtros.fecha_hasta !== hoy))

// Suma de lo que muestra la página actual (las anuladas no cuentan como venta)
const totalPagina = computed(() => filas.value.filter((v) => v.estado === 'pagada').reduce((suma, v) => suma + Number(v.total), 0))

function verTodoElHistorial() {
  filtros.fecha_desde = ''
  filtros.fecha_hasta = ''
  filtros.doc_venta = ''
  listado.aplicarFiltros()
}

// ── Detalle y anulación ──
const abierta = ref(null)

function alAnular(venta) {
  abierta.value = null
  avisar(`Se anuló la venta N.º ${venta.doc_venta} y las existencias volvieron al inventario.`)
  listado.cargar()
}
</script>

<template>
  <div>
    <div>
      <h1 class="text-3xl font-bold tracking-tight">Ventas realizadas</h1>
      <p class="mt-1.5 text-mist-600">
        Consulta lo vendido<template v-if="auth.almacenActivo"> en {{ auth.almacenActivo.nombre }}</template>, revisa el detalle de cada venta y anula las que se hicieron por error.
      </p>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>

    <form class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" role="search" @submit.prevent="listado.aplicarFiltros">
      <div>
        <label for="f-desde" class="mb-1.5 block text-sm font-semibold">Desde</label>
        <input id="f-desde" v-model="filtros.fecha_desde" type="date" class="campo" @change="listado.aplicarFiltros" />
      </div>
      <div>
        <label for="f-hasta" class="mb-1.5 block text-sm font-semibold">Hasta</label>
        <input id="f-hasta" v-model="filtros.fecha_hasta" type="date" class="campo" @change="listado.aplicarFiltros" />
      </div>
      <div>
        <label for="f-doc" class="mb-1.5 block text-sm font-semibold">N.º de venta</label>
        <input
          id="f-doc"
          v-model="filtros.doc_venta"
          type="search"
          inputmode="numeric"
          class="campo"
          placeholder="Ej. 125"
          autocomplete="off"
          @input="listado.buscarConRetraso"
        />
      </div>
      <div>
        <label for="f-estado" class="mb-1.5 block text-sm font-semibold">Estado</label>
        <select id="f-estado" v-model="filtros.estado" class="campo" @change="listado.aplicarFiltros">
          <option value="pagada">Pagadas</option>
          <option value="anulada">Anuladas</option>
          <option value="todas">Todas</option>
        </select>
      </div>
    </form>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <div v-else-if="!cargando && filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <p class="font-semibold">{{ hayFiltros ? 'Ninguna venta coincide con los filtros.' : 'Hoy aún no hay ventas.' }}</p>
      <p class="mt-1 text-mist-600">Cambia las fechas o el estado para ver otras ventas.</p>
      <button type="button" class="btn-secundario mt-4" @click="verTodoElHistorial">Ver todo el historial</button>
    </div>

    <div v-else class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
          <tr>
            <th scope="col" class="px-4 py-3 font-semibold">N.º</th>
            <th scope="col" class="px-4 py-3 font-semibold">Fecha</th>
            <th scope="col" class="px-4 py-3 font-semibold">Cliente</th>
            <th scope="col" class="px-4 py-3 font-semibold">Vendedor</th>
            <th scope="col" class="px-4 py-3 text-right font-semibold">Total</th>
            <th scope="col" class="px-4 py-3 font-semibold">Estado</th>
            <th scope="col" class="px-4 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-mist-100">
          <tr v-for="v in filas" :key="v.id_venta" :class="{ 'text-mist-600': v.estado === 'anulada' }">
            <td class="whitespace-nowrap px-4 py-3 font-semibold">{{ v.doc_venta }}</td>
            <td class="whitespace-nowrap px-4 py-3">{{ fechaCorta(v.fecha_venta) }} {{ horaCorta(v.hora_venta) }}</td>
            <td class="px-4 py-3">{{ v.cliente?.nombre_cliente ?? 'Consumidor final' }}</td>
            <td class="px-4 py-3">{{ v.vendedor?.nombre ?? '—' }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold" :class="{ 'line-through': v.estado === 'anulada' }">
              {{ formatoMoneda(v.total) }}
            </td>
            <td class="px-4 py-3">
              <span v-if="v.estado === 'anulada'" class="rounded-full bg-crimson-100 px-2.5 py-1 text-xs font-semibold text-crimson-700">Anulada</span>
              <span v-else class="rounded-full bg-jade-100 px-2.5 py-1 text-xs font-semibold text-jade-700">Pagada</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              <button type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="abierta = v.id_venta">
                Ver<span class="sr-only"> la venta {{ v.doc_venta }}</span>
              </button>
            </td>
          </tr>
        </tbody>
        <tfoot v-if="filas.length" class="border-t border-mist-200 bg-mist-50">
          <tr>
            <td colspan="4" class="px-4 py-3 font-semibold">Vendido en esta página</td>
            <td class="whitespace-nowrap px-4 py-3 text-right font-bold">{{ formatoMoneda(totalPagina) }}</td>
            <td colspan="2"></td>
          </tr>
        </tfoot>
      </table>
    </div>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="ventas" @cambiar="listado.irA" />
    </div>

    <DetalleVentaModal :id-venta="abierta" @cerrar="abierta = null" @anulada="alAnular" />
  </div>
</template>