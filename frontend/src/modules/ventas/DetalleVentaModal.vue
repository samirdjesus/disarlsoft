<script setup>
import { computed, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { formatoMoneda, formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import { anularVenta, consultarVenta } from './api'
import { fechaCorta, horaCorta } from './fechas'

// Detalle de una venta cobrada. Quien tiene permiso de eliminar en ventas puede anularla:
// el servidor devuelve las existencias y deja la venta marcada como anulada (no se borra).

const props = defineProps({
  idVenta: { type: Number, default: null },
})
const emit = defineEmits(['cerrar', 'anulada'])

const auth = useAuthStore()
const puedeAnular = computed(() => auth.can('ventas', 'eliminar'))

const venta = ref(null)
const cargando = ref(false)
const error = ref('')
const confirmando = ref(false)
const anulando = ref(false)

let consulta = 0

watch(
  () => props.idVenta,
  async (id) => {
    venta.value = null
    error.value = ''
    confirmando.value = false
    if (!id) return
    const mia = ++consulta
    cargando.value = true
    try {
      const datos = await consultarVenta(id)
      if (mia === consulta) venta.value = datos
    } catch (e) {
      if (mia === consulta) error.value = mensajeError(e)
    } finally {
      if (mia === consulta) cargando.value = false
    }
  },
  { immediate: true },
)

const esPagada = computed(() => venta.value?.estado === 'pagada')
const tieneDevoluciones = computed(() => (venta.value?.detalles ?? []).some((d) => Number(d.cantidad_devuelta) > 0))
const cambio = computed(() => Math.max(0, Number(venta.value?.pago ?? 0) - Number(venta.value?.total ?? 0)))

async function confirmarAnulacion() {
  anulando.value = true
  error.value = ''
  try {
    await anularVenta(props.idVenta)
    emit('anulada', venta.value)
  } catch (e) {
    error.value = mensajeError(e)
    confirmando.value = false
  } finally {
    anulando.value = false
  }
}

function cerrar() {
  if (!anulando.value) emit('cerrar')
}
</script>

<template>
  <ModalDialog
    :abierto="!!idVenta"
    :titulo="venta ? `Venta N.º ${venta.doc_venta}` : 'Detalle de la venta'"
    ancho="max-w-3xl"
    @cerrar="cerrar"
  >
    <p v-if="cargando" class="py-8 text-center text-mist-600" role="status">Cargando la venta…</p>

    <p v-if="error" role="alert" class="mb-4 rounded-lg bg-crimson-100 px-4 py-3 text-sm font-semibold text-crimson-700">{{ error }}</p>

    <div v-if="venta" class="space-y-5">
      <p v-if="venta.estado === 'anulada'" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm font-semibold text-crimson-700">
        Esta venta está anulada: las existencias ya se devolvieron al inventario.
      </p>

      <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
        <div>
          <dt class="text-mist-600">Fecha</dt>
          <dd class="font-semibold">{{ fechaCorta(venta.fecha_venta) }} {{ horaCorta(venta.hora_venta) }}</dd>
        </div>
        <div>
          <dt class="text-mist-600">Almacén</dt>
          <dd class="font-semibold">{{ venta.almacen?.nombre ?? '—' }}</dd>
        </div>
        <div>
          <dt class="text-mist-600">Vendedor</dt>
          <dd class="font-semibold">{{ venta.vendedor?.nombre ?? '—' }}</dd>
        </div>
        <div>
          <dt class="text-mist-600">Cajero</dt>
          <dd class="font-semibold">{{ venta.cajero?.nombre ?? '—' }}</dd>
        </div>
        <div>
          <dt class="text-mist-600">Cliente</dt>
          <dd class="font-semibold">{{ venta.cliente?.nombre_cliente ?? 'Consumidor final' }}</dd>
        </div>
        <div v-if="venta.autorizador">
          <dt class="text-mist-600">Autorizó precio bajo el mínimo</dt>
          <dd class="font-semibold">{{ venta.autorizador.nombre }}</dd>
        </div>
      </dl>

      <div class="overflow-x-auto rounded-xl border border-mist-200">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
            <tr>
              <th scope="col" class="px-3 py-2.5 font-semibold">Producto</th>
              <th scope="col" class="px-3 py-2.5 text-right font-semibold">Cant.</th>
              <th scope="col" class="px-3 py-2.5 text-right font-semibold">Precio</th>
              <th scope="col" class="px-3 py-2.5 text-right font-semibold">Total</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-mist-100">
            <tr v-for="d in venta.detalles" :key="d.id_detalle ?? d.id_producto">
              <td class="px-3 py-2.5">
                <p class="font-semibold">{{ d.nombre_producto }}</p>
                <p class="text-xs text-mist-600">
                  {{ d.producto?.cod_producto }}<template v-if="d.producto?.tam_producto"> · {{ d.producto.tam_producto }}</template>
                  <template v-if="Number(d.descuento_porcentaje) > 0"> · desc. {{ formatoNumero(d.descuento_porcentaje) }} %</template>
                  <template v-if="Number(d.descuento_valor) > 0"> · desc. {{ formatoMoneda(d.descuento_valor) }}</template>
                  <template v-if="Number(d.cantidad_devuelta) > 0"> · devueltas {{ formatoNumero(d.cantidad_devuelta) }}</template>
                </p>
              </td>
              <td class="whitespace-nowrap px-3 py-2.5 text-right">{{ formatoNumero(d.cantidad) }}</td>
              <td class="whitespace-nowrap px-3 py-2.5 text-right">{{ formatoMoneda(d.precio_venta) }}</td>
              <td class="whitespace-nowrap px-3 py-2.5 text-right font-semibold">{{ formatoMoneda(d.total_linea) }}</td>
            </tr>
          </tbody>
        </table>
      </div>

      <dl class="ml-auto max-w-xs space-y-1.5 text-sm">
        <div class="flex justify-between gap-6">
          <dt class="text-mist-600">Subtotal</dt>
          <dd>{{ formatoMoneda(venta.subtotal) }}</dd>
        </div>
        <div v-if="Number(venta.descuento_porcentaje) > 0 || Number(venta.descuento_valor) > 0" class="flex justify-between gap-6">
          <dt class="text-mist-600">Descuento del carrito</dt>
          <dd>
            <template v-if="Number(venta.descuento_porcentaje) > 0">{{ formatoNumero(venta.descuento_porcentaje) }} %</template>
            <template v-if="Number(venta.descuento_valor) > 0"> {{ formatoMoneda(venta.descuento_valor) }}</template>
          </dd>
        </div>
        <div class="flex justify-between gap-6 text-lg font-bold">
          <dt>Total</dt>
          <dd>{{ formatoMoneda(venta.total) }}</dd>
        </div>
        <div class="flex justify-between gap-6">
          <dt class="text-mist-600">Pagó</dt>
          <dd>{{ formatoMoneda(venta.pago) }}</dd>
        </div>
        <div class="flex justify-between gap-6">
          <dt class="text-mist-600">Cambio</dt>
          <dd>{{ formatoMoneda(cambio) }}</dd>
        </div>
      </dl>

      <div v-if="confirmando" class="rounded-xl border border-crimson-700/30 bg-crimson-100 p-4 text-sm text-crimson-700">
        <p class="font-bold">¿Anular la venta N.º {{ venta.doc_venta }}?</p>
        <p class="mt-1">Las unidades vuelven al inventario del almacén. La venta queda en el historial como anulada y no se puede deshacer.</p>
      </div>
      <p v-else-if="esPagada && tieneDevoluciones" class="rounded-lg bg-honey-100 px-4 py-3 text-sm text-honey-700">
        Esta venta tiene devoluciones de cliente, por eso ya no se puede anular.
      </p>
    </div>

    <template #pie>
      <template v-if="confirmando">
        <button type="button" class="btn-secundario" :disabled="anulando" @click="confirmando = false">Volver</button>
        <button
          type="button"
          class="inline-flex items-center justify-center rounded-lg bg-crimson-700 px-4 py-2.5 text-sm font-semibold text-white transition-opacity hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="anulando"
          @click="confirmarAnulacion"
        >
          {{ anulando ? 'Anulando…' : 'Sí, anular venta' }}
        </button>
      </template>
      <template v-else>
        <button type="button" class="btn-secundario" @click="cerrar">Cerrar</button>
        <button
          v-if="esPagada && puedeAnular && !tieneDevoluciones"
          type="button"
          class="inline-flex items-center justify-center rounded-lg border border-crimson-700 px-4 py-2.5 text-sm font-semibold text-crimson-700 hover:bg-crimson-100"
          @click="confirmando = true"
        >
          Anular venta
        </button>
      </template>
    </template>
  </ModalDialog>
</template>