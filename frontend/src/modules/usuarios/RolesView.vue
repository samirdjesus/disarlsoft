<script setup>
import { computed, onMounted, reactive, ref } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import { catalogoPermisos, consultarRol, crearRol, editarRol, eliminarRol, guardarPermisosRol, listarRoles } from './api'
import { alternarModulo, alternarPermiso, columnasAcciones, estadoModulo } from './usuarios'

// Roles y permisos: cada rol tiene una matriz módulo × acción. Solo un administrador la cambia
// (el servidor también lo exige). El rol administrador tiene acceso total y no se configura.

const auth = useAuthStore()
const { aviso, errorAccion, avisar } = useAvisos(6000)
const esAdmin = computed(() => !!auth.usuario?.es_admin)
const puedeCrear = computed(() => auth.can('usuarios', 'crear'))
const puedeEditar = computed(() => auth.can('usuarios', 'editar'))
const puedeEliminar = computed(() => auth.can('usuarios', 'eliminar'))

const roles = ref([])
const catalogo = ref({})
const error = ref('')

async function cargarRoles() {
  try {
    roles.value = await listarRoles()
  } catch (e) {
    error.value = mensajeError(e)
  }
}
onMounted(async () => {
  try {
    ;[roles.value, catalogo.value] = await Promise.all([listarRoles(), catalogoPermisos()])
  } catch (e) {
    error.value = mensajeError(e)
  }
})

const columnas = computed(() => columnasAcciones(catalogo.value))
const TEXTO_ACCION = { ver: 'Ver', crear: 'Crear', editar: 'Editar', eliminar: 'Eliminar / anular', aprobar: 'Aprobar', exportar: 'Exportar' }

// ── Permisos del rol elegido ──
const elegido = ref(null)
const seleccion = ref(new Set())
const original = ref(new Set())
const guardando = ref(false)
const esRolAdmin = computed(() => elegido.value?.codigo === 'admin')
const editable = computed(() => esAdmin.value && !esRolAdmin.value)
const hayCambios = computed(() => seleccion.value.size !== original.value.size || [...seleccion.value].some((id) => !original.value.has(id)))

async function elegir(rol) {
  errorAccion.value = ''
  try {
    const r = await consultarRol(rol.id_rol)
    elegido.value = r
    seleccion.value = new Set(r.id_permisos)
    original.value = new Set(r.id_permisos)
  } catch (e) {
    errorAccion.value = mensajeError(e)
  }
}

const idPermiso = (modulo, accion) => modulo.permisos.find((p) => p.accion === accion)?.id_permiso
const marcado = (modulo, accion) => esRolAdmin.value || seleccion.value.has(idPermiso(modulo, accion))

async function guardarPermisos() {
  guardando.value = true
  errorAccion.value = ''
  try {
    const r = await guardarPermisosRol(elegido.value.id_rol, [...seleccion.value])
    seleccion.value = new Set(r.id_permisos)
    original.value = new Set(r.id_permisos)
    avisar(`Permisos de «${elegido.value.nombre}» guardados. Cada usuario los verá al recargar o volver a entrar.`)
    cargarRoles()
  } catch (e) {
    errorAccion.value = mensajeError(e)
  } finally {
    guardando.value = false
  }
}

// ── Crear / renombrar / eliminar ──
const formRol = ref(false)
const rolForm = reactive({ id_rol: null, nombre: '', descripcion: '' })
const errorForm = ref('')
const enviando = ref(false)

function abrirFormRol(r = null) {
  Object.assign(rolForm, { id_rol: r?.id_rol ?? null, nombre: r?.nombre ?? '', descripcion: r?.descripcion ?? '' })
  errorForm.value = ''
  formRol.value = true
}

