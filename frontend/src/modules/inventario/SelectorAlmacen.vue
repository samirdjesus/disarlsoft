<script setup>
import { useAuthStore } from '@/stores/auth'

// Desplegable con los almacenes en los que el usuario puede operar.
// Con `todos`, agrega la opción de consultar todos a la vez (valor '').
defineProps({
  id: { type: String, default: 'f-almacen' },
  todos: { type: Boolean, default: false },
})
const modelo = defineModel({ type: [Number, String], default: '' })

const auth = useAuthStore()
</script>

<template>
  <div>
    <label :for="id" class="mb-1.5 block text-sm font-semibold">Almacén</label>
    <select :id="id" v-model="modelo" class="campo">
      <option v-if="todos" value="">Todos mis almacenes</option>
      <option v-for="a in auth.almacenes" :key="a.id_almacen" :value="a.id_almacen">{{ a.nombre }}</option>
    </select>
  </div>
</template>
