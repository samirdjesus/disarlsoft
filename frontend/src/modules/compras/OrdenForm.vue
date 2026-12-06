<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { formatoMoneda, formatoNumero } from '@/utils/formato'
import FormField from '@/components/ui/FormField.vue'
import SelectorAlmacen from '@/modules/inventario/SelectorAlmacen.vue'
import { CLASES_TONO, situacionExistencia } from '@/modules/inventario/inventario'
import SelectorProveedor from './SelectorProveedor.vue'
import { consultarOrden, crearOrden, editarOrden, productosProveedor } from './api'
import { lineasOrden, resumenOrden, totalLinea } from './compras'

// Crear o editar una orden de compra. Se listan todos los productos activos del proveedor con sus
// existencias en el almacén; se escribe la cantidad de lo que se va a pedir. El precio sugerido es
// el costo de referencia del producto y se puede cambiar por el que cotizó el proveedor.

const props = defineProps({ idOrden: { type: Number, default: null } })
const emit = defineEmits(['volver', 'guardada'])

const auth = useAuthStore()
const editando = computed(() => !!props.idOrden)

const idAlmacen = ref(auth.almacenActivo?.id_almacen ?? '')
const idProveedor = ref('')
const observaciones = ref('')
const numeroOrden = ref('')

const filas = ref([]) // { ...producto, precio, cantidad }
const cargando = ref(false)
const error = ref('')
const errorGuardar = ref('')
const guardando = ref(false)
const filtro = ref('')
const soloPedidos = ref(false)

let anteriores = new Map() // id_producto → { precio, cantidad } de la orden que se edita

async function cargarProductos() {
  filas.value = []
  error.value = ''
  if (!idAlmacen.value || !idProveedor.value) return
  cargando.value = true
  try {
    const productos = await productosProveedor({ id_proveedor: idProveedor.value, id_almacen: idAlmacen.value })
    const lista = productos.map((p) => {
      const previo = anteriores.get(p.id_producto)
      return { ...p, precio: previo?.precio ?? p.costo, cantidad: previo?.cantidad ?? '' }
    })
    // Renglones de la orden cuyo producto ya no está activo: se muestran para poder quitarlos
    for (const [id, previo] of anteriores) {
      if (!lista.some((f) => f.id_producto === id)) lista.unshift({ ...previo, id_producto: id, inactivo: true, stock_actual: 0, stock_minimo: 0, costo: previo.precio })
    }
    filas.value = lista
    if (!lista.length) error.value = 'Este proveedor no tiene productos activos.'
  } catch (e) {
    error.value = mensajeError(e)
  } finally {
    cargando.value = false
  }
}

onMounted(async () => {
  if (!editando.value) return
  cargando.value = true
  try {
    const orden = await consultarOrden(props.idOrden)
    numeroOrden.value = orden.numero_orden
    observaciones.value = orden.observaciones ?? ''
    anteriores = new Map(orden.detalles.map((d) => [d.id_producto, {
      precio: Number(d.precio_cotizado),
      cantidad: Number(d.cantidad_pedida),
      nombre_producto: d.nombre_producto,
      cod_producto: d.producto?.cod_producto,
    }]))
    idAlmacen.value = orden.id_almacen
    idProveedor.value = orden.id_proveedor
  } catch (e) {
    error.value = mensajeError(e)
    cargando.value = false
  }
})

watch([idAlmacen, idProveedor], cargarProductos)

const visibles = computed(() => {
  const texto = filtro.value.trim().toLowerCase()
  return filas.value.filter((f) =>
    (!soloPedidos.value || Number(f.cantidad) > 0) &&
    (!texto || `${f.nombre_producto} ${f.cod_producto} ${f.marca ?? ''}`.toLowerCase().includes(texto)))
})
const resumen = computed(() => resumenOrden(filas.value))

