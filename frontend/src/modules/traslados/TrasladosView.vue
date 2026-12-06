<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import { useListado } from '@/composables/useListado'
import { mensajeError } from '@/api/http'
import { formatoNumero } from '@/utils/formato'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import { fechaCorta } from '@/modules/ventas/fechas'
import { CLASES_TONO } from '@/modules/inventario/inventario'
import NuevoTraslado from './NuevoTraslado.vue'
import TrasladoDetalle from './TrasladoDetalle.vue'
import { misBorradores } from './api'
import { ESTADOS_TRASLADO } from './traslados'

// Traslados entre almacenes. ?traslado=<id> abre uno; ?nuevo=1 empieza uno nuevo y ?borrador=<id>
// sigue armando uno sin despachar (guardado en la base de datos).
// La vista "Por recibir" muestra lo que viene en camino hacia mis almacenes.

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const { aviso, avisar } = useAvisos(8000)

const puedeDespachar = computed(() => auth.can('traslados', 'crear'))
const idTraslado = computed(() => Number(route.query.traslado) || null)
const idBorrador = computed(() => Number(route.query.borrador) || null)
const armando = computed(() => puedeDespachar.value && (route.query.nuevo === '1' || !!idBorrador.value))

const listado = useListado('traslados', { por_recibir: 1, estado: '', id_almacen_origen: '', id_almacen_destino: '' }, 20, { inmediato: false })
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado

// Mis traslados sin despachar
const borradores = ref([])
const errorBorradores = ref('')
async function cargarBorradores() {
  if (!puedeDespachar.value) return
  try {
    borradores.value = await misBorradores()
    errorBorradores.value = ''
  } catch (e) {
    errorBorradores.value = mensajeError(e)
  }
}

watch([idTraslado, armando], ([id, a]) => {
  if (!id && !a) {
    listado.cargar()
    cargarBorradores()
  }
}, { immediate: true })
watch(() => [filtros.id_almacen_origen, filtros.id_almacen_destino], () => listado.aplicarFiltros())

function verPestana(porRecibir) {
  filtros.por_recibir = porRecibir ? 1 : ''
  filtros.estado = ''
  listado.aplicarFiltros()
}

const ir = (query) => router.push({ query })

// El primer guardado crea el borrador: la dirección pasa a apuntar a él (sobrevive a recargar)
function alCrearBorrador(id) {
  if (idBorrador.value !== id) router.replace({ query: { borrador: id } })
}

function alDespachar(t) {
  avisar(`Traslado TRAS-${t.id_traslado} despachado hacia ${t.almacen_destino?.nombre}. Queda en tránsito hasta que lo reciban.`)
  router.replace({ query: { traslado: t.id_traslado } })
}
</script>

