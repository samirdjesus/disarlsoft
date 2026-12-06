<script setup>
import { onBeforeUnmount, ref } from 'vue'
import { mensajeError } from '@/api/http'
import { buscarClientes } from './api'

// Cliente opcional: sin elegir ninguno, la venta es a consumidor final.
const props = defineProps({
  modelValue: { type: Object, default: null },
  deshabilitado: { type: Boolean, default: false },
})
const emit = defineEmits(['update:modelValue'])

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
  if (texto.value.trim().length < 2) {
    pedido++
    resultados.value = []
    cerrar()
    return
  }
  temporizador = setTimeout(buscar, 300)
}

async function buscar() {
  const mio = ++pedido
  try {
    const lista = await buscarClientes(texto.value.trim())
    if (mio !== pedido) return
    resultados.value = lista
    activo.value = lista.length ? 0 : -1
    abierta.value = true
    if (!lista.length) mensaje.value = 'No se encontró ese cliente.'
  } catch (e) {
    if (mio === pedido) mensaje.value = mensajeError(e)
  }
}

function mover(paso) {
  if (!resultados.value.length) return
  abierta.value = true
  activo.value = (activo.value + paso + resultados.value.length) % resultados.value.length
}

function elegir(cliente) {
  emit('update:modelValue', cliente)
  texto.value = ''
  resultados.value = []
  mensaje.value = ''
  cerrar()
}

function alEnter() {
  if (abierta.value && resultados.value[activo.value]) elegir(resultados.value[activo.value])
}
</script>

<template>
  <div class="relative">
    <label for="buscar-cliente" class="mb-1.5 block text-sm font-semibold">Cliente</label>

    <div v-if="props.modelValue" class="flex items-center justify-between gap-3 rounded-lg border border-mist-200 bg-mist-50 px-3.5 py-2.5">
      <div class="min-w-0">
        <p class="truncate font-semibold">{{ props.modelValue.nombre_cliente }}</p>
        <p v-if="props.modelValue.identificacion" class="text-sm text-mist-600">{{ props.modelValue.identificacion }}</p>
      </div>
      <button
        type="button"
        class="shrink-0 text-sm font-semibold text-plum-600 hover:text-plum-700 disabled:opacity-60"
        :disabled="deshabilitado"
        @click="emit('update:modelValue', null)"
      >
        Quitar
      </button>
    </div>

    <template v-else>
      <input
        id="buscar-cliente"
        v-model="texto"
        type="text"
        role="combobox"
        autocomplete="off"
        class="campo"
        placeholder="Consumidor final — busca por nombre o cédula"
        :disabled="deshabilitado"
        :aria-expanded="abierta"
        aria-controls="lista-clientes"
        :aria-activedescendant="activo >= 0 ? `cliente-${activo}` : undefined"
        @input="alEscribir"
        @keydown.enter.prevent="alEnter"
        @keydown.down.prevent="mover(1)"
        @keydown.up.prevent="mover(-1)"
        @keydown.esc="cerrar"
        @blur="cerrar"
      />
      <p v-if="mensaje" class="mt-1 text-sm text-crimson-700">{{ mensaje }}</p>

      <ul
        v-show="abierta && resultados.length"
        id="lista-clientes"
        role="listbox"
        class="absolute z-20 mt-1 max-h-64 w-full overflow-y-auto rounded-xl border border-mist-200 bg-white shadow-lg"
      >
        <li
          v-for="(c, i) in resultados"
          :id="`cliente-${i}`"
          :key="c.id_cliente"
          role="option"
          :aria-selected="i === activo"
          :class="['cursor-pointer px-4 py-2.5', i === activo ? 'bg-plum-100' : 'hover:bg-mist-50']"
          @mousedown.prevent="elegir(c)"
          @mousemove="activo = i"
        >
          <p class="font-semibold">{{ c.nombre_cliente }}</p>
          <p v-if="c.identificacion" class="text-sm text-mist-600">{{ c.identificacion }}</p>
        </li>
      </ul>
    </template>
  </div>
</template>