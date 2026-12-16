<script setup>
import { computed, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import { useListado } from '@/composables/useListado'
import { formatoMoneda } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import PaginationBar from '@/components/ui/PaginationBar.vue'
import { fechaCorta, hoyISO } from '@/modules/ventas/fechas'
import SelectorAlmacen from '@/modules/inventario/SelectorAlmacen.vue'
import { CLASES_TONO } from '@/modules/inventario/inventario'
import { abrirComprobante, candidatasPago, rechazarPago, revisarTransferencias, validarPago } from './api'
import { ESTADOS_PAGO } from './pagos'

// Pagos por transferencia. Los que se validan solos con la notificación del banco no requieren nada;
// aquí se atienden los dudosos, los pendientes que tardan y los no validados: quien tiene permiso
// revisa la cuenta en el banco y valida o rechaza con una nota. Nadie valida lo que registró él mismo
// (salvo un administrador): el servidor lo exige.

const auth = useAuthStore()
const { aviso, errorAccion, avisar } = useAvisos(8000)
const puedeAprobar = computed(() => auth.can('pagos.transferencias', 'aprobar'))

const listado = useListado('pagos-transferencia', { estado: 'dudoso', id_almacen: '', fecha_desde: '', fecha_hasta: '' })
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado
watch(() => [filtros.id_almacen, filtros.fecha_desde, filtros.fecha_hasta], () => listado.aplicarFiltros())

const fechaHora = (valor) => {
  const d = new Date(valor)
  return Number.isNaN(d.getTime()) ? '' : `${fechaCorta(hoyISO(d))} ${d.toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' })}`
}
const esMio = (p) => p.id_usuario_solicita === auth.usuario?.id_usuario
const resoluble = (p) => puedeAprobar.value && ['pendiente', 'dudoso', 'no_validado'].includes(p.estado) && (!esMio(p) || auth.usuario?.es_admin)

const revisando = ref(false)
async function revisarAhora() {
  revisando.value = true
  errorAccion.value = ''
  try {
    const r = await revisarTransferencias()
    avisar(r.aviso ?? `Revisado: ${r.validados} validado(s), ${r.dudosos} dudoso(s), ${r.vencidos} vencido(s).`)
    listado.cargar()
  } catch (e) {
    errorAccion.value = mensajeError(e)
  } finally {
    revisando.value = false
  }
}

async function verComprobante(p) {
  errorAccion.value = ''
  try {
    await abrirComprobante(p.id_pago)
  } catch (e) {
    errorAccion.value = mensajeError(e)
  }
}

// ── Validar / rechazar ──
const resolviendo = ref(null) // { pago, accion }
const nota = ref('')
const candidatas = ref([])
const elegida = ref('')
const errorModal = ref('')
const enviando = ref(false)

async function abrir(pago, accion) {
  resolviendo.value = { pago, accion }
  nota.value = ''
  elegida.value = ''
  candidatas.value = []
  errorModal.value = ''
  if (accion === 'validar') {
    try {
      candidatas.value = await candidatasPago(pago.id_pago)
      const exacta = candidatas.value.filter((n) => Number(n.valor) === Number(pago.valor) && n.firma_valida)
      if (exacta.length === 1) elegida.value = exacta[0].id_notificacion
    } catch (e) {
      errorModal.value = mensajeError(e)
    }
  }
}

async function confirmar() {
  const { pago, accion } = resolviendo.value
  if (nota.value.trim().length < 5) {
    errorModal.value = accion === 'validar' ? 'Escribe cómo verificaste el pago (al menos 5 caracteres).' : 'Escribe por qué se rechaza (al menos 5 caracteres).'
    return
  }
  enviando.value = true
  errorModal.value = ''
  try {
    if (accion === 'validar') {
      const r = await validarPago(pago.id_pago, nota.value.trim(), elegida.value || null)
      avisar(`Pago validado. La venta N.º ${r.venta?.doc_venta ?? ''} quedó cerrada: el cajero puede entregar la mercancía.`)
    } else {
      await rechazarPago(pago.id_pago, nota.value.trim())
      avisar('Pago rechazado. El cajero debe cobrar de otra forma o cancelar la venta.')
    }
    resolviendo.value = null
    listado.cargar()
  } catch (e) {
    errorModal.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div>
    <div class="flex flex-wrap items-start justify-between gap-4">
      <div>
        <h1 class="text-3xl font-bold tracking-tight">Pagos por transferencia</h1>
        <p class="mt-1.5 max-w-3xl text-mist-600">
          Se validan solos cuando llega la notificación de Bancolombia con firma válida. Aquí se revisan los dudosos y los que no llegan:
          verifica en la cuenta del banco y valida o rechaza con una nota.
        </p>
      </div>
      <button type="button" class="btn-secundario" :disabled="revisando" @click="revisarAhora">{{ revisando ? 'Revisando…' : 'Revisar el correo ahora' }}</button>
    </div>

    <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
    <p v-if="errorAccion" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorAccion }}</p>

    <form class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4" role="search" @submit.prevent="listado.aplicarFiltros">
      <div>
        <label for="f-estado" class="mb-1.5 block text-sm font-semibold">Estado</label>
        <select id="f-estado" v-model="filtros.estado" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todos</option>
          <option v-for="(e, clave) in ESTADOS_PAGO" :key="clave" :value="clave">{{ e.corto }}</option>
        </select>
      </div>
      <div>
        <label for="f-desde" class="mb-1.5 block text-sm font-semibold">Desde</label>
        <input id="f-desde" v-model="filtros.fecha_desde" type="date" class="campo" />
      </div>
      <div>
        <label for="f-hasta" class="mb-1.5 block text-sm font-semibold">Hasta</label>
        <input id="f-hasta" v-model="filtros.fecha_hasta" type="date" class="campo" />
      </div>
      <SelectorAlmacen v-if="auth.almacenes.length > 1" v-model="filtros.id_almacen" todos />
    </form>

    <p v-if="error" role="alert" class="mt-6 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>
    <div v-else-if="!cargando && !filas.length" class="mt-6 rounded-xl border border-mist-200 bg-white px-6 py-10">
      <p class="font-semibold">{{ filtros.estado === 'dudoso' ? 'No hay pagos dudosos por revisar.' : 'No hay pagos con estos filtros.' }}</p>
    </div>

    <ul v-else class="mt-6 space-y-3" :class="{ 'opacity-60': cargando }" :aria-busy="cargando">
      <li v-for="p in filas" :key="p.id_pago" class="rounded-xl border border-mist-200 bg-white p-4 sm:p-5">
        <div class="flex flex-wrap items-start justify-between gap-3">
          <div>
            <p class="text-sm text-mist-600">
              {{ fechaHora(p.created_at) }} · {{ p.solicito?.nombre }}<template v-if="esMio(p)"> (tú)</template><template v-if="auth.almacenes.length > 1"> · {{ p.almacen?.nombre }}</template>
            </p>
            <p class="mt-0.5 text-lg font-bold">
              {{ formatoMoneda(p.valor) }}
              <span class="text-base font-normal text-mist-600">
                · {{ p.venta?.doc_venta ? `Venta N.º ${p.venta.doc_venta}` : 'Venta sin cerrar' }} · {{ p.venta?.cliente?.nombre_cliente ?? 'Sin cliente' }}
              </span>
            </p>
          </div>
          <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[ESTADOS_PAGO[p.estado]?.tono]">{{ ESTADOS_PAGO[p.estado]?.corto }}</span>
        </div>

        <p v-if="p.motivo" class="mt-3 rounded-lg bg-mist-50 px-3 py-2 text-sm">{{ p.motivo }}</p>
        <p v-if="p.notificacion" class="mt-2 text-sm text-mist-600">
          Notificación: {{ formatoMoneda(p.notificacion.valor) }} de {{ p.notificacion.pagador }} · {{ fechaHora(p.notificacion.transferencia_at) }}
        </p>
        <p v-if="p.valido" class="mt-2 text-sm text-mist-600">
          {{ p.estado === 'validado' ? 'Validado' : 'Rechazado' }} a mano por {{ p.valido.nombre }}: {{ p.nota_validacion }}
        </p>

        <div class="mt-4 flex flex-wrap justify-end gap-2">
          <button v-if="p.tiene_comprobante" type="button" class="btn-secundario" @click="verComprobante(p)">Ver comprobante</button>
          <template v-if="resoluble(p)">
            <button v-if="p.estado !== 'no_validado'" type="button" class="btn-secundario" @click="abrir(p, 'rechazar')">Rechazar</button>
            <button type="button" class="btn-primario" @click="abrir(p, 'validar')">Validar</button>
          </template>
          <p v-else-if="puedeAprobar && esMio(p) && ['pendiente', 'dudoso', 'no_validado'].includes(p.estado)" class="self-center text-sm text-mist-600">
            Otra persona debe validar un pago que registraste tú.
          </p>
        </div>
      </li>
    </ul>

    <div v-if="!error && total > 0" class="mt-4">
      <PaginationBar :pagina="pagina" :ultima="ultimaPagina" :total="total" nombre="pagos" @cambiar="listado.irA" />
    </div>

    <ModalDialog :abierto="!!resolviendo" :titulo="resolviendo?.accion === 'validar' ? 'Validar pago' : 'Rechazar pago'" ancho="max-w-lg" @cerrar="!enviando && (resolviendo = null)">
      <form v-if="resolviendo" id="form-resolver-pago" class="space-y-4" @submit.prevent="confirmar">
        <p class="text-sm">
          Transferencia por <span class="font-bold">{{ formatoMoneda(resolviendo.pago.valor) }}</span>
          de la venta de {{ resolviendo.pago.venta?.cliente?.nombre_cliente ?? 'un cliente sin registrar' }}.
        </p>
        <template v-if="resolviendo.accion === 'validar'">
          <p class="rounded-lg bg-honey-100 px-3 py-2 text-sm text-honey-700">
            Verifica en la app o la sucursal virtual de Bancolombia que el dinero entró a la cuenta antes de validar. Al validar, la venta se cierra y descuenta el inventario.
          </p>
          <fieldset v-if="candidatas.length">
            <legend class="mb-1.5 text-sm font-semibold">Notificación que lo respalda (opcional)</legend>
            <label v-for="n in candidatas" :key="n.id_notificacion" class="mb-1.5 flex items-start gap-2 rounded-lg border border-mist-200 px-3 py-2 text-sm">
              <input v-model="elegida" type="radio" name="notificacion" :value="n.id_notificacion" class="mt-0.5 size-4 accent-plum-600" />
              <span>
                <span class="font-semibold">{{ formatoMoneda(n.valor) }}</span> de {{ n.pagador }} · {{ fechaHora(n.transferencia_at) }}
                <span v-if="!n.firma_valida" class="block text-xs font-semibold text-crimson-700">Sin firma válida del banco: verifica en la cuenta.</span>
              </span>
            </label>
            <label class="flex items-center gap-2 text-sm"><input v-model="elegida" type="radio" name="notificacion" value="" class="size-4 accent-plum-600" /> Ninguna (lo verifiqué directamente en la cuenta)</label>
          </fieldset>
        </template>
        <p v-else class="text-sm">El pago queda como no validado. El cajero podrá cobrar de otra forma o cancelar la venta.</p>
        <p v-if="errorModal" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorModal }}</p>
        <FormField id="nota-pago" :etiqueta="resolviendo.accion === 'validar' ? '¿Cómo lo verificaste?' : 'Motivo del rechazo'">
          <textarea id="nota-pago" v-model="nota" rows="2" maxlength="300" class="campo"></textarea>
        </FormField>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="resolviendo = null">Cancelar</button>
        <button type="submit" form="form-resolver-pago" class="btn-primario" :disabled="enviando">
          {{ enviando ? 'Guardando…' : resolviendo?.accion === 'validar' ? 'Sí, validar' : 'Rechazar pago' }}
        </button>
      </template>
    </ModalDialog>
  </div>
</template>
