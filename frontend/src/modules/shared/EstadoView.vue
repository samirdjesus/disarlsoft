<script setup>
import { computed } from 'vue'
import { RouterLink, useRoute } from 'vue-router'

const route = useRoute()

const contenido = computed(() => {
  switch (route.meta.estado) {
    case 'construccion':
      return {
        titulo: route.meta.titulo,
        texto: 'Esta pantalla todavía no está construida. Se agrega en uno de los siguientes pasos del desarrollo.',
        accion: false,
      }
    case 'sin-acceso':
      return {
        titulo: 'No tienes acceso a esta sección',
        texto: 'Tu rol no incluye este permiso. Si lo necesitas, pídele al administrador que lo active.',
        accion: true,
      }
    default:
      return {
        titulo: 'No encontramos esta página',
        texto: 'La dirección no existe o fue movida.',
        accion: true,
      }
  }
})
</script>

<template>
  <div class="rounded-xl border border-mist-200 bg-white px-6 py-10 sm:px-10">
    <h1 class="text-2xl font-bold tracking-tight">{{ contenido.titulo }}</h1>
    <p class="mt-2 max-w-prose text-mist-600">{{ contenido.texto }}</p>
    <RouterLink v-if="contenido.accion" to="/" class="btn-primario mt-6">Volver al inicio</RouterLink>
  </div>
</template>