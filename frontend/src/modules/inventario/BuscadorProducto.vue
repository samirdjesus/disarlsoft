<script setup>
import { onBeforeUnmount, ref } from 'vue'
import { mensajeError } from '@/api/http'
import { formatoNumero } from '@/utils/formato'
import { analizarEntrada } from '@/modules/ventas/entrada'
import { buscarProductos } from './api'

// Busca un producto del almacén por nombre o código (también con el lector de código de barras:
// el lector escribe el código y pulsa Enter). Muestra las existencias y no muestra costos.

const props = defineProps({
  id: { type: String, default: 'buscar-producto' },
  idAlmacen: { type: Number, required: true },
  etiqueta: { type: String, default: 'Producto' },
})
const emit = defineEmits(['elegir'])

const texto = ref('')
const resultados = ref([])
const activo = ref(-1)
const abierta = ref(false)
const cargando = ref(false)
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
  const { termino, esCodigo } = analizarEntrada(texto.value)
  if (termino.length < 2 || esCodigo) {
    pedido++
    resultados.value = []
    cerrar()
    return
  }
  temporizador = setTimeout(() => consultar({ buscar: termino }), 250)
}

async function consultar(criterio) {
  const mio = ++pedido
  cargando.value = true
  try {
    const lista = await buscarProductos({ ...criterio, id_almacen: props.idAlmacen })
    if (mio !== pedido) return []
    resultados.value = lista
    activo.value = lista.length ? 0 : -1
    abierta.value = true
    if (!lista.length) mensaje.value = 'Ningún producto activo coincide.'
    return lista
  } catch (e) {
    if (mio === pedido) mensaje.value = mensajeError(e)
    return []
  } finally {
    if (mio === pedido) cargando.value = false
  }
}

function elegir(producto) {
  emit('elegir', producto)
  texto.value = ''
  resultados.value = []
  cerrar()
}

async function alEnter() {
  if (abierta.value && activo.value >= 0) return elegir(resultados.value[activo.value])
  const { termino, esCodigo } = analizarEntrada(texto.value)
  if (!esCodigo) return
  clearTimeout(temporizador)
  const lista = await consultar({ codigo: termino })
  if (lista.length === 1) elegir(lista[0])
  else mensaje.value = `No hay un producto activo con el código ${termino}.`
}

function mover(paso) {
  if (!abierta.value || !resultados.value.length) return
  activo.value = (activo.value + paso + resultados.value.length) % resultados.value.length
}
</script>

<template>
  <div class="relative">
    <label :for="id" class="mb-1.5 block text-sm font-semibold">{{ etiqueta }}</label>
    <input
      :id="id"
      v-model="texto"
      type="search"
      class="campo"
      placeholder="Nombre, código o escanea el código de barras"
      autocomplete="off"
      role="combobox"
      aria-autocomplete="list"
      :aria-expanded="abierta"
      :aria-controls="`${id}-lista`"
      :aria-activedescendant="activo >= 0 ? `${id}-op-${activo}` : undefined"
      @input="alEscribir"
      @keydown.enter.prevent="alEnter"
      @keydown.down.prevent="mover(1)"
      @keydown.up.prevent="mover(-1)"
      @keydown.esc="cerrar"
      @blur="cerrar"
    />
    <p v-if="mensaje" class="mt-1 text-sm text-mist-600" role="status">{{ mensaje }}</p>
    <p v-else-if="cargando" class="mt-1 text-sm text-mist-600" role="status">Buscando…</p>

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
          <span class="block text-xs text-mist-600">{{ p.cod_producto }}<template v-if="p.tam_producto"> · {{ p.tam_producto }}</template><template v-if="p.marca"> · {{ p.marca }}</template></span>
        </span>
        <span class="whitespace-nowrap text-xs text-mist-600">Existencias: <span class="font-semibold text-ink-900">{{ formatoNumero(p.stock_actual) }}</span></span>
      </li>
    </ul>
  </div>
</template>
