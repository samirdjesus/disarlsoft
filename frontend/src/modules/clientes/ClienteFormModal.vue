<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import FormField from '@/components/ui/FormField.vue'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import { actualizarCliente, crearCliente } from '../../modules/proveedores/api'

const props = defineProps({
  abierto: { type: Boolean, default: false },
  cliente: { type: Object, default: null }, // null = cliente nuevo
})
const emit = defineEmits(['cerrar', 'guardado'])

const vacio = () => ({
  nombre_cliente: '',
  identificacion: '',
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

const esNuevo = computed(() => !props.cliente)

watch(
  () => props.abierto,
  (abierto) => {
    if (!abierto) return
    errores.value = {}
    errorGeneral.value = ''
    Object.assign(form, vacio())

    const c = props.cliente
    if (!c) return
    for (const campo of Object.keys(form)) form[campo] = c[campo] ?? ''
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
    nombre_cliente: form.nombre_cliente.trim(),
    identificacion: opcional(form.identificacion),
    telefono: opcional(form.telefono),
    celular: opcional(form.celular),
    correo: opcional(form.correo),
    direccion: opcional(form.direccion),
    ciudad: opcional(form.ciudad),
  }

  try {
    const guardado = esNuevo.value
      ? await crearCliente(datos)
      : await actualizarCliente(props.cliente.id_cliente, datos)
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
  <ModalDialog :abierto="abierto" :titulo="esNuevo ? 'Nuevo cliente' : 'Editar cliente'" @cerrar="emit('cerrar')">
    <p v-if="errorGeneral" role="alert" class="mb-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorGeneral }}</p>

    <form id="form-cliente" class="space-y-4" @submit.prevent="guardar">
      <div class="grid gap-4 sm:grid-cols-[2fr_1fr]">
        <FormField id="nombre_cliente" etiqueta="Nombre del cliente" :error="error('nombre_cliente')">
          <input id="nombre_cliente" v-model="form.nombre_cliente" type="text" class="campo" required maxlength="150" autocomplete="off" autofocus :aria-invalid="!!error('nombre_cliente')" :aria-describedby="describe('nombre_cliente')" />
        </FormField>
        <FormField id="identificacion" etiqueta="Cédula o NIT" :error="error('identificacion')">
          <input id="identificacion" v-model="form.identificacion" type="text" class="campo" maxlength="30" autocomplete="off" :aria-invalid="!!error('identificacion')" :aria-describedby="describe('identificacion')" />
        </FormField>
      </div>

      <div class="grid gap-4 sm:grid-cols-2">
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
      <button type="submit" form="form-cliente" class="btn-primario" :disabled="guardando">
        {{ guardando ? 'Guardando…' : esNuevo ? 'Guardar cliente' : 'Guardar cambios' }}
      </button>
    </template>
  </ModalDialog>
</template>