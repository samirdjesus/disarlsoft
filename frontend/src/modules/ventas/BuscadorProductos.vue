<script setup>
import { computed, nextTick, onBeforeUnmount, ref } from 'vue'
import { mensajeError } from '@/api/http'
import { formatoMoneda, formatoNumero } from '@/utils/formato'
import { buscarProductos } from './api'
import { analizarCodigoDescuento, analizarEntrada } from './entrada'

// Un solo cuadro para todo: se escribe el nombre, se escanea el código de barras, o se escribe
// "3*código" para vender 3 unidades. Con flechas se recorre la lista y con Enter se elige.

const props = defineProps({
  idAlmacen: { type: Number, required: true },
  deshabilitado: { type: Boolean, default: false },
})
const emit = defineEmits(['elegir', 'descuento'])

const entrada = ref(null)
const texto = ref('')
const resultados = ref([])
const activo = ref(-1)
const abierta = ref(false)
const cargando = ref(false)
const mensaje = ref('')

const analisis = computed(() => analizarEntrada(texto.value))

let temporizador = null
let pedido = 0 // las respuestas de búsquedas viejas se descartan

onBeforeUnmount(() => clearTimeout(temporizador))

function cerrar() {
  abierta.value = false
  activo.value = -1
}

function alEscribir() {
  mensaje.value = ''
  clearTimeout(temporizador)

  const { termino, esCodigo } = analisis.value
  // Un código (de producto o de descuento) se resuelve con Enter; solo el texto libre sugiere resultados
  if (termino.length < 2 || esCodigo || analizarCodigoDescuento(texto.value)) {
    pedido++ // anula cualquier búsqueda en vuelo
    resultados.value = []
    cerrar()
    return
  }
  temporizador = setTimeout(buscar, 250)
}

async function buscar() {
  const mio = ++pedido
  cargando.value = true
  try {
    const lista = await buscarProductos({ buscar: analisis.value.termino, id_almacen: props.idAlmacen })
    if (mio !== pedido) return
    resultados.value = lista
    activo.value = lista.length ? 0 : -1
    abierta.value = true
    if (!lista.length) mensaje.value = 'No hay productos que coincidan.'
  } catch (e) {
    if (mio === pedido) mensaje.value = mensajeError(e)
  } finally {
    if (mio === pedido) cargando.value = false
  }
}

async function alEnter() {
  clearTimeout(temporizador)
  const { cantidad, termino, esCodigo, error } = analisis.value
  if (!termino || props.deshabilitado) return
  if (error) {
    mensaje.value = error // "2,5*código": no se agrega nada (las cantidades son enteras)
    return
  }

  // Tarjeta de descuento (DTOL10, DTOC05…): la aplica la pantalla de venta
  const descuento = analizarCodigoDescuento(texto.value)
  if (descuento) {
    texto.value = ''
    resultados.value = []
    cerrar()
    if (descuento.error) mensaje.value = descuento.error
    else emit('descuento', descuento)
    return
  }

  if (esCodigo) {
    const mio = ++pedido
    cargando.value = true
    try {
      const lista = await buscarProductos({ codigo: termino, id_almacen: props.idAlmacen })
      if (mio !== pedido) return
      if (lista.length) elegir(lista[0], cantidad)
      else mensaje.value = `No existe un producto con el código ${termino}.`
    } catch (e) {
      if (mio === pedido) mensaje.value = mensajeError(e)
    } finally {
      if (mio === pedido) cargando.value = false
    }
    return
  }

  if (abierta.value && resultados.value[activo.value]) {
    elegir(resultados.value[activo.value], cantidad)
    return
  }

  await buscar() // Enter antes de que termine la espera
  if (resultados.value.length === 1) elegir(resultados.value[0], cantidad)
}

function mover(paso) {
  if (!resultados.value.length) return
  abierta.value = true
  activo.value = (activo.value + paso + resultados.value.length) % resultados.value.length
}

function elegir(producto, cantidad) {
  if (analisis.value.error) {
    mensaje.value = analisis.value.error
    return
  }
  emit('elegir', { producto, cantidad: cantidad ?? 1 })
  texto.value = ''
  mensaje.value = ''
  resultados.value = []
  cerrar()
  nextTick(enfocar)
}

function enfocar() {
  entrada.value?.focus()
}

defineExpose({ enfocar })
</script>

<template>
  <div class="relative">
    <label for="buscar-producto" class="mb-1.5 block text-sm font-semibold">Producto</label>

    <input
      id="buscar-producto"
      ref="entrada"
      v-model="texto"
      type="text"
      role="combobox"
      autocomplete="off"
      class="campo text-lg"
      placeholder="Escanea el código, escribe el nombre o usa 3*código"
      :disabled="deshabilitado"
      :aria-expanded="abierta"
      aria-controls="lista-productos"
      :aria-activedescendant="activo >= 0 ? `producto-${activo}` : undefined"
      aria-describedby="ayuda-buscador"
      @input="alEscribir"
      @keydown.enter.prevent="alEnter"
      @keydown.down.prevent="mover(1)"
      @keydown.up.prevent="mover(-1)"
      @keydown.esc="cerrar"
      @blur="cerrar"
    />

    <p id="ayuda-buscador" class="mt-1 min-h-5 text-sm" :class="mensaje || analisis.error ? 'text-crimson-700' : 'text-mist-600'">
      <template v-if="mensaje">{{ mensaje }}</template>
      <template v-else-if="analisis.error">{{ analisis.error }}</template>
      <template v-else-if="cargando">Buscando…</template>
      <template v-else-if="analisis.cantidad">Se agregarán {{ formatoNumero(analisis.cantidad) }} unidades.</template>
      <template v-else>Enter agrega el producto. Flechas para recorrer la lista.</template>
    </p>

    <ul
      v-show="abierta && resultados.length"
      id="lista-productos"
      role="listbox"
      class="absolute z-20 mt-1 max-h-80 w-full overflow-y-auto rounded-xl border border-mist-200 bg-white shadow-lg"
    >
      <li
        v-for="(p, i) in resultados"
        :id="`producto-${i}`"
        :key="p.id_producto"
        role="option"
        :aria-selected="i === activo"
        :class="['flex cursor-pointer items-center justify-between gap-4 px-4 py-2.5', i === activo ? 'bg-plum-100' : 'hover:bg-mist-50']"
        @mousedown.prevent="elegir(p, analisis.cantidad)"
        @mousemove="activo = i"
      >
        <div class="min-w-0">
          <p class="truncate font-semibold">{{ p.nombre_producto }}</p>
          <p class="truncate text-sm text-mist-600">
            {{ p.cod_producto }}<template v-if="p.marca"> · {{ p.marca }}</template
            ><template v-if="p.tam_producto"> · {{ p.tam_producto }}</template>
          </p>
        </div>
        <div class="shrink-0 text-right">
          <p class="font-semibold">{{ formatoMoneda(p.precio_unitario) }}</p>
          <p
            v-if="p.existencias !== null"
            :class="['text-sm font-semibold', p.existencias > 0 ? 'text-jade-700' : 'text-crimson-700']"
          >
            {{ p.existencias > 0 ? `${formatoNumero(p.existencias)} disponibles` : 'Sin existencias' }}
          </p>
        </div>
      </li>
    </ul>
  </div>
</template>