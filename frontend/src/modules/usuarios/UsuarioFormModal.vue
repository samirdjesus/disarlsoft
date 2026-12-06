<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import { almacenesAsignables, crearUsuario, editarUsuario, rolesAsignables } from './api'
import { accionesSobre, errorContrasena, normalizarUsuario, usuarioValido } from './usuarios'

// Crear o editar un usuario. Al editar no se cambia el nombre de usuario (es su identidad en los
// registros) ni la contraseña (va aparte). El rol y los almacenes no se pueden cambiar a uno mismo.

const props = defineProps({
  abierto: { type: Boolean, default: false },
  usuario: { type: Object, default: null },
})
const emit = defineEmits(['cerrar', 'guardado'])

const auth = useAuthStore()
const editando = computed(() => !!props.usuario)
const puedeRolYAlmacenes = computed(() => !editando.value || accionesSobre(props.usuario, auth.usuario, { editar: true }).cambiarRolYAlmacenes)

const form = reactive({})
const roles = ref([])
const almacenes = ref([])
const errores = ref({})
const error = ref('')
const enviando = ref(false)

watch(() => props.abierto, async (abierto) => {
  if (!abierto) return
  const u = props.usuario
  Object.assign(form, {
    nom_usuario: u?.nom_usuario ?? '',
    contrasena: '',
    confirmacion: '',
    nombre: u?.nombre ?? '',
    identificacion: u?.identificacion ?? '',
    correo: u?.correo ?? '',
    telefono: u?.telefono ?? '',
    celular: u?.celular ?? '',
    ciudad: u?.ciudad ?? '',
    direccion: u?.direccion ?? '',
    rol_user: u?.rol_user ?? '',
    id_almacenes: u?.almacenes?.map((a) => a.id_almacen) ?? (auth.almacenes.length === 1 ? [auth.almacenes[0].id_almacen] : []),
  })
  errores.value = {}
  error.value = ''
  try {
    ;[roles.value, almacenes.value] = await Promise.all([rolesAsignables(), almacenesAsignables()])
    // Almacenes del usuario que quien edita no maneja: se muestran, pero no se pueden quitar ni poner
    for (const a of u?.almacenes ?? []) {
      if (!almacenes.value.some((x) => x.id_almacen === a.id_almacen)) almacenes.value.push({ ...a, ajeno: true })
    }
  } catch (e) {
    error.value = mensajeError(e)
  }
}, { immediate: true })

function validar() {
  const e = {}
  if (!editando.value) {
    if (!usuarioValido(form.nom_usuario)) e.nom_usuario = 'De 3 a 60 caracteres: letras minúsculas, números, punto, guion o guion bajo.'
    const errorClave = errorContrasena(form.contrasena, form.confirmacion)
    if (errorClave) e.contrasena = errorClave
  }
  if (form.nombre.trim().length < 3) e.nombre = 'Escribe el nombre completo.'
  if (form.correo && !/^\S+@\S+\.\S+$/.test(form.correo)) e.correo = 'El correo no parece válido.'
  if (puedeRolYAlmacenes.value) {
    if (!form.rol_user) e.rol_user = 'Elige el rol.'
    if (!form.id_almacenes.length) e.id_almacenes = 'Asigna al menos un almacén.'
  }
  errores.value = e
  return !Object.keys(e).length
}

