<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import { formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import { CLASES_TONO } from '@/modules/inventario/inventario'
import { crearAlmacen, editarAlmacen, listarAlmacenes } from './api'

// Almacenes. No se borran: se desactivan, y solo si no dejan nada a medias (el servidor dice qué falta).
// En un almacén desactivado no se registran operaciones.

const auth = useAuthStore()
const { aviso, errorAccion, avisar } = useAvisos(8000)
const puedeCrear = computed(() => auth.can('almacenes', 'crear'))
const puedeEditar = computed(() => auth.can('almacenes', 'editar'))

const almacenes = ref([])
const cargando = ref(false)
const error = ref('')

async function cargar() {
  cargando.value = true
  try {
    almacenes.value = await listarAlmacenes()
    error.value = ''
  } catch (e) {
    error.value = mensajeError(e)
  } finally {
    cargando.value = false
  }
}
onMounted(cargar)

// ── Crear / editar ──
const formAbierto = ref(false)
const form = reactive({ id_almacen: null, nombre: '', descripcion: '' })
const errorForm = ref('')
const enviando = ref(false)

function abrirForm(a = null) {
  Object.assign(form, { id_almacen: a?.id_almacen ?? null, nombre: a?.nombre ?? '', descripcion: a?.descripcion ?? '' })
  errorForm.value = ''
  formAbierto.value = true
}

async function guardar() {
  if (form.nombre.trim().length < 3) {
    errorForm.value = 'El nombre debe tener al menos 3 caracteres.'
    return
  }
  enviando.value = true
  errorForm.value = ''
  try {
    const datos = { nombre: form.nombre.trim(), descripcion: form.descripcion.trim() || null }
    const a = form.id_almacen ? await editarAlmacen(form.id_almacen, datos) : await crearAlmacen(datos)
    formAbierto.value = false
    avisar(form.id_almacen
      ? `Se guardaron los cambios de «${a.nombre}».`
      : `Se creó «${a.nombre}». Asígnalo a los usuarios que trabajarán allí (el administrador ya lo ve).`)
    cargar()
  } catch (e) {
    errorForm.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}

// ── Activar / desactivar ──
const porDesactivar = ref(null)
async function cambiarEstado(a, activo) {
  enviando.value = true
  errorAccion.value = ''
  try {
    await editarAlmacen(a.id_almacen, { activo })
    porDesactivar.value = null
    avisar(activo ? `«${a.nombre}» vuelve a admitir operaciones.` : `«${a.nombre}» quedó desactivado.`)
    cargar()
  } catch (e) {
    errorAccion.value = mensajeError(e)
    porDesactivar.value = null
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">Almacenes</h1>
        <p class="mt-1.5 max-w-2xl text-mist-600">Las sedes y bodegas donde hay inventario. Para desactivar una, no puede quedar nada pendiente en ella.</p>
      </div>
      <button v-if="puedeCrear" type="button" class="btn-primario" @click="abrirForm()">Nuevo almacén</button>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
    <p v-if="errorAccion" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorAccion }}</p>
    <p v-if="error" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <ul class="mt-6 grid gap-3 md:grid-cols-2" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <li v-for="a in almacenes" :key="a.id_almacen" class="rounded-xl border bg-white p-4" :class="a.activo ? 'border-mist-200' : 'border-dashed border-mist-200'">
        <div class="flex flex-wrap items-start justify-between gap-2">
          <div>
            <p class="text-lg font-bold" :class="{ 'text-mist-600': !a.activo }">{{ a.nombre }}</p>
            <p v-if="a.descripcion" class="text-sm text-mist-600">{{ a.descripcion }}</p>
          </div>
          <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[a.activo ? 'jade' : 'mist']">{{ a.activo ? 'Activo' : 'Desactivado' }}</span>
        </div>
        <dl class="mt-3 grid grid-cols-3 gap-2 text-sm">
          <div class="rounded-lg bg-mist-50 px-3 py-2">
            <dt class="text-mist-600">Usuarios</dt>
            <dd class="font-bold">{{ a.usuarios_activos }}</dd>
          </div>
          <div class="rounded-lg bg-mist-50 px-3 py-2">
            <dt class="text-mist-600">Productos con existencias</dt>
            <dd class="font-bold">{{ formatoNumero(a.productos_con_existencias) }}</dd>
          </div>
          <div class="rounded-lg bg-mist-50 px-3 py-2">
            <dt class="text-mist-600">Unidades</dt>
            <dd class="font-bold">{{ formatoNumero(a.unidades) }}</dd>
          </div>
        </dl>
        <div v-if="puedeEditar" class="mt-3 flex justify-end gap-3 text-sm">
          <button type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="abrirForm(a)">Editar<span class="sr-only"> {{ a.nombre }}</span></button>
          <button v-if="a.activo" type="button" class="font-semibold text-crimson-700 hover:opacity-80" @click="porDesactivar = a">Desactivar<span class="sr-only"> {{ a.nombre }}</span></button>
          <button v-else type="button" class="font-semibold text-jade-700 hover:opacity-80" :disabled="enviando" @click="cambiarEstado(a, true)">Activar<span class="sr-only"> {{ a.nombre }}</span></button>
        </div>
      </li>
    </ul>

    <ModalDialog :abierto="formAbierto" :titulo="form.id_almacen ? 'Editar almacén' : 'Nuevo almacén'" ancho="max-w-md" @cerrar="!enviando && (formAbierto = false)">
      <form id="form-almacen" class="space-y-4" @submit.prevent="guardar">
        <p v-if="errorForm" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorForm }}</p>
        <FormField id="alm-nombre" etiqueta="Nombre" ayuda="Las tres primeras letras van en el número de las órdenes de compra.">
          <input id="alm-nombre" v-model="form.nombre" type="text" maxlength="100" class="campo" aria-describedby="alm-nombre-ayuda" />
        </FormField>
        <FormField id="alm-desc" etiqueta="Descripción (opcional)">
          <input id="alm-desc" v-model="form.descripcion" type="text" maxlength="200" class="campo" />
        </FormField>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="formAbierto = false">Cancelar</button>
        <button type="submit" form="form-almacen" class="btn-primario" :disabled="enviando">{{ enviando ? 'Guardando…' : 'Guardar' }}</button>
      </template>
    </ModalDialog>

    <ModalDialog :abierto="!!porDesactivar" titulo="Desactivar almacén" ancho="max-w-md" @cerrar="!enviando && (porDesactivar = null)">
      <p class="text-sm">
        En <span class="font-semibold">{{ porDesactivar?.nombre }}</span> ya no se podrán registrar ventas, compras, traslados ni ajustes.
        Su historial se conserva. Si queda algo pendiente, el sistema te dirá qué.
      </p>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="porDesactivar = null">Cancelar</button>
        <button
          type="button"
          class="inline-flex items-center justify-center rounded-lg bg-crimson-700 px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="enviando"
          @click="cambiarEstado(porDesactivar, false)"
        >{{ enviando ? 'Desactivando…' : 'Sí, desactivar' }}</button>
      </template>
    </ModalDialog>
  </div>
</template>
