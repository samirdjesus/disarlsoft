<script setup>
defineProps({
  pagina: { type: Number, required: true },
  ultima: { type: Number, required: true },
  total: { type: Number, required: true },
  nombre: { type: String, default: 'registros' },
})
defineEmits(['cambiar'])
</script>

<template>
  <div class="flex flex-wrap items-center justify-between gap-3 text-sm">
    <p class="text-mist-600">{{ total }} {{ nombre }}. Página {{ pagina }} de {{ ultima }}.</p>
    <div class="flex gap-2">
      <button type="button" class="btn-secundario" :disabled="pagina <= 1" @click="$emit('cambiar', pagina - 1)">
        Anterior
      </button>
      <button type="button" class="btn-secundario" :disabled="pagina >= ultima" @click="$emit('cambiar', pagina + 1)">
        Siguiente
      </button>
    </div>
  </div>
</template>