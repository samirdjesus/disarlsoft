<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import { useListado } from '@/composables/useListado'
import { formatoMoneda, formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import { fechaCorta } from '@/modules/ventas/fechas'
import SelectorAlmacen from '@/modules/inventario/SelectorAlmacen.vue'
import SelectorProveedor from '@/modules/compras/SelectorProveedor.vue'
import DevolucionProveedorForm from './DevolucionProveedorForm.vue'
import { consultarDevolucionProveedor, crearMotivo, editarMotivo, listarMotivos } from './api'

// Devoluciones a proveedores. ?nueva=1 abre el registro; ?devolucion=<id> muestra una.

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { aviso, avisar } = useAvisos(8000)

const puedeRegistrar = computed(() => auth.can('devoluciones.proveedor', 'crear'))
const nueva = computed(() => route.query.nueva === '1' && puedeRegistrar.value)
const idDetalle = computed(() => Number(route.query.devolucion) || null)

const listado = useListado('devoluciones-proveedor', { id_proveedor: '', id_almacen: '', id_motivo: '', producto: '' }, 20, { inmediato: !nueva.value })
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado
watch(() => [filtros.id_proveedor, filtros.id_almacen, filtros.id_motivo], () => listado.aplicarFiltros())
watch(nueva, (abierta) => {
  if (!abierta) listado.cargar()
})

const ir = (query) => router.push({ query })

function alRegistrar(d) {
  avisar(`Devolución DEVPROV-${d.id_devolucion} registrada a ${d.proveedor?.nombre_proveedor}.`)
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
    detalle.value = await consultarDevolucionProveedor(id)
  } catch (e) {
    errorDetalle.value = mensajeError(e)
  }
}, { immediate: true })

// ── Motivos ──
const motivos = ref([])
const gestionando = ref(false)
const nuevoMotivo = ref('')
const errorMotivo = ref('')

async function cargarMotivos() {
  try {
    motivos.value = await listarMotivos(true)
  } catch (e) {
    errorMotivo.value = mensajeError(e)
  }
}
cargarMotivos()

async function agregarMotivo() {
  errorMotivo.value = ''
  if (nuevoMotivo.value.trim().length < 3) {
    errorMotivo.value = 'Escribe el motivo (al menos 3 caracteres).'
    return
  }
  try {
    await crearMotivo(nuevoMotivo.value.trim())
    nuevoMotivo.value = ''
    cargarMotivos()
  } catch (e) {
    errorMotivo.value = mensajeError(e)
  }
}

async function alternarMotivo(m) {
  errorMotivo.value = ''
  try {
    await editarMotivo(m.id_motivo, { activo: !m.activo })
    cargarMotivos()
  } catch (e) {
    errorMotivo.value = mensajeError(e)
  }
}
</script>

