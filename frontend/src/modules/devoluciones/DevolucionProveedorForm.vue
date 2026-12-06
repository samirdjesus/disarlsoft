<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useAuthStore } from '@/stores/auth'
import { formatoMoneda, formatoNumero } from '@/utils/formato'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import FormField from '@/components/ui/FormField.vue'
import { analizarEntrada } from '@/modules/ventas/entrada'
import SelectorAlmacen from '@/modules/inventario/SelectorAlmacen.vue'
import SelectorProveedor from '@/modules/compras/SelectorProveedor.vue'
import BuscadorProductoCompra from '@/modules/compras/BuscadorProductoCompra.vue'
import { productosProveedor } from '@/modules/compras/api'
import { listarMotivos, registrarDevolucionProveedor } from './api'
import { detallesDevolucionProveedor } from './devoluciones'

// Devolver mercancía a un proveedor: solo sus productos, cada uno con su motivo.
// Las existencias salen al registrar y nunca quedan negativas.

const emit = defineEmits(['volver', 'registrada'])
const auth = useAuthStore()

const idAlmacen = ref(auth.almacenActivo?.id_almacen ?? '')
const idProveedor = ref('')
const observaciones = ref('')
const renglones = ref([])
const motivos = ref([])
const motivoPorDefecto = ref('')
const error = ref('')

onMounted(async () => {
  try {
    motivos.value = await listarMotivos()
  } catch (e) {
    error.value = mensajeError(e)
  }
})

// Los productos son del proveedor y las existencias del almacén: si cambia alguno, se empieza de nuevo
watch([idProveedor, idAlmacen], () => (renglones.value = []))

function agregar(p, cantidad = 1) {
  const r = renglones.value.find((x) => x.id_producto === p.id_producto)
  if (r) r.cantidad = Number(r.cantidad || 0) + cantidad
  else renglones.value.unshift({ id_producto: p.id_producto, cod_producto: p.cod_producto, nombre_producto: p.nombre_producto, stock_actual: Number(p.stock_actual) || 0, costo: Number(p.costo) || 0, cantidad, id_motivo: motivoPorDefecto.value })
}

// Lector: cada lectura suma 1 ("12*código" suma 12)
const lectura = ref('')
const errorLectura = ref('')
async function alLeer() {
  const { termino, cantidad } = analizarEntrada(lectura.value)
  lectura.value = ''
  errorLectura.value = ''
  if (!termino) return
  try {
    const [p] = await productosProveedor({ id_proveedor: idProveedor.value, id_almacen: idAlmacen.value, codigo: termino })
    if (p) agregar(p, cantidad ?? 1)
    else errorLectura.value = `No hay un producto activo de este proveedor con el código ${termino}.`
  } catch (e) {
    errorLectura.value = mensajeError(e)
  }
}

const total = computed(() => renglones.value.reduce((s, r) => s + (Number(r.cantidad) || 0) * r.costo, 0))
const unidades = computed(() => renglones.value.reduce((s, r) => s + (Number(r.cantidad) || 0), 0))

const confirmando = ref(false)
const enviando = ref(false)
const errorEnvio = ref('')

function revisar() {
  errorEnvio.value = ''
  const { error: e } = detallesDevolucionProveedor(renglones.value)
  if (e) errorEnvio.value = e
  else confirmando.value = true
}

async function registrar() {
  enviando.value = true
  errorEnvio.value = ''
  try {
    const d = await registrarDevolucionProveedor({
      id_proveedor: idProveedor.value,
      id_almacen: idAlmacen.value,
      observaciones: observaciones.value.trim() || null,
      detalles: detallesDevolucionProveedor(renglones.value).detalles,
    })
    confirmando.value = false
    emit('registrada', d)
  } catch (e) {
    errorEnvio.value = mensajeError(e)
    confirmando.value = false
  } finally {
    enviando.value = false
  }
}
</script>

