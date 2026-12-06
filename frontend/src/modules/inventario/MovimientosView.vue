<script setup>
import { computed, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useListado } from '@/composables/useListado'
import { formatoNumero } from '@/utils/formato'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import { fechaCorta, hoyISO } from '@/modules/ventas/fechas'
import SelectorAlmacen from './SelectorAlmacen.vue'
import { CLASES_TONO, TIPOS_MOVIMIENTO, cantidadConSigno, origenMovimiento, tipoMovimiento } from './inventario'

// Historial de entradas y salidas: cada cambio de existencias con quién, cuándo y por qué.
// Desde Existencias se llega filtrado por un producto (?id_producto=&id_almacen=&producto=).

const route = useRoute()

const hace30Dias = hoyISO(new Date(Date.now() - 30 * 24 * 60 * 60 * 1000))
const porProducto = !!route.query.id_producto

const listado = useListado('inventario/movimientos', {
  id_almacen: Number(route.query.id_almacen) || '',
  id_producto: Number(route.query.id_producto) || '',
  producto: '',
  tipo: '',
  referencia: '',
  // Por un producto se muestra todo su historial; en general, los últimos 30 días
  fecha_desde: porProducto ? '' : hace30Dias,
  fecha_hasta: '',
}, 30)
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado

const productoFijo = computed(() => (filtros.id_producto ? String(route.query.producto ?? `#${filtros.id_producto}`) : ''))

watch(() => filtros.id_almacen, () => listado.aplicarFiltros())

function quitarProducto() {
  filtros.id_producto = ''
  listado.aplicarFiltros()
}

function hora(valor) {
  // created_at llega en ISO; se muestra en la hora local de quien consulta
  const d = new Date(valor)
  return Number.isNaN(d.getTime()) ? '' : d.toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' })
}

function fecha(valor) {
  const d = new Date(valor)
  return Number.isNaN(d.getTime()) ? '' : fechaCorta(hoyISO(d))
}
</script>

<template>
  <div>
    <div>
      <h1 class="text-3xl font-bold tracking-tight">Movimientos de inventario</h1>
      <p class="mt-1.5 text-mist-600">Cada entrada y salida de mercancía, con el documento que la originó y quién la hizo.</p>
    </div>

    <p v-if="productoFijo" class="mt-5 flex flex-wrap items-center gap-3 rounded-lg bg-plum-100 px-4 py-3 text-sm">
      <span>Mostrando solo el producto <span class="font-semibold">{{ productoFijo }}</span>.</span>
      <button type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="quitarProducto">Ver todos los productos</button>
    </p>

    <form class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6" role="search" @submit.prevent="listado.aplicarFiltros">
      <SelectorAlmacen v-model="filtros.id_almacen" todos />
      <div v-if="!filtros.id_producto">
        <label for="f-producto" class="mb-1.5 block text-sm font-semibold">Producto</label>
        <input id="f-producto" v-model="filtros.producto" type="search" class="campo" placeholder="Nombre o código" autocomplete="off" @input="listado.buscarConRetraso" />
      </div>
      <div>
        <label for="f-tipo" class="mb-1.5 block text-sm font-semibold">Tipo</label>
        <select id="f-tipo" v-model="filtros.tipo" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todos</option>
          <option v-for="(t, clave) in TIPOS_MOVIMIENTO" :key="clave" :value="clave">{{ t.texto }}</option>
        </select>
      </div>
      <div>
        <label for="f-ref" class="mb-1.5 block text-sm font-semibold">Documento</label>
        <input id="f-ref" v-model="filtros.referencia" type="search" class="campo" placeholder="Ej. V-125, AJ-3" autocomplete="off" @input="listado.buscarConRetraso" />
      </div>
      <div>
        <label for="f-desde" class="mb-1.5 block text-sm font-semibold">Desde</label>
        <input id="f-desde" v-model="filtros.fecha_desde" type="date" class="campo" @change="listado.aplicarFiltros" />
      </div>
      <div>
        <label for="f-hasta" class="mb-1.5 block text-sm font-semibold">Hasta</label>
        <input id="f-hasta" v-model="filtros.fecha_hasta" type="date" class="campo" @change="listado.aplicarFiltros" />
      </div>
    </form>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <div v-else-if="!cargando && filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <p class="font-semibold">No hay movimientos con estos filtros.</p>
      <p class="mt-1 text-mist-600">Amplía las fechas o quita algún filtro.</p>
    </div>

    <div v-else class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
          <tr>
            <th scope="col" class="px-4 py-3 font-semibold">Fecha</th>
            <th scope="col" class="px-4 py-3 font-semibold">Producto</th>
            <th scope="col" class="px-4 py-3 font-semibold">Tipo</th>
            <th scope="col" class="px-4 py-3 text-right font-semibold">Cantidad</th>
            <th scope="col" class="px-4 py-3 text-right font-semibold">Antes → Después</th>
            <th scope="col" class="px-4 py-3 font-semibold">Documento</th>
            <th scope="col" class="px-4 py-3 font-semibold">Usuario</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-mist-100">
          <tr v-for="m in filas" :key="m.id_movimiento">
            <td class="whitespace-nowrap px-4 py-3">
              {{ fecha(m.created_at) }} <span class="text-mist-600">{{ hora(m.created_at) }}</span>
              <span v-if="!filtros.id_almacen" class="block text-xs text-mist-600">{{ m.almacen?.nombre }}</span>
            </td>
            <td class="px-4 py-3">
              <p class="font-semibold">{{ m.producto?.nombre_producto }}</p>
              <p class="text-xs text-mist-600">{{ m.producto?.cod_producto }}<template v-if="m.producto?.tam_producto"> · {{ m.producto.tam_producto }}</template></p>
            </td>
            <td class="whitespace-nowrap px-4 py-3">
              <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[tipoMovimiento(m.tipo).signo > 0 ? 'jade' : 'crimson']">
                {{ tipoMovimiento(m.tipo).texto }}
              </span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right font-bold">
              {{ cantidadConSigno(m.tipo, m.cantidad) > 0 ? '+' : '' }}{{ formatoNumero(cantidadConSigno(m.tipo, m.cantidad)) }}
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right text-mist-600">
              {{ formatoNumero(m.stock_anterior) }} → <span class="font-semibold text-ink-900">{{ formatoNumero(m.stock_nuevo) }}</span>
            </td>
            <td class="px-4 py-3">
              <p v-if="m.referencia" class="whitespace-nowrap font-semibold">{{ m.referencia }} <span class="font-normal text-mist-600">· {{ origenMovimiento(m.referencia) }}</span></p>
              <p v-if="m.nota" class="max-w-xs text-xs text-mist-600">{{ m.nota }}</p>
            </td>
            <td class="px-4 py-3">{{ m.usuario?.nombre ?? '—' }}</td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="movimientos" @cambiar="listado.irA" />
    </div>
  </div>
</template>