async function guardar() {
  error.value = ''
  if (!validar()) return
  enviando.value = true
  const vacio = (v) => (String(v ?? '').trim() === '' ? null : String(v).trim())
  const datos = {
    nombre: form.nombre.trim(),
    identificacion: vacio(form.identificacion),
    correo: vacio(form.correo),
    telefono: vacio(form.telefono),
    celular: vacio(form.celular),
    ciudad: vacio(form.ciudad),
    direccion: vacio(form.direccion),
  }
  if (puedeRolYAlmacenes.value) Object.assign(datos, { rol_user: form.rol_user, id_almacenes: form.id_almacenes })
  try {
    const guardado = editando.value
      ? await editarUsuario(props.usuario.id_usuario, datos)
      : await crearUsuario({ ...datos, nom_usuario: normalizarUsuario(form.nom_usuario), contrasena: form.contrasena })
    emit('guardado', guardado, !editando.value)
  } catch (e) {
    errores.value = Object.fromEntries(Object.entries(e.response?.data?.errors ?? {}).map(([k, v]) => [k.replace(/\.\d+$/, ''), v[0]]))
    error.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <ModalDialog :abierto="abierto" :titulo="editando ? `Editar a ${usuario?.nombre}` : 'Nuevo usuario'" @cerrar="!enviando && emit('cerrar')">
    <form id="form-usuario" class="space-y-4" novalidate @submit.prevent="guardar">
      <p v-if="error" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

      <div class="grid gap-4 sm:grid-cols-2">
        <FormField id="u-usuario" etiqueta="Usuario (para entrar)" :error="errores.nom_usuario" :ayuda="editando ? 'No se puede cambiar.' : 'Minúsculas, sin espacios.'">
          <input id="u-usuario" v-model="form.nom_usuario" type="text" maxlength="60" class="campo" autocomplete="off" :disabled="editando" :aria-invalid="!!errores.nom_usuario" />
        </FormField>
        <FormField id="u-nombre" etiqueta="Nombre completo" :error="errores.nombre">
          <input id="u-nombre" v-model="form.nombre" type="text" maxlength="120" class="campo" :aria-invalid="!!errores.nombre" />
        </FormField>
      </div>

      <div v-if="!editando" class="grid gap-4 sm:grid-cols-2">
        <FormField id="u-clave" etiqueta="Contraseña" :error="errores.contrasena" ayuda="Al menos 8 caracteres, con letras y números.">
          <input id="u-clave" v-model="form.contrasena" type="password" class="campo" autocomplete="new-password" :aria-invalid="!!errores.contrasena" />
        </FormField>
        <FormField id="u-clave2" etiqueta="Repite la contraseña">
          <input id="u-clave2" v-model="form.confirmacion" type="password" class="campo" autocomplete="new-password" />
        </FormField>
      </div>

      <template v-if="puedeRolYAlmacenes">
        <FormField id="u-rol" etiqueta="Rol" :error="errores.rol_user" ayuda="El rol define qué puede hacer; se configura en Roles y permisos.">
          <select id="u-rol" v-model="form.rol_user" class="campo" :aria-invalid="!!errores.rol_user">
            <option value="" disabled>Elige el rol</option>
            <option v-for="r in roles" :key="r.id_rol" :value="r.id_rol">{{ r.nombre }}</option>
          </select>
        </FormField>
        <fieldset>
          <legend class="mb-1.5 text-sm font-semibold">Almacenes donde trabaja</legend>
          <div class="grid gap-2 sm:grid-cols-2">
            <label v-for="a in almacenes" :key="a.id_almacen" class="flex items-center gap-2 rounded-lg border border-mist-200 px-3 py-2 text-sm" :class="{ 'opacity-60': a.ajeno }">
              <input v-model="form.id_almacenes" type="checkbox" :value="a.id_almacen" class="size-4 accent-plum-600" :disabled="a.ajeno" />
              {{ a.nombre }}<span v-if="a.ajeno" class="text-xs text-mist-600">(no lo manejas)</span>
            </label>
          </div>
          <p v-if="errores.id_almacenes" class="mt-1 text-sm text-crimson-700">{{ errores.id_almacenes }}</p>
          <p class="mt-1 text-xs text-mist-600">El administrador trabaja en todos los almacenes, sin importar lo que se marque.</p>
        </fieldset>
      </template>
      <p v-else class="rounded-lg bg-mist-50 px-3 py-2 text-sm text-mist-600">
        Tu propio rol y tus almacenes los cambia otro administrador.
      </p>

      <details class="rounded-lg border border-mist-200 px-3 py-2" :open="!!(form.identificacion || form.correo || form.celular)">
        <summary class="cursor-pointer text-sm font-semibold">Datos de contacto (opcional)</summary>
        <div class="mt-3 grid gap-4 sm:grid-cols-2">
          <FormField id="u-ident" etiqueta="Identificación" :error="errores.identificacion">
            <input id="u-ident" v-model="form.identificacion" type="text" maxlength="20" class="campo" />
          </FormField>
          <FormField id="u-correo" etiqueta="Correo" :error="errores.correo">
            <input id="u-correo" v-model="form.correo" type="email" maxlength="120" class="campo" />
          </FormField>
          <FormField id="u-cel" etiqueta="Celular">
            <input id="u-cel" v-model="form.celular" type="tel" maxlength="20" class="campo" />
          </FormField>
          <FormField id="u-tel" etiqueta="Teléfono">
            <input id="u-tel" v-model="form.telefono" type="tel" maxlength="20" class="campo" />
          </FormField>
          <FormField id="u-ciudad" etiqueta="Ciudad">
            <input id="u-ciudad" v-model="form.ciudad" type="text" maxlength="80" class="campo" />
          </FormField>
          <FormField id="u-dir" etiqueta="Dirección">
            <input id="u-dir" v-model="form.direccion" type="text" maxlength="200" class="campo" />
          </FormField>
        </div>
      </details>
    </form>
    <template #pie>
      <button type="button" class="btn-secundario" :disabled="enviando" @click="emit('cerrar')">Cancelar</button>
      <button type="submit" form="form-usuario" class="btn-primario" :disabled="enviando">{{ enviando ? 'Guardando…' : editando ? 'Guardar cambios' : 'Crear usuario' }}</button>
    </template>
  </ModalDialog>
</template>
