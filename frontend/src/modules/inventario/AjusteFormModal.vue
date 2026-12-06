<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import SelectorAlmacen from './SelectorAlmacen.vue'
import BuscadorProducto from './BuscadorProducto.vue'
import { listarMotivosAjuste, solicitarAjuste } from './api'
import { stockTrasAjuste } from './inventario'

// Solicitud de ajuste. No cambia existencias: queda pendiente hasta que otra persona la apruebe.

const props = defineProps({
  abierto: { type: Boolean, default: false },
  idAlmacenInicial: { type: [Number, String], default: '' },
})
const emit = defineEmits(['cerrar', 'creado'])

const auth = useAuthStore()

const motivos = ref([])
const form = reactive({ id_almacen: '', producto: null, tipo: 'negativo', cantidad: '', motivo: '', observacion: '' })
const errores = reactive({})
const errorGeneral = ref('')
const guardando = ref(false)

watch(
  () => props.abierto,
  async (abierto) => {
    if (!abierto) return
    Object.assign(form, {
      id_almacen: props.idAlmacenInicial || auth.almacenActivo?.id_almacen || '',
      producto: null,
      tipo: 'negativo',
      cantidad: '',
      motivo: '',
      observacion: '',
    })
    Object.keys(errores).forEach((k) => delete errores[k])
    errorGeneral.value = ''
    if (!motivos.value.length) {
      try {
        motivos.value = await listarMotivosAjuste()
      } catch (e) {
        errorGeneral.value = mensajeError(e)
      }
    }
  },
)

// Cambiar de almacén obliga a elegir el producto de nuevo (las existencias son otras)
watch(() => form.id_almacen, () => (form.producto = null))

const resultado = computed(() =>
  form.producto && Number(form.cantidad) > 0 ? stockTrasAjuste(form.producto.stock_actual, form.tipo, form.cantidad) : null,
)

function validar() {
  Object.keys(errores).forEach((k) => delete errores[k])
  if (!form.id_almacen) errores.id_almacen = 'Elige el almacén.'
  if (!form.producto) errores.producto = 'Elige el producto.'
  if (!(Number(form.cantidad) > 0)) errores.cantidad = 'La cantidad debe ser mayor que cero.'
  else if (resultado.value !== null && resultado.value < 0) errores.cantidad = `Solo hay ${formatoNumero(form.producto.stock_actual)} en existencia.`
  if (!form.motivo) errores.motivo = 'Elige el motivo.'
  if (form.observacion.trim().length < 5) errores.observacion = 'Explica brevemente el ajuste (al menos 5 caracteres).'
  return Object.keys(errores).length === 0
}

async function guardar() {
  if (!validar()) return
  guardando.value = true
  errorGeneral.value = ''
  try {
    const ajuste = await solicitarAjuste({
      id_almacen: form.id_almacen,
      id_producto: form.producto.id_producto,
      tipo: form.tipo,
      cantidad: Number(form.cantidad),
      motivo: form.motivo,
      observacion: form.observacion.trim(),
    })
    emit('creado', { ...ajuste, producto: form.producto })
  } catch (e) {
    const campos = e.response?.status === 422 ? e.response.data?.errors : null
    if (campos) {
      for (const [campo, mensajes] of Object.entries(campos)) errores[campo === 'id_producto' ? 'producto' : campo] = mensajes[0]
    } else {
      errorGeneral.value = mensajeError(e)
    }
  } finally {
    guardando.value = false
  }
}

function cerrar() {
  if (!guardando.value) emit('cerrar')
}
</script>

