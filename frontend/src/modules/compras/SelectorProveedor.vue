<script setup>
import { onMounted, ref } from 'vue'
import { mensajeError } from '@/api/http'
import { listarProveedores } from './api'

// Desplegable de proveedores activos. Con `todos`, agrega la opción de no filtrar (valor '').
defineProps({
  id: { type: String, default: 'f-proveedor' },
  todos: { type: Boolean, default: false },
  deshabilitado: { type: Boolean, default: false },
})
const modelo = defineModel({ type: [Number, String], default: '' })

const proveedores = ref([])
const error = ref('')

onMounted(async () => {
  try {
    proveedores.value = await listarProveedores()
  } catch (e) {
    error.value = mensajeError(e)
  }
})
</script>

<template>
  <div>
    <label :for="id" class="mb-1.5 block text-sm font-semibold">Proveedor</label>
    <select :id="id" v-model="modelo" class="campo" :disabled="deshabilitado" :aria-invalid="!!error">
      <option v-if="todos" value="">Todos los proveedores</option>
      <option v-else value="" disabled>Elige el proveedor</option>
      <option v-for="p in proveedores" :key="p.id_proveedor" :value="p.id_proveedor">{{ p.nombre_proveedor }}</option>
    </select>
    <p v-if="error" class="mt-1 text-sm text-crimson-700">{{ error }}</p>
  </div>
</template>
