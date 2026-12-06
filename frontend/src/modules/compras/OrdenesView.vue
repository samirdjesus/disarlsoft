<script setup>
import { computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import { useListado } from '@/composables/useListado'
import { formatoMoneda } from '@/utils/formato'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import { fechaCorta } from '@/modules/ventas/fechas'
import SelectorAlmacen from '@/modules/inventario/SelectorAlmacen.vue'
import { CLASES_TONO } from '@/modules/inventario/inventario'
import SelectorProveedor from './SelectorProveedor.vue'
import OrdenForm from './OrdenForm.vue'
import OrdenDetalleModal from './OrdenDetalleModal.vue'
import { ESTADOS_ORDEN } from './compras'

// Órdenes de compra. La dirección guarda lo que se está viendo (?orden=, ?editar=, ?nueva=1),
// así sirve el botón "atrás" y un enlace lleva directo a una orden.

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { aviso, avisar } = useAvisos(6000)

const puedeCrear = computed(() => auth.can('compras.ordenes', 'crear'))
const idDetalle = computed(() => Number(route.query.orden) || null)
const idEditar = computed(() => Number(route.query.editar) || null)
const enFormulario = computed(() => !!idEditar.value || (route.query.nueva === '1' && puedeCrear.value))

const listado = useListado('ordenes-compra', { estado: '', id_almacen: '', id_proveedor: '', buscar: '' }, 20, { inmediato: !enFormulario.value })
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado

watch(() => [filtros.id_almacen, filtros.id_proveedor], () => listado.aplicarFiltros())
watch(enFormulario, (abierto) => {
  if (!abierto) listado.cargar()
})

const ir = (query) => router.push({ query })

function alGuardar(orden) {
  avisar(idEditar.value ? `Orden ${orden.numero_orden} actualizada.` : `Orden ${orden.numero_orden} creada.`)
  ir({ orden: orden.id_orden })
}

function alCambiar(mensaje) {
  avisar(mensaje)
  listado.cargar()
}
</script>

<template>
  <OrdenForm v-if="enFormulario" :key="idEditar ?? 'nueva'" :id-orden="idEditar" @volver="ir({})" @guardada="alGuardar" />

  <div v-else>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">Órdenes de compra</h1>
        <p class="mt-1.5 max-w-2xl text-mist-600">Lo que se le pide a cada proveedor. Al llegar la mercancía, su factura se compara con la orden.</p>
      </div>
      <button v-if="puedeCrear" type="button" class="btn-primario" @click="ir({ nueva: 1 })">Nueva orden</button>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>

    <form class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" role="search" @submit.prevent="listado.aplicarFiltros">
      <div>
        <label for="f-buscar" class="mb-1.5 block text-sm font-semibold">Número</label>
        <input id="f-buscar" v-model="filtros.buscar" type="search" class="campo" placeholder="OC-…" autocomplete="off" @input="listado.buscarConRetraso" />
      </div>
      <SelectorProveedor v-model="filtros.id_proveedor" todos />
      <SelectorAlmacen v-if="auth.almacenes.length > 1" v-model="filtros.id_almacen" todos />
      <div>
        <label for="f-estado" class="mb-1.5 block text-sm font-semibold">Estado</label>
        <select id="f-estado" v-model="filtros.estado" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todas</option>
          <option v-for="(e, clave) in ESTADOS_ORDEN" :key="clave" :value="clave">{{ e.texto }}s</option>
        </select>
      </div>
    </form>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <div v-else-if="!cargando && filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <p class="font-semibold">No hay órdenes con estos filtros.</p>
    </div>

    <div v-else class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
          <tr>
            <th scope="col" class="px-4 py-3 font-semibold">Número</th>
            <th scope="col" class="px-4 py-3 font-semibold">Proveedor</th>
            <th scope="col" class="px-4 py-3 font-semibold">Productos</th>
            <th scope="col" class="px-4 py-3 text-right font-semibold">Total</th>
            <th scope="col" class="px-4 py-3 font-semibold">Estado</th>
            <th scope="col" class="px-4 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-mist-100">
          <tr v-for="o in filas" :key="o.id_orden">
            <td class="whitespace-nowrap px-4 py-3">
              <p class="font-semibold">{{ o.numero_orden }}</p>
              <p class="text-xs text-mist-600">{{ fechaCorta(o.fecha_orden) }}<template v-if="auth.almacenes.length > 1"> · {{ o.almacen?.nombre }}</template></p>
            </td>
            <td class="px-4 py-3">{{ o.proveedor?.nombre_proveedor }}</td>
            <td class="px-4 py-3">{{ o.detalles_count }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold">{{ formatoMoneda(o.total) }}</td>
            <td class="px-4 py-3">
              <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[ESTADOS_ORDEN[o.estado]?.tono]">{{ ESTADOS_ORDEN[o.estado]?.texto }}</span>
              <span v-if="o.factura_vigente" class="mt-1 block text-xs text-mist-600">Factura {{ o.factura_vigente.numero_factura }}</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              <button type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="ir({ orden: o.id_orden })">
                Ver<span class="sr-only"> la orden {{ o.numero_orden }}</span>
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="órdenes" @cambiar="listado.irA" />
    </div>

    <OrdenDetalleModal :id-orden="idDetalle" @cerrar="ir({})" @editar="(id) => ir({ editar: id })" @cambio="alCambiar" />
  </div>
</template>
