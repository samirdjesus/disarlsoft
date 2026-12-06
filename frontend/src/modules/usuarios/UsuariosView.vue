<script setup>
import { computed, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import { useListado } from '@/composables/useListado'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import { fechaCorta, hoyISO } from '@/modules/ventas/fechas'
import { CLASES_TONO } from '@/modules/inventario/inventario'
import UsuarioFormModal from './UsuarioFormModal.vue'
import { activarUsuario, cambiarContrasena, desactivarUsuario, rolesAsignables } from './api'
import { accionesSobre, errorContrasena } from './usuarios'

// Usuarios del sistema. No se borran: se desactivan (y se cierran sus sesiones abiertas).

const auth = useAuthStore()
const { aviso, errorAccion, avisar } = useAvisos(6000)
const permisos = computed(() => ({ editar: auth.can('usuarios', 'editar'), eliminar: auth.can('usuarios', 'eliminar') }))
const puedeCrear = computed(() => auth.can('usuarios', 'crear'))
const acciones = (u) => accionesSobre(u, auth.usuario, permisos.value)

const listado = useListado('usuarios', { buscar: '', rol_user: '', estado: '1' })
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado
watch(() => filtros.rol_user, () => listado.aplicarFiltros())

const roles = ref([])
rolesAsignables().then((r) => (roles.value = r)).catch(() => {})

const ultimoAcceso = (valor) => {
  if (!valor) return 'Nunca ha entrado'
  const d = new Date(valor)
  return Number.isNaN(d.getTime()) ? '' : `Último acceso: ${fechaCorta(hoyISO(d))}`
}

// ── Crear / editar ──
const formAbierto = ref(false)
const enEdicion = ref(null)
const abrirForm = (u = null) => {
  enEdicion.value = u
  formAbierto.value = true
}
function alGuardar(u, esNuevo) {
  formAbierto.value = false
  avisar(esNuevo ? `Se creó el usuario «${u.nom_usuario}».` : `Se guardaron los cambios de «${u.nom_usuario}».`)
  listado.cargar()
}

// ── Contraseña ──
const conClave = ref(null)
const clave = ref('')
const clave2 = ref('')
const errorClave = ref('')
const enviando = ref(false)

function abrirClave(u) {
  conClave.value = u
  clave.value = ''
  clave2.value = ''
  errorClave.value = ''
}

async function guardarClave() {
  errorClave.value = errorContrasena(clave.value, clave2.value)
  if (errorClave.value) return
  enviando.value = true
  try {
    const r = await cambiarContrasena(conClave.value.id_usuario, clave.value, clave2.value)
    conClave.value = null
    avisar(r.message)
  } catch (e) {
    errorClave.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}

// ── Activar / desactivar ──
const porDesactivar = ref(null)
async function cambiarEstado(u, activo) {
  errorAccion.value = ''
  enviando.value = true
  try {
    await (activo ? activarUsuario(u.id_usuario) : desactivarUsuario(u.id_usuario))
    porDesactivar.value = null
    avisar(activo ? `«${u.nom_usuario}» puede volver a entrar.` : `«${u.nom_usuario}» quedó desactivado y se cerraron sus sesiones.`)
    listado.cargar()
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
        <h1 class="text-3xl font-bold tracking-tight">Usuarios</h1>
        <p class="mt-1.5 max-w-2xl text-mist-600">Quién entra al sistema, con qué rol y en qué almacenes. Los usuarios no se borran: se desactivan.</p>
      </div>
      <button v-if="puedeCrear" type="button" class="btn-primario" @click="abrirForm()">Nuevo usuario</button>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
    <p v-if="errorAccion" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorAccion }}</p>

    <form class="mt-6 grid gap-3 sm:grid-cols-3" role="search" @submit.prevent="listado.aplicarFiltros">
      <div>
        <label for="f-buscar" class="mb-1.5 block text-sm font-semibold">Buscar</label>
        <input id="f-buscar" v-model="filtros.buscar" type="search" class="campo" placeholder="Nombre, usuario o identificación" autocomplete="off" @input="listado.buscarConRetraso" />
      </div>
      <div>
        <label for="f-rol" class="mb-1.5 block text-sm font-semibold">Rol</label>
        <select id="f-rol" v-model="filtros.rol_user" class="campo">
          <option value="">Todos</option>
          <option v-for="r in roles" :key="r.id_rol" :value="r.id_rol">{{ r.nombre }}</option>
        </select>
      </div>
      <div>
        <label for="f-estado" class="mb-1.5 block text-sm font-semibold">Estado</label>
        <select id="f-estado" v-model="filtros.estado" class="campo" @change="listado.aplicarFiltros">
          <option value="1">Activos</option>
          <option value="0">Desactivados</option>
          <option value="">Todos</option>
        </select>
      </div>
    </form>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>
    <div v-else-if="!cargando && !filas.length" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <p class="font-semibold">No hay usuarios con estos filtros.</p>
    </div>

    <div v-else class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
          <tr>
            <th scope="col" class="px-4 py-3 font-semibold">Usuario</th>
            <th scope="col" class="px-4 py-3 font-semibold">Rol</th>
            <th scope="col" class="px-4 py-3 font-semibold">Almacenes</th>
            <th scope="col" class="px-4 py-3 font-semibold">Estado</th>
            <th scope="col" class="px-4 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-mist-100">
          <tr v-for="u in filas" :key="u.id_usuario">
            <td class="px-4 py-3">
              <p class="font-semibold">{{ u.nombre }}<span v-if="u.id_usuario === auth.usuario?.id_usuario" class="font-normal text-mist-600"> (tú)</span></p>
              <p class="text-xs text-mist-600">{{ u.nom_usuario }} · {{ ultimoAcceso(u.ultimo_acceso) }}</p>
            </td>
            <td class="px-4 py-3">{{ u.rol?.nombre }}</td>
            <td class="px-4 py-3">
              <span v-if="u.rol?.codigo === 'admin'" class="text-mist-600">Todos</span>
              <template v-else>{{ u.almacenes.map((a) => a.nombre).join(', ') || '—' }}</template>
            </td>
            <td class="px-4 py-3">
              <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[u.estado ? 'jade' : 'mist']">{{ u.estado ? 'Activo' : 'Desactivado' }}</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              <div class="flex justify-end gap-3">
                <button v-if="acciones(u).editar" type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="abrirForm(u)">Editar<span class="sr-only"> a {{ u.nombre }}</span></button>
                <button v-if="acciones(u).contrasena" type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="abrirClave(u)">Contraseña<span class="sr-only"> de {{ u.nombre }}</span></button>
                <button v-if="acciones(u).desactivar" type="button" class="font-semibold text-crimson-700 hover:opacity-80" @click="porDesactivar = u">Desactivar<span class="sr-only"> a {{ u.nombre }}</span></button>
                <button v-if="acciones(u).activar" type="button" class="font-semibold text-jade-700 hover:opacity-80" :disabled="enviando" @click="cambiarEstado(u, true)">Activar<span class="sr-only"> a {{ u.nombre }}</span></button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="usuarios" @cambiar="listado.irA" />
    </div>

    <UsuarioFormModal :abierto="formAbierto" :usuario="enEdicion" @cerrar="formAbierto = false" @guardado="alGuardar" />

    <ModalDialog :abierto="!!conClave" :titulo="`Contraseña de ${conClave?.nombre ?? ''}`" ancho="max-w-md" @cerrar="!enviando && (conClave = null)">
      <form id="form-clave" class="space-y-4" @submit.prevent="guardarClave">
        <p class="text-sm text-mist-600">Al cambiarla se cierran las sesiones abiertas de {{ conClave?.nom_usuario }}: tendrá que entrar con la nueva.</p>
        <p v-if="errorClave" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorClave }}</p>
        <FormField id="clave-nueva" etiqueta="Nueva contraseña" ayuda="Al menos 8 caracteres, con letras y números.">
          <input id="clave-nueva" v-model="clave" type="password" class="campo" autocomplete="new-password" />
        </FormField>
        <FormField id="clave-repetir" etiqueta="Repítela">
          <input id="clave-repetir" v-model="clave2" type="password" class="campo" autocomplete="new-password" />
        </FormField>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="conClave = null">Cancelar</button>
        <button type="submit" form="form-clave" class="btn-primario" :disabled="enviando">{{ enviando ? 'Guardando…' : 'Cambiar contraseña' }}</button>
      </template>
    </ModalDialog>

    <ModalDialog :abierto="!!porDesactivar" titulo="Desactivar usuario" ancho="max-w-md" @cerrar="!enviando && (porDesactivar = null)">
      <p class="text-sm">
        <span class="font-semibold">{{ porDesactivar?.nombre }}</span> ya no podrá entrar y se cerrarán sus sesiones abiertas.
        Lo que registró se conserva. Se puede volver a activar.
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
