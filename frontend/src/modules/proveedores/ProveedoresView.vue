<script setup>
import { computed, ref } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useCatalogosStore } from '@/stores/catalogos'
import { useAvisos } from '@/composables/useAvisos.js'
import { useListado } from '@/composables/useListado'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import ProveedorFormModal from '../../modules/proveedores/ProveedorFormModal.vue/index.js'
import { actualizarProveedor } from './api.js'

const auth = useAuthStore()
const catalogos = useCatalogosStore()
const { aviso, errorAccion, avisar } = useAvisos()

const puedeCrear = computed(() => auth.can('proveedores', 'crear'))
const puedeEditar = computed(() => auth.can('proveedores', 'editar'))

const listado = useListado('proveedores', { buscar: '', activo: '1' })
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado

const hayFiltros = computed(() => !!(filtros.buscar || filtros.activo !== '1'))

const contacto = (p) => [p.contacto_nombre, p.celular || p.telefono].filter(Boolean).join(', ')

// ── Crear y editar ──
const formAbierto = ref(false)
const enEdicion = ref(null)

function nuevo() {
  enEdicion.value = null
  formAbierto.value = true
}

function editar(proveedor) {
  enEdicion.value = proveedor
  formAbierto.value = true
}

function alGuardar(proveedor, esNuevo) {
  formAbierto.value = false
  catalogos.invalidar('proveedores')
  avisar(esNuevo ? `Se creó «${proveedor.nombre_proveedor}».` : `Se guardaron los cambios de «${proveedor.nombre_proveedor}».`)
  listado.cargar()
}

// ── Desactivar y reactivar ──
const porDesactivar = ref(null)
const procesando = ref(false)

async function cambiarEstado(proveedor, activo) {
  errorAccion.value = ''
  try {
    await actualizarProveedor(proveedor.id_proveedor, { activo })
    catalogos.invalidar('proveedores')
    avisar(`Se ${activo ? 'reactivó' : 'desactivó'} «${proveedor.nombre_proveedor}».`)
    await listado.cargar()
  } catch (e) {
    errorAccion.value = mensajeError(e)
  }
}

async function confirmarDesactivar() {
  procesando.value = true
  await cambiarEstado(porDesactivar.value, false)
  procesando.value = false
  porDesactivar.value = null
}
</script>

<template>
  <div>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">Proveedores</h1>
        <p class="mt-1.5 text-mist-600">Empresas a las que les compras mercancía.</p>
      </div>
      <button v-if="puedeCrear" type="button" class="btn-primario" @click="nuevo">Nuevo proveedor</button>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
    <p v-if="errorAccion" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorAccion }}</p>

    <form class="mt-6 grid gap-3 sm:grid-cols-[2fr_1fr] lg:max-w-3xl" role="search" @submit.prevent="listado.aplicarFiltros">
      <div>
        <label for="buscar" class="mb-1.5 block text-sm font-semibold">Buscar</label>
        <input id="buscar" v-model="filtros.buscar" type="search" class="campo" placeholder="Nombre o NIT" autocomplete="off" @input="listado.buscarConRetraso" />
      </div>
      <div>
        <label for="f-estado" class="mb-1.5 block text-sm font-semibold">Estado</label>
        <select id="f-estado" v-model="filtros.activo" class="campo" @change="listado.aplicarFiltros">
          <option value="1">Activos</option>
          <option value="0">Inactivos</option>
          <option value="">Todos</option>
        </select>
      </div>
    </form>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <div v-else-if="!cargando && filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <template v-if="hayFiltros">
        <p class="font-semibold">Ningún proveedor coincide con la búsqueda.</p>
        <p class="mt-1 text-mist-600">Prueba con otro nombre o NIT, o cambia el estado.</p>
      </template>
      <template v-else>
        <p class="font-semibold">Aún no hay proveedores.</p>
        <p v-if="puedeCrear" class="mt-1 text-mist-600">Crea el primero con «Nuevo proveedor».</p>
      </template>
    </div>

    <div v-else class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
          <tr>
            <th scope="col" class="px-4 py-3 font-semibold">Proveedor</th>
            <th scope="col" class="px-4 py-3 font-semibold">NIT</th>
            <th scope="col" class="px-4 py-3 font-semibold">Contacto</th>
            <th scope="col" class="px-4 py-3 font-semibold">Ciudad</th>
            <th scope="col" class="px-4 py-3 font-semibold">Estado</th>
            <th scope="col" class="px-4 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-mist-100">
          <tr v-for="p in filas" :key="p.id_proveedor">
            <td class="px-4 py-3 font-semibold">{{ p.nombre_proveedor }}</td>
            <td class="whitespace-nowrap px-4 py-3">{{ p.nit }}</td>
            <td class="px-4 py-3">{{ contacto(p) }}</td>
            <td class="px-4 py-3">{{ p.ciudad }}</td>
            <td class="px-4 py-3">
              <span v-if="p.activo" class="rounded-full bg-jade-100 px-2.5 py-1 text-xs font-semibold text-jade-700">Activo</span>
              <span v-else class="rounded-full bg-mist-100 px-2.5 py-1 text-xs font-semibold text-mist-600">Inactivo</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              <button v-if="puedeEditar" type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="editar(p)">
                Editar<span class="sr-only"> {{ p.nombre_proveedor }}</span>
              </button>
              <template v-if="puedeEditar">
                <button v-if="p.activo" type="button" class="ml-4 font-semibold text-crimson-700 hover:underline" @click="porDesactivar = p">
                  Desactivar<span class="sr-only"> {{ p.nombre_proveedor }}</span>
                </button>
                <button v-else type="button" class="ml-4 font-semibold text-jade-700 hover:underline" @click="cambiarEstado(p, true)">
                  Reactivar<span class="sr-only"> {{ p.nombre_proveedor }}</span>
                </button>
              </template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="proveedores" @cambiar="listado.irA" />
    </div>

    <ProveedorFormModal :abierto="formAbierto" :proveedor="enEdicion" @cerrar="formAbierto = false" @guardado="alGuardar" />

    <ModalDialog :abierto="!!porDesactivar" titulo="Desactivar proveedor" ancho="max-w-md" @cerrar="porDesactivar = null">
      <p>
        Vas a desactivar a <strong>{{ porDesactivar?.nombre_proveedor }}</strong>. Dejará de aparecer al crear productos y órdenes de
        compra, pero conserva todo su historial. Podrás reactivarlo cuando quieras.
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