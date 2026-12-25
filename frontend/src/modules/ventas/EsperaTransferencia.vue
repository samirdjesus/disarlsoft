<script setup>
import { computed } from 'vue'
import { formatoMoneda } from '@/utils/formato'
import { CANALES_TRANSFERENCIA, ESTADOS_PAGO } from './pagos'

// Panel de una venta que espera la validación de su transferencia. La pantalla de venta consulta el
// estado seguido; aquí solo se muestra y se ofrecen las acciones del cajero.
// La mercancía se entrega SOLO cuando el pago aparece validado.

const props = defineProps({
  esperando: { type: Object, required: true }, // { id_pago, estado, motivo, valor, banco, tiene_comprobante, venta?: { doc_venta } }
  revisando: { type: Boolean, default: false },
  procesando: { type: Boolean, default: false },
  error: { type: String, default: '' },
  subiendoFoto: { type: Boolean, default: false },
})
const emit = defineEmits(['revisar', 'cambiar-pago', 'cerrar', 'subir-foto'])

// La foto del comprobante es obligatoria: sin ella el pago no se valida
const faltaFoto = computed(() => props.esperando.tiene_comprobante === false)
const canal = computed(() => CANALES_TRANSFERENCIA[props.esperando.banco] ?? '')
function alElegirFoto(evento) {
  const archivo = evento.target.files?.[0]
  if (archivo) emit('subir-foto', archivo)
  evento.target.value = ''
}

const estado = computed(() => ESTADOS_PAGO[props.esperando.estado] ?? ESTADOS_PAGO.pendiente)
const validado = computed(() => props.esperando.estado === 'validado')
</script>

<template>
  <section class="space-y-3" aria-live="polite" aria-labelledby="titulo-espera">
    <div v-if="validado" class="space-y-2 rounded-xl bg-jade-100 p-4 text-center text-jade-700">
      <p id="titulo-espera" class="text-lg font-bold">Pago validado: entrega la mercancía</p>
      <p v-if="esperando.venta?.doc_venta" class="text-3xl font-bold">Venta N.º {{ esperando.venta.doc_venta }}</p>
      <button type="button" class="btn-primario w-full" @click="emit('cerrar')">Listo</button>
    </div>

    <template v-else>
      <div class="rounded-xl p-4" :class="esperando.estado === 'pendiente' ? 'bg-honey-100 text-honey-700' : 'bg-crimson-100 text-crimson-700'">
        <p id="titulo-espera" class="font-bold">{{ estado.texto }}</p>
        <p v-if="esperando.valor" class="text-sm">Transferencia por {{ formatoMoneda(esperando.valor) }}<template v-if="canal"> · {{ canal }}</template></p>
        <p v-if="esperando.motivo" class="mt-2 text-sm">{{ esperando.motivo }}</p>
        <p class="mt-2 text-sm font-semibold">No entregues la mercancía hasta que el pago aparezca validado.</p>
        <p v-if="esperando.estado !== 'pendiente'" class="mt-1 text-sm">Una persona autorizada puede validarlo en «Pagos por transferencia», revisando {{ canal || 'la cuenta del banco' }}.</p>
      </div>

      <div v-if="faltaFoto" class="rounded-xl border border-crimson-700/30 bg-crimson-100 p-3 text-sm text-crimson-700">
        <label for="foto-espera" class="mb-1 block font-bold">Falta la foto del comprobante (obligatoria)</label>
        <input id="foto-espera" type="file" accept="image/jpeg,image/png,image/webp,application/pdf" class="block w-full text-ink-900" :disabled="subiendoFoto" @change="alElegirFoto" />
        <p class="mt-1 text-xs">{{ subiendoFoto ? 'Subiendo…' : 'Sin la foto el pago no se valida, aunque llegue la notificación.' }}</p>
      </div>

      <p v-if="error" role="alert" class="rounded-lg bg-crimson-100 px-3 py-2 text-sm text-crimson-700">{{ error }}</p>

      <button type="button" class="btn-primario w-full" :disabled="revisando || procesando" @click="emit('revisar')">
        {{ revisando ? 'Revisando…' : 'Revisar ahora' }}
      </button>
      <button type="button" class="btn-secundario w-full" :disabled="procesando" @click="emit('cambiar-pago')">
        Cambiar la forma de pago
      </button>
      <p class="text-center text-xs text-mist-600">Se revisa sola cada pocos segundos. Puedes atender otras ventas mientras tanto.</p>
    </template>
  </section>
</template>
