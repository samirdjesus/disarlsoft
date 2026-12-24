<script setup>
import { computed, ref, watch } from 'vue'
import http, { mensajeError } from '@/api/http'
import { RouterLink } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { MENU, accesosRapidos } from '@/config/menu'
import Icono from '@/components/ui/Icono.vue'

const auth = useAuthStore()

const alertas = ref([])
const cargando = ref(false)
const error = ref('')

// Lo más usado, según lo que puede abrir cada persona
const accesos = computed(() => accesosRapidos(MENU, auth.can))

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

    <!-- Accesos rápidos: botones grandes, cómodos también en pantallas táctiles -->
    <nav v-if="accesos.length" class="mt-6" aria-labelledby="titulo-accesos">
      <h2 id="titulo-accesos" class="sr-only">Accesos rápidos</h2>
      <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
        <li v-for="a in accesos" :key="a.ruta">
          <RouterLink
            :to="a.ruta"
            class="flex h-full items-center gap-3 rounded-xl border p-4 transition-colors"
            :class="a.ruta === '/ventas/vender' ? 'border-plum-600 bg-plum-600 text-white hover:bg-plum-700' : 'border-mist-200 bg-white hover:border-plum-600 hover:bg-plum-100'"
          >
            <span class="grid size-11 shrink-0 place-items-center rounded-lg" :class="a.ruta === '/ventas/vender' ? 'bg-white/15' : 'bg-plum-100 text-plum-700'">
              <Icono :nombre="a.icono" class="size-6" />
            </span>
            <span class="min-w-0">
              <span class="block text-xs opacity-75">{{ a.grupo }}</span>
              <span class="block font-semibold leading-tight">{{ a.nombre }}</span>
            </span>
          </RouterLink>
        </li>
      </ul>
    </nav>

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

    <p v-else-if="!accesos.length" class="mt-8 text-mist-600">Usa el menú de la izquierda para entrar a tus módulos.</p>
  </div>
</template>