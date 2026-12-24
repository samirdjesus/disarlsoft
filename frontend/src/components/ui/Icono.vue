<script setup>
import { computed } from 'vue'
import { ICONOS } from '@/components/ui/iconos'

// Ícono decorativo: el texto que lo acompaña (o el aria-label del botón) dice qué es.
const props = defineProps({
  nombre: { type: String, required: true },
})

const trazos = computed(() => ICONOS[props.nombre] ?? [])
</script>

<template>
  <svg
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    stroke-width="1.8"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
    focusable="false"
  >
    <path v-for="(d, i) in trazos" :key="i" :d="d" />
  </svg>
</template>
