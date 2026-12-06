<script setup>
import { onBeforeUnmount, ref } from 'vue'
import { mensajeError } from '@/api/http'
import { formatoMoneda, formatoNumero } from '@/utils/formato'
import { productosProveedor } from './api'

// Busca, por nombre o código, un producto activo del proveedor de la factura.
// (Los códigos de barras van por el cuadro del lector, que suma directamente.)

const props = defineProps({
  id: { type: String, default: 'buscar-producto-compra' },
  idProveedor: { type: Number, required: true },
  idAlmacen: { type: Number, required: true },
})
const emit = defineEmits(['elegir'])

const texto = ref('')
const resultados = ref([])
const activo = ref(-1)
const abierta = ref(false)
const mensaje = ref('')

let temporizador = null
let pedido = 0
onBeforeUnmount(() => clearTimeout(temporizador))

function cerrar() {
  abierta.value = false
  activo.value = -1
}

function alEscribir() {
  mensaje.value = ''
  clearTimeout(temporizador)
  const termino = texto.value.trim()
  if (termino.length < 2) {
    pedido++
    resultados.value = []
    cerrar()
    return
  }
  temporizador = setTimeout(() => consultar(termino), 250)
}

async function consultar(termino) {
  const mio = ++pedido
  try {
    const lista = await productosProveedor({ id_proveedor: props.idProveedor, id_almacen: props.idAlmacen, buscar: termino })
    if (mio !== pedido) return
    resultados.value = lista
    activo.value = lista.length ? 0 : -1
    abierta.value = true
    if (!lista.length) mensaje.value = 'Ningún producto activo de este proveedor coincide.'
  } catch (e) {
    if (mio === pedido) mensaje.value = mensajeError(e)
  }
}

function elegir(producto) {
  emit('elegir', producto)
  texto.value = ''
  resultados.value = []
  cerrar()
}

function mover(paso) {
  if (!abierta.value || !resultados.value.length) return
  activo.value = (activo.value + paso + resultados.value.length) % resultados.value.length
}
</script>

<template>
  <div class="relative">
    <label :for="id" class="mb-1.5 block text-sm font-semibold">Buscar producto</label>
    <input
      :id="id"
      v-model="texto"
      type="search"
      class="campo"
      placeholder="Nombre o código"
      autocomplete="off"
      role="combobox"
      aria-autocomplete="list"
      :aria-expanded="abierta"
      :aria-controls="`${id}-lista`"
      :aria-activedescendant="activo >= 0 ? `${id}-op-${activo}` : undefined"
      @input="alEscribir"
      @keydown.enter.prevent="abierta && activo >= 0 && elegir(resultados[activo])"
      @keydown.down.prevent="mover(1)"
      @keydown.up.prevent="mover(-1)"
      @keydown.esc="cerrar"
      @blur="cerrar"
    />
    <p v-if="mensaje" class="mt-1 text-sm text-mist-600" role="status">{{ mensaje }}</p>

    <ul
      v-show="abierta && resultados.length"
      :id="`${id}-lista`"
      role="listbox"
      class="absolute z-20 mt-1 max-h-72 w-full overflow-y-auto rounded-lg border border-mist-200 bg-white py-1 shadow-lg"
    >
      <li
        v-for="(p, i) in resultados"
        :id="`${id}-op-${i}`"
        :key="p.id_producto"
        role="option"
        :aria-selected="i === activo"
        class="flex cursor-pointer items-center justify-between gap-4 px-3.5 py-2 text-sm"
        :class="i === activo ? 'bg-plum-100' : 'hover:bg-mist-100'"
        @mousedown.prevent="elegir(p)"
      >
        <span>
          <span class="font-semibold">{{ p.nombre_producto }}</span>
          <span class="block text-xs text-mist-600">{{ p.cod_producto }}<template v-if="p.tam_producto"> · {{ p.tam_producto }}</template></span>
        </span>
        <span class="whitespace-nowrap text-right text-xs text-mist-600">
          Costo ref. <span class="font-semibold text-ink-900">{{ formatoMoneda(p.costo) }}</span>
          <span class="block">Existencias {{ formatoNumero(p.stock_actual) }}</span>
        </span>
      </li>
    </ul>
  </div>
</template>
