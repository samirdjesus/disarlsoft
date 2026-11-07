<script setup>
import { computed, onMounted, ref } from 'vue'
import http, { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useCatalogosStore } from '@/stores/catalogos'
import { useAvisos } from '@/composables/useAvisos'
import FormField from '@/components/ui/FormField.vue'
import ModalDialog from '@/components/ui/ModalDialog.vue'

// Pantalla completa para un catálogo de un solo campo (marcas, líneas...).
// Un catálogo nuevo se agrega con una vista de 5 líneas que usa este componente.
const props = defineProps({
  titulo: { type: String, required: true }, // 'Marcas'
  descripcion: { type: String, default: '' },
  singular: { type: String, required: true }, // 'marca'
  plural: { type: String, required: true }, // 'marcas'
  articulo: { type: String, default: 'la' },
  ruta: { type: String, required: true }, // endpoint: 'marcas'
  campo: { type: String, required: true }, // columna con el nombre: 'nombre_marca'
  idCampo: { type: String, required: true }, // llave primaria: 'id_marcas'
  modulo: { type: String, required: true }, // módulo de permisos: 'marcas'
  catalogo: { type: String, required: true }, // clave en el store de catálogos
})

const auth = useAuthStore()
const catalogos = useCatalogosStore()
const { aviso, errorAccion, avisar } = useAvisos()

const puedeCrear = computed(() => auth.can(props.modulo, 'crear'))
const puedeEditar = computed(() => auth.can(props.modulo, 'editar'))
const puedeEliminar = computed(() => auth.can(props.modulo, 'eliminar'))

const filas = ref([])
const cargando = ref(true)
const error = ref('')
const busqueda = ref('')

// Búsqueda sin distinguir mayúsculas ni tildes
const normalizar = (texto) => String(texto).normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()

const visibles = computed(() => {
  const termino = normalizar(busqueda.value.trim())
  return termino ? filas.value.filter((f) => normalizar(f[props.campo]).includes(termino)) : filas.value
})

