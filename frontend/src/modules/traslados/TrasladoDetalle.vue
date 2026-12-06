<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { useAvisos } from '@/composables/useAvisos'
import { formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import { fechaCorta, hoyISO } from '@/modules/ventas/fechas'
import { CLASES_TONO } from '@/modules/inventario/inventario'
import { anularTraslado, consultarTraslado, recibirTraslado } from './api'
import { ESTADOS_TRASLADO, resumenRecepcion } from './traslados'

// Un traslado. En tránsito: el destino lo recibe (escribiendo lo que llegó si no llegó todo)
// y el origen lo puede anular. Recibido o anulado: solo consulta.

const props = defineProps({ idTraslado: { type: Number, required: true } })
const emit = defineEmits(['volver', 'cambio'])

const auth = useAuthStore()
const { aviso, avisar } = useAvisos(8000)

const traslado = ref(null)
const error = ref('')
const enTransito = computed(() => traslado.value?.estado === 'en_transito')
const operaEn = (id) => auth.usuario?.es_admin || auth.almacenes.some((a) => a.id_almacen === id)
const puedeRecibir = computed(() => enTransito.value && auth.can('traslados', 'editar') && operaEn(traslado.value.id_almacen_destino))
const puedeAnular = computed(() => enTransito.value && auth.can('traslados', 'eliminar') && operaEn(traslado.value.id_almacen_origen))

const recibidos = reactive({}) // id_producto → cantidad escrita (vacío = llegó completo)
const observacion = ref('')
const resumen = computed(() => resumenRecepcion(traslado.value?.detalles, recibidos))

async function cargar() {
  try {
    traslado.value = await consultarTraslado(props.idTraslado)
    error.value = ''
  } catch (e) {
    error.value = mensajeError(e)
  }
}
watch(() => props.idTraslado, cargar, { immediate: true })

const fecha = (valor) => {
  const d = new Date(valor)
  return Number.isNaN(d.getTime()) ? '' : `${fechaCorta(hoyISO(d))} ${d.toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' })}`
}

// ── Recibir ──
const confirmando = ref(false)
const anulando = ref(false)
const motivo = ref('')
const errorModal = ref('')
const enviando = ref(false)

function abrirRecepcion() {
  errorModal.value = resumen.value.error ?? ''
  if (resumen.value.error) return
  confirmando.value = true
}

async function recibir() {
  if (resumen.value.conDiferencia && observacion.value.trim().length < 5) {
    errorModal.value = 'Llegó menos de lo enviado: explica la diferencia (al menos 5 caracteres).'
    return
  }
  enviando.value = true
  errorModal.value = ''
  try {
    const datos = {
      observacion: observacion.value.trim() || null,
      recibidos: Object.entries(recibidos)
        .filter(([, v]) => v !== '' && v !== null && v !== undefined)
        .map(([id, v]) => ({ id_producto: Number(id), cantidad_recibida: Number(v) })),
    }
    const r = await recibirTraslado(props.idTraslado, datos)
    traslado.value = r
    confirmando.value = false
    avisar(r.con_diferencia
      ? `Traslado recibido con ${r.con_diferencia} producto(s) incompletos (faltaron ${formatoNumero(r.unidades_faltantes)} unidades).`
      : 'Traslado recibido completo. Las existencias ya están en este almacén.')
    emit('cambio')
  } catch (e) {
    errorModal.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}

async function anular() {
  if (motivo.value.trim().length < 5) {
    errorModal.value = 'Explica por qué se anula (al menos 5 caracteres).'
    return
  }
  enviando.value = true
  errorModal.value = ''
  try {
    traslado.value = await anularTraslado(props.idTraslado, motivo.value.trim())
    anulando.value = false
    avisar('Traslado anulado. Lo enviado volvió al almacén de origen.')
    emit('cambio')
  } catch (e) {
    errorModal.value = mensajeError(e)
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div>
    <button type="button" class="text-sm font-semibold text-plum-600 hover:text-plum-700" @click="emit('volver')">← Volver a los traslados</button>
    <p v-if="error" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <template v-if="traslado">
      <div class="mt-3 flex flex-wrap items-start justify-between gap-4">
        <div>
          <h1 class="flex flex-wrap items-center gap-3 text-3xl font-bold tracking-tight">
            Traslado TRAS-{{ traslado.id_traslado }}
            <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[ESTADOS_TRASLADO[traslado.estado]?.tono]">{{ ESTADOS_TRASLADO[traslado.estado]?.texto }}</span>
          </h1>
          <p class="mt-1.5 text-lg"><span class="font-semibold">{{ traslado.almacen_origen?.nombre }}</span> → <span class="font-semibold">{{ traslado.almacen_destino?.nombre }}</span></p>
          <p class="text-sm text-mist-600">Despachado el {{ fecha(traslado.fecha_despacho ?? traslado.created_at) }} por {{ traslado.usuario?.nombre ?? '—' }}</p>
          <p v-if="traslado.observaciones" class="text-sm text-mist-600">{{ traslado.observaciones }}</p>
          <p v-if="traslado.estado === 'recibido'" class="text-sm text-mist-600">
            Recibido el {{ fecha(traslado.fecha_recepcion) }} por {{ traslado.recibio?.nombre ?? '—' }}<template v-if="traslado.observacion_recepcion">: {{ traslado.observacion_recepcion }}</template>
          </p>
          <p v-if="traslado.estado === 'anulado'" class="text-sm text-mist-600">Anulado el {{ fecha(traslado.fecha_anulacion) }} por {{ traslado.anulo?.nombre ?? '—' }}: {{ traslado.motivo_anulacion }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
          <button v-if="puedeAnular" type="button" class="btn-secundario" @click="(anulando = true), (motivo = ''), (errorModal = '')">Anular</button>
          <button v-if="puedeRecibir" type="button" class="btn-primario" @click="abrirRecepcion">Confirmar recepción</button>
        </div>
      </div>

      <p v-if="aviso" role="status" class="mt-5 rounded-lg bg-jade-100 px-4 py-3 text-sm text-jade-700">{{ aviso }}</p>
      <p v-if="errorModal && !confirmando && !anulando" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorModal }}</p>
      <p v-if="puedeRecibir" class="mt-5 rounded-lg bg-plum-100 px-4 py-3 text-sm">
        Cuenta lo que llegó. Si llegó todo, confirma sin escribir nada; si falta algo, escribe en «Recibido» la cantidad que sí llegó.
      </p>
      <p v-else-if="enTransito && !operaEn(traslado.id_almacen_destino)" class="mt-5 rounded-lg bg-honey-100 px-4 py-3 text-sm text-honey-700">
        En tránsito: lo recibe el almacén {{ traslado.almacen_destino?.nombre }}.
      </p>

      <div class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white">
        <table class="w-full text-left text-sm">
          <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
            <tr>
              <th scope="col" class="px-4 py-3 font-semibold">Producto</th>
              <th scope="col" class="px-4 py-3 text-right font-semibold">Enviado</th>
              <th v-if="puedeRecibir || traslado.estado === 'recibido'" scope="col" class="px-4 py-3 text-right font-semibold">Recibido</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-mist-100">
            <tr v-for="d in traslado.detalles" :key="d.id_detalle">
              <td class="px-4 py-2.5">
                <p class="font-semibold">{{ d.nombre_producto }}</p>
                <p class="text-xs text-mist-600">{{ d.producto?.cod_producto }}<template v-if="d.producto?.tam_producto"> · {{ d.producto.tam_producto }}</template></p>
              </td>
              <td class="whitespace-nowrap px-4 py-2.5 text-right">{{ formatoNumero(d.cantidad) }}</td>
              <td v-if="puedeRecibir" class="px-4 py-2.5 text-right">
                <label :for="`rec-${d.id_producto}`" class="sr-only">Cantidad recibida de {{ d.nombre_producto }}</label>
                <input
                  :id="`rec-${d.id_producto}`"
                  v-model="recibidos[d.id_producto]"
                  type="number" min="0" :max="Number(d.cantidad)" step="any" inputmode="decimal"
                  :placeholder="formatoNumero(d.cantidad)"
                  class="campo ml-auto w-24 py-1.5 text-right"
                />
              </td>
              <td v-else-if="traslado.estado === 'recibido'" class="whitespace-nowrap px-4 py-2.5 text-right">
                <span :class="{ 'font-semibold text-crimson-700': Number(d.cantidad_recibida) < Number(d.cantidad) }">{{ formatoNumero(d.cantidad_recibida) }}</span>
                <span v-if="Number(d.cantidad_recibida) < Number(d.cantidad)" class="block text-xs text-crimson-700">faltaron {{ formatoNumero(d.cantidad - d.cantidad_recibida) }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <ModalDialog :abierto="confirmando" titulo="Confirmar recepción" ancho="max-w-md" @cerrar="!enviando && (confirmando = false)">
      <form id="form-recibir" class="space-y-3 text-sm" @submit.prevent="recibir">
        <p v-if="!resumen.conDiferencia">Llegó todo lo enviado. Entra al inventario de <span class="font-semibold">{{ traslado?.almacen_destino?.nombre }}</span>.</p>
        <p v-else class="rounded-lg bg-honey-100 px-4 py-3 text-honey-700">
          {{ resumen.conDiferencia }} producto(s) llegaron incompletos: faltan {{ formatoNumero(resumen.faltantes) }} unidades. Entra solo lo recibido; la diferencia queda registrada.
        </p>
        <FormField id="obs-recepcion" :etiqueta="resumen.conDiferencia ? 'Explica la diferencia' : 'Observación (opcional)'">
          <textarea id="obs-recepcion" v-model="observacion" rows="2" maxlength="300" class="campo"></textarea>
        </FormField>
        <p v-if="errorModal" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-crimson-700">{{ errorModal }}</p>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="confirmando = false">Volver</button>
        <button type="submit" form="form-recibir" class="btn-primario" :disabled="enviando">{{ enviando ? 'Guardando…' : 'Sí, recibir' }}</button>
      </template>
    </ModalDialog>

    <ModalDialog :abierto="anulando" titulo="Anular el traslado" ancho="max-w-md" @cerrar="!enviando && (anulando = false)">
      <form id="form-anular-traslado" class="space-y-3" @submit.prevent="anular">
        <p class="text-sm">Lo enviado vuelve a las existencias de {{ traslado?.almacen_origen?.nombre }}. El traslado queda en el historial como anulado.</p>
        <p v-if="errorModal" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorModal }}</p>
        <FormField id="motivo-traslado" etiqueta="Motivo">
          <textarea id="motivo-traslado" v-model="motivo" rows="3" maxlength="300" class="campo"></textarea>
        </FormField>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="anulando = false">Volver</button>
        <button
          type="submit"
          form="form-anular-traslado"
          class="inline-flex items-center justify-center rounded-lg bg-crimson-700 px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
          :disabled="enviando"
        >{{ enviando ? 'Anulando…' : 'Sí, anular' }}</button>
      </template>
    </ModalDialog>
  </div>
</template>
