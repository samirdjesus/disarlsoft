<script setup>
import { computed, ref, watch } from 'vue'
import { formatoMoneda } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import { CANALES_TRANSFERENCIA, MEDIOS_PAGO, calcularPago, faltaParaTransferencia, validaSolo } from './pagos'
import { prepararSonido } from '@/utils/sonido'

// Cobro de la venta: medio de pago (efectivo, transferencia o mixto), lo que paga el cliente y el
// cambio; si algún producto va por debajo del valor mínimo, pide el usuario y la contraseña de un
// administrador. Con transferencia (o mixto) se elige por dónde pagó (Addi, BOLD, Bancolombia, Nequi,
// Davivienda, Daviplata) y la foto del comprobante es obligatoria. Todos pagan a la llave de la cuenta
// Bancolombia y se validan solos con su notificación (o a mano si no llega). La mercancía se entrega solo cuando el pago se valida.
// No habla con el servidor: avisa con "confirmar" y la pantalla hace el cobro.

const props = defineProps({
  abierto: { type: Boolean, default: false },
  total: { type: Number, default: 0 },
  cobrando: { type: Boolean, default: false },
  error: { type: String, default: '' },
  requiereAutorizacion: { type: Boolean, default: false },
  productosBajoMinimo: { type: Array, default: () => [] }, // [{ nombre_producto, precio_final_unitario }]
  resultado: { type: Object, default: null }, // respuesta del servidor cuando el cobro salió bien
})
const emit = defineEmits(['cerrar', 'confirmar'])

const medio = ref('efectivo')
const canal = ref('')
const pago = ref('')
const transferencia = ref('')
const comprobante = ref(null)
const usuario = ref('')
const contrasena = ref('')

// Cada vez que se abre: efectivo, y el pago arranca en el total (cliente que paga exacto = solo Enter)
watch(
  () => props.abierto,
  (abierto) => {
    if (!abierto) return
    medio.value = 'efectivo'
    canal.value = ''
    pago.value = String(props.total)
    transferencia.value = ''
    comprobante.value = null
    usuario.value = ''
    contrasena.value = ''
  },
)

// En mixto, el efectivo arranca en lo que falta
watch(transferencia, () => {
  if (medio.value === 'mixto') pago.value = String(Math.max(0, props.total - (Number(transferencia.value) || 0)))
})

const calculo = computed(() =>
  calcularPago({ medio: medio.value, total: props.total, efectivo: pago.value, transferencia: transferencia.value }),
)
const faltaAutorizacion = computed(
  () => props.requiereAutorizacion && (!usuario.value.trim() || !contrasena.value),
)
const faltaTransferencia = computed(() => faltaParaTransferencia({ medio: medio.value, canal: canal.value, comprobante: comprobante.value }))
const puedeCobrar = computed(() => !props.cobrando && !calculo.value.error && !faltaTransferencia.value && !faltaAutorizacion.value)
const nombreCanal = computed(() => CANALES_TRANSFERENCIA[canal.value] ?? '')
const conTransferencia = computed(() => medio.value !== 'efectivo')

function alElegirArchivo(evento) {
  comprobante.value = evento.target.files?.[0] ?? null
}

function enviar() {
  if (!puedeCobrar.value) return
  prepararSonido() // el aviso de pago validado podrá sonar después
  emit('confirmar', {
    medioPago: medio.value,
    canalTransferencia: conTransferencia.value ? canal.value : null,
    pago: medio.value === 'transferencia' ? null : Number(pago.value),
    valorTransferencia: medio.value === 'mixto' ? Number(transferencia.value) : null,
    comprobante: conTransferencia.value ? comprobante.value : null,
    autorizacion: props.requiereAutorizacion
      ? { nom_usuario: usuario.value.trim(), contrasena: contrasena.value }
      : null,
  })
}

// No se puede cerrar a medias mientras el servidor procesa el cobro
function cerrar() {
  if (!props.cobrando) emit('cerrar')
}