async function cargar() {
  cargando.value = true
  error.value = ''
  try {
    const { data } = await http.get(props.ruta)
    filas.value = data.data ?? data
  } catch (e) {
    error.value = mensajeError(e)
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)

// ── Crear y editar ──
const formAbierto = ref(false)
const enEdicion = ref(null)
const nombre = ref('')
const errorForm = ref('')
const guardando = ref(false)

function nueva() {
  enEdicion.value = null
  nombre.value = ''
  errorForm.value = ''
  formAbierto.value = true
}

function editar(fila) {
  enEdicion.value = fila
  nombre.value = fila[props.campo]
  errorForm.value = ''
  formAbierto.value = true
}

async function guardar() {
  errorForm.value = ''
  guardando.value = true
  const cuerpo = { [props.campo]: nombre.value.trim() }

  try {
    if (enEdicion.value) await http.put(`${props.ruta}/${enEdicion.value[props.idCampo]}`, cuerpo)
    else await http.post(props.ruta, cuerpo)

    catalogos.invalidar(props.catalogo)
    avisar(
      enEdicion.value
        ? `Se guardó el cambio en «${cuerpo[props.campo]}».`
        : `Se creó ${props.articulo} ${props.singular} «${cuerpo[props.campo]}».`,
    )
    formAbierto.value = false
    await cargar()
  } catch (e) {
    errorForm.value = (e.response?.status === 422 && e.response.data?.errors?.[props.campo]?.[0]) || mensajeError(e)
  } finally {
    guardando.value = false
  }
}

// ── Eliminar ──
const porEliminar = ref(null)
const eliminando = ref(false)

async function confirmarEliminar() {
  const fila = porEliminar.value
  eliminando.value = true
  errorAccion.value = ''
  try {
    await http.delete(`${props.ruta}/${fila[props.idCampo]}`)
    catalogos.invalidar(props.catalogo)
    avisar(`Se eliminó ${props.articulo} ${props.singular} «${fila[props.campo]}».`)
    await cargar()
  } catch (e) {
    errorAccion.value = mensajeError(e)
  } finally {
    eliminando.value = false
    porEliminar.value = null
  }
}
</script>

<template>
  <div>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">{{ titulo }}</h1>
        <p v-if="descripcion" class="mt-1.5 text-mist-600">{{ descripcion }}</p>
      </div>
      <button v-if="puedeCrear" type="button" class="btn-primario" @click="nueva">Nueva {{ singular }}</button>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
    <p v-if="errorAccion" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorAccion }}</p>
    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <template v-else>
      <div v-if="filas.length > 0" class="mt-6 max-w-sm">
        <label for="busqueda" class="mb-1.5 block text-sm font-semibold">Buscar</label>
        <input id="busqueda" v-model="busqueda" type="search" class="campo" autocomplete="off" />
      </div>

      <p v-if="cargando" class="mt-6 text-mist-600">Consultando…</p>

      <div v-else-if="filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
        <p class="font-semibold">Aún no hay {{ plural }}.</p>
        <p v-if="puedeCrear" class="mt-1 text-mist-600">Crea {{ articulo }} primera con «Nueva {{ singular }}».</p>
      </div>

      <div v-else-if="visibles.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
        <p class="font-semibold">Ninguna {{ singular }} coincide con la búsqueda.</p>
      </div>

      <div v-else class="mt-4 overflow-x-auto rounded-xl border border-mist-200 bg-white">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
            <tr>
              <th scope="col" class="px-4 py-3 font-semibold">Nombre</th>
              <th scope="col" class="px-4 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-mist-100">
            <tr v-for="fila in visibles" :key="fila[idCampo]">
              <td class="px-4 py-3 font-semibold">{{ fila[campo] }}</td>
              <td class="whitespace-nowrap px-4 py-3 text-right">
                <button v-if="puedeEditar" type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="editar(fila)">
                  Editar<span class="sr-only"> {{ fila[campo] }}</span>
                </button>
                <button v-if="puedeEliminar" type="button" class="ml-4 font-semibold text-crimson-700 hover:underline" @click="porEliminar = fila">
                  Eliminar<span class="sr-only"> {{ fila[campo] }}</span>
                </button>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <p v-if="!cargando && filas.length > 0" class="mt-3 text-sm text-mist-600">{{ visibles.length }} de {{ filas.length }} {{ plural }}.</p>
    </template>

    <ModalDialog :abierto="formAbierto" :titulo="enEdicion ? `Editar ${singular}` : `Nueva ${singular}`" ancho="max-w-md" @cerrar="formAbierto = false">
      <form id="form-catalogo" @submit.prevent="guardar">
        <FormField id="nombre-catalogo" etiqueta="Nombre" :error="errorForm">
          <input
            id="nombre-catalogo"
            v-model="nombre"
            type="text"
            class="campo"
            required
            maxlength="100"
            autocomplete="off"
            autofocus
            :aria-invalid="!!errorForm"
            :aria-describedby="errorForm ? 'nombre-catalogo-error' : undefined"
          />
        </FormField>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" @click="formAbierto = false">Cancelar</button>
        <button type="submit" form="form-catalogo" class="btn-primario" :disabled="guardando">
          {{ guardando ? 'Guardando…' : 'Guardar' }}
        </button>
      </template>
    </ModalDialog>

    <ModalDialog :abierto="!!porEliminar" :titulo="`Eliminar ${singular}`" ancho="max-w-md" @cerrar="porEliminar = null">
      <p>
        Vas a eliminar {{ articulo }} {{ singular }} <strong>{{ porEliminar?.[campo] }}</strong>. Esta acción no se puede deshacer.
      </p>
      <template #pie>
        <button type="button" class="btn-secundario" @click="porEliminar = null">Cancelar</button>
        <button
          type="button"
          class="inline-flex items-center justify-center rounded-lg bg-crimson-700 px-4 py-2.5 text-sm font-semibold text-white transition-opacity hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="eliminando"
          @click="confirmarEliminar"
        >
          {{ eliminando ? 'Eliminando…' : 'Eliminar' }}
        </button>
      </template>
    </ModalDialog>
  </div>
</template>