async function guardarRol() {
  if (rolForm.nombre.trim().length < 3) {
    errorForm.value = 'El nombre debe tener al menos 3 caracteres.'
    return
  }
  enviando.value = true
  errorForm.value = ''
  try {
    const datos = { nombre: rolForm.nombre.trim(), descripcion: rolForm.descripcion.trim() || null }
    const r = rolForm.id_rol ? await editarRol(rolForm.id_rol, datos) : await crearRol(datos)
    formRol.value = false
    avisar(rolForm.id_rol ? 'Rol actualizado.' : `Rol «${r.nombre}» creado. Ahora asígnale permisos.`)
    await cargarRoles()
    if (!rolForm.id_rol) elegir(r)
    else if (elegido.value?.id_rol === r.id_rol) Object.assign(elegido.value, { nombre: r.nombre, descripcion: r.descripcion })
  } catch (e) {
    errorForm.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}

const porEliminar = ref(null)
async function confirmarEliminar() {
  enviando.value = true
  errorAccion.value = ''
  try {
    await eliminarRol(porEliminar.value.id_rol)
    avisar(`Rol «${porEliminar.value.nombre}» eliminado.`)
    if (elegido.value?.id_rol === porEliminar.value.id_rol) elegido.value = null
    porEliminar.value = null
    cargarRoles()
  } catch (e) {
    errorAccion.value = mensajeError(e)
    porEliminar.value = null
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">Roles y permisos</h1>
        <p class="mt-1.5 max-w-2xl text-mist-600">
          Cada rol define qué puede ver y hacer quien lo tiene, módulo por módulo.
          <template v-if="!esAdmin"> Solo un administrador puede cambiar los permisos.</template>
        </p>
      </div>
      <button v-if="puedeCrear" type="button" class="btn-primario" @click="abrirFormRol()">Nuevo rol</button>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
    <p v-if="errorAccion" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorAccion }}</p>
    <p v-if="error" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-[18rem_1fr]">
      <!-- Lista de roles -->
      <nav aria-label="Roles">
        <ul class="space-y-2">
          <li v-for="r in roles" :key="r.id_rol">
            <button
              type="button"
              class="w-full rounded-xl border px-4 py-3 text-left"
              :class="elegido?.id_rol === r.id_rol ? 'border-plum-600 bg-plum-100/50' : 'border-mist-200 bg-white hover:border-plum-600/50'"
              :aria-current="elegido?.id_rol === r.id_rol ? 'true' : undefined"
              @click="elegir(r)"
            >
              <span class="block font-semibold">{{ r.nombre }}</span>
              <span class="block text-xs text-mist-600">
                {{ r.codigo === 'admin' ? 'Acceso total' : `${r.permisos_count} permiso(s)` }} · {{ r.usuarios_count }} usuario(s)
              </span>
            </button>
          </li>
        </ul>
      </nav>

      <!-- Matriz -->
      <section v-if="!elegido" class="rounded-xl border border-mist-200 bg-white px-6 py-10">
        <p class="font-semibold">Elige un rol para ver o cambiar sus permisos.</p>
      </section>

      <section v-else aria-labelledby="titulo-rol">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <h2 id="titulo-rol" class="text-xl font-bold">{{ elegido.nombre }}</h2>
            <p v-if="elegido.descripcion" class="text-sm text-mist-600">{{ elegido.descripcion }}</p>
          </div>
          <div v-if="!esRolAdmin" class="flex flex-wrap gap-2">
            <button v-if="puedeEditar" type="button" class="btn-secundario" @click="abrirFormRol(elegido)">Renombrar</button>
            <button v-if="puedeEliminar" type="button" class="btn-secundario" @click="porEliminar = elegido">Eliminar</button>
          </div>
        </div>

        <p v-if="esRolAdmin" class="mt-4 rounded-lg bg-plum-100 px-4 py-3 text-sm">El administrador tiene acceso total a todos los módulos y almacenes; no se configura.</p>
        <p v-else-if="editable" class="mt-4 text-sm text-mist-600">Marcar cualquier acción marca también «Ver» (sin ella, la pantalla no aparece en el menú).</p>

        <div v-for="(modulos, grupo) in catalogo" :key="grupo" class="mt-4 overflow-x-auto rounded-xl border border-mist-200 bg-white">
          <table class="w-full text-left text-sm">
            <caption class="border-b border-mist-200 bg-mist-100 px-4 py-2 text-left font-bold">{{ grupo }}</caption>
            <thead class="text-mist-600">
              <tr>
                <th scope="col" class="px-4 py-2 font-semibold">Módulo</th>
                <th v-for="a in columnas" :key="a" scope="col" class="px-3 py-2 text-center font-semibold">{{ TEXTO_ACCION[a] ?? a }}</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-mist-100">
              <tr v-for="m in modulos" :key="m.id_modulo">
                <th scope="row" class="px-4 py-2 font-normal">
                  <button v-if="editable" type="button" class="text-left font-semibold hover:text-plum-700" :aria-label="`Marcar o quitar todo en ${m.nombre}`" @click="seleccion = alternarModulo(seleccion, m)">
                    {{ m.nombre }}
                    <span class="text-xs font-normal text-mist-600">({{ { ninguno: 'nada', algunos: 'parcial', todos: 'todo' }[estadoModulo(seleccion, m)] }})</span>
                  </button>
                  <span v-else class="font-semibold">{{ m.nombre }}</span>
                </th>
                <td v-for="a in columnas" :key="a" class="px-3 py-2 text-center">
                  <input
                    v-if="idPermiso(m, a) !== undefined"
                    type="checkbox"
                    class="size-4 accent-plum-600"
                    :checked="marcado(m, a)"
                    :disabled="!editable"
                    :aria-label="`${m.nombre}: ${TEXTO_ACCION[a] ?? a}`"
                    @change="seleccion = alternarPermiso(seleccion, m, a)"
                  />
                </td>
              </tr>
            </tbody>
          </table>
        </div>

        <div v-if="editable" class="sticky bottom-0 mt-4 flex flex-wrap items-center justify-end gap-3 rounded-xl border border-mist-200 bg-white px-5 py-4 shadow-sm">
          <p v-if="hayCambios" class="mr-auto text-sm font-semibold text-honey-700">Hay cambios sin guardar.</p>
          <button type="button" class="btn-secundario" :disabled="!hayCambios || guardando" @click="seleccion = new Set(original)">Deshacer</button>
          <button type="button" class="btn-primario" :disabled="!hayCambios || guardando" @click="guardarPermisos">{{ guardando ? 'Guardando…' : 'Guardar permisos' }}</button>
        </div>
      </section>
    </div>

    <ModalDialog :abierto="formRol" :titulo="rolForm.id_rol ? 'Renombrar rol' : 'Nuevo rol'" ancho="max-w-md" @cerrar="!enviando && (formRol = false)">
      <form id="form-rol" class="space-y-4" @submit.prevent="guardarRol">
        <p v-if="errorForm" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorForm }}</p>
        <FormField id="rol-nombre" etiqueta="Nombre">
          <input id="rol-nombre" v-model="rolForm.nombre" type="text" maxlength="60" class="campo" />
        </FormField>
        <FormField id="rol-desc" etiqueta="Descripción (opcional)">
          <input id="rol-desc" v-model="rolForm.descripcion" type="text" maxlength="200" class="campo" />
        </FormField>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="formRol = false">Cancelar</button>
        <button type="submit" form="form-rol" class="btn-primario" :disabled="enviando">{{ enviando ? 'Guardando…' : 'Guardar' }}</button>
      </template>
    </ModalDialog>

    <ModalDialog :abierto="!!porEliminar" titulo="Eliminar rol" ancho="max-w-md" @cerrar="!enviando && (porEliminar = null)">
      <p class="text-sm">Se elimina el rol «{{ porEliminar?.nombre }}». Solo es posible si ningún usuario lo tiene asignado.</p>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="porEliminar = null">Cancelar</button>
        <button
          type="button"
          class="inline-flex items-center justify-center rounded-lg bg-crimson-700 px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="enviando"
          @click="confirmarEliminar"
        >{{ enviando ? 'Eliminando…' : 'Sí, eliminar' }}</button>
      </template>
    </ModalDialog>
  </div>
</template>