<template>
  <div>
    <button type="button" class="text-sm font-semibold text-plum-600 hover:text-plum-700" @click="emit('volver')">← Volver a las devoluciones</button>
    <h1 class="mt-3 text-3xl font-bold tracking-tight">Nueva devolución a proveedor</h1>
    <p class="mt-1.5 max-w-2xl text-mist-600">La mercancía sale de las existencias al registrar. Indica el motivo de cada producto.</p>

    <p v-if="error" role="alert" class="mt-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ error }}</p>

    <div class="mt-6 grid gap-3 sm:grid-cols-3">
      <SelectorProveedor id="devp-proveedor" v-model="idProveedor" />
      <SelectorAlmacen v-if="auth.almacenes.length > 1" id="devp-almacen" v-model="idAlmacen" />
      <FormField id="devp-motivo" etiqueta="Motivo para los que agregue" ayuda="Se puede cambiar en cada producto.">
        <select id="devp-motivo" v-model="motivoPorDefecto" class="campo" aria-describedby="devp-motivo-ayuda">
          <option value="">Elegir en cada producto</option>
          <option v-for="m in motivos" :key="m.id_motivo" :value="m.id_motivo">{{ m.nombre }}</option>
        </select>
      </FormField>
    </div>

    <section v-if="idProveedor && idAlmacen" class="mt-6 rounded-xl border border-plum-600/30 bg-plum-100 p-5" aria-labelledby="titulo-devp">
      <h2 id="titulo-devp" class="font-bold">Agregar productos</h2>
      <div class="mt-3 grid gap-4 lg:grid-cols-2">
        <form @submit.prevent="alLeer">
          <label for="devp-lector" class="mb-1.5 block text-sm font-semibold">Lector de código de barras</label>
          <div class="flex gap-2">
            <input id="devp-lector" v-model="lectura" type="text" class="campo min-w-0 flex-1" placeholder="Escanea (suma 1; «12*código» suma 12)" autocomplete="off" />
            <button type="submit" class="btn-primario">Sumar</button>
          </div>
          <p v-if="errorLectura" role="alert" class="mt-1 text-sm text-crimson-700">{{ errorLectura }}</p>
        </form>
        <BuscadorProductoCompra :id-proveedor="Number(idProveedor)" :id-almacen="Number(idAlmacen)" @elegir="(p) => agregar(p)" />
      </div>
    </section>

    <div v-if="renglones.length" class="mt-6 overflow-x-auto rounded-xl border border-mist-200 bg-white">
      <table class="w-full text-left text-sm">
        <thead class="border-b border-mist-200 bg-mist-100 text-mist-600">
          <tr>
            <th scope="col" class="px-4 py-3 font-semibold">Producto</th>
            <th scope="col" class="px-4 py-3 text-right font-semibold">Existencias</th>
            <th scope="col" class="px-4 py-3 text-right font-semibold">Cantidad</th>
            <th scope="col" class="px-4 py-3 font-semibold">Motivo</th>
            <th scope="col" class="px-4 py-3 text-right font-semibold">Costo ref.</th>
            <th scope="col" class="px-4 py-3"><span class="sr-only">Quitar</span></th>
          </tr>
        </thead>
        <tbody class="divide-y divide-mist-100">
          <tr v-for="r in renglones" :key="r.id_producto">
            <td class="px-4 py-2.5">
              <p class="font-semibold">{{ r.nombre_producto }}</p>
              <p class="text-xs text-mist-600">{{ r.cod_producto }}</p>
            </td>
            <td class="whitespace-nowrap px-4 py-2.5 text-right" :class="{ 'font-semibold text-crimson-700': Number(r.cantidad) > r.stock_actual }">{{ formatoNumero(r.stock_actual) }}</td>
            <td class="px-4 py-2.5 text-right">
              <label :for="`devp-cant-${r.id_producto}`" class="sr-only">Cantidad de {{ r.nombre_producto }}</label>
              <input :id="`devp-cant-${r.id_producto}`" v-model="r.cantidad" type="number" min="0.01" step="any" inputmode="decimal" class="campo ml-auto w-24 py-1.5 text-right" />
            </td>
            <td class="px-4 py-2.5">
              <label :for="`devp-mot-${r.id_producto}`" class="sr-only">Motivo de {{ r.nombre_producto }}</label>
              <select :id="`devp-mot-${r.id_producto}`" v-model="r.id_motivo" class="campo py-1.5" :aria-invalid="!r.id_motivo">
                <option value="" disabled>Elige</option>
                <option v-for="m in motivos" :key="m.id_motivo" :value="m.id_motivo">{{ m.nombre }}</option>
              </select>
            </td>
            <td class="whitespace-nowrap px-4 py-2.5 text-right">{{ formatoMoneda((Number(r.cantidad) || 0) * r.costo) }}</td>
            <td class="whitespace-nowrap px-4 py-2.5 text-right">
              <button type="button" class="font-semibold text-crimson-700" @click="renglones = renglones.filter((x) => x.id_producto !== r.id_producto)">
                Quitar<span class="sr-only"> {{ r.nombre_producto }}</span>
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <div v-if="renglones.length" class="mt-4 max-w-2xl">
      <FormField id="devp-obs" etiqueta="Observaciones (opcional)" ayuda="Por ejemplo, guía del transportador o con quién se acordó la devolución.">
        <input id="devp-obs" v-model="observaciones" type="text" maxlength="300" class="campo" aria-describedby="devp-obs-ayuda" />
      </FormField>
    </div>

    <div class="sticky bottom-0 mt-4 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-mist-200 bg-white px-5 py-4 shadow-sm">
      <p class="text-sm" aria-live="polite">{{ renglones.length }} producto(s) · {{ formatoNumero(unidades) }} unidades · costo ref. <span class="font-bold">{{ formatoMoneda(total) }}</span></p>
      <div class="flex flex-wrap items-center gap-3">
        <p v-if="errorEnvio" role="alert" class="text-sm font-semibold text-crimson-700">{{ errorEnvio }}</p>
        <button type="button" class="btn-primario" :disabled="!renglones.length" @click="revisar">Registrar devolución</button>
      </div>
    </div>

    <ModalDialog :abierto="confirmando" titulo="Registrar devolución a proveedor" ancho="max-w-md" @cerrar="!enviando && (confirmando = false)">
      <p class="text-sm">
        Salen <span class="font-bold">{{ formatoNumero(unidades) }}</span> unidades ({{ renglones.length }} producto(s)) de las existencias.
        No se puede deshacer; quedan en Movimientos con la referencia DEVPROV.
      </p>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="confirmando = false">Volver</button>
        <button type="button" class="btn-primario" :disabled="enviando" @click="registrar">{{ enviando ? 'Registrando…' : 'Sí, registrar' }}</button>
      </template>
    </ModalDialog>
  </div>
</template>
