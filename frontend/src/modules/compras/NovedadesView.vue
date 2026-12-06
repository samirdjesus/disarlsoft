<script setup>
import { computed, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import { useListado } from '@/composables/useListado'
import { formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import { fechaCorta, hoyISO } from '@/modules/ventas/fechas'
import SelectorAlmacen from '@/modules/inventario/SelectorAlmacen.vue'
import { CLASES_TONO } from '@/modules/inventario/inventario'
import SelectorProveedor from './SelectorProveedor.vue'
import { resolverNovedad } from './api'
import { ESTADOS_NOVEDAD, TIPOS_NOVEDAD, accionesNovedad } from './compras'

// Novedades de compra: sobrantes y faltantes que quedaron al recibir una factura con orden.
// Ingresar siempre SUMA al inventario (el sobrante se acepta; el faltante llegó después).
// Descartar no mueve existencias.

const auth = useAuthStore()
const router = useRouter()
const { aviso, avisar } = useAvisos(6000)
const puedeResolver = computed(() => auth.can('compras.novedades', 'crear'))

const listado = useListado('novedades', { estado: 'pendiente', tipo: '', id_almacen: '', id_proveedor: '' })
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado
watch(() => [filtros.id_almacen, filtros.id_proveedor], () => listado.aplicarFiltros())

const fecha = (valor) => {
  const d = new Date(valor)
  return Number.isNaN(d.getTime()) ? '' : fechaCorta(hoyISO(d))
}

// ── Resolver ──
const resolviendo = ref(null)
const accion = ref('ingresar')
const nota = ref('')
const errorResolver = ref('')
const enviando = ref(false)

function abrir(n) {
  resolviendo.value = n
  accion.value = 'ingresar'
  nota.value = ''
  errorResolver.value = ''
}

async function confirmar() {
  if (nota.value.trim().length < 5) {
    errorResolver.value = 'Explica cómo se resolvió (al menos 5 caracteres).'
    return
  }
  enviando.value = true
  errorResolver.value = ''
  try {
    const n = resolviendo.value
    await resolverNovedad(n.id_novedad, accion.value, nota.value.trim())
    avisar(accion.value === 'ingresar'
      ? `Se sumaron ${formatoNumero(n.cantidad)} unidades de «${n.producto?.nombre_producto}» al inventario.`
      : `Novedad de «${n.producto?.nombre_producto}» descartada; las existencias no cambiaron.`)
    resolviendo.value = null
    listado.cargar()
  } catch (e) {
    errorResolver.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div>
    <h1 class="text-3xl font-bold tracking-tight">Novedades de compra</h1>
    <p class="mt-1.5 max-w-2xl text-mist-600">
      Diferencias entre la factura y la orden que no entraron al inventario: productos facturados de más (sobrantes) y pedidos que no llegaron (faltantes).
    </p>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>

    <form class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" role="search" @submit.prevent="listado.aplicarFiltros">
      <div>
        <label for="f-estado" class="mb-1.5 block text-sm font-semibold">Estado</label>
        <select id="f-estado" v-model="filtros.estado" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todas</option>
          <option v-for="(e, clave) in ESTADOS_NOVEDAD" :key="clave" :value="clave">{{ e.texto }}s</option>
        </select>
      </div>
      <div>
        <label for="f-tipo" class="mb-1.5 block text-sm font-semibold">Tipo</label>
        <select id="f-tipo" v-model="filtros.tipo" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todos</option>
          <option v-for="(t, clave) in TIPOS_NOVEDAD" :key="clave" :value="clave">{{ t.texto }}s</option>
        </select>
      </div>
      <SelectorProveedor v-model="filtros.id_proveedor" todos />
      <SelectorAlmacen v-if="auth.almacenes.length > 1" v-model="filtros.id_almacen" todos />
    </form>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <div v-else-if="!cargando && filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <p class="font-semibold">{{ filtros.estado === 'pendiente' ? 'No hay novedades pendientes.' : 'No hay novedades con estos filtros.' }}</p>
    </div>

    <ul v-else class="mt-6 space-y-3" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <li v-for="n in filas" :key="n.id_novedad" class="rounded-xl border border-mist-200 bg-white p-4 sm:p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p class="text-sm text-mist-600">
              NOV-{{ n.id_novedad }} · {{ fecha(n.created_at) }} · {{ n.factura?.proveedor?.nombre_proveedor }}<template v-if="auth.almacenes.length > 1"> · {{ n.factura?.almacen?.nombre }}</template>
            </p>
            <p class="mt-0.5 text-lg font-bold">
              <span :class="n.tipo === 'sobrante' ? 'text-honey-700' : 'text-crimson-700'">{{ TIPOS_NOVEDAD[n.tipo]?.texto }} de {{ formatoNumero(n.cantidad) }}</span>
              · {{ n.producto?.nombre_producto }}
            </p>
            <p class="text-xs text-mist-600">
              {{ n.producto?.cod_producto }} · {{ TIPOS_NOVEDAD[n.tipo]?.ayuda }} ·
              <button v-if="auth.can('compras.facturas')" type="button" class="font-semibold text-plum-600 hover:text-plum-700" @click="router.push({ path: '/compras/facturas', query: { factura: n.id_factura } })">factura {{ n.factura?.numero_factura }}</button>
              <template v-else>factura {{ n.factura?.numero_factura }}</template>
              <template v-if="n.orden"> · orden {{ n.orden.numero_orden }}</template>
            </p>
          </div>
          <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[ESTADOS_NOVEDAD[n.estado]?.tono]">{{ ESTADOS_NOVEDAD[n.estado]?.texto }}</span>
        </div>

        <p v-if="n.estado !== 'pendiente'" class="mt-3 rounded-lg bg-mist-50 px-3 py-2 text-sm">
          {{ n.usuario_resuelve?.nombre ?? '—' }}<template v-if="n.fecha_resolucion"> · {{ fecha(n.fecha_resolucion) }}</template>: {{ n.nota }}
        </p>

        <div v-else-if="puedeResolver" class="mt-4 flex justify-end">
          <button type="button" class="btn-primario" @click="abrir(n)">Resolver<span class="sr-only"> NOV-{{ n.id_novedad }}</span></button>
        </div>
      </li>
    </ul>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="novedades" @cambiar="listado.irA" />
    </div>

    <ModalDialog :abierto="!!resolviendo" titulo="Resolver novedad" ancho="max-w-md" @cerrar="!enviando && (resolviendo = null)">
      <form v-if="resolviendo" id="form-novedad" class="space-y-4" @submit.prevent="confirmar">
        <p class="text-sm">
          {{ TIPOS_NOVEDAD[resolviendo.tipo]?.texto }} de <span class="font-bold">{{ formatoNumero(resolviendo.cantidad) }}</span>
          unidades de <span class="font-semibold">{{ resolviendo.producto?.nombre_producto }}</span> (factura {{ resolviendo.factura?.numero_factura }}).
        </p>
        <fieldset class="space-y-2">
          <legend class="mb-1.5 text-sm font-semibold">¿Qué pasó?</legend>
          <label v-for="(texto, clave) in accionesNovedad(resolviendo.tipo)" :key="clave" class="flex items-start gap-2 rounded-lg border border-mist-200 px-3 py-2.5 text-sm">
            <input v-model="accion" type="radio" name="accion-novedad" :value="clave" class="mt-0.5 size-4 accent-plum-600" />
            <span>
              <span class="font-semibold">{{ texto }}</span>
              <span class="block text-mist-600">{{ clave === 'ingresar' ? `Suma ${formatoNumero(resolviendo.cantidad)} a las existencias (movimiento NOV-${resolviendo.id_novedad}).` : 'Las existencias no cambian.' }}</span>
            </span>
          </label>
        </fieldset>
        <p v-if="errorResolver" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorResolver }}</p>
        <FormField id="nota-novedad" etiqueta="Nota" ayuda="Por ejemplo: «El proveedor lo envió el 5 de diciembre» o «Se devolvió con el transportador».">
          <textarea id="nota-novedad" v-model="nota" rows="3" maxlength="300" class="campo" aria-describedby="nota-novedad-ayuda"></textarea>
        </FormField>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="resolviendo = null">Cancelar</button>
        <button type="submit" form="form-novedad" class="btn-primario" :disabled="enviando">{{ enviando ? 'Guardando…' : 'Confirmar' }}</button>
      </template>
    </ModalDialog>
  </div>
</template>
