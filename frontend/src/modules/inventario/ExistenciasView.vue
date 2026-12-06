<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useCatalogosStore } from '@/stores/catalogos'
import { useAvisos } from '@/composables/useAvisos'
import { useListado } from '@/composables/useListado'
import { formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import SelectorAlmacen from './SelectorAlmacen.vue'
import { exportarExistencias, guardarStockMinimo } from './api'
import { CLASES_TONO, situacionExistencia } from './inventario'

const auth = useAuthStore()
const catalogos = useCatalogosStore()
const { aviso, errorAccion, avisar } = useAvisos()

const puedeEditarMinimo = computed(() => auth.can('inventario.ajustes', 'crear'))
const puedeExportar = computed(() => auth.can('inventario.consulta', 'exportar'))
const puedeVerMovimientos = computed(() => auth.can('inventario.movimientos', 'ver'))

const idAlmacen = ref(auth.almacenActivo?.id_almacen ?? '')
const nombreAlmacen = computed(() => auth.almacenes.find((a) => a.id_almacen === idAlmacen.value)?.nombre ?? '')

const filtrosVacios = { buscar: '', situacion: '', id_marca: '', id_linea: '', id_proveedor: '' }
const listado = useListado(() => (idAlmacen.value ? `inventario/stock/${idAlmacen.value}` : null), { ...filtrosVacios }, 25)
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado

watch(idAlmacen, () => listado.aplicarFiltros())

onMounted(() => catalogos.cargar('marcas', 'lineas', 'proveedores').catch(() => {}))

const hayFiltros = computed(() => Object.keys(filtrosVacios).some((k) => filtros[k] !== ''))

function limpiarFiltros() {
  Object.assign(filtros, filtrosVacios)
  listado.aplicarFiltros()
}

// ── Exportar ──
const exportando = ref(false)
async function exportar() {
  exportando.value = true
  errorAccion.value = ''
  try {
    const params = Object.fromEntries(Object.entries(filtros).filter(([, v]) => v !== ''))
    await exportarExistencias(idAlmacen.value, params)
  } catch (e) {
    errorAccion.value = mensajeError(e, 'No se pudo generar el archivo.')
  } finally {
    exportando.value = false
  }
}

// ── Stock mínimo ──
const editando = ref(null)
const minimo = ref('')
const errorMinimo = ref('')
const guardando = ref(false)

function editarMinimo(fila) {
  editando.value = fila
  minimo.value = Number(fila.stock_minimo)
  errorMinimo.value = ''
}

async function guardarMinimo() {
  if (minimo.value === '' || Number(minimo.value) < 0) {
    errorMinimo.value = 'Escribe un número igual o mayor que cero.'
    return
  }
  guardando.value = true
  errorMinimo.value = ''
  try {
    await guardarStockMinimo({ id_almacen: idAlmacen.value, id_producto: editando.value.id_producto, stock_minimo: Number(minimo.value) })
    avisar(`Stock mínimo de «${editando.value.nombre_producto}» actualizado a ${formatoNumero(minimo.value)}.`)
    editando.value = null
    listado.cargar()
  } catch (e) {
    errorMinimo.value = mensajeError(e)
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <div>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">Existencias</h1>
        <p class="mt-1.5 text-mist-600">
          Cuánto hay de cada producto<template v-if="nombreAlmacen"> en {{ nombreAlmacen }}</template>. Los productos sin existencias también aparecen.
        </p>
      </div>
      <button v-if="puedeExportar && idAlmacen" type="button" class="btn-secundario" :disabled="exportando" @click="exportar">
        {{ exportando ? 'Generando archivo…' : 'Descargar para Excel' }}
      </button>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
    <p v-if="errorAccion" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorAccion }}</p>

    <p v-if="!auth.almacenes.length" class="mt-6 rounded-lg bg-honey-100 px-4 py-3 text-sm text-honey-700">
      No tienes almacenes asignados. Pide a un administrador que te asigne uno.
    </p>

    <template v-else>
      <form class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6" role="search" @submit.prevent="listado.aplicarFiltros">
        <SelectorAlmacen v-if="auth.almacenes.length > 1" v-model="idAlmacen" />
        <div class="sm:col-span-2" :class="auth.almacenes.length > 1 ? 'xl:col-span-1' : 'xl:col-span-2'">
          <label for="f-buscar" class="mb-1.5 block text-sm font-semibold">Buscar</label>
          <input id="f-buscar" v-model="filtros.buscar" type="search" class="campo" placeholder="Nombre, código o referencia" autocomplete="off" @input="listado.buscarConRetraso" />
        </div>
        <div>
          <label for="f-situacion" class="mb-1.5 block text-sm font-semibold">Situación</label>
          <select id="f-situacion" v-model="filtros.situacion" class="campo" @change="listado.aplicarFiltros">
            <option value="">Todas</option>
            <option value="disponible">Con existencias</option>
            <option value="bajo_minimo">Bajo el mínimo</option>
            <option value="agotado">Agotados o negativos</option>
          </select>
        </div>
        <div v-if="catalogos.marcas.length">
          <label for="f-marca" class="mb-1.5 block text-sm font-semibold">Marca</label>
          <select id="f-marca" v-model="filtros.id_marca" class="campo" @change="listado.aplicarFiltros">
            <option value="">Todas</option>
            <option v-for="m in catalogos.marcas" :key="m.id_marcas" :value="m.id_marcas">{{ m.nombre_marca }}</option>
          </select>
        </div>
        <div v-if="catalogos.lineas.length">
          <label for="f-linea" class="mb-1.5 block text-sm font-semibold">Línea</label>
          <select id="f-linea" v-model="filtros.id_linea" class="campo" @change="listado.aplicarFiltros">
            <option value="">Todas</option>
            <option v-for="l in catalogos.lineas" :key="l.id_linea" :value="l.id_linea">{{ l.nombre_linea }}</option>
          </select>
        </div>
        <div v-if="catalogos.proveedores.length">
          <label for="f-proveedor" class="mb-1.5 block text-sm font-semibold">Proveedor</label>
          <select id="f-proveedor" v-model="filtros.id_proveedor" class="campo" @change="listado.aplicarFiltros">
            <option value="">Todos</option>
            <option v-for="p in catalogos.proveedores" :key="p.id_proveedor" :value="p.id_proveedor">{{ p.nombre_proveedor }}</option>
          </select>
        </div>
      </form>

      <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

      <div v-else-if="!cargando && filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
        <p class="font-semibold">{{ hayFiltros ? 'Ningún producto coincide con los filtros.' : 'Todavía no hay productos registrados.' }}</p>
        <button v-if="hayFiltros" type="button" class="btn-secundario mt-4" @click="limpiarFiltros">Quitar filtros</button>
      </div>

      <div v-else class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
            <tr>
              <th scope="col" class="px-4 py-3 font-semibold">Producto</th>
              <th scope="col" class="px-4 py-3 font-semibold">Marca / Línea</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Existencias</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Mínimo</th>
              <th scope="col" class="px-4 py-3 font-semibold">Situación</th>
              <th v-if="puedeVerMovimientos" scope="col" class="px-4 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-mist-100">
            <tr v-for="f in filas" :key="f.id_producto">
              <td class="px-4 py-3">
                <p class="font-semibold">
                  {{ f.nombre_producto }}
                  <span v-if="!f.estado" class="ml-1 rounded-full bg-mist-100 px-2 py-0.5 text-xs font-semibold text-mist-600">Inactivo</span>
                </p>
                <p class="text-xs text-mist-600">{{ f.cod_producto }}<template v-if="f.tam_producto"> · {{ f.tam_producto }}</template></p>
              </td>
              <td class="px-4 py-3 text-mist-600">{{ f.marca ?? '—' }}<template v-if="f.linea"> / {{ f.linea }}</template></td>
              <td class="whitespace-nowrap px-4 py-3 text-right text-base font-bold" :class="{ 'text-crimson-700': Number(f.stock_actual) < 0 }">
                {{ formatoNumero(f.stock_actual) }}
              </td>
              <td class="whitespace-nowrap px-4 py-3 text-right">
                <button
                  v-if="puedeEditarMinimo"
                  type="button"
                  class="font-semibold text-plum-600 underline decoration-dotted underline-offset-4 hover:text-plum-700"
                  @click="editarMinimo(f)"
                >
                  {{ formatoNumero(f.stock_minimo) }}<span class="sr-only">: cambiar el stock mínimo de {{ f.nombre_producto }}</span>
                </button>
                <template v-else>{{ formatoNumero(f.stock_minimo) }}</template>
              </td>
              <td class="px-4 py-3">
                <span class="whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[situacionExistencia(f.stock_actual, f.stock_minimo).tono]">
                  {{ situacionExistencia(f.stock_actual, f.stock_minimo).texto }}
                </span>
              </td>
              <td v-if="puedeVerMovimientos" class="whitespace-nowrap px-4 py-3 text-right">
                <RouterLink
                  :to="{ path: '/inventario/movimientos', query: { id_producto: f.id_producto, id_almacen: idAlmacen, producto: f.cod_producto } }"
                  class="font-semibold text-plum-600 hover:text-plum-700"
                >
                  Movimientos<span class="sr-only"> de {{ f.nombre_producto }}</span>
                </RouterLink>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="!error && total > 0" class="mt-4">
        <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="productos" @cambiar="listado.irA" />
      </div>
    </template>

    <ModalDialog :abierto="!!editando" titulo="Stock mínimo" ancho="max-w-md" @cerrar="editando = null">
      <form v-if="editando" id="form-minimo" class="space-y-4" @submit.prevent="guardarMinimo">
        <p class="text-sm text-mist-600">
          Cuando las existencias de <span class="font-semibold text-ink-900">{{ editando.nombre_producto }}</span> en {{ nombreAlmacen }}
          lleguen a este número, el producto aparece como «Bajo el mínimo». Cero desactiva el aviso.
        </p>
        <FormField id="minimo" etiqueta="Stock mínimo" :error="errorMinimo">
          <input
            id="minimo"
            v-model="minimo"
            type="number"
            min="0"
            step="any"
            inputmode="decimal"
            class="campo"
            :aria-invalid="!!errorMinimo"
            :aria-describedby="errorMinimo ? 'minimo-error' : undefined"
            autofocus
          />
        </FormField>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="guardando" @click="editando = null">Cancelar</button>
        <button type="submit" form="form-minimo" class="btn-primario" :disabled="guardando">{{ guardando ? 'Guardando…' : 'Guardar' }}</button>
      </template>
    </ModalDialog>
  </div>
</template>
