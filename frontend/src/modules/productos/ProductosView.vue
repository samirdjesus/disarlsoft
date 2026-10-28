<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useCatalogosStore } from '@/stores/catalogos'
import { useListado } from '@/composables/useListado'
import { formatoMoneda } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import ProductoFormModal from './ProductoFormModal.vue'
import { desactivarProducto, reactivarProducto } from './api'

const auth = useAuthStore()
const catalogos = useCatalogosStore()

const puedeCrear = computed(() => auth.can('productos', 'crear'))
const puedeEditar = computed(() => auth.can('productos', 'editar'))
const puedeEliminar = computed(() => auth.can('productos', 'eliminar'))

const listado = useListado('productos', {
  buscar: '',
  id_proveedor: '',
  id_marca: '',
  id_linea: '',
  estado: '1', // por defecto, solo activos
})
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado

const hayFiltros = computed(
  () => !!(filtros.buscar || filtros.id_proveedor || filtros.id_marca || filtros.id_linea || filtros.estado !== '1'),
)

// ── Mensajes ──
const aviso = ref('')
const errorAccion = ref('')
let temporizadorAviso = null

function avisar(texto) {
  aviso.value = texto
  clearTimeout(temporizadorAviso)
  temporizadorAviso = setTimeout(() => (aviso.value = ''), 5000)
}

// ── Catálogos para los filtros ──
const errorCatalogos = ref('')
onMounted(async () => {
  try {
    await catalogos.cargar('proveedores', 'marcas', 'lineas')
  } catch (e) {
    errorCatalogos.value = mensajeError(e)
  }
})
onBeforeUnmount(() => clearTimeout(temporizadorAviso))

// ── Crear y editar ──
const formAbierto = ref(false)
const productoEnEdicion = ref(null)

function nuevo() {
  productoEnEdicion.value = null
  formAbierto.value = true
}

function editar(producto) {
  productoEnEdicion.value = producto
  formAbierto.value = true
}

function alGuardar(producto, esNuevo) {
  formAbierto.value = false
  avisar(esNuevo ? `Se creó «${producto.nombre_producto}».` : `Se guardaron los cambios de «${producto.nombre_producto}».`)
  listado.cargar()
}

// ── Desactivar y reactivar ──
const porDesactivar = ref(null)
const procesando = ref(false)

async function confirmarDesactivar() {
  const producto = porDesactivar.value
  procesando.value = true
  errorAccion.value = ''
  try {
    await desactivarProducto(producto.id_producto)
    avisar(`Se desactivó «${producto.nombre_producto}».`)
    await listado.cargar()
  } catch (e) {
    errorAccion.value = mensajeError(e)
  } finally {
    procesando.value = false
    porDesactivar.value = null
  }
}

async function reactivar(producto) {
  errorAccion.value = ''
  try {
    await reactivarProducto(producto.id_producto)
    avisar(`Se reactivó «${producto.nombre_producto}».`)
    await listado.cargar()
  } catch (e) {
    errorAccion.value = mensajeError(e)
  }
}
</script>

