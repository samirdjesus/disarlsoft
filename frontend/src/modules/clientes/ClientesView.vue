<script setup>
import { computed, ref } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos.js'
import { useListado } from '@/composables/useListado'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import ClienteFormModal from './ClienteFormModal.vue'
import { actualizarCliente } from '../../modules/proveedores/api.js'

const auth = useAuthStore()
const { aviso, errorAccion, avisar } = useAvisos()

const puedeCrear = computed(() => auth.can('clientes', 'crear'))
const puedeEditar = computed(() => auth.can('clientes', 'editar'))

const listado = useListado('clientes', { buscar: '', activo: '1' })
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado

const hayFiltros = computed(() => !!(filtros.buscar || filtros.activo !== '1'))

// ── Crear y editar ──
const formAbierto = ref(false)
const enEdicion = ref(null)

function nuevo() {
  enEdicion.value = null
  formAbierto.value = true
}

function editar(cliente) {
  enEdicion.value = cliente
  formAbierto.value = true
}

function alGuardar(cliente, esNuevo) {
  formAbierto.value = false
  avisar(esNuevo ? `Se creó «${cliente.nombre_cliente}».` : `Se guardaron los cambios de «${cliente.nombre_cliente}».`)
  listado.cargar()
}

// ── Desactivar y reactivar ──
const porDesactivar = ref(null)
const procesando = ref(false)

async function cambiarEstado(cliente, activo) {
  errorAccion.value = ''
  try {
    await actualizarCliente(cliente.id_cliente, { activo })
    avisar(`Se ${activo ? 'reactivó' : 'desactivó'} «${cliente.nombre_cliente}».`)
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
        <h1 class="text-3xl font-bold tracking-tight">Clientes</h1>
        <p class="mt-1.5 text-mist-600">Personas y empresas a las que les vendes.</p>
      </div>
      <button v-if="puedeCrear" type="button" class="btn-primario" @click="nuevo">Nuevo cliente</button>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
    <p v-if="errorAccion" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorAccion }}</p>

    <form class="mt-6 grid gap-3 sm:grid-cols-[2fr_1fr] lg:max-w-3xl" role="search" @submit.prevent="listado.aplicarFiltros">
      <div>
        <label for="buscar" class="mb-1.5 block text-sm font-semibold">Buscar</label>
        <input id="buscar" v-model="filtros.buscar" type="search" class="campo" placeholder="Nombre o cédula" autocomplete="off" @input="listado.buscarConRetraso" />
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
        <p class="font-semibold">Ningún cliente coincide con la búsqueda.</p>
        <p class="mt-1 text-mist-600">Prueba con otro nombre o cédula, o cambia el estado.</p>
      </template>
      <template v-else>
        <p class="font-semibold">Aún no hay clientes.</p>
        <p v-if="puedeCrear" class="mt-1 text-mist-600">Crea el primero con «Nuevo cliente». Las ventas de mostrador no necesitan cliente.</p>
      </template>
    </div>

    <div v-else class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
          <tr>
            <th scope="col" class="px-4 py-3 font-semibold">Cliente</th>
            <th scope="col" class="px-4 py-3 font-semibold">Cédula o NIT</th>
            <th scope="col" class="px-4 py-3 font-semibold">Contacto</th>
            <th scope="col" class="px-4 py-3 font-semibold">Ciudad</th>
            <th scope="col" class="px-4 py-3 font-semibold">Estado</th>
            <th scope="col" class="px-4 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-mist-100">
          <tr v-for="c in filas" :key="c.id_cliente">
            <td class="px-4 py-3 font-semibold">{{ c.nombre_cliente }}</td>
            <td class="whitespace-nowrap px-4 py-3">{{ c.identificacion }}</td>
            <td class="px-4 py-3">{{ c.celular || c.telefono }}</td>
            <td class="px-4 py-3">{{ c.ciudad }}</td>
            <td class="px-4 py-3">
              <span v-if="c.activo" class="rounded-full bg-jade-100 px-2.5 py-1 text-xs font-semibold text-jade-700">Activo</span>
              <span v-else class="rounded-full bg-mist-100 px-2.5 py-1 text-xs font-semibold text-mist-600">Inactivo</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              <button v-if="puedeEditar" type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="editar(c)">
                Editar<span class="sr-only"> {{ c.nombre_cliente }}</span>
              </button>
              <template v-if="puedeEditar">
                <button v-if="c.activo" type="button" class="ml-4 font-semibold text-crimson-700 hover:underline" @click="porDesactivar = c">
                  Desactivar<span class="sr-only"> {{ c.nombre_cliente }}</span>
                </button>
                <button v-else type="button" class="ml-4 font-semibold text-jade-700 hover:underline" @click="cambiarEstado(c, true)">
                  Reactivar<span class="sr-only"> {{ c.nombre_cliente }}</span>
                </button>
              </template>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="clientes" @cambiar="listado.irA" />
    </div>

    <ClienteFormModal :abierto="formAbierto" :cliente="enEdicion" @cerrar="formAbierto = false" @guardado="alGuardar" />

    <ModalDialog :abierto="!!porDesactivar" titulo="Desactivar cliente" ancho="max-w-md" @cerrar="porDesactivar = null">
      <p>
        Vas a desactivar a <strong>{{ porDesactivar?.nombre_cliente }}</strong>. Dejará de aparecer al vender, pero conserva todo su
        historial. Podrás reactivarlo cuando quieras.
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