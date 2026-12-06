<script setup>
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { formatoMoneda, formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import { fechaCorta } from '@/modules/ventas/fechas'
import { CLASES_TONO } from '@/modules/inventario/inventario'
import { abrirPdfOrden, anularOrden, consultarOrden } from './api'
import { ESTADOS_ORDEN } from './compras'

// Detalle de una orden: productos, PDF, y según el estado y los permisos, editar, anular o registrar su factura.

const props = defineProps({ idOrden: { type: Number, default: null } })
const emit = defineEmits(['cerrar', 'editar', 'cambio'])

const auth = useAuthStore()
const router = useRouter()

const orden = ref(null)
const error = ref('')
const errorAccion = ref('')
const anulando = ref(false)
const motivo = ref('')
const enviando = ref(false)

const modificable = computed(() => orden.value?.estado === 'abierta' && !orden.value?.factura_vigente)
const puedeEditar = computed(() => modificable.value && auth.can('compras.ordenes', 'editar'))
const puedeAnular = computed(() => modificable.value && auth.can('compras.ordenes', 'eliminar'))
const puedeFacturar = computed(() => modificable.value && auth.can('compras.facturas', 'crear'))

watch(() => props.idOrden, async (id) => {
  orden.value = null
  error.value = ''
  errorAccion.value = ''
  anulando.value = false
  if (!id) return
  try {
    orden.value = await consultarOrden(id)
  } catch (e) {
    error.value = mensajeError(e)
  }
}, { immediate: true })

async function pdf() {
  errorAccion.value = ''
  try {
    await abrirPdfOrden(props.idOrden)
  } catch (e) {
    errorAccion.value = mensajeError(e)
  }
}

async function confirmarAnulacion() {
  if (motivo.value.trim().length < 5) {
    errorAccion.value = 'Explica por qué se anula (al menos 5 caracteres).'
    return
  }
  enviando.value = true
  errorAccion.value = ''
  try {
    orden.value = await anularOrden(props.idOrden, motivo.value.trim())
    anulando.value = false
    emit('cambio', `Orden ${orden.value.numero_orden} anulada.`)
  } catch (e) {
    errorAccion.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}

const registrarFactura = () => router.push({ path: '/compras/facturas', query: { nueva: 1, orden: props.idOrden } })
const verFactura = () => router.push({ path: '/compras/facturas', query: { factura: orden.value.factura_vigente.id_factura } })
</script>

<template>
  <ModalDialog :abierto="!!idOrden" :titulo="orden ? `Orden ${orden.numero_orden}` : 'Orden de compra'" ancho="max-w-4xl" @cerrar="!enviando && emit('cerrar')">
    <p v-if="error" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>
    <p v-else-if="!orden" role="status" class="text-mist-600">Cargando…</p>

    <div v-else class="space-y-5">
      <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
        <div>
          <dt class="text-mist-600">Estado</dt>
          <dd><span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[ESTADOS_ORDEN[orden.estado]?.tono]">{{ ESTADOS_ORDEN[orden.estado]?.texto }}</span></dd>
        </div>
        <div>
          <dt class="text-mist-600">Proveedor</dt>
          <dd class="font-semibold">{{ orden.proveedor?.nombre_proveedor }}</dd>
        </div>
        <div>
          <dt class="text-mist-600">Almacén</dt>
          <dd class="font-semibold">{{ orden.almacen?.nombre }}</dd>
        </div>
        <div>
          <dt class="text-mist-600">Fecha</dt>
          <dd class="font-semibold">{{ fechaCorta(orden.fecha_orden) }} · {{ orden.usuario?.nombre }}</dd>
        </div>
        <div>
          <dt class="text-mist-600">Factura</dt>
          <dd class="font-semibold">
            <button v-if="orden.factura_vigente" type="button" class="text-plum-600 hover:text-plum-700" @click="verFactura">{{ orden.factura_vigente.numero_factura }}</button>
            <template v-else>Sin factura</template>
          </dd>
        </div>
        <div v-if="orden.observaciones">
          <dt class="text-mist-600">Observaciones</dt>
          <dd>{{ orden.observaciones }}</dd>
        </div>
      </dl>

      <p v-if="orden.estado === 'anulada'" class="rounded-lg bg-mist-100 px-4 py-3 text-sm">
        Anulada por {{ orden.anulo?.nombre ?? '—' }}: {{ orden.motivo_anulacion }}
      </p>

      <div class="overflow-x-auto rounded-xl border border-mist-200">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
            <tr>
              <th scope="col" class="px-4 py-2.5 font-semibold">Producto</th>
              <th scope="col" class="px-4 py-2.5 text-right font-semibold">Cantidad</th>
              <th scope="col" class="px-4 py-2.5 text-right font-semibold">Precio</th>
              <th scope="col" class="px-4 py-2.5 text-right font-semibold">Total</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-mist-100">
            <tr v-for="d in orden.detalles" :key="d.id_detalle">
              <td class="px-4 py-2.5">
                <p class="font-semibold">{{ d.nombre_producto }}</p>
                <p class="text-xs text-mist-600">{{ d.producto?.cod_producto }}<template v-if="d.producto?.tam_producto"> · {{ d.producto.tam_producto }}</template></p>
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right">{{ formatoNumero(d.cantidad_pedida) }}</td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right">{{ formatoMoneda(d.precio_cotizado) }}</td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right font-semibold">{{ formatoMoneda(d.total_linea) }}</td>
            </tr>
          </tbody>
          <tfoot>
            <tr class="border-t border-mist-200">
              <th scope="row" colspan="3" class="px-4 py-3 text-right">Total</th>
              <td class="whitespace-nowrap px-4 py-3 text-right text-lg font-bold">{{ formatoMoneda(orden.total) }}</td>
            </tr>
          </tfoot>
        </table>
      </div>

      <form v-if="anulando" id="form-anular-orden" class="space-y-3 rounded-xl border border-crimson-700/30 bg-crimson-100/40 p-4" @submit.prevent="confirmarAnulacion">
        <p class="text-sm">La orden queda en el historial como anulada y ya no se le puede registrar factura.</p>
        <FormField id="motivo-orden" etiqueta="Motivo de la anulación">
          <textarea id="motivo-orden" v-model="motivo" rows="2" maxlength="300" class="campo"></textarea>
        </FormField>
      </form>

      <p v-if="errorAccion" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorAccion }}</p>
    </div>

    <template #pie>
      <template v-if="anulando">
        <button type="button" class="btn-secundario" :disabled="enviando" @click="anulando = false">Volver</button>
        <button
          type="submit"
          form="form-anular-orden"
          class="inline-flex items-center justify-center rounded-lg bg-crimson-700 px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="enviando"
        >{{ enviando ? 'Anulando…' : 'Sí, anular orden' }}</button>
      </template>
      <template v-else-if="orden">
        <button v-if="puedeAnular" type="button" class="btn-secundario" @click="(anulando = true), (motivo = ''), (errorAccion = '')">Anular</button>
        <button v-if="puedeEditar" type="button" class="btn-secundario" @click="emit('editar', orden.id_orden)">Editar</button>
        <button type="button" class="btn-secundario" @click="pdf">Ver PDF</button>
        <button v-if="puedeFacturar" type="button" class="btn-primario" @click="registrarFactura">Registrar factura</button>
      </template>
    </template>
  </ModalDialog>
</template>
