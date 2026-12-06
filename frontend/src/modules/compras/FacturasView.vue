<script setup>
import { computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useListado } from '@/composables/useListado'
import { formatoMoneda } from '@/utils/formato'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import { fechaCorta } from '@/modules/ventas/fechas'
import SelectorAlmacen from '@/modules/inventario/SelectorAlmacen.vue'
import { CLASES_TONO } from '@/modules/inventario/inventario'
import SelectorProveedor from './SelectorProveedor.vue'
import NuevaFacturaModal from './NuevaFacturaModal.vue'
import FacturaEditor from './FacturaEditor.vue'
import { ESTADOS_FACTURA } from './compras'

// Facturas de compra. ?factura=<id> abre la factura para cargar sus productos (sobrevive a recargar);
// ?nueva=1 (&orden=<id>) abre el registro de una factura nueva.

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const puedeCrear = computed(() => auth.can('compras.facturas', 'crear'))
const idFactura = computed(() => Number(route.query.factura) || null)
const nueva = computed(() => route.query.nueva === '1' && puedeCrear.value)
const idOrdenNueva = computed(() => Number(route.query.orden) || null)

const listado = useListado('facturas', { estado: '', tipo_compra: '', id_almacen: '', id_proveedor: '', buscar: '' }, 20, { inmediato: !idFactura.value })
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado

watch(() => [filtros.id_almacen, filtros.id_proveedor], () => listado.aplicarFiltros())
watch(idFactura, (id) => {
  if (!id) listado.cargar()
})

const ir = (query) => router.push({ query })
const alCrear = (factura) => router.replace({ query: { factura: factura.id_factura } })
</script>

<template>
  <FacturaEditor v-if="idFactura" :id-factura="idFactura" @volver="ir({})" />

  <div v-else>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">Facturas de compra</h1>
        <p class="mt-1.5 max-w-2xl text-mist-600">
          Registra la factura del proveedor y carga sus productos con el lector. Luego, en «Recibir compra», se compara con la orden y entra al inventario.
        </p>
      </div>
      <button v-if="puedeCrear" type="button" class="btn-primario" @click="ir({ nueva: 1 })">Registrar factura</button>
    </div>

    <form class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-5" role="search" @submit.prevent="listado.aplicarFiltros">
      <div>
        <label for="f-buscar" class="mb-1.5 block text-sm font-semibold">Número</label>
        <input id="f-buscar" v-model="filtros.buscar" type="search" class="campo" autocomplete="off" @input="listado.buscarConRetraso" />
      </div>
      <SelectorProveedor v-model="filtros.id_proveedor" todos />
      <SelectorAlmacen v-if="auth.almacenes.length > 1" v-model="filtros.id_almacen" todos />
      <div>
        <label for="f-estado" class="mb-1.5 block text-sm font-semibold">Estado</label>
        <select id="f-estado" v-model="filtros.estado" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todas</option>
          <option value="registrada">Por recibir</option>
          <option value="procesada">Recibidas</option>
          <option value="anulada">Anuladas</option>
        </select>
      </div>
      <div>
        <label for="f-tipo" class="mb-1.5 block text-sm font-semibold">Tipo</label>
        <select id="f-tipo" v-model="filtros.tipo_compra" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todas</option>
          <option value="con_orden">Con orden</option>
          <option value="directa">Compra directa</option>
        </select>
      </div>
    </form>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <div v-else-if="!cargando && filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <p class="font-semibold">No hay facturas con estos filtros.</p>
    </div>

    <div v-else class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
          <tr>
            <th scope="col" class="px-4 py-3 font-semibold">Factura</th>
            <th scope="col" class="px-4 py-3 font-semibold">Proveedor</th>
            <th scope="col" class="px-4 py-3 font-semibold">Orden</th>
            <th scope="col" class="px-4 py-3 text-right font-semibold">Total</th>
            <th scope="col" class="px-4 py-3 font-semibold">Estado</th>
            <th scope="col" class="px-4 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-mist-100">
          <tr v-for="f in filas" :key="f.id_factura">
            <td class="whitespace-nowrap px-4 py-3">
              <p class="font-semibold">{{ f.numero_factura }}</p>
              <p class="text-xs text-mist-600">{{ fechaCorta(f.fecha_factura) }} · {{ f.detalles_count }} producto(s)<template v-if="auth.almacenes.length > 1"> · {{ f.almacen?.nombre }}</template></p>
            </td>
            <td class="px-4 py-3">{{ f.proveedor?.nombre_proveedor }}</td>
            <td class="whitespace-nowrap px-4 py-3">{{ f.orden?.numero_orden ?? 'Compra directa' }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold">{{ formatoMoneda(f.total) }}</td>
            <td class="px-4 py-3">
              <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[ESTADOS_FACTURA[f.estado]?.tono]">{{ ESTADOS_FACTURA[f.estado]?.texto }}</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              <button type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="ir({ factura: f.id_factura })">
                {{ f.estado === 'registrada' && puedeCrear ? 'Cargar productos' : 'Ver' }}<span class="sr-only"> de la factura {{ f.numero_factura }}</span>
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="facturas" @cambiar="listado.irA" />
    </div>

    <NuevaFacturaModal :abierto="nueva" :id-orden="idOrdenNueva" @cerrar="ir({})" @creada="alCrear" />
  </div>
</template>
