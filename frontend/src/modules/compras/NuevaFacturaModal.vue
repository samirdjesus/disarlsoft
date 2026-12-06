<script setup>
import { reactive, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { formatoMoneda } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import { fechaCorta, hoyISO } from '@/modules/ventas/fechas'
import SelectorAlmacen from '@/modules/inventario/SelectorAlmacen.vue'
import SelectorProveedor from './SelectorProveedor.vue'
import { consultarOrden, listarOrdenesAbiertas, registrarFactura } from './api'

// Encabezado de una factura nueva. Si se llega desde una orden (idOrden), proveedor, almacén y orden
// vienen llenos. Las órdenes que se ofrecen son las abiertas y sin factura del proveedor en ese almacén.

const props = defineProps({
  abierto: { type: Boolean, default: false },
  idOrden: { type: Number, default: null },
})
const emit = defineEmits(['cerrar', 'creada'])

const auth = useAuthStore()

const form = reactive({ id_proveedor: '', id_almacen: '', id_orden: '', numero_factura: '', fecha_factura: hoyISO(), observaciones: '' })
const ordenes = ref([])
const error = ref('')
const enviando = ref(false)
let prellenando = false // mientras se copian los datos de la orden, el cambio de proveedor no la borra

watch(() => props.abierto, async (abierto) => {
  if (!abierto) return
  Object.assign(form, {
    id_proveedor: '', id_almacen: auth.almacenActivo?.id_almacen ?? '', id_orden: '',
    numero_factura: '', fecha_factura: hoyISO(), observaciones: '',
  })
  error.value = ''
  if (props.idOrden) {
    try {
      prellenando = true
      const orden = await consultarOrden(props.idOrden)
      Object.assign(form, { id_proveedor: orden.id_proveedor, id_almacen: orden.id_almacen })
      await cargarOrdenes()
      form.id_orden = orden.id_orden
    } catch (e) {
      error.value = mensajeError(e)
    } finally {
      prellenando = false
    }
  }
}, { immediate: true })

async function cargarOrdenes() {
  ordenes.value = []
  if (!form.id_proveedor || !form.id_almacen) return
  try {
    ordenes.value = await listarOrdenesAbiertas({ id_proveedor: form.id_proveedor, id_almacen: form.id_almacen })
  } catch (e) {
    error.value = mensajeError(e)
  }
}

watch(() => [form.id_proveedor, form.id_almacen], () => {
  if (prellenando) return
  form.id_orden = ''
  cargarOrdenes()
})

async function guardar() {
  error.value = ''
  if (!form.id_proveedor || !form.id_almacen || !form.numero_factura.trim() || !form.fecha_factura) {
    error.value = 'Completa proveedor, almacén, número y fecha de la factura.'
    return
  }
  enviando.value = true
  try {
    const factura = await registrarFactura({
      ...form,
      numero_factura: form.numero_factura.trim(),
      id_orden: form.id_orden || null,
      observaciones: form.observaciones.trim() || null,
    })
    emit('creada', factura)
  } catch (e) {
    error.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <ModalDialog :abierto="abierto" titulo="Registrar factura de compra" ancho="max-w-lg" @cerrar="!enviando && emit('cerrar')">
    <form id="form-factura" class="space-y-4" @submit.prevent="guardar">
      <p v-if="error" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>
      <SelectorProveedor id="factura-proveedor" v-model="form.id_proveedor" />
      <SelectorAlmacen v-if="auth.almacenes.length > 1" id="factura-almacen" v-model="form.id_almacen" />
      <div class="grid gap-4 sm:grid-cols-2">
        <FormField id="factura-numero" etiqueta="Número de la factura">
          <input id="factura-numero" v-model="form.numero_factura" type="text" maxlength="60" class="campo" autocomplete="off" />
        </FormField>
        <FormField id="factura-fecha" etiqueta="Fecha de la factura">
          <input id="factura-fecha" v-model="form.fecha_factura" type="date" :max="hoyISO()" class="campo" />
        </FormField>
      </div>
      <FormField id="factura-orden" etiqueta="Orden de compra" ayuda="Sin orden, es una compra directa: todo lo facturado entra al inventario.">
        <select id="factura-orden" v-model="form.id_orden" class="campo" :disabled="!form.id_proveedor" aria-describedby="factura-orden-ayuda">
          <option value="">Sin orden (compra directa)</option>
          <option v-for="o in ordenes" :key="o.id_orden" :value="o.id_orden">
            {{ o.numero_orden }} · {{ fechaCorta(o.fecha_orden) }} · {{ formatoMoneda(o.total) }}
          </option>
        </select>
      </FormField>
      <FormField id="factura-obs" etiqueta="Observaciones (opcional)">
        <textarea id="factura-obs" v-model="form.observaciones" rows="2" maxlength="300" class="campo"></textarea>
      </FormField>
    </form>
    <template #pie>
      <button type="button" class="btn-secundario" :disabled="enviando" @click="emit('cerrar')">Cancelar</button>
      <button type="submit" form="form-factura" class="btn-primario" :disabled="enviando">{{ enviando ? 'Registrando…' : 'Registrar y cargar productos' }}</button>
    </template>
  </ModalDialog>
</template>
