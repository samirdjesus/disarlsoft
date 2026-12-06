<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useListado } from '@/composables/useListado'
import { formatoMoneda, formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import { fechaCorta } from '@/modules/ventas/fechas'
import SelectorAlmacen from '@/modules/inventario/SelectorAlmacen.vue'
import { CLASES_TONO } from '@/modules/inventario/inventario'
import { comparativo, procesarFactura } from './api'
import { situacionRenglon } from './compras'

// Recibir compra: se compara la factura con su orden y se procesa.
// Entra al inventario lo que coincide (o todo, si es compra directa); lo facturado de más y lo que no
// llegó quedan como novedades. Lo que se ve aquí lo calcula el servidor con la misma regla que aplica.

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const puedeProcesar = computed(() => auth.can('compras.comparacion', 'crear'))
const idFactura = computed(() => Number(route.query.factura) || null)

const listado = useListado('facturas', { estado: 'registrada', id_almacen: '' }, 20, { inmediato: false })
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado
watch(() => filtros.id_almacen, () => listado.aplicarFiltros())

const datos = ref(null)
const errorComparativo = ref('')
const resultado = ref(null)

async function cargarComparativo(id) {
  datos.value = null
  errorComparativo.value = ''
  resultado.value = null
  if (!id) {
    listado.cargar()
    return
  }
  try {
    datos.value = await comparativo(id)
  } catch (e) {
    errorComparativo.value = mensajeError(e)
  }
}
watch(idFactura, cargarComparativo, { immediate: true })

const directa = computed(() => datos.value?.factura.tipo_compra === 'directa')
const resumen = computed(() => datos.value?.resumen ?? {})
const pendiente = computed(() => datos.value?.factura.estado === 'registrada')

// ── Procesar ──
const confirmando = ref(false)
const procesando = ref(false)
const errorProcesar = ref('')

async function procesar() {
  procesando.value = true
  errorProcesar.value = ''
  try {
    resultado.value = await procesarFactura(idFactura.value)
    confirmando.value = false
    const r = resultado.value
    datos.value = { ...datos.value, factura: { ...datos.value.factura, estado: 'procesada' } }
    resultado.value.texto = `Entraron ${formatoNumero(r.resumen.unidades_a_ingresar)} unidades al inventario (referencia ${r.referencia}).`
      + (r.novedades ? ` Quedaron ${r.novedades} novedad(es) por resolver.` : '')
  } catch (e) {
    errorProcesar.value = mensajeError(e)
  } finally {
    procesando.value = false
  }
}

const ir = (query) => router.push({ query })
</script>

<template>
  <!-- Comparativo de una factura -->
  <div v-if="idFactura">
    <button type="button" class="text-sm font-semibold text-plum-600 hover:text-plum-700" @click="ir({})">← Volver a las facturas por recibir</button>
    <p v-if="errorComparativo" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorComparativo }}</p>
    <p v-else-if="!datos" role="status" class="mt-5 text-mist-600">Cargando…</p>

    <template v-else>
      <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 class="text-3xl font-bold tracking-tight">Recibir factura {{ datos.factura.numero_factura }}</h1>
          <p class="mt-1.5 text-mist-600">
            {{ datos.factura.proveedor?.nombre_proveedor }} · {{ datos.factura.almacen?.nombre }} · {{ fechaCorta(datos.factura.fecha_factura) }} ·
            {{ directa ? 'Compra directa: todo lo facturado entra al inventario' : `Comparada con la orden ${datos.factura.orden?.numero_orden}` }}
          </p>
        </div>
        <div class="flex flex-wrap gap-2">
          <button type="button" class="btn-secundario" @click="router.push({ path: '/compras/facturas', query: { factura: idFactura } })">Ver factura</button>
          <button v-if="pendiente && puedeProcesar" type="button" class="btn-primario" @click="(confirmando = true), (errorProcesar = '')">Procesar e ingresar al inventario</button>
        </div>
      </div>

      <div v-if="resultado" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">
        {{ resultado.texto }}
        <button v-if="resultado.novedades && auth.can('compras.novedades')" type="button" class="ml-1 font-semibold underline" @click="router.push('/compras/novedades')">Ir a novedades</button>
      </div>
      <p v-else-if="!pendiente" class="mt-5 rounded-lg bg-mist-100 px-4 py-3 text-sm">Esta factura ya está {{ datos.factura.estado }}; el comparativo es solo de consulta.</p>

      <dl class="mt-6 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        <div class="rounded-lg border border-mist-200 bg-white px-3 py-2">
          <dt class="text-mist-600">Entran al inventario</dt>
          <dd class="text-xl font-bold">{{ formatoNumero(resumen.unidades_a_ingresar) }} u.</dd>
        </div>
        <div class="rounded-lg bg-jade-100 px-3 py-2 text-jade-700">
          <dt>Coinciden</dt>
          <dd class="text-xl font-bold">{{ resumen.coinciden }} <span class="text-sm font-semibold">de {{ resumen.productos }}</span></dd>
        </div>
        <div class="rounded-lg bg-honey-100 px-3 py-2 text-honey-700">
          <dt>Sobrantes</dt>
          <dd class="text-xl font-bold">{{ resumen.con_sobrante }} <span class="text-sm font-semibold">(+{{ formatoNumero(resumen.unidades_sobrantes) }} u.)</span></dd>
        </div>
        <div class="rounded-lg bg-crimson-100 px-3 py-2 text-crimson-700">
          <dt>Faltantes</dt>
          <dd class="text-xl font-bold">{{ resumen.con_faltante }} <span class="text-sm font-semibold">(−{{ formatoNumero(resumen.unidades_faltantes) }} u.)</span></dd>
        </div>
      </dl>
      <p v-if="resumen.con_cambio_precio" class="mt-3 rounded-lg bg-honey-100 px-4 py-3 text-sm text-honey-700">
        {{ resumen.con_cambio_precio }} producto(s) vienen facturados a un precio distinto del cotizado en la orden.
      </p>

      <div class="mt-4 overflow-x-auto rounded-xl border border-mist-200 bg-white">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
            <tr>
              <th scope="col" class="px-4 py-3 font-semibold">Producto</th>
              <th v-if="!directa" scope="col" class="px-4 py-3 text-right font-semibold">Pedido</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Facturado</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Entra</th>
              <th scope="col" class="px-4 py-3 font-semibold">Situación</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Precio factura</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Existencias hoy</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-mist-100">
            <tr v-for="f in datos.filas" :key="f.id_producto">
              <td class="px-4 py-2.5">
                <p class="font-semibold">{{ f.nombre_producto }}</p>
                <p class="text-xs text-mist-600">{{ f.cod_producto }}<template v-if="f.tam_producto"> · {{ f.tam_producto }}</template></p>
              </td>
              <td v-if="!directa" class="whitespace-nowrap px-4 py-2.5 text-right">{{ formatoNumero(f.pedida) }}</td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right">{{ formatoNumero(f.facturada) }}</td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right font-bold">{{ formatoNumero(f.a_ingresar) }}</td>
              <td class="whitespace-nowrap px-4 py-2.5">
                <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[situacionRenglon(f, directa).tono]">{{ situacionRenglon(f, directa).texto }}</span>
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right">
                {{ f.precio_compra === null ? '—' : formatoMoneda(f.precio_compra) }}
                <span v-if="f.diferencia_precio" class="block text-xs font-semibold" :class="f.diferencia_precio > 0 ? 'text-crimson-700' : 'text-jade-700'">
                  {{ f.diferencia_precio > 0 ? '+' : '−' }}{{ formatoMoneda(Math.abs(f.diferencia_precio)) }} vs. cotizado
                </span>
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right">{{ formatoNumero(f.stock_actual) }}</td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <ModalDialog :abierto="confirmando" titulo="Procesar la factura" ancho="max-w-md" @cerrar="!procesando && (confirmando = false)">
      <div class="space-y-3 text-sm">
        <p>
          Entrarán <span class="font-bold">{{ formatoNumero(resumen.unidades_a_ingresar) }}</span> unidades al inventario de
          <span class="font-semibold">{{ datos?.factura.almacen?.nombre }}</span>.
        </p>
        <p v-if="resumen.con_sobrante || resumen.con_faltante">
          Quedarán como novedades pendientes {{ resumen.con_sobrante }} sobrante(s) y {{ resumen.con_faltante }} faltante(s); no entran hasta resolverlas.
        </p>
        <p v-if="!directa" class="text-mist-600">La orden {{ datos?.factura.orden?.numero_orden }} quedará cerrada.</p>
        <p class="text-mist-600">No se puede deshacer: la factura ya no se podrá editar ni anular.</p>
        <p v-if="errorProcesar" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-crimson-700">{{ errorProcesar }}</p>
      </div>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="procesando" @click="confirmando = false">Volver</button>
        <button type="button" class="btn-primario" :disabled="procesando" @click="procesar">{{ procesando ? 'Procesando…' : 'Sí, procesar' }}</button>
      </template>
    </ModalDialog>
  </div>

  <!-- Facturas por recibir -->
  <div v-else>
    <h1 class="text-3xl font-bold tracking-tight">Recibir compra</h1>
    <p class="mt-1.5 max-w-2xl text-mist-600">
      Facturas registradas que aún no entran al inventario. Ábrelas para compararlas con su orden y procesarlas.
    </p>

    <div v-if="auth.almacenes.length > 1" class="mt-6 max-w-xs">
      <SelectorAlmacen v-model="filtros.id_almacen" todos />
    </div>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <div v-else-if="!cargando && filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <p class="font-semibold">No hay facturas por recibir.</p>
      <p class="mt-1 text-mist-600">Las facturas se registran en Compras → Facturas.</p>
    </div>

    <ul v-else class="mt-6 space-y-3" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <li v-for="f in filas" :key="f.id_factura" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-mist-200 bg-white p-4">
        <div>
          <p class="font-bold">Factura {{ f.numero_factura }} · {{ f.proveedor?.nombre_proveedor }}</p>
          <p class="text-sm text-mist-600">
            {{ fechaCorta(f.fecha_factura) }} · {{ f.detalles_count }} producto(s) · {{ formatoMoneda(f.total) }} ·
            {{ f.orden?.numero_orden ? `Orden ${f.orden.numero_orden}` : 'Compra directa' }}<template v-if="auth.almacenes.length > 1"> · {{ f.almacen?.nombre }}</template>
          </p>
        </div>
        <button type="button" class="btn-primario" :disabled="!f.detalles_count" @click="ir({ factura: f.id_factura })">
          {{ f.detalles_count ? 'Comparar y recibir' : 'Sin productos' }}<span class="sr-only"> la factura {{ f.numero_factura }}</span>
        </button>
      </li>
    </ul>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="facturas" @cambiar="listado.irA" />
    </div>
  </div>
</template>
