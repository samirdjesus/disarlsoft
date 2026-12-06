<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import { useListado } from '@/composables/useListado'
import { formatoMoneda, formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import { fechaCorta } from '@/modules/ventas/fechas'
import SelectorAlmacen from '@/modules/inventario/SelectorAlmacen.vue'
import { CLASES_TONO } from '@/modules/inventario/inventario'
import DevolucionClienteForm from './DevolucionClienteForm.vue'
import { consultarDevolucionCliente } from './api'
import { TIPOS_COMPENSACION, resultadoCompensacion } from './devoluciones'

// Devoluciones de clientes. ?nueva=1 abre el registro; ?devolucion=<id> muestra una.

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { aviso, avisar } = useAvisos(10000)

const puedeRegistrar = computed(() => auth.can('devoluciones.cliente', 'crear'))
const nueva = computed(() => route.query.nueva === '1' && puedeRegistrar.value)
const idDetalle = computed(() => Number(route.query.devolucion) || null)

const listado = useListado('devoluciones-cliente', { tipo_compensacion: '', id_almacen: '', doc_venta: '' }, 20, { inmediato: !nueva.value })
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado
watch(() => filtros.id_almacen, () => listado.aplicarFiltros())
watch(nueva, (abierta) => {
  if (!abierta) listado.cargar()
})

const ir = (query) => router.push({ query })

function alRegistrar(d) {
  const r = resultadoCompensacion(d)
  avisar(`Devolución DEVCLI-${d.id_devolucion} registrada. ${r.texto}${r.valor ? `: ${formatoMoneda(r.valor)}` : ''}.`)
  router.replace({ query: { devolucion: d.id_devolucion } })
}

// ── Detalle ──
const detalle = ref(null)
const errorDetalle = ref('')
watch(idDetalle, async (id) => {
  detalle.value = null
  errorDetalle.value = ''
  if (!id) return
  try {
    detalle.value = await consultarDevolucionCliente(id)
  } catch (e) {
    errorDetalle.value = mensajeError(e)
  }
}, { immediate: true })
</script>

<template>
  <DevolucionClienteForm v-if="nueva" @volver="ir({})" @registrada="alRegistrar" />

  <div v-else>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">Devoluciones de clientes</h1>
        <p class="mt-1.5 max-w-2xl text-mist-600">Siempre ligadas a una venta. Se devuelve dinero, se cambia por otros productos o una mezcla de ambos.</p>
      </div>
      <button v-if="puedeRegistrar" type="button" class="btn-primario" @click="ir({ nueva: 1 })">Nueva devolución</button>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>

    <form class="mt-6 grid gap-3 sm:grid-cols-3" role="search" @submit.prevent="listado.aplicarFiltros">
      <div>
        <label for="f-venta" class="mb-1.5 block text-sm font-semibold">Número de venta</label>
        <input id="f-venta" v-model="filtros.doc_venta" type="number" min="1" class="campo" @input="listado.buscarConRetraso" />
      </div>
      <div>
        <label for="f-tipo" class="mb-1.5 block text-sm font-semibold">Compensación</label>
        <select id="f-tipo" v-model="filtros.tipo_compensacion" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todas</option>
          <option v-for="(t, clave) in TIPOS_COMPENSACION" :key="clave" :value="clave">{{ t.texto }}</option>
        </select>
      </div>
      <SelectorAlmacen v-if="auth.almacenes.length > 1" v-model="filtros.id_almacen" todos />
    </form>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>
    <div v-else-if="!cargando && filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <p class="font-semibold">No hay devoluciones con estos filtros.</p>
    </div>

    <div v-else class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
          <tr>
            <th scope="col" class="px-4 py-3 font-semibold">Devolución</th>
            <th scope="col" class="px-4 py-3 font-semibold">Venta</th>
            <th scope="col" class="px-4 py-3 text-right font-semibold">Devuelto</th>
            <th scope="col" class="px-4 py-3 font-semibold">Compensación</th>
            <th scope="col" class="px-4 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-mist-100">
          <tr v-for="d in filas" :key="d.id_devolucion">
            <td class="whitespace-nowrap px-4 py-3">
              <p class="font-semibold">DEVCLI-{{ d.id_devolucion }}</p>
              <p class="text-xs text-mist-600">{{ fechaCorta(d.fecha_devolucion) }} · {{ d.usuario?.nombre }}<template v-if="auth.almacenes.length > 1"> · {{ d.almacen?.nombre }}</template></p>
            </td>
            <td class="px-4 py-3">
              N.º {{ d.venta?.doc_venta }}
              <span class="block text-xs text-mist-600">{{ d.venta?.cliente?.nombre_cliente ?? 'Sin cliente' }}</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold">{{ formatoMoneda(d.valor_devuelto) }}</td>
            <td class="px-4 py-3">
              <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[TIPOS_COMPENSACION[d.tipo_compensacion]?.tono]">{{ TIPOS_COMPENSACION[d.tipo_compensacion]?.texto }}</span>
              <span v-if="Number(d.valor_dinero_entregado) > 0" class="block text-xs text-mist-600">entregó {{ formatoMoneda(d.valor_dinero_entregado) }}</span>
              <span v-if="Number(d.valor_cobrado) > 0" class="block text-xs text-mist-600">cobró {{ formatoMoneda(d.valor_cobrado) }}</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              <button type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="ir({ devolucion: d.id_devolucion })">
                Ver<span class="sr-only"> DEVCLI-{{ d.id_devolucion }}</span>
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="devoluciones" @cambiar="listado.irA" />
    </div>

    <ModalDialog :abierto="!!idDetalle" :titulo="`Devolución DEVCLI-${idDetalle ?? ''}`" @cerrar="ir({})">
      <p v-if="errorDetalle" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorDetalle }}</p>
      <p v-else-if="!detalle" role="status" class="text-mist-600">Cargando…</p>
      <div v-else class="space-y-4 text-sm">
        <p>
          Venta N.º {{ detalle.venta?.doc_venta }} · {{ detalle.venta?.cliente?.nombre_cliente ?? 'Sin cliente' }} ·
          {{ fechaCorta(detalle.fecha_devolucion) }} · {{ detalle.usuario?.nombre }} · {{ detalle.almacen?.nombre }}
        </p>
        <p class="rounded-lg bg-mist-50 px-3 py-2">{{ detalle.observaciones }}</p>
        <div>
          <h3 class="font-bold">Devolvió</h3>
          <ul class="mt-1 divide-y divide-mist-100">
            <li v-for="d in detalle.detalles" :key="d.id_detalle" class="flex justify-between gap-3 py-1.5">
              <span>{{ formatoNumero(d.cantidad) }} × {{ d.nombre_producto }} <span v-if="!d.reingresa" class="text-xs font-semibold text-crimson-700">(dañado, no volvió a la venta)</span></span>
              <span class="font-semibold">{{ formatoMoneda(d.valor_total) }}</span>
            </li>
          </ul>
        </div>
        <div v-if="detalle.cambios.length">
          <h3 class="font-bold">Se llevó a cambio</h3>
          <ul class="mt-1 divide-y divide-mist-100">
            <li v-for="c in detalle.cambios" :key="c.id_cambio" class="flex justify-between gap-3 py-1.5">
              <span>{{ formatoNumero(c.cantidad) }} × {{ c.nombre_producto }} <span class="text-xs text-mist-600">a {{ formatoMoneda(c.precio_unitario) }}</span></span>
              <span class="font-semibold">{{ formatoMoneda(c.total) }}</span>
            </li>
          </ul>
        </div>
        <p class="rounded-lg bg-plum-100 px-3 py-2 font-semibold">
          {{ TIPOS_COMPENSACION[detalle.tipo_compensacion]?.texto }} ·
          {{ resultadoCompensacion(detalle).texto }}<template v-if="resultadoCompensacion(detalle).valor">: {{ formatoMoneda(resultadoCompensacion(detalle).valor) }}</template>
        </p>
      </div>
    </ModalDialog>
  </div>
</template>