<template>
  <div>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">Productos</h1>
        <p class="mt-1.5 text-mist-600">Catálogo de productos con sus precios y descuentos.</p>
      </div>
      <button v-if="puedeCrear" type="button" class="btn-primario" @click="nuevo">Nuevo producto</button>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
    <p v-if="errorAccion" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorAccion }}</p>
    <p v-if="errorCatalogos" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">
      No se pudieron cargar los filtros de proveedor, marca y línea. {{ errorCatalogos }}
    </p>

    <form class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_1fr]" role="search" @submit.prevent="listado.aplicarFiltros">
      <div>
        <label for="buscar" class="mb-1.5 block text-sm font-semibold">Buscar</label>
        <input
          id="buscar"
          v-model="filtros.buscar"
          type="search"
          class="campo"
          placeholder="Nombre, código o referencia"
          autocomplete="off"
          @input="listado.buscarConRetraso"
        />
      </div>
      <div>
        <label for="f-proveedor" class="mb-1.5 block text-sm font-semibold">Proveedor</label>
        <select id="f-proveedor" v-model="filtros.id_proveedor" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todos</option>
          <option v-for="p in catalogos.proveedores" :key="p.id_proveedor" :value="p.id_proveedor">{{ p.nombre_proveedor }}</option>
        </select>
      </div>
      <div>
        <label for="f-marca" class="mb-1.5 block text-sm font-semibold">Marca</label>
        <select id="f-marca" v-model="filtros.id_marca" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todas</option>
          <option v-for="m in catalogos.marcas" :key="m.id_marcas" :value="m.id_marcas">{{ m.nombre_marca }}</option>
        </select>
      </div>
      <div>
        <label for="f-linea" class="mb-1.5 block text-sm font-semibold">Línea</label>
        <select id="f-linea" v-model="filtros.id_linea" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todas</option>
          <option v-for="l in catalogos.lineas" :key="l.id_linea" :value="l.id_linea">{{ l.nombre_linea }}</option>
        </select>
      </div>
      <div>
        <label for="f-estado" class="mb-1.5 block text-sm font-semibold">Estado</label>
        <select id="f-estado" v-model="filtros.estado" class="campo" @change="listado.aplicarFiltros">
          <option value="1">Activos</option>
          <option value="0">Inactivos</option>
          <option value="">Todos</option>
        </select>
      </div>
    </form>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <div v-else-if="!cargando && filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <template v-if="hayFiltros">
        <p class="font-semibold">Ningún producto coincide con la búsqueda.</p>
        <p class="mt-1 text-mist-600">Prueba con otro nombre o código, o quita algún filtro.</p>
      </template>
      <template v-else>
        <p class="font-semibold">Aún no hay productos.</p>
        <p v-if="puedeCrear" class="mt-1 text-mist-600">Crea el primero con «Nuevo producto».</p>
      </template>
    </div>

    <div v-else class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
          <tr>
            <th scope="col" class="px-4 py-3 font-semibold">Código</th>
            <th scope="col" class="px-4 py-3 font-semibold">Producto</th>
            <th scope="col" class="px-4 py-3 font-semibold">Proveedor</th>
            <th scope="col" class="px-4 py-3 font-semibold">Marca y línea</th>
            <th scope="col" class="px-4 py-3 text-right font-semibold">Precio de lista</th>
            <th scope="col" class="px-4 py-3 font-semibold">Estado</th>
            <th scope="col" class="px-4 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-mist-100">
          <tr v-for="p in filas" :key="p.id_producto">
            <td class="whitespace-nowrap px-4 py-3">{{ p.cod_producto }}</td>
            <td class="px-4 py-3 font-semibold">
              {{ p.nombre_producto }}
              <span v-if="p.tam_producto" class="font-normal text-mist-600">{{ p.tam_producto }}</span>
            </td>
            <td class="px-4 py-3">{{ p.proveedor?.nombre_proveedor }}</td>
            <td class="px-4 py-3">
              {{ p.marca?.nombre_marca ?? 'Sin marca' }}
              <span class="text-mist-600">{{ p.linea?.nombre_linea ?? 'sin línea' }}</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">{{ formatoMoneda(p.precio_lista) }}</td>
            <td class="px-4 py-3">
              <span v-if="p.estado" class="rounded-full bg-jade-100 px-2.5 py-1 text-xs font-semibold text-jade-700">Activo</span>
              <span v-else class="rounded-full bg-mist-100 px-2.5 py-1 text-xs font-semibold text-mist-600">Inactivo</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              <button v-if="puedeEditar" type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="editar(p)">
                Editar<span class="sr-only"> {{ p.nombre_producto }}</span>
              </button>
              <template v-if="p.estado">
                <button v-if="puedeEliminar" type="button" class="ml-4 font-semibold text-crimson-700 hover:underline" @click="porDesactivar = p">
                  Desactivar<span class="sr-only"> {{ p.nombre_producto }}</span>
                </button>
              </template>
              <button v-else-if="puedeEditar" type="button" class="ml-4 font-semibold text-jade-700 hover:underline" @click="reactivar(p)">
                Reactivar<span class="sr-only"> {{ p.nombre_producto }}</span>
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="productos" @cambiar="listado.irA" />
    </div>

    <ProductoFormModal :abierto="formAbierto" :producto="productoEnEdicion" @cerrar="formAbierto = false" @guardado="alGuardar" />

    <ModalDialog :abierto="!!porDesactivar" titulo="Desactivar producto" ancho="max-w-md" @cerrar="porDesactivar = null">
      <p>
        Vas a desactivar <strong>{{ porDesactivar?.nombre_producto }}</strong>. Dejará de aparecer para vender y comprar,
        pero conserva todo su historial. Podrás reactivarlo cuando quieras.
      </p>
      <template #pie>
        <button type="button" class="btn-secundario" @click="porDesactivar = null">Cancelar</button>
        <button
          type="button"
          class="inline-flex items-center justify-center rounded-lg bg-crimson-700 px-4 py-2.5 text-sm font-semibold text-white transition-opacity hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="procesando"
          @click="confirmarDesactivar"
        >
          {{ procesando ? 'Desactivando…' : 'Desactivar' }}
        </button>
      </template>
    </ModalDialog>
  </div>
</template>