const validadaAlCobrar = computed(() => props.resultado && props.resultado.medio_pago && props.resultado.medio_pago !== 'efectivo')
</script>

<template>
  <ModalDialog :abierto="abierto" :titulo="resultado ? 'Venta cobrada' : 'Cobrar venta'" ancho="max-w-lg" @cerrar="cerrar">
    <!-- Cobro exitoso -->
    <div v-if="resultado" class="space-y-4 text-center">
      <p class="text-sm font-semibold uppercase tracking-wide text-jade-700">
        {{ validadaAlCobrar ? 'Pago validado: entrega la mercancía' : 'Venta registrada' }}
      </p>
      <p class="text-4xl font-bold">N.º {{ resultado.doc_venta }}</p>
      <div v-if="resultado.cambio > 0 || !validadaAlCobrar" class="rounded-xl bg-mist-50 p-4">
        <p class="text-sm text-mist-600">Cambio para el cliente</p>
        <p class="text-3xl font-bold">{{ formatoMoneda(resultado.cambio) }}</p>
      </div>
      <ul v-if="resultado.advertencias?.length" class="space-y-1 rounded-lg bg-honey-100 p-3 text-left text-sm text-honey-700">
        <li v-for="(a, i) in resultado.advertencias" :key="i">{{ a.mensaje ?? a }}</li>
      </ul>
    </div>

    <!-- Cobro -->
    <form v-else id="form-cobro" class="space-y-5" @submit.prevent="enviar">
      <div class="rounded-xl bg-ink-900 p-5 text-white">
        <p class="text-sm text-ink-300">Total a pagar</p>
        <p class="text-4xl font-bold">{{ formatoMoneda(total) }}</p>
      </div>

      <fieldset>
        <legend class="mb-1.5 text-sm font-semibold">Medio de pago</legend>
        <div class="grid grid-cols-3 gap-2">
          <label
            v-for="(texto, clave) in MEDIOS_PAGO"
            :key="clave"
            class="flex cursor-pointer items-center justify-center gap-2 rounded-lg border px-3 py-2.5 text-sm font-semibold"
            :class="medio === clave ? 'border-plum-600 bg-plum-100 text-plum-700' : 'border-mist-200'"
          >
            <input v-model="medio" type="radio" name="medio-pago" :value="clave" class="sr-only" />
            {{ texto }}
          </label>
        </div>
      </fieldset>

      <fieldset v-if="conTransferencia">
        <legend class="mb-1.5 text-sm font-semibold">¿Por dónde pagó?</legend>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
          <label
            v-for="(texto, clave) in CANALES_TRANSFERENCIA"
            :key="clave"
            class="flex cursor-pointer items-center justify-center rounded-lg border px-2 py-2.5 text-sm font-semibold"
            :class="canal === clave ? 'border-plum-600 bg-plum-100 text-plum-700' : 'border-mist-200'"
          >
            <input v-model="canal" type="radio" name="canal-transferencia" :value="clave" class="sr-only" />
            {{ texto }}
          </label>
        </div>
      </fieldset>

      <div v-if="medio === 'mixto'">
        <label for="valor-transferencia" class="mb-1.5 block text-sm font-semibold">Parte por transferencia</label>
        <input id="valor-transferencia" v-model="transferencia" type="number" min="0" step="any" inputmode="decimal" class="campo text-xl" />
      </div>

      <div v-if="medio !== 'transferencia'">
        <label for="pago" class="mb-1.5 block text-sm font-semibold">
          {{ medio === 'mixto' ? `Efectivo recibido (faltan ${formatoMoneda(calculo.efectivoNecesario)})` : 'Pago del cliente' }}
        </label>
        <input
          id="pago"
          v-model="pago"
          type="number"
          min="0"
          step="any"
          inputmode="decimal"
          class="campo text-xl"
          autofocus
          :aria-invalid="!!calculo.error"
          aria-describedby="cambio-pago"
        />
      </div>

      <p id="cambio-pago" class="text-lg font-semibold" :class="calculo.error ? 'text-crimson-700' : 'text-jade-700'">
        <template v-if="calculo.error">{{ calculo.error }}</template>
        <template v-else-if="medio === 'transferencia'">El cliente transfiere {{ formatoMoneda(calculo.transferencia) }}.</template>
        <template v-else>Cambio: {{ formatoMoneda(calculo.cambio) }}</template>
      </p>

      <div v-if="conTransferencia" class="space-y-3 rounded-xl border border-honey-700/30 bg-honey-100 p-4 text-sm text-honey-700">
        <p v-if="!canal">Elige por dónde pagó el cliente.</p>
        <p v-else-if="validaSolo(canal)">
          La venta queda <span class="font-bold">esperando la notificación de Bancolombia</span> por
          {{ formatoMoneda(calculo.transferencia) }}; se valida sola y suena un aviso.
          <span class="font-bold">Entrega la mercancía solo cuando el pago aparezca validado.</span>
        </p>
        <p v-else>
          {{ nombreCanal }} no envía notificación al sistema: <span class="font-bold">un encargado debe verificar el pago en {{ nombreCanal }}</span>
          y validarlo en «Pagos por transferencia». <span class="font-bold">Entrega la mercancía solo cuando aparezca validado.</span>
        </p>
        <div>
          <label for="comprobante" class="mb-1 block font-semibold">Foto del comprobante (obligatoria)</label>
          <input id="comprobante" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" required class="block w-full text-ink-900" aria-describedby="ayuda-comprobante" @change="alElegirArchivo" />
          <p id="ayuda-comprobante" class="mt-1 text-xs">Con ella se comparan el valor, la hora y la referencia contra la notificación. Sin foto el pago no se valida.</p>
        </div>
        <p v-if="faltaTransferencia" class="font-semibold text-crimson-700">{{ faltaTransferencia }}</p>
      </div>

      <fieldset v-if="requiereAutorizacion" class="space-y-3 rounded-xl border border-honey-700/30 bg-honey-100 p-4">
        <legend class="px-1 text-sm font-bold text-honey-700">Requiere autorización de un administrador</legend>
        <ul class="space-y-0.5 text-sm text-honey-700">
          <li v-for="p in productosBajoMinimo" :key="p.id_producto ?? p.nombre_producto">
            {{ p.nombre_producto }} a {{ formatoMoneda(p.precio_final_unitario) }} por unidad está por debajo del valor mínimo.
          </li>
        </ul>
        <div class="grid gap-3 sm:grid-cols-2">
          <div>
            <label for="autoriza-usuario" class="mb-1.5 block text-sm font-semibold">Usuario</label>
            <input id="autoriza-usuario" v-model="usuario" type="text" class="campo bg-white" autocomplete="off" />
          </div>
          <div>
            <label for="autoriza-clave" class="mb-1.5 block text-sm font-semibold">Contraseña</label>
            <input id="autoriza-clave" v-model="contrasena" type="password" class="campo bg-white" autocomplete="new-password" />
          </div>
        </div>
      </fieldset>

      <p v-if="error" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm font-semibold text-crimson-700">
        {{ error }}
      </p>
    </form>

    <template #pie>
      <template v-if="resultado">
        <button type="button" class="btn-primario" autofocus @click="emit('cerrar')">Nueva venta</button>
      </template>
      <template v-else>
        <button type="button" class="btn-secundario" :disabled="cobrando" @click="cerrar">Volver</button>
        <button type="submit" form="form-cobro" class="btn-primario" :disabled="!puedeCobrar">
          {{ cobrando ? 'Cobrando…' : conTransferencia ? 'Registrar y esperar el pago' : 'Confirmar cobro' }}
        </button>
      </template>
    </template>
  </ModalDialog>
</template>