async function guardar() {
  errorGuardar.value = ''
  const { lineas, error: errorLineas } = lineasOrden(filas.value)
  if (errorLineas) {
    errorGuardar.value = errorLineas
    return
  }
  guardando.value = true
  try {
    const datos = { detalles: lineas, observaciones: observaciones.value.trim() || null }
    const orden = editando.value
      ? await editarOrden(props.idOrden, datos)
      : await crearOrden({ ...datos, id_almacen: idAlmacen.value, id_proveedor: idProveedor.value })
    emit('guardada', orden)
  } catch (e) {
    errorGuardar.value = mensajeError(e)
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <div>
    <button type="button" class="text-sm font-semibold text-plum-600 hover:text-plum-700" @click="emit('volver')">← Volver a las órdenes</button>
    <h1 class="mt-3 text-3xl font-bold tracking-tight">{{ editando ? `Editar orden ${numeroOrden}` : 'Nueva orden de compra' }}</h1>
    <p class="mt-1.5 max-w-2xl text-mist-600">
      Escribe la cantidad de cada producto que vas a pedir. El precio sugerido es el costo de referencia; cámbialo por el que cotizó el proveedor.
    </p>

    <div class="mt-6 grid gap-3 sm:grid-cols-3">
      <SelectorAlmacen v-if="auth.almacenes.length > 1 && !editando" id="orden-almacen" v-model="idAlmacen" />
      <div v-else-if="auth.almacenes.length > 1">
        <p class="mb-1.5 text-sm font-semibold">Almacén</p>
        <p class="campo bg-mist-50">{{ auth.almacenes.find((a) => a.id_almacen === idAlmacen)?.nombre ?? '—' }}</p>
      </div>
      <SelectorProveedor id="orden-proveedor" v-model="idProveedor" :deshabilitado="editando" />
      <FormField id="orden-obs" etiqueta="Observaciones (opcional)">
        <input id="orden-obs" v-model="observaciones" type="text" maxlength="300" class="campo" />
      </FormField>
    </div>
    <p v-if="editando" class="mt-2 text-sm text-mist-600">El almacén y el proveedor de una orden no se cambian; si están mal, anúlala y crea otra.</p>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>
    <p v-else-if="!idProveedor" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10 font-semibold">Elige el proveedor para ver sus productos.</p>
    <p v-else-if="cargando" role="status" class="mt-6 text-mist-600">Cargando productos…</p>

    <template v-else-if="filas.length">
      <div class="mt-6 flex flex-wrap items-end gap-3">
        <div class="min-w-0 flex-1">
          <label for="orden-filtro" class="mb-1.5 block text-sm font-semibold">Buscar en la lista</label>
          <input id="orden-filtro" v-model="filtro" type="search" class="campo" placeholder="Nombre, código o marca" autocomplete="off" />
        </div>
        <label class="flex items-center gap-2 pb-2.5 text-sm font-semibold">
          <input v-model="soloPedidos" type="checkbox" class="size-4 accent-plum-600" /> Solo lo que voy a pedir
        </label>
      </div>

      <div class="mt-4 overflow-x-auto rounded-xl border border-mist-200 bg-white">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
            <tr>
              <th scope="col" class="px-4 py-3 font-semibold">Producto</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Existencias</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Precio unitario</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Cantidad</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Total</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-mist-100">
            <tr v-for="f in visibles" :key="f.id_producto" :class="{ 'bg-plum-100/40': Number(f.cantidad) > 0 }">
              <td class="px-4 py-2.5">
                <p class="font-semibold">{{ f.nombre_producto }}</p>
                <p class="text-xs text-mist-600">
                  {{ f.cod_producto }}<template v-if="f.tam_producto"> · {{ f.tam_producto }}</template><template v-if="f.marca"> · {{ f.marca }}</template>
                  <span v-if="f.inactivo" class="font-semibold text-crimson-700"> · inactivo: deja la cantidad vacía para quitarlo</span>
                </p>
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right">
                {{ formatoNumero(f.stock_actual) }}
                <span
                  v-if="situacionExistencia(f.stock_actual, f.stock_minimo).clave !== 'disponible'"
                  class="ml-1 rounded-full px-2 py-0.5 text-xs font-semibold"
                  :class="CLASES_TONO[situacionExistencia(f.stock_actual, f.stock_minimo).tono]"
                >{{ situacionExistencia(f.stock_actual, f.stock_minimo).texto }}</span>
                <span v-if="Number(f.stock_minimo) > 0" class="block text-xs text-mist-600">mín. {{ formatoNumero(f.stock_minimo) }}</span>
              </td>
              <td class="px-4 py-2.5 text-right">
                <label :for="`precio-${f.id_producto}`" class="sr-only">Precio de {{ f.nombre_producto }}</label>
                <input :id="`precio-${f.id_producto}`" v-model="f.precio" type="number" min="0" step="any" inputmode="decimal" class="campo ml-auto w-32 py-1.5 text-right" />
              </td>
              <td class="px-4 py-2.5 text-right">
                <label :for="`cantidad-${f.id_producto}`" class="sr-only">Cantidad de {{ f.nombre_producto }}</label>
                <input :id="`cantidad-${f.id_producto}`" v-model="f.cantidad" type="number" min="0" step="any" inputmode="decimal" placeholder="0" class="campo ml-auto w-24 py-1.5 text-right" />
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right font-semibold">
                {{ Number(f.cantidad) > 0 ? formatoMoneda(totalLinea(f.precio, f.cantidad)) : '—' }}
              </td>
            </tr>
            <tr v-if="!visibles.length">
              <td colspan="5" class="px-4 py-6 text-center text-mist-600">Ningún producto coincide.</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="sticky bottom-0 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-mist-200 bg-white px-5 py-4 shadow-sm">
        <p class="text-sm" aria-live="polite">
          {{ resumen.productos }} producto(s) · {{ formatoNumero(resumen.unidades) }} unidades ·
          <span class="text-lg font-bold">{{ formatoMoneda(resumen.total) }}</span>
        </p>
        <div class="flex flex-wrap items-center gap-3">
          <p v-if="errorGuardar" role="alert" class="text-sm font-semibold text-crimson-700">{{ errorGuardar }}</p>
          <button type="button" class="btn-secundario" :disabled="guardando" @click="emit('volver')">Cancelar</button>
          <button type="button" class="btn-primario" :disabled="guardando || resumen.productos === 0" @click="guardar">
            {{ guardando ? 'Guardando…' : editando ? 'Guardar cambios' : 'Crear orden' }}
          </button>
        </div>
      </div>
    </template>
  </div>
</template>
