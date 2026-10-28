<script setup>
defineProps({
  id: { type: String, required: true },
  etiqueta: { type: String, required: true },
  error: { type: String, default: '' },
  ayuda: { type: String, default: '' },
})
</script>

<template>
  <div>
    <label :for="id" class="mb-1.5 block text-sm font-semibold">{{ etiqueta }}</label>
    <slot />
    <p v-if="error" :id="`${id}-error`" class="mt-1 text-sm text-crimson-700">{{ error }}</p>
    <p v-else-if="ayuda" :id="`${id}-ayuda`" class="mt-1 text-sm text-mist-600">{{ ayuda }}</p>
  </div>
</template>