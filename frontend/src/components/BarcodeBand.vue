<script setup>
// Franja de código de barras: el motivo de marca de Disarlsoft.
// Los números alternan ancho de barra y de espacio; el patrón es fijo para que
// la franja se vea igual en cada carga.
const patron = [3, 1, 2, 1, 4, 1, 1, 3, 2, 1, 3, 1, 2, 4, 1, 2, 1, 1, 3, 2, 1, 4, 1, 2, 3, 1, 1, 2, 4, 1, 3, 1, 2, 1, 2, 3, 1, 1, 4, 2, 1, 3]

const ancho = patron.reduce((suma, n) => suma + n, 0)

let x = 0
const barras = patron
  .map((n, i) => {
    const barra = { x, ancho: n, esBarra: i % 2 === 0 }
    x += n
    return barra
  })
  .filter((b) => b.esBarra)
</script>

<template>
  <svg :viewBox="`0 0 ${ancho} 10`" preserveAspectRatio="none" aria-hidden="true" focusable="false">
    <rect v-for="b in barras" :key="b.x" :x="b.x" y="0" :width="b.ancho" height="10" fill="currentColor" />
  </svg>
</template>