<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useListado } from '@/composables/useListado'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import { fechaCorta, hoyISO } from '@/modules/ventas/fechas'
import SelectorAlmacen from './SelectorAlmacen.vue'
import TomaConteo from './TomaConteo.vue'
import { abrirToma, alcancesToma } from './api'
import { CLASES_TONO, ESTADOS_TOMA, avanceToma, describirAlcance } from './inventario'

// Lista de tomas físicas. La toma elegida se abre con ?toma=<id> en la dirección,
// así el conteo sobrevive a recargar la página o a un corte de luz.

const route = useRoute()
const router = useRouter()
const auth = useAuthStore()

const puedeAbrir = computed(() => auth.can('inventario.tomas', 'crear'))
const idToma = computed(() => Number(route.query.toma) || null)

const listado = useListado('inventario/tomas', { id_almacen: '', estado: '' }, 20, { inmediato: !idToma.value })
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado

watch(() => filtros.id_almacen, () => listado.aplicarFiltros())
// Al volver del conteo a la lista, se recarga (pudo cerrarse o anularse)
watch(idToma, (id) => {
  if (!id) listado.cargar()
})

const verToma = (id) => router.push({ query: { toma: id } })
const volver = () => router.push({ query: {} })

const fecha = (valor) => {
  const d = new Date(valor)
  return Number.isNaN(d.getTime()) ? '' : fechaCorta(hoyISO(d))
}

// ── Abrir toma ──
const formAbierto = ref(false)
const form = reactive({ id_almacen: '', periodo: '', observaciones: '', id_linea: '', id_marca: '', id_proveedor: '' })
const alcances = ref({ lineas: [], marcas: [], proveedores: [] })
const errorForm = ref('')
const abriendo = ref(false)

function nuevaToma() {
  const hoy = hoyISO()
  Object.assign(form, { id_almacen: auth.almacenActivo?.id_almacen ?? '', periodo: hoy.slice(0, 7), observaciones: '', id_linea: '', id_marca: '', id_proveedor: '' })
  errorForm.value = ''
  formAbierto.value = true
  alcancesToma().then((a) => (alcances.value = a)).catch(() => {})
}

async function confirmarApertura() {
  if (!form.id_almacen) {
    errorForm.value = 'Elige el almacén.'
    return
  }
  abriendo.value = true
  errorForm.value = ''
  try {
    const toma = await abrirToma({
      ...form,
      periodo: form.periodo || null,
      observaciones: form.observaciones || null,
      id_linea: form.id_linea || null,
      id_marca: form.id_marca || null,
      id_proveedor: form.id_proveedor || null,
    })
    formAbierto.value = false
    verToma(toma.id_toma)
  } catch (e) {
    errorForm.value = mensajeError(e)
  } finally {
    abriendo.value = false
  }
}
</script>

<template>
  <TomaConteo v-if="idToma" :id-toma="idToma" @volver="volver" />

  <div v-else>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">Tomas de inventario</h1>
        <p class="mt-1.5 max-w-2xl text-mist-600">
          Conteo físico de la bodega. Se puede seguir vendiendo mientras se cuenta: al cerrar, las existencias se ajustan sin perder esas ventas.
        </p>
      </div>
      <button v-if="puedeAbrir" type="button" class="btn-primario" @click="nuevaToma">Abrir toma</button>
    </div>

    <form class="mt-6 grid gap-3 sm:grid-cols-3" role="search" @submit.prevent="listado.aplicarFiltros">
      <SelectorAlmacen v-if="auth.almacenes.length > 1" v-model="filtros.id_almacen" todos />
      <div>
        <label for="f-estado" class="mb-1.5 block text-sm font-semibold">Estado</label>
        <select id="f-estado" v-model="filtros.estado" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todas</option>
          <option v-for="(e, clave) in ESTADOS_TOMA" :key="clave" :value="clave">{{ e.texto }}s</option>
        </select>
      </div>
    </form>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <div v-else-if="!cargando && filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <p class="font-semibold">Todavía no hay tomas de inventario.</p>
      <p v-if="puedeAbrir" class="mt-1 text-mist-600">Abre una para empezar a contar la bodega.</p>
    </div>

    <div v-else class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
          <tr>
            <th scope="col" class="px-4 py-3 font-semibold">N.º</th>
            <th scope="col" class="px-4 py-3 font-semibold">Almacén</th>
            <th scope="col" class="px-4 py-3 font-semibold">Apertura</th>
            <th scope="col" class="px-4 py-3 font-semibold">Avance</th>
            <th scope="col" class="px-4 py-3 font-semibold">Estado</th>
            <th scope="col" class="px-4 py-3 font-semibold"><span class="sr-only">Acciones</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-mist-100">
          <tr v-for="t in filas" :key="t.id_toma">
            <td class="px-4 py-3 font-semibold">{{ t.id_toma }}</td>
            <td class="px-4 py-3">
              {{ t.almacen?.nombre }}
              <span v-if="t.periodo" class="block text-xs text-mist-600">Periodo {{ t.periodo }}</span>
              <span class="block text-xs" :class="t.linea || t.marca || t.proveedor ? 'font-semibold text-plum-700' : 'text-mist-600'">{{ describirAlcance(t) }}</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3">
              {{ fecha(t.fecha_apertura) }}
              <span class="block text-xs text-mist-600">{{ t.usuario_apertura?.nombre }}</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3">
              {{ t.contados }} / {{ t.total_productos }}
              <span class="text-mist-600">({{ avanceToma(t) }} %)</span>
            </td>
            <td class="px-4 py-3">
              <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[ESTADOS_TOMA[t.estado]?.tono]">{{ ESTADOS_TOMA[t.estado]?.texto }}</span>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
              <button type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="verToma(t.id_toma)">
                {{ t.estado === 'abierta' && puedeAbrir ? 'Contar' : 'Ver' }}<span class="sr-only"> la toma {{ t.id_toma }}</span>
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="tomas" @cambiar="listado.irA" />
    </div>

    <ModalDialog :abierto="formAbierto" titulo="Abrir toma de inventario" ancho="max-w-md" @cerrar="!abriendo && (formAbierto = false)">
      <form id="form-toma" class="space-y-4" @submit.prevent="confirmarApertura">
        <p class="text-sm text-mist-600">
          Se toma una foto de las existencias del almacén. Solo puede haber una toma abierta por almacén.
        </p>
        <p v-if="errorForm" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorForm }}</p>
        <SelectorAlmacen v-if="auth.almacenes.length > 1" id="toma-almacen" v-model="form.id_almacen" />
        <p v-else class="text-sm">Almacén: <span class="font-semibold">{{ auth.almacenActivo?.nombre }}</span></p>
        <fieldset class="rounded-lg border border-mist-200 p-3">
          <legend class="px-1 text-sm font-semibold">¿Contar solo una parte? (opcional)</legend>
          <p class="text-xs text-mist-600">Sin elegir nada se cuenta todo el almacén. Lo que elijas se combina (por ejemplo, una marca de un proveedor).</p>
          <div class="mt-2 grid gap-3">
            <FormField id="toma-linea" etiqueta="Línea">
              <select id="toma-linea" v-model="form.id_linea" class="campo">
                <option value="">Todas</option>
                <option v-for="l in alcances.lineas" :key="l.id_linea" :value="l.id_linea">{{ l.nombre_linea }}</option>
              </select>
            </FormField>
            <FormField id="toma-marca" etiqueta="Marca">
              <select id="toma-marca" v-model="form.id_marca" class="campo">
                <option value="">Todas</option>
                <option v-for="m in alcances.marcas" :key="m.id_marcas" :value="m.id_marcas">{{ m.nombre_marca }}</option>
              </select>
            </FormField>
            <FormField id="toma-proveedor" etiqueta="Proveedor">
              <select id="toma-proveedor" v-model="form.id_proveedor" class="campo">
                <option value="">Todos</option>
                <option v-for="p in alcances.proveedores" :key="p.id_proveedor" :value="p.id_proveedor">{{ p.nombre_proveedor }}</option>
              </select>
            </FormField>
          </div>
        </fieldset>
        <FormField id="toma-periodo" etiqueta="Periodo (opcional)" ayuda="Para agrupar las tomas, por ejemplo por mes.">
          <input id="toma-periodo" v-model="form.periodo" type="text" maxlength="20" class="campo" aria-describedby="toma-periodo-ayuda" />
        </FormField>
        <FormField id="toma-obs" etiqueta="Observaciones (opcional)">
          <textarea id="toma-obs" v-model="form.observaciones" rows="2" maxlength="300" class="campo"></textarea>
        </FormField>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="abriendo" @click="formAbierto = false">Cancelar</button>
        <button type="submit" form="form-toma" class="btn-primario" :disabled="abriendo">{{ abriendo ? 'Abriendo…' : 'Abrir toma' }}</button>
      </template>
    </ModalDialog>
  </div>
</template>
