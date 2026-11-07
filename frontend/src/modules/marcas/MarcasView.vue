<script setup>
import CatalogoSimple from '@/components/CatalogoSimple.vue'
</script>

<template>
  <CatalogoSimple
    titulo="Marcas"
    descripcion="Marcas de los productos."
    singular="marca"
    plural="marcas"
    ruta="marcas"
    campo="nombre_marca"
    id-campo="id_marcas"
    modulo="marcas"
    catalogo="marcas"
  />
</template>