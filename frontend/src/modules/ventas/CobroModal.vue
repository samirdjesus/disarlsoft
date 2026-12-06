<script setup>
import { computed, ref, watch } from 'vue'
import { formatoMoneda } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'

// Cobro de la venta: recibe lo que paga el cliente, muestra el cambio y, si algún producto va por
// debajo del valor mínimo, pide el usuario y la contraseña de un administrador.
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

const pago = ref('')
const usuario = ref('')
const contrasena = ref('')

// Cada vez que se abre, el pago arranca en el total (cliente que paga exacto = solo Enter)
watch(
  () => props.abierto,
  (abierto) => {
    if (!abierto) return
    pago.value = String(props.total)
    usuario.value = ''
    contrasena.value = ''
  },
)

const pagoNumero = computed(() => (pago.value === '' ? NaN : Number(pago.value)))
const cambio = computed(() => (Number.isFinite(pagoNumero.value) ? pagoNumero.value - props.total : 0))
const pagoInsuficiente = computed(() => !Number.isFinite(pagoNumero.value) || pagoNumero.value + 0.001 < props.total)
const faltaAutorizacion = computed(
  () => props.requiereAutorizacion && (!usuario.value.trim() || !contrasena.value),
)
const puedeCobrar = computed(() => !props.cobrando && !pagoInsuficiente.value && !faltaAutorizacion.value)

function enviar() {
  if (!puedeCobrar.value) return
  emit('confirmar', {
    pago: pagoNumero.value,
    autorizacion: props.requiereAutorizacion
      ? { nom_usuario: usuario.value.trim(), contrasena: contrasena.value }
      : null,
  })
}

// No se puede cerrar a medias mientras el servidor procesa el cobro
function cerrar() {
  if (!props.cobrando) emit('cerrar')
}
</script>

<template>
  <ModalDialog :abierto="abierto" :titulo="resultado ? 'Venta cobrada' : 'Cobrar venta'" ancho="max-w-lg" @cerrar="cerrar">
    <!-- Cobro exitoso -->
    <div v-if="resultado" class="space-y-4 text-center">
      <p class="text-sm font-semibold uppercase tracking-wide text-jade-700">Venta registrada</p>
      <p class="text-4xl font-bold">N.º {{ resultado.doc_venta }}</p>
      <div class="rounded-xl bg-mist-50 p-4">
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

      <div>
        <label for="pago" class="mb-1.5 block text-sm font-semibold">Pago del cliente</label>
        <input
          id="pago"
          v-model="pago"
          type="number"
          min="0"
          step="any"
          inputmode="decimal"
          class="campo text-xl"
          autofocus
          :aria-invalid="pagoInsuficiente"
          aria-describedby="cambio-pago"
        />
        <p id="cambio-pago" class="mt-1.5 text-lg font-semibold" :class="pagoInsuficiente ? 'text-crimson-700' : 'text-jade-700'">
          <template v-if="pagoInsuficiente">El pago es menor al total.</template>
          <template v-else>Cambio: {{ formatoMoneda(cambio) }}</template>
        </p>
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
          {{ cobrando ? 'Cobrando…' : 'Confirmar cobro' }}
        </button>
      </template>
    </template>
  </ModalDialog>
</template>