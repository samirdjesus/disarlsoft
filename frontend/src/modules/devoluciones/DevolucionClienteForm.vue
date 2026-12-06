<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { formatoMoneda, formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import { fechaCorta } from '@/modules/ventas/fechas'
import BuscadorProducto from '@/modules/inventario/BuscadorProducto.vue'
import { buscarVenta, calcularDevolucion, registrarDevolucionCliente } from './api'
import { payloadDevolucionCliente, resultadoCompensacion } from './devoluciones'

// Devolución de un cliente: se busca la venta por su número, se escribe cuánto devuelve de cada
// producto y, si se lleva otros a cambio, cuáles. El servidor calcula lo devuelto (a lo que pagó),
// lo del cambio (al precio de hoy) y si hay que entregarle o cobrarle dinero.

const emit = defineEmits(['volver', 'registrada'])

const numero = ref('')
const venta = ref(null)
const lineas = ref([])
const cambios = ref([])
const observaciones = ref('')
const buscando = ref(false)
const errorVenta = ref('')

async function buscar() {
  errorVenta.value = ''
  if (!(Number(numero.value) > 0)) {
    errorVenta.value = 'Escribe el número de la venta.'
    return
  }
  buscando.value = true
  try {
    venta.value = await buscarVenta(Number(numero.value))
    lineas.value = venta.value.lineas.map((l) => ({ ...l, devolver: '', reingresa: true }))
    cambios.value = []
    observaciones.value = ''
    calculo.value = null
  } catch (e) {
    venta.value = null
    errorVenta.value = mensajeError(e)
  } finally {
    buscando.value = false
  }
}

function devolverTodo(l) {
  l.devolver = l.disponible
}

function agregarCambio(p) {
  const existente = cambios.value.find((c) => c.id_producto === p.id_producto)
  if (existente) existente.cantidad = Number(existente.cantidad || 0) + 1
  else cambios.value.push({ id_producto: p.id_producto, nombre_producto: p.nombre_producto, cod_producto: p.cod_producto, stock_actual: Number(p.stock_actual) || 0, cantidad: 1 })
}

// ── Vista previa calculada por el servidor ──
const calculo = ref(null)
const errorCalculo = ref('')
const calculando = ref(false)
let temporizador = null
let consulta = 0
onBeforeUnmount(() => clearTimeout(temporizador))

const armado = computed(() => venta.value && payloadDevolucionCliente(venta.value.id_venta, lineas.value, cambios.value, observaciones.value))

watch([lineas, cambios], () => {
  clearTimeout(temporizador)
  calculo.value = null
  errorCalculo.value = ''
  if (!armado.value?.datos) {
    if (lineas.value.some((l) => Number(l.devolver) > 0)) errorCalculo.value = armado.value?.error ?? ''
    return
  }
  temporizador = setTimeout(async () => {
    const mia = ++consulta
    calculando.value = true
    try {
      const r = await calcularDevolucion(armado.value.datos)
      if (mia === consulta) calculo.value = r
    } catch (e) {
      if (mia === consulta) errorCalculo.value = mensajeError(e)
    } finally {
      if (mia === consulta) calculando.value = false
    }
  }, 400)
}, { deep: true })

const resultado = computed(() => resultadoCompensacion(calculo.value))
const valorDe = (idVentaDetalle) => calculo.value?.devueltos.find((d) => d.id_venta_detalle === idVentaDetalle)?.valor_total
const totalCambioDe = (idProducto) => calculo.value?.cambios.find((c) => c.id_producto === idProducto)?.total

// ── Registrar ──
const confirmando = ref(false)
const enviando = ref(false)
const errorEnvio = ref('')

function revisar() {
  errorEnvio.value = ''
  if (armado.value?.error) {
    errorEnvio.value = armado.value.error
    return
  }
  if (observaciones.value.trim().length < 5) {
    errorEnvio.value = 'Escribe el motivo de la devolución (al menos 5 caracteres).'
    return
  }
  if (!calculo.value) {
    errorEnvio.value = errorCalculo.value || 'Espera a que se calculen los valores.'
    return
  }
  confirmando.value = true
}

async function registrar() {
  enviando.value = true
  errorEnvio.value = ''
  try {
    const d = await registrarDevolucionCliente(armado.value.datos)
    confirmando.value = false
    emit('registrada', d)
  } catch (e) {
    errorEnvio.value = mensajeError(e)
    confirmando.value = false
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div>
    <button type="button" class="text-sm font-semibold text-plum-600 hover:text-plum-700" @click="emit('volver')">← Volver a las devoluciones</button>
    <h1 class="mt-3 text-3xl font-bold tracking-tight">Nueva devolución de cliente</h1>
    <p class="mt-1.5 max-w-2xl text-mist-600">
      Busca la venta por su número. Lo devuelto vale lo que el cliente pagó; si se lleva otros productos, se cobran al precio de hoy.
    </p>

    <form class="mt-6 flex max-w-md flex-wrap items-end gap-2" role="search" @submit.prevent="buscar">
      <div class="min-w-0 flex-1">
        <label for="dev-venta" class="mb-1.5 block text-sm font-semibold">Número de la venta</label>
        <input id="dev-venta" v-model="numero" type="number" min="1" inputmode="numeric" class="campo" autofocus />
      </div>
      <button type="submit" class="btn-primario" :disabled="buscando">{{ buscando ? 'Buscando…' : 'Buscar' }}</button>
    </form>
    <p v-if="errorVenta" role="alert" class="mt-3 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorVenta }}</p>

    <template v-if="venta">
      <section class="mt-6 rounded-xl border border-mist-200 bg-white p-5" aria-labelledby="titulo-venta">
        <div class="flex flex-wrap items-baseline justify-between gap-2">
          <h2 id="titulo-venta" class="text-lg font-bold">Venta {{ venta.doc_venta }}</h2>
          <p class="text-sm text-mist-600">
            {{ fechaCorta(venta.fecha_venta) }} · {{ venta.cliente?.nombre_cliente ?? 'Sin cliente' }} · {{ venta.almacen?.nombre }} · Total {{ formatoMoneda(venta.total) }}
          </p>
        </div>
        <p v-if="venta.devoluciones.length" class="mt-1 text-sm text-honey-700">
          Ya tiene {{ venta.devoluciones.length }} devolución(es): {{ venta.devoluciones.map((d) => `DEVCLI-${d.id_devolucion}`).join(', ') }}.
        </p>

        <div class="mt-4 overflow-x-auto">
          <table class="w-full text-left text-sm">
            <thead class="border-b border-mist-200 text-mist-600">
              <tr>
                <th scope="col" class="py-2 pr-4 font-semibold">Producto</th>
                <th scope="col" class="px-3 py-2 text-right font-semibold">Pagó c/u</th>
                <th scope="col" class="px-3 py-2 text-right font-semibold">Vendido</th>
                <th scope="col" class="px-3 py-2 text-right font-semibold">Devuelve</th>
                <th scope="col" class="px-3 py-2 font-semibold">¿Vuelve a la venta?</th>
                <th scope="col" class="py-2 pl-3 text-right font-semibold">Valor</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-mist-100">
              <tr v-for="l in lineas" :key="l.id_venta_detalle" :class="{ 'opacity-60': l.disponible <= 0 }">
                <td class="py-2.5 pr-4">
                  <p class="font-semibold">{{ l.nombre_producto }}</p>
                  <p class="text-xs text-mist-600">{{ l.cod_producto }}<template v-if="l.cantidad_devuelta > 0"> · ya devolvió {{ formatoNumero(l.cantidad_devuelta) }}</template></p>
                </td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right">{{ formatoMoneda(l.valor_unitario) }}</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right">{{ formatoNumero(l.cantidad) }}</td>
                <td class="whitespace-nowrap px-3 py-2.5 text-right">
                  <template v-if="l.disponible > 0">
                    <label :for="`dev-${l.id_venta_detalle}`" class="sr-only">Cantidad que devuelve de {{ l.nombre_producto }}</label>
                    <input :id="`dev-${l.id_venta_detalle}`" v-model="l.devolver" type="number" min="0" :max="l.disponible" step="any" inputmode="decimal" placeholder="0" class="campo ml-auto w-20 py-1.5 text-right" />
                    <button type="button" class="mt-1 block w-full text-right text-xs font-semibold text-plum-600" @click="devolverTodo(l)">
                      Todo ({{ formatoNumero(l.disponible) }})<span class="sr-only"> de {{ l.nombre_producto }}</span>
                    </button>
                  </template>
                  <span v-else class="text-mist-600">Ya devuelto</span>
                </td>
                <td class="px-3 py-2.5">
                  <label v-if="Number(l.devolver) > 0" class="flex items-center gap-2">
                    <input v-model="l.reingresa" type="checkbox" class="size-4 accent-plum-600" />
                    <span>{{ l.reingresa ? 'Sí, está en buen estado' : 'No: dañado' }}</span>
                  </label>
                </td>
                <td class="whitespace-nowrap py-2.5 pl-3 text-right font-semibold">{{ valorDe(l.id_venta_detalle) !== undefined ? formatoMoneda(valorDe(l.id_venta_detalle)) : '' }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>

      <section class="mt-4 rounded-xl border border-mist-200 bg-white p-5" aria-labelledby="titulo-cambio">
        <h2 id="titulo-cambio" class="font-bold">¿Se lleva otros productos a cambio? (opcional)</h2>
        <p class="text-sm text-mist-600">Sin productos de cambio, se le devuelve el dinero.</p>
        <div class="mt-3 max-w-xl">
          <BuscadorProducto id="dev-cambio" :id-almacen="venta.almacen.id_almacen" etiqueta="Producto de cambio" @elegir="agregarCambio" />
        </div>
        <ul v-if="cambios.length" class="mt-3 divide-y divide-mist-100 rounded-lg border border-mist-200">
          <li v-for="c in cambios" :key="c.id_producto" class="flex flex-wrap items-center justify-between gap-3 px-3 py-2 text-sm">
            <span>
              <span class="font-semibold">{{ c.nombre_producto }}</span>
              <span class="text-xs text-mist-600"> · existencias {{ formatoNumero(c.stock_actual) }}</span>
            </span>
            <span class="flex items-center gap-3">
              <label :for="`cambio-${c.id_producto}`" class="sr-only">Cantidad de {{ c.nombre_producto }}</label>
              <input :id="`cambio-${c.id_producto}`" v-model="c.cantidad" type="number" min="0.01" step="any" inputmode="decimal" class="campo w-20 py-1.5 text-right" />
              <span class="w-24 text-right font-semibold">{{ totalCambioDe(c.id_producto) !== undefined ? formatoMoneda(totalCambioDe(c.id_producto)) : '' }}</span>
              <button type="button" class="font-semibold text-crimson-700" @click="cambios = cambios.filter((x) => x.id_producto !== c.id_producto)">
                Quitar<span class="sr-only"> {{ c.nombre_producto }}</span>
              </button>
            </span>
          </li>
        </ul>
      </section>

      <div class="mt-4 max-w-2xl">
        <FormField id="dev-obs" etiqueta="Motivo de la devolución">
          <textarea id="dev-obs" v-model="observaciones" rows="2" maxlength="300" class="campo"></textarea>
        </FormField>
      </div>

      <div class="sticky bottom-0 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-mist-200 bg-white px-5 py-4 shadow-sm" aria-live="polite">
        <div class="text-sm">
          <p v-if="calculando" class="text-mist-600">Calculando…</p>
          <p v-else-if="errorCalculo" class="font-semibold text-crimson-700">{{ errorCalculo }}</p>
          <template v-else-if="calculo">
            <p>Devuelve {{ formatoMoneda(calculo.valor_devuelto) }}<template v-if="calculo.valor_cambio > 0"> · se lleva {{ formatoMoneda(calculo.valor_cambio) }}</template></p>
            <p class="text-lg font-bold" :class="resultado.accion === 'cobrar' ? 'text-crimson-700' : resultado.accion === 'entregar' ? 'text-jade-700' : ''">
              {{ resultado.texto }}<template v-if="resultado.valor">: {{ formatoMoneda(resultado.valor) }}</template>
            </p>
          </template>
          <p v-else class="text-mist-600">Escribe cuánto devuelve para ver los valores.</p>
        </div>
        <div class="flex flex-wrap items-center gap-3">
          <p v-if="errorEnvio" role="alert" class="text-sm font-semibold text-crimson-700">{{ errorEnvio }}</p>
          <button type="button" class="btn-primario" :disabled="!calculo || calculando" @click="revisar">Registrar devolución</button>
        </div>
      </div>
    </template>

    <ModalDialog :abierto="confirmando" titulo="Registrar devolución" ancho="max-w-md" @cerrar="!enviando && (confirmando = false)">
      <div v-if="calculo" class="space-y-3 text-sm">
        <p>Venta {{ venta?.doc_venta }}: devuelve <span class="font-semibold">{{ formatoMoneda(calculo.valor_devuelto) }}</span><template v-if="calculo.valor_cambio > 0"> y se lleva productos por <span class="font-semibold">{{ formatoMoneda(calculo.valor_cambio) }}</span></template>.</p>
        <p class="rounded-lg px-4 py-3 text-base font-bold" :class="resultado.accion === 'cobrar' ? 'bg-crimson-100 text-crimson-700' : 'bg-jade-100 text-jade-700'">
          {{ resultado.texto }}<template v-if="resultado.valor">: {{ formatoMoneda(resultado.valor) }}</template>
        </p>
        <p class="text-mist-600">Lo devuelto en buen estado vuelve a las existencias; lo de cambio sale. No se puede deshacer, y la venta ya no se podrá anular.</p>
      </div>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="confirmando = false">Volver</button>
        <button type="button" class="btn-primario" :disabled="enviando" @click="registrar">{{ enviando ? 'Registrando…' : 'Sí, registrar' }}</button>
      </template>
    </ModalDialog>
  </div>
</template>