<template>
  <ModalDialog :abierto="abierto" titulo="Solicitar ajuste de inventario" ancho="max-w-xl" @cerrar="cerrar">
    <form id="form-ajuste" class="space-y-4" novalidate @submit.prevent="guardar">
      <p class="text-sm text-mist-600">
        El ajuste no cambia las existencias hasta que otra persona con permiso lo apruebe.
      </p>
      <p v-if="errorGeneral" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorGeneral }}</p>

      <div v-if="auth.almacenes.length > 1">
        <SelectorAlmacen id="aj-almacen" v-model="form.id_almacen" />
        <p v-if="errores.id_almacen" class="mt-1 text-sm text-crimson-700">{{ errores.id_almacen }}</p>
      </div>

      <div v-if="form.id_almacen">
        <div v-if="form.producto" class="flex items-start justify-between gap-4 rounded-lg border border-mist-200 bg-mist-50 px-4 py-3">
          <div>
            <p class="text-sm font-semibold">Producto</p>
            <p class="font-semibold">{{ form.producto.nombre_producto }}</p>
            <p class="text-xs text-mist-600">{{ form.producto.cod_producto }} · Existencias: {{ formatoNumero(form.producto.stock_actual) }}</p>
          </div>
          <button type="button" class="text-sm font-semibold text-plum-600 hover:text-plum-700" @click="form.producto = null">Cambiar</button>
        </div>
        <BuscadorProducto v-else id="aj-producto" :id-almacen="Number(form.id_almacen)" @elegir="(p) => (form.producto = p)" />
        <p v-if="errores.producto" class="mt-1 text-sm text-crimson-700">{{ errores.producto }}</p>
      </div>

      <fieldset>
        <legend class="mb-1.5 text-sm font-semibold">Tipo de ajuste</legend>
        <div class="grid grid-cols-2 gap-3">
          <label class="flex cursor-pointer items-center gap-2 rounded-lg border px-3.5 py-2.5 text-sm" :class="form.tipo === 'negativo' ? 'border-plum-600 bg-plum-100' : 'border-mist-200'">
            <input v-model="form.tipo" type="radio" name="tipo" value="negativo" class="accent-plum-600" /> Restar unidades
          </label>
          <label class="flex cursor-pointer items-center gap-2 rounded-lg border px-3.5 py-2.5 text-sm" :class="form.tipo === 'positivo' ? 'border-plum-600 bg-plum-100' : 'border-mist-200'">
            <input v-model="form.tipo" type="radio" name="tipo" value="positivo" class="accent-plum-600" /> Sumar unidades
          </label>
        </div>
      </fieldset>

      <div class="grid gap-4 sm:grid-cols-2">
        <FormField id="aj-cantidad" etiqueta="Cantidad" :error="errores.cantidad">
          <input
            id="aj-cantidad"
            v-model="form.cantidad"
            type="number"
            min="0.01"
            step="any"
            inputmode="decimal"
            class="campo"
            :aria-invalid="!!errores.cantidad"
            :aria-describedby="errores.cantidad ? 'aj-cantidad-error' : undefined"
          />
        </FormField>
        <FormField id="aj-motivo" etiqueta="Motivo" :error="errores.motivo">
          <select id="aj-motivo" v-model="form.motivo" class="campo" :aria-invalid="!!errores.motivo" :aria-describedby="errores.motivo ? 'aj-motivo-error' : undefined">
            <option value="" disabled>Elige…</option>
            <option v-for="m in motivos" :key="m.codigo" :value="m.codigo">{{ m.nombre }}</option>
          </select>
        </FormField>
      </div>

      <p v-if="resultado !== null" class="text-sm" role="status">
        Si se aprueba, las existencias pasan de {{ formatoNumero(form.producto.stock_actual) }} a
        <span class="font-bold" :class="{ 'text-crimson-700': resultado < 0 }">{{ formatoNumero(resultado) }}</span>.
      </p>

      <FormField id="aj-observacion" etiqueta="Observación" :error="errores.observacion" ayuda="Qué pasó y dónde. Queda en el historial.">
        <textarea
          id="aj-observacion"
          v-model="form.observacion"
          rows="3"
          maxlength="300"
          class="campo"
          :aria-invalid="!!errores.observacion"
          :aria-describedby="errores.observacion ? 'aj-observacion-error' : 'aj-observacion-ayuda'"
        ></textarea>
      </FormField>
    </form>

    <template #pie>
      <button type="button" class="btn-secundario" :disabled="guardando" @click="cerrar">Cancelar</button>
      <button type="submit" form="form-ajuste" class="btn-primario" :disabled="guardando">{{ guardando ? 'Enviando…' : 'Enviar solicitud' }}</button>
    </template>
  </ModalDialog>
</template>