<template>
  <DevolucionProveedorForm v-if="nueva" @volver="ir({})" @registrada="alRegistrar" />

  <div v-else>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">Devoluciones a proveedores</h1>
        <p class="mt-1.5 max-w-2xl text-mist-600">Mercancía que se le devuelve al proveedor (vencida, averiada…). Sale de las existencias al registrarla.</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button v-if="puedeRegistrar" type="button" class="btn-secundario" @click="(gestionando = true), (errorMotivo = '')">Motivos</button>
        <button v-if="puedeRegistrar" type="button" class="btn-primario" @click="ir({ nueva: 1 })">Nueva devolución</button>
      </div>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>

    <form class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" role="search" @submit.prevent="listado.aplicarFiltros">
      <SelectorProveedor v-model="filtros.id_proveedor" todos />
      <div>
        <label for="f-motivo" class="mb-1.5 block text-sm font-semibold">Motivo</label>
        <select id="f-motivo" v-model="filtros.id_motivo" class="campo">
          <option value="">Todos</option>
          <option v-for="m in motivos" :key="m.id_motivo" :value="m.id_motivo">{{ m.nombre }}</option>
        </select>
      </div>
      <div>
        <label for="f-producto" class="mb-1.5 block text-sm font-semibold">Producto</label>
        <input id="f-producto" v-model="filtros.producto" type="search" class="campo" autocomplete="off" @input="listado.buscarConRetraso" />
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
            <th scope="col" class="px-4 py-3 font-semibold">Proveedor</th>
            <th scope="col" class="px-4 py-3 text-right font-semibold">Unidades</th>
            <th scope="col" class="px-4 py-3 text-right font-semibold">Costo ref.</th>
            <th scope="col" class="px-4 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-mist-100">
          <tr v-for="d in filas" :key="d.id_devolucion">
            <td class="whitespace-nowrap px-4 py-3">
              <p class="font-semibold">DEVPROV-{{ d.id_devolucion }}</p>
              <p class="text-xs text-mist-600">{{ fechaCorta(d.fecha_devolucion) }} · {{ d.usuario?.nombre }}<template v-if="auth.almacenes.length > 1"> · {{ d.almacen?.nombre }}</template></p>
            </td>
            <td class="px-4 py-3">{{ d.proveedor?.nombre_proveedor }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              {{ formatoNumero(d.unidades) }}
              <span class="block text-xs text-mist-600">{{ d.detalles_count }} producto(s)</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right font-semibold">{{ formatoMoneda(d.total) }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              <button type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="ir({ devolucion: d.id_devolucion })">
                Ver<span class="sr-only"> DEVPROV-{{ d.id_devolucion }}</span>
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="devoluciones" @cambiar="listado.irA" />
    </div>

    <ModalDialog :abierto="!!idDetalle" :titulo="`Devolución DEVPROV-${idDetalle ?? ''}`" @cerrar="ir({})">
      <p v-if="errorDetalle" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorDetalle }}</p>
      <p v-else-if="!detalle" role="status" class="text-mist-600">Cargando…</p>
      <div v-else class="space-y-4 text-sm">
        <p>{{ detalle.proveedor?.nombre_proveedor }} · {{ detalle.almacen?.nombre }} · {{ fechaCorta(detalle.fecha_devolucion) }} · {{ detalle.usuario?.nombre }}</p>
        <p v-if="detalle.observaciones" class="rounded-lg bg-mist-50 px-3 py-2">{{ detalle.observaciones }}</p>
        <table class="w-full text-left">
          <thead class="border-b border-mist-200 text-mist-600">
            <tr>
              <th scope="col" class="py-2 font-semibold">Producto</th>
              <th scope="col" class="py-2 font-semibold">Motivo</th>
              <th scope="col" class="py-2 text-right font-semibold">Cantidad</th>
              <th scope="col" class="py-2 text-right font-semibold">Costo ref.</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-mist-100">
            <tr v-for="r in detalle.detalles" :key="r.id_detalle">
              <td class="py-2">{{ r.nombre_producto }} <span class="text-xs text-mist-600">{{ r.producto?.cod_producto }}</span></td>
              <td class="py-2">{{ r.motivo?.nombre }}</td>
              <td class="py-2 text-right">{{ formatoNumero(r.cantidad) }}</td>
              <td class="py-2 text-right">{{ formatoMoneda(r.total) }}</td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="border-t border-mist-200">
              <th scope="row" colspan="3" class="py-2 text-right">Total</th>
              <td class="py-2 text-right font-bold">{{ formatoMoneda(detalle.total) }}</td>
            </tr>
          </tfoot>
        </table>
      </div>
    </ModalDialog>

    <ModalDialog :abierto="gestionando" titulo="Motivos de devolución" ancho="max-w-md" @cerrar="gestionando = false">
      <div class="space-y-4">
        <form class="flex items-end gap-2" @submit.prevent="agregarMotivo">
          <div class="min-w-0 flex-1">
            <FormField id="motivo-nuevo" etiqueta="Nuevo motivo">
              <input id="motivo-nuevo" v-model="nuevoMotivo" type="text" maxlength="100" class="campo" />
            </FormField>
          </div>
          <button type="submit" class="btn-primario">Agregar</button>
        </form>
        <p v-if="errorMotivo" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorMotivo }}</p>
        <ul class="divide-y divide-mist-100 rounded-lg border border-mist-200 text-sm">
          <li v-for="m in motivos" :key="m.id_motivo" class="flex items-center justify-between gap-3 px-3 py-2">
            <span :class="{ 'text-mist-600 line-through': !m.activo }">{{ m.nombre }}</span>
            <button type="button" class="font-semibold text-plum-600" @click="alternarMotivo(m)">
              {{ m.activo ? 'Desactivar' : 'Activar' }}<span class="sr-only"> {{ m.nombre }}</span>
            </button>
          </li>
        </ul>
        <p class="text-xs text-mist-600">Un motivo desactivado ya no se ofrece, pero se conserva en las devoluciones que lo usaron.</p>
      </div>
    </ModalDialog>
  </div>
</template>