<template>
  <NuevoTraslado v-if="armando" :id-borrador="idBorrador" @volver="ir({})" @creado="alCrearBorrador" @despachado="alDespachar" />
  <div v-else-if="idTraslado">
    <p v-if="aviso" role="status" class="mb-4 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
    <TrasladoDetalle :id-traslado="idTraslado" @volver="ir({})" />
  </div>

  <div v-else>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">Traslados</h1>
        <p class="mt-1.5 max-w-2xl text-mist-600">
          Mercancía que se mueve entre almacenes. Sale del origen al despacharla y entra al destino cuando allá confirman que llegó.
        </p>
      </div>
      <button v-if="puedeDespachar" type="button" class="btn-primario" @click="ir({ nuevo: 1 })">Nuevo traslado</button>
    </div>

    <p v-if="errorBorradores" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorBorradores }}</p>
    <section v-if="borradores.length" class="mt-6 rounded-xl border border-honey-700/30 bg-honey-100 p-4" aria-labelledby="titulo-borradores">
      <h2 id="titulo-borradores" class="font-bold text-honey-700">Sin despachar ({{ borradores.length }})</h2>
      <ul class="mt-2 space-y-2">
        <li v-for="b in borradores" :key="b.id_traslado" class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-white px-4 py-3 text-sm">
          <span>
            <span class="font-semibold">{{ b.almacen_origen?.nombre }} → {{ b.almacen_destino?.nombre ?? 'sin destino' }}</span>
            <span class="text-mist-600"> · {{ b.detalles_count }} producto(s), {{ formatoNumero(b.unidades) }} unidades</span>
          </span>
          <button type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="ir({ borrador: b.id_traslado })">
            Continuar<span class="sr-only"> el traslado de {{ b.almacen_origen?.nombre }}</span>
          </button>
        </li>
      </ul>
    </section>

    <div class="mt-6 flex flex-wrap gap-2" role="tablist" aria-label="Qué traslados ver">
      <button
        type="button" role="tab" :aria-selected="!!filtros.por_recibir"
        class="rounded-full px-4 py-2 text-sm font-semibold" :class="filtros.por_recibir ? 'bg-plum-600 text-white' : 'bg-mist-100 text-ink-900 hover:bg-mist-200'"
        @click="verPestana(true)"
      >Por recibir en mis almacenes</button>
      <button
        type="button" role="tab" :aria-selected="!filtros.por_recibir"
        class="rounded-full px-4 py-2 text-sm font-semibold" :class="!filtros.por_recibir ? 'bg-plum-600 text-white' : 'bg-mist-100 text-ink-900 hover:bg-mist-200'"
        @click="verPestana(false)"
      >Todos</button>
    </div>

    <form v-if="!filtros.por_recibir" class="mt-4 grid gap-3 sm:grid-cols-3" role="search" @submit.prevent="listado.aplicarFiltros">
      <div>
        <label for="f-estado" class="mb-1.5 block text-sm font-semibold">Estado</label>
        <select id="f-estado" v-model="filtros.estado" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todos</option>
          <template v-for="(e, clave) in ESTADOS_TRASLADO" :key="clave"><option v-if="clave !== 'borrador'" :value="clave">{{ e.texto }}</option></template>
        </select>
      </div>
      <div v-if="auth.almacenes.length > 1">
        <label for="f-origen" class="mb-1.5 block text-sm font-semibold">Origen</label>
        <select id="f-origen" v-model="filtros.id_almacen_origen" class="campo">
          <option value="">Cualquiera</option>
          <option v-for="a in auth.almacenes" :key="a.id_almacen" :value="a.id_almacen">{{ a.nombre }}</option>
        </select>
      </div>
      <div v-if="auth.almacenes.length > 1">
        <label for="f-destino" class="mb-1.5 block text-sm font-semibold">Destino</label>
        <select id="f-destino" v-model="filtros.id_almacen_destino" class="campo">
          <option value="">Cualquiera</option>
          <option v-for="a in auth.almacenes" :key="a.id_almacen" :value="a.id_almacen">{{ a.nombre }}</option>
        </select>
      </div>
    </form>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <div v-else-if="!cargando && filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <p class="font-semibold">{{ filtros.por_recibir ? 'No viene nada en camino hacia tus almacenes.' : 'No hay traslados con estos filtros.' }}</p>
    </div>

    <div v-else class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
          <tr>
            <th scope="col" class="px-4 py-3 font-semibold">Traslado</th>
            <th scope="col" class="px-4 py-3 font-semibold">Origen → destino</th>
            <th scope="col" class="px-4 py-3 text-right font-semibold">Unidades</th>
            <th scope="col" class="px-4 py-3 font-semibold">Estado</th>
            <th scope="col" class="px-4 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-mist-100">
          <tr v-for="t in filas" :key="t.id_traslado">
            <td class="whitespace-nowrap px-4 py-3">
              <p class="font-semibold">TRAS-{{ t.id_traslado }}</p>
              <p class="text-xs text-mist-600">{{ fechaCorta(t.fecha_traslado) }} · {{ t.usuario?.nombre }}</p>
            </td>
            <td class="px-4 py-3">{{ t.almacen_origen?.nombre }} → {{ t.almacen_destino?.nombre }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              {{ formatoNumero(t.unidades_enviadas) }}
              <span class="block text-xs text-mist-600">{{ t.detalles_count }} producto(s)</span>
              <span v-if="t.estado === 'recibido' && Number(t.unidades_recibidas) < Number(t.unidades_enviadas)" class="block text-xs font-semibold text-crimson-700">
                llegaron {{ formatoNumero(t.unidades_recibidas) }}
              </span>
            </td>
            <td class="px-4 py-3">
              <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[ESTADOS_TRASLADO[t.estado]?.tono]">{{ ESTADOS_TRASLADO[t.estado]?.texto }}</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              <button type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="ir({ traslado: t.id_traslado })">
                {{ filtros.por_recibir && auth.can('traslados', 'editar') ? 'Recibir' : 'Ver' }}<span class="sr-only"> el traslado TRAS-{{ t.id_traslado }}</span>
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="traslados" @cambiar="listado.irA" />
    </div>
  </div>
</template>
