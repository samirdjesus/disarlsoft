<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import FormField from '@/components/ui/FormField.vue'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import { actualizarProveedor, crearProveedor } from './api'

const props = defineProps({
  abierto: { type: Boolean, default: false },
  proveedor: { type: Object, default: null }, // null = proveedor nuevo
})
const emit = defineEmits(['cerrar', 'guardado'])

const vacio = () => ({
  nombre_proveedor: '',
  nit: '',
  contacto_nombre: '',
  telefono: '',
  celular: '',
  correo: '',
  direccion: '',
  ciudad: '',
})

const form = reactive(vacio())
const errores = ref({})
const errorGeneral = ref('')
const guardando = ref(false)

const esNuevo = computed(() => !props.proveedor)

watch(
  () => props.abierto,
  (abierto) => {
    if (!abierto) return
    errores.value = {}
    errorGeneral.value = ''
    Object.assign(form, vacio())

    const p = props.proveedor
    if (!p) return
    for (const campo of Object.keys(form)) form[campo] = p[campo] ?? ''
  },
)

const error = (campo) => errores.value[campo]?.[0] ?? ''
const describe = (campo) => (error(campo) ? `${campo}-error` : undefined)
const opcional = (valor) => valor.trim() || null

async function guardar() {
  errores.value = {}
  errorGeneral.value = ''
  guardando.value = true

  const datos = {
    nombre_proveedor: form.nombre_proveedor.trim(),
    nit: opcional(form.nit),
    contacto_nombre: opcional(form.contacto_nombre),
    telefono: opcional(form.telefono),
    celular: opcional(form.celular),
    correo: opcional(form.correo),
    direccion: opcional(form.direccion),
    ciudad: opcional(form.ciudad),
  }

  try {
    const guardado = esNuevo.value
      ? await crearProveedor(datos)
      : await actualizarProveedor(props.proveedor.id_proveedor, datos)
    emit('guardado', guardado, esNuevo.value)
  } catch (e) {
    if (e.response?.status === 422 && e.response.data?.errors) {
      errores.value = e.response.data.errors
      errorGeneral.value = 'Revisa los campos marcados.'
    } else {
      errorGeneral.value = mensajeError(e)
    }
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <ModalDialog :abierto="abierto" :titulo="esNuevo ? 'Nuevo proveedor' : 'Editar proveedor'" @cerrar="emit('cerrar')">
    <p v-if="errorGeneral" role="alert" class="mb-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorGeneral }}</p>

    <form id="form-proveedor" class="space-y-4" @submit.prevent="guardar">
      <div class="grid gap-4 sm:grid-cols-[2fr_1fr]">
        <FormField id="nombre_proveedor" etiqueta="Nombre del proveedor" :error="error('nombre_proveedor')">
          <input id="nombre_proveedor" v-model="form.nombre_proveedor" type="text" class="campo" required maxlength="150" autocomplete="off" autofocus :aria-invalid="!!error('nombre_proveedor')" :aria-describedby="describe('nombre_proveedor')" />
        </FormField>
        <FormField id="nit" etiqueta="NIT" :error="error('nit')">
          <input id="nit" v-model="form.nit" type="text" class="campo" maxlength="30" autocomplete="off" :aria-describedby="describe('nit')" />
        </FormField>
      </div>

      <div class="grid gap-4 sm:grid-cols-3">
        <FormField id="contacto_nombre" etiqueta="Persona de contacto" :error="error('contacto_nombre')">
          <input id="contacto_nombre" v-model="form.contacto_nombre" type="text" class="campo" maxlength="100" autocomplete="off" :aria-describedby="describe('contacto_nombre')" />
        </FormField>
        <FormField id="telefono" etiqueta="Teléfono" :error="error('telefono')">
          <input id="telefono" v-model="form.telefono" type="tel" class="campo" maxlength="20" autocomplete="off" :aria-describedby="describe('telefono')" />
        </FormField>
        <FormField id="celular" etiqueta="Celular" :error="error('celular')">
          <input id="celular" v-model="form.celular" type="tel" class="campo" maxlength="20" autocomplete="off" :aria-describedby="describe('celular')" />
        </FormField>
      </div>

      <FormField id="correo" etiqueta="Correo electrónico" :error="error('correo')">
        <input id="correo" v-model="form.correo" type="email" class="campo" maxlength="120" autocomplete="off" :aria-invalid="!!error('correo')" :aria-describedby="describe('correo')" />
      </FormField>

      <div class="grid gap-4 sm:grid-cols-[2fr_1fr]">
        <FormField id="direccion" etiqueta="Dirección" :error="error('direccion')">
          <input id="direccion" v-model="form.direccion" type="text" class="campo" maxlength="200" autocomplete="off" :aria-describedby="describe('direccion')" />
        </FormField>
        <FormField id="ciudad" etiqueta="Ciudad" :error="error('ciudad')">
          <input id="ciudad" v-model="form.ciudad" type="text" class="campo" maxlength="80" autocomplete="off" :aria-describedby="describe('ciudad')" />
        </FormField>
      </div>
    </form>

    <template #pie>
      <button type="button" class="btn-secundario" @click="emit('cerrar')">Cancelar</button>
      <button type="submit" form="form-proveedor" class="btn-primario" :disabled="guardando">
        {{ guardando ? 'Guardando…' : esNuevo ? 'Guardar proveedor' : 'Guardar cambios' }}
      </button>
    </template>
  </ModalDialog>
</template>