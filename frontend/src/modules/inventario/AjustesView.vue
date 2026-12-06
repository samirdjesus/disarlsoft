<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import { useListado } from '@/composables/useListado'
import { formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import { fechaCorta, hoyISO } from '@/modules/ventas/fechas'
import SelectorAlmacen from './SelectorAlmacen.vue'
import AjusteFormModal from './AjusteFormModal.vue'
import { anularAjuste, aprobarAjuste, listarMotivosAjuste, rechazarAjuste } from './api'
import { CLASES_TONO, ESTADOS_AJUSTE, puedeResolverAjuste, stockTrasAjuste } from './inventario'

const auth = useAuthStore()
const { aviso, errorAccion, avisar } = useAvisos()

const puedeSolicitar = computed(() => auth.can('inventario.ajustes', 'crear'))
const puedeAprobar = computed(() => auth.can('inventario.ajustes', 'aprobar'))

const listado = useListado('inventario/ajustes', { id_almacen: '', estado: 'pendiente', producto: '' })
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado

watch(() => filtros.id_almacen, () => listado.aplicarFiltros())

// Nombres de los motivos: la lista vive en el servidor (App\Services\Inventario::MOTIVOS_AJUSTE)
const motivoTexto = ref({})
onMounted(async () => {
  try {
    motivoTexto.value = Object.fromEntries((await listarMotivosAjuste()).map((m) => [m.codigo, m.nombre]))
  } catch {
    // Sin la lista se muestra el código del motivo
  }
})

const fecha = (valor) => {
  const d = new Date(valor)
  return Number.isNaN(d.getTime()) ? '' : `${fechaCorta(hoyISO(d))} ${d.toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' })}`
}

const esMio = (a) => a.id_usuario_solicita === auth.usuario?.id_usuario
const puedeResolver = (a) => puedeResolverAjuste(a, auth.usuario, puedeAprobar.value)

// ── Nueva solicitud ──
const formAbierto = ref(false)
function alCrear(ajuste) {
  formAbierto.value = false
  avisar(`Solicitud AJ-${ajuste.id_ajuste} enviada. Queda pendiente de aprobación.`)
  filtros.estado = 'pendiente'
  listado.aplicarFiltros()
}

// ── Aprobar / rechazar ──
const resolviendo = ref(null) // { ajuste, accion: 'aprobar' | 'rechazar' }
const comentario = ref('')
const errorResolver = ref('')
const enviando = ref(false)

function abrirResolver(ajuste, accion) {
  resolviendo.value = { ajuste, accion }
  comentario.value = ''
  errorResolver.value = ''
}

async function confirmarResolver() {
  const { ajuste, accion } = resolviendo.value
  if (accion === 'rechazar' && comentario.value.trim().length < 3) {
    errorResolver.value = 'Indica por qué se rechaza.'
    return
  }
  enviando.value = true
  errorResolver.value = ''
  try {
    if (accion === 'aprobar') {
      const r = await aprobarAjuste(ajuste.id_ajuste, comentario.value.trim() || null)
      avisar(`Ajuste AJ-${ajuste.id_ajuste} aprobado: «${ajuste.producto?.nombre_producto}» quedó en ${formatoNumero(r.stock_nuevo)}.`)
    } else {
      await rechazarAjuste(ajuste.id_ajuste, comentario.value.trim())
      avisar(`Ajuste AJ-${ajuste.id_ajuste} rechazado.`)
    }
    resolviendo.value = null
    listado.cargar()
  } catch (e) {
    errorResolver.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}

async function anular(ajuste) {
  errorAccion.value = ''
  try {
    await anularAjuste(ajuste.id_ajuste)
    avisar(`Solicitud AJ-${ajuste.id_ajuste} anulada.`)
    listado.cargar()
  } catch (e) {
    errorAccion.value = mensajeError(e)
  }
}
</script>

<template>
  <div>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">Ajustes de inventario</h1>
        <p class="mt-1.5 max-w-2xl text-mist-600">
          Para corregir existencias por daños, pérdidas o errores. Cada ajuste lo solicita una persona y lo aprueba otra; todo queda registrado.
        </p>
      </div>
      <button v-if="puedeSolicitar" type="button" class="btn-primario" @click="formAbierto = true">Solicitar ajuste</button>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
    <p v-if="errorAccion" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorAccion }}</p>

    <form class="mt-6 grid gap-3 sm:grid-cols-3" role="search" @submit.prevent="listado.aplicarFiltros">
      <div>
        <label for="f-estado" class="mb-1.5 block text-sm font-semibold">Estado</label>
        <select id="f-estado" v-model="filtros.estado" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todos</option>
          <option v-for="(e, clave) in ESTADOS_AJUSTE" :key="clave" :value="clave">{{ e.texto }}s</option>
        </select>
      </div>
      <SelectorAlmacen v-if="auth.almacenes.length > 1" v-model="filtros.id_almacen" todos />
      <div>
        <label for="f-producto" class="mb-1.5 block text-sm font-semibold">Producto</label>
        <input id="f-producto" v-model="filtros.producto" type="search" class="campo" placeholder="Nombre o código" autocomplete="off" @input="listado.buscarConRetraso" />
      </div>
    </form>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <div v-else-if="!cargando && filas.length === 0" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <p class="font-semibold">{{ filtros.estado === 'pendiente' ? 'No hay ajustes pendientes de aprobación.' : 'No hay ajustes con estos filtros.' }}</p>
    </div>

    <ul v-else class="mt-6 space-y-3" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <li v-for="a in filas" :key="a.id_ajuste" class="rounded-xl border border-mist-200 bg-white p-4 sm:p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p class="text-sm text-mist-600">
              AJ-{{ a.id_ajuste }} · {{ fecha(a.created_at) }}<template v-if="auth.almacenes.length > 1"> · {{ a.almacen?.nombre }}</template>
            </p>
            <p class="mt-0.5 text-lg font-bold">
              <span :class="a.tipo === 'positivo' ? 'text-jade-700' : 'text-crimson-700'">{{ a.tipo === 'positivo' ? '+' : '−' }}{{ formatoNumero(a.cantidad) }}</span>
              {{ a.producto?.nombre_producto }}
            </p>
            <p class="text-xs text-mist-600">{{ a.producto?.cod_producto }}<template v-if="a.producto?.tam_producto"> · {{ a.producto.tam_producto }}</template></p>
          </div>
          <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[ESTADOS_AJUSTE[a.estado]?.tono ?? 'mist']">
            {{ ESTADOS_AJUSTE[a.estado]?.texto ?? a.estado }}
          </span>
        </div>

        <dl class="mt-3 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2 lg:grid-cols-4">
          <div>
            <dt class="text-mist-600">Motivo</dt>
            <dd class="font-semibold">{{ motivoTexto[a.motivo] ?? a.motivo }}</dd>
          </div>
          <div>
            <dt class="text-mist-600">Solicitó</dt>
            <dd class="font-semibold">{{ a.solicitante?.nombre ?? '—' }}<template v-if="esMio(a)"> (tú)</template></dd>
          </div>
          <div v-if="a.estado === 'pendiente'">
            <dt class="text-mist-600">Existencias hoy → si se aprueba</dt>
            <dd class="font-semibold">
              {{ formatoNumero(a.stock_actual ?? 0) }} →
              <span :class="{ 'text-crimson-700': stockTrasAjuste(a.stock_actual, a.tipo, a.cantidad) < 0 }">{{ formatoNumero(stockTrasAjuste(a.stock_actual, a.tipo, a.cantidad)) }}</span>
            </dd>
          </div>
          <div v-else-if="a.estado === 'aprobado'">
            <dt class="text-mist-600">Existencias</dt>
            <dd class="font-semibold">{{ formatoNumero(a.stock_anterior) }} → {{ formatoNumero(a.stock_nuevo) }}</dd>
          </div>
          <div v-if="a.resolvio">
            <dt class="text-mist-600">{{ a.estado === 'anulado' ? 'Anuló' : 'Resolvió' }}</dt>
            <dd class="font-semibold">{{ a.resolvio.nombre }} <span class="font-normal text-mist-600">· {{ fecha(a.fecha_resolucion) }}</span></dd>
          </div>
        </dl>

        <p class="mt-3 rounded-lg bg-mist-50 px-3 py-2 text-sm">{{ a.observacion }}</p>
        <p v-if="a.comentario_resolucion" class="mt-2 text-sm text-mist-600">Comentario: {{ a.comentario_resolucion }}</p>

        <div v-if="a.estado === 'pendiente'" class="mt-4 flex flex-wrap justify-end gap-2">
          <button v-if="esMio(a) && puedeSolicitar" type="button" class="btn-secundario" @click="anular(a)">
            Anular solicitud<span class="sr-only"> AJ-{{ a.id_ajuste }}</span>
          </button>
          <template v-if="puedeResolver(a)">
            <button type="button" class="btn-secundario" @click="abrirResolver(a, 'rechazar')">Rechazar<span class="sr-only"> AJ-{{ a.id_ajuste }}</span></button>
            <button type="button" class="btn-primario" @click="abrirResolver(a, 'aprobar')">Aprobar<span class="sr-only"> AJ-{{ a.id_ajuste }}</span></button>
          </template>
          <p v-else-if="puedeAprobar && esMio(a)" class="self-center text-sm text-mist-600">Otra persona debe aprobar tu solicitud.</p>
        </div>
      </li>
    </ul>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="ajustes" @cambiar="listado.irA" />
    </div>

    <AjusteFormModal :abierto="formAbierto" :id-almacen-inicial="filtros.id_almacen" @cerrar="formAbierto = false" @creado="alCrear" />

    <ModalDialog
      :abierto="!!resolviendo"
      :titulo="resolviendo?.accion === 'aprobar' ? 'Aprobar ajuste' : 'Rechazar ajuste'"
      ancho="max-w-md"
      @cerrar="!enviando && (resolviendo = null)"
    >
      <form v-if="resolviendo" id="form-resolver" class="space-y-4" @submit.prevent="confirmarResolver">
        <p v-if="resolviendo.accion === 'aprobar'" class="text-sm">
          Se {{ resolviendo.ajuste.tipo === 'positivo' ? 'sumarán' : 'restarán' }}
          <span class="font-bold">{{ formatoNumero(resolviendo.ajuste.cantidad) }}</span> unidades de
          <span class="font-semibold">{{ resolviendo.ajuste.producto?.nombre_producto }}</span>.
          Las existencias pasan de {{ formatoNumero(resolviendo.ajuste.stock_actual ?? 0) }} a
          {{ formatoNumero(stockTrasAjuste(resolviendo.ajuste.stock_actual, resolviendo.ajuste.tipo, resolviendo.ajuste.cantidad)) }}.
        </p>
        <p v-else class="text-sm">Las existencias no cambian. Quien lo solicitó verá tu comentario.</p>
        <p v-if="errorResolver" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorResolver }}</p>
        <FormField id="comentario" :etiqueta="resolviendo.accion === 'aprobar' ? 'Comentario (opcional)' : 'Motivo del rechazo'">
          <textarea id="comentario" v-model="comentario" rows="3" maxlength="300" class="campo"></textarea>
        </FormField>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="resolviendo = null">Cancelar</button>
        <button type="submit" form="form-resolver" class="btn-primario" :disabled="enviando">
          {{ enviando ? 'Guardando…' : resolviendo?.accion === 'aprobar' ? 'Sí, aprobar' : 'Rechazar ajuste' }}
        </button>
      </template>
    </ModalDialog>
  </div>
</template>
