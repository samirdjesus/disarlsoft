<script setup>
import { computed, ref, watch } from 'vue'
import http, { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()

const alertas = ref([])
const cargando = ref(false)
const error = ref('')

const puedeVerInventario = computed(() => auth.can('inventario.consulta', 'ver'))
const primerNombre = computed(() => auth.usuario?.nombre?.split(' ')[0] ?? '')
const saludo = computed(() => {
  const hora = new Date().getHours()
  if (hora < 12) return 'Buenos días'
  return hora < 19 ? 'Buenas tardes' : 'Buenas noches'
})

const formatoNumero = new Intl.NumberFormat('es-CO', { maximumFractionDigits: 2 })

async function cargarAlertas() {
  if (!puedeVerInventario.value || !auth.almacenActivo) return

  cargando.value = true
  error.value = ''
  try {
    const { data } = await http.get('inventario/alertas', {
      params: { id_almacen: auth.almacenActivo.id_almacen },
    })
    alertas.value = data
  } catch (e) {
    error.value = mensajeError(e)
  } finally {
    cargando.value = false
  }
}

// Se vuelve a consultar cada vez que cambia el almacén activo
watch(() => auth.almacenActivo?.id_almacen, cargarAlertas, { immediate: true })
</script>

<template>
  <div>
    <h1 class="text-3xl font-bold tracking-tight">{{ saludo }}, {{ primerNombre }}</h1>
    <p v-if="auth.almacenActivo" class="mt-1.5 text-mist-600">
      Estás trabajando en {{ auth.almacenActivo.nombre }}.
    </p>

    <section v-if="puedeVerInventario" class="mt-8" aria-labelledby="titulo-alertas">
      <h2 id="titulo-alertas" class="text-lg font-semibold">Productos por reponer</h2>

      <p v-if="error" role="alert" class="mt-3 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">
        {{ error }}
      </p>

      <p v-else-if="cargando" class="mt-3 text-mist-600">Consultando existencias…</p>

      <div v-else-if="alertas.length === 0" class="mt-3 rounded-xl border border-mist-200 bg-white px-6 py-8">
        <p class="font-semibold">Ningún producto está por debajo del mínimo.</p>
        <p class="mt-1 text-mist-600">
          Cuando las existencias de un producto lleguen a su mínimo, aparecerá aquí.
        </p>
      </div>

      <div v-else class="mt-3 overflow-x-auto rounded-xl border border-mist-200 bg-white">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
            <tr>
              <th scope="col" class="px-4 py-3 font-semibold">Código</th>
              <th scope="col" class="px-4 py-3 font-semibold">Producto</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Existencias</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Mínimo</th>
              <th scope="col" class="px-4 py-3 font-semibold">Estado</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-mist-100">
            <tr v-for="a in alertas" :key="a.id">
              <td class="px-4 py-3">{{ a.producto.cod_producto }}</td>
              <td class="px-4 py-3 font-semibold">
                {{ a.producto.nombre_producto }}
                <span v-if="a.producto.tam_producto" class="font-normal text-mist-600">{{ a.producto.tam_producto }}</span>
              </td>
              <td class="px-4 py-3 text-right">{{ formatoNumero.format(Number(a.stock_actual)) }}</td>
              <td class="px-4 py-3 text-right">{{ formatoNumero.format(Number(a.stock_minimo)) }}</td>
              <td class="px-4 py-3">
                <span
                  v-if="Number(a.stock_actual) <= 0"
                  class="rounded-full bg-crimson-100 px-2.5 py-1 text-xs font-semibold text-crimson-700"
                >
                  Agotado
                </span>
                <span v-else class="rounded-full bg-honey-100 px-2.5 py-1 text-xs font-semibold text-honey-700">
                  Bajo el mínimo
                </span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <p v-else class="mt-8 text-mist-600">Usa el menú de la izquierda para entrar a tus módulos.</p>
  </div>
</template>