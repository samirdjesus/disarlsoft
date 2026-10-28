<script setup>
import { onMounted, ref, watch } from 'vue'

const props = defineProps({
  abierto: { type: Boolean, default: false },
  titulo: { type: String, required: true },
  ancho: { type: String, default: 'max-w-2xl' },
})
const emit = defineEmits(['cerrar'])

const dialogo = ref(null)

// Se usa el <dialog> nativo: el navegador atrapa el foco y cierra con Escape.
function sincronizar() {
  const d = dialogo.value
  if (!d) return
  if (props.abierto && !d.open) d.showModal()
  else if (!props.abierto && d.open) d.close()
}

watch(() => props.abierto, sincronizar, { flush: 'post' })
onMounted(sincronizar)

// Un clic sobre el fondo oscuro llega al propio <dialog>
function clicEnFondo(evento) {
  if (evento.target === dialogo.value) emit('cerrar')
}
</script>

<template>
  <dialog
    ref="dialogo"
    :class="[
      'm-auto max-h-[90vh] w-[calc(100%-2rem)] rounded-2xl border border-mist-200 bg-white p-0 text-ink-900 shadow-xl backdrop:bg-ink-900/50 open:flex open:flex-col',
      ancho,
    ]"
    @close="emit('cerrar')"
    @click="clicEnFondo"
  >
    <header class="flex items-center justify-between gap-4 border-b border-mist-100 px-6 py-4">
      <h2 class="text-lg font-bold">{{ titulo }}</h2>
      <button type="button" class="text-sm font-semibold text-plum-600 hover:text-plum-700" @click="emit('cerrar')">
        Cerrar
      </button>
    </header>

    <div class="overflow-y-auto px-6 py-5">
      <slot />
    </div>

    <footer v-if="$slots.pie" class="flex flex-wrap justify-end gap-3 border-t border-mist-100 px-6 py-4">
      <slot name="pie" />
    </footer>
  </dialog>
</template>