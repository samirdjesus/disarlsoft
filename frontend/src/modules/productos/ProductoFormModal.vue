<script setup>
import { computed, reactive, ref, watch } from 'vue'
import { mensajeError } from '@/api/http'
import { useCatalogosStore } from '@/stores/catalogos'
import { aDecimal, aPorcentaje } from '@/utils/formato'
import FormField from '@/components/ui/FormField.vue'
import ModalDialog from '@/components/ui/ModalDialog.vue'
import { actualizarProducto, crearProducto } from './api'

const props = defineProps({
  abierto: { type: Boolean, default: false },
  producto: { type: Object, default: null }, // null = producto nuevo
})
const emit = defineEmits(['cerrar', 'guardado'])

const catalogos = useCatalogosStore()

const vacio = () => ({
  cod_producto: '',
  codigo_proveedor: '',
  nombre_producto: '',
  tam_producto: '',
  ref_producto: '',
  id_proveedor: '',
  id_marca: '',
  id_linea: '',
  precio_lista: '',
  impuesto: '',
  utilidad: '',
  descuentopf: '',
  descuentopp: '',
  valor_descuento: '',
  docena: 12,
  val_min: '',
})

const form = reactive(vacio())
const errores = ref({})
const errorGeneral = ref('')
const guardando = ref(false)
const refNombre = ref(null)

const esNuevo = computed(() => !props.producto)

// Al abrir el formulario se parte de los datos del producto (o de un formulario limpio)
watch(
  () => props.abierto,
  (abierto) => {
    if (!abierto) return
    errores.value = {}
    errorGeneral.value = ''
    Object.assign(form, vacio())

    const p = props.producto
    if (!p) return
    Object.assign(form, {
      cod_producto: p.cod_producto,
      codigo_proveedor: p.codigo_proveedor ?? '',
      nombre_producto: p.nombre_producto,
      tam_producto: p.tam_producto ?? '',
      ref_producto: p.ref_producto ?? '',
      id_proveedor: p.id_proveedor,
      id_marca: p.id_marca ?? '',
      id_linea: p.id_linea ?? '',
      precio_lista: Number(p.precio_lista),
      impuesto: aPorcentaje(p.impuesto),
      utilidad: aPorcentaje(p.utilidad),
      descuentopf: aPorcentaje(p.descuentopf),
      descuentopp: aPorcentaje(p.descuentopp),
      valor_descuento: Number(p.valor_descuento),
      docena: p.docena,
      val_min: p.val_min === null ? '' : Number(p.val_min),
    })
  },
)

// Si el proveedor del producto fue desactivado, no está en la lista; se agrega para que se vea
const opcionesProveedor = computed(() => {
  const lista = catalogos.proveedores
  const actual = props.producto?.proveedor
  return actual && !lista.some((p) => p.id_proveedor === actual.id_proveedor) ? [...lista, actual] : lista
})

const error = (campo) => errores.value[campo]?.[0] ?? ''
const describe = (campo) => (error(campo) ? `${campo}-error` : undefined)

// El lector de código de barras termina con Enter: en vez de enviar el formulario, pasa al nombre
function alTerminarCodigo() {
  refNombre.value?.focus()
}

function construirDatos() {
  return {
    id_proveedor: form.id_proveedor,
    id_marca: form.id_marca || null,
    id_linea: form.id_linea || null,
    cod_producto: form.cod_producto.trim(),
    codigo_proveedor: form.codigo_proveedor.trim() || null,
    nombre_producto: form.nombre_producto.trim(),
    tam_producto: form.tam_producto.trim() || null,
    ref_producto: form.ref_producto.trim() || null,
    precio_lista: Number(form.precio_lista),
    impuesto: aDecimal(form.impuesto),
    utilidad: aDecimal(form.utilidad),
    descuentopf: aDecimal(form.descuentopf),
    descuentopp: aDecimal(form.descuentopp),
    valor_descuento: Number(form.valor_descuento || 0),
    docena: Number(form.docena || 12),
    val_min: form.val_min === '' ? null : Number(form.val_min),
  }
}

async function guardar() {
  errores.value = {}
  errorGeneral.value = ''
  guardando.value = true

  try {
    const datos = construirDatos()
    const guardado = esNuevo.value
      ? await crearProducto(datos)
      : await actualizarProducto(props.producto.id_producto, datos)
    emit('guardado', guardado, esNuevo.value)
  } catch (e) {
    if (e.response?.status === 422 && e.response.data?.errors) {
      errores.value = e.response.data.errors
      errorGeneral.value = 'Revisa los campos marcados.'
    } else {
      errorGeneral.value = mensajeError(e)
    }
  } finally {
    guardando.value = false
  }
}
</script>

<template>
  <ModalDialog :abierto="abierto" :titulo="esNuevo ? 'Nuevo producto' : 'Editar producto'" ancho="max-w-3xl" @cerrar="emit('cerrar')">
    <p v-if="errorGeneral" role="alert" class="mb-5 rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">
      {{ errorGeneral }}
    </p>

    <form id="form-producto" class="space-y-7" @submit.prevent="guardar">
      <fieldset class="space-y-4">
        <legend class="mb-1 text-base font-semibold">Identificación</legend>
        <div class="grid gap-4 sm:grid-cols-2">
          <FormField id="cod_producto" etiqueta="Código de barras" :error="error('cod_producto')" ayuda="Escanéalo o escríbelo. Debe ser único.">
            <input
              id="cod_producto"
              v-model="form.cod_producto"
              type="text"
              class="campo"
              required
              maxlength="50"
              autocomplete="off"
              autofocus
              :aria-invalid="!!error('cod_producto')"
              :aria-describedby="describe('cod_producto')"
              @keydown.enter.prevent="alTerminarCodigo"
            />
          </FormField>
          <FormField id="codigo_proveedor" etiqueta="Código del proveedor" :error="error('codigo_proveedor')">
            <input id="codigo_proveedor" v-model="form.codigo_proveedor" type="text" class="campo" maxlength="50" autocomplete="off" :aria-describedby="describe('codigo_proveedor')" />
          </FormField>
        </div>
        <FormField id="nombre_producto" etiqueta="Nombre del producto" :error="error('nombre_producto')">
          <input
            id="nombre_producto"
            ref="refNombre"
            v-model="form.nombre_producto"
            type="text"
            class="campo"
            required
            maxlength="150"
            autocomplete="off"
            :aria-invalid="!!error('nombre_producto')"
            :aria-describedby="describe('nombre_producto')"
          />
        </FormField>
        <div class="grid gap-4 sm:grid-cols-2">
          <FormField id="tam_producto" etiqueta="Presentación o tamaño" :error="error('tam_producto')" ayuda="Por ejemplo 400 ml o 1 kg.">
            <input id="tam_producto" v-model="form.tam_producto" type="text" class="campo" maxlength="50" autocomplete="off" :aria-describedby="describe('tam_producto')" />
          </FormField>
          <FormField id="ref_producto" etiqueta="Referencia" :error="error('ref_producto')">
            <input id="ref_producto" v-model="form.ref_producto" type="text" class="campo" maxlength="50" autocomplete="off" :aria-describedby="describe('ref_producto')" />
          </FormField>
        </div>
      </fieldset>

      <fieldset class="space-y-4">
        <legend class="mb-1 text-base font-semibold">Clasificación</legend>
        <div class="grid gap-4 sm:grid-cols-3">
          <FormField
            id="id_proveedor"
            etiqueta="Proveedor"
            :error="error('id_proveedor')"
            :ayuda="opcionesProveedor.length === 0 ? 'No hay proveedores disponibles o no tienes permiso para verlos.' : ''"
          >
            <select id="id_proveedor" v-model.number="form.id_proveedor" class="campo" required :aria-invalid="!!error('id_proveedor')" :aria-describedby="describe('id_proveedor')">
              <option value="" disabled>Selecciona…</option>
              <option v-for="p in opcionesProveedor" :key="p.id_proveedor" :value="p.id_proveedor">{{ p.nombre_proveedor }}</option>
            </select>
          </FormField>
          <FormField id="id_marca" etiqueta="Marca" :error="error('id_marca')">
            <select id="id_marca" v-model.number="form.id_marca" class="campo" :aria-describedby="describe('id_marca')">
              <option value="">Sin marca</option>
              <option v-for="m in catalogos.marcas" :key="m.id_marcas" :value="m.id_marcas">{{ m.nombre_marca }}</option>
            </select>
          </FormField>
          <FormField id="id_linea" etiqueta="Línea" :error="error('id_linea')">
            <select id="id_linea" v-model.number="form.id_linea" class="campo" :aria-describedby="describe('id_linea')">
              <option value="">Sin línea</option>
              <option v-for="l in catalogos.lineas" :key="l.id_linea" :value="l.id_linea">{{ l.nombre_linea }}</option>
            </select>
          </FormField>
        </div>
      </fieldset>

      <fieldset class="space-y-4">
        <legend class="mb-1 text-base font-semibold">Precios y descuentos</legend>
        <div class="grid gap-4 sm:grid-cols-3">
          <FormField id="precio_lista" etiqueta="Precio de lista" :error="error('precio_lista')" ayuda="El precio del proveedor.">
            <div class="relative">
              <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-mist-600">$</span>
              <input id="precio_lista" v-model="form.precio_lista" type="number" step="any" min="0" inputmode="decimal" class="campo pl-8" required :aria-invalid="!!error('precio_lista')" :aria-describedby="describe('precio_lista')" />
            </div>
          </FormField>
          <FormField id="impuesto" etiqueta="IVA" :error="error('impuesto')" ayuda="Por ejemplo 19.">
            <div class="relative">
              <input id="impuesto" v-model="form.impuesto" type="number" step="any" min="0" max="100" inputmode="decimal" placeholder="0" class="campo pr-9" :aria-describedby="describe('impuesto')" />
              <span class="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-mist-600">%</span>
            </div>
          </FormField>
          <FormField id="utilidad" etiqueta="Utilidad" :error="error('utilidad')" ayuda="Ganancia que defines.">
            <div class="relative">
              <input id="utilidad" v-model="form.utilidad" type="number" step="any" min="0" max="500" inputmode="decimal" placeholder="0" class="campo pr-9" :aria-describedby="describe('utilidad')" />
              <span class="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-mist-600">%</span>
            </div>
          </FormField>
          <FormField id="descuentopf" etiqueta="Descuento pie de factura" :error="error('descuentopf')">
            <div class="relative">
              <input id="descuentopf" v-model="form.descuentopf" type="number" step="any" min="0" max="100" inputmode="decimal" placeholder="0" class="campo pr-9" :aria-describedby="describe('descuentopf')" />
              <span class="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-mist-600">%</span>
            </div>
          </FormField>
          <FormField id="descuentopp" etiqueta="Descuento pronto pago" :error="error('descuentopp')">
            <div class="relative">
              <input id="descuentopp" v-model="form.descuentopp" type="number" step="any" min="0" max="100" inputmode="decimal" placeholder="0" class="campo pr-9" :aria-describedby="describe('descuentopp')" />
              <span class="pointer-events-none absolute inset-y-0 right-3.5 flex items-center text-mist-600">%</span>
            </div>
          </FormField>
          <FormField id="valor_descuento" etiqueta="Descuento en valor" :error="error('valor_descuento')" ayuda="Rebaja fija en pesos.">
            <div class="relative">
              <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-mist-600">$</span>
              <input id="valor_descuento" v-model="form.valor_descuento" type="number" step="any" min="0" inputmode="decimal" placeholder="0" class="campo pl-8" :aria-describedby="describe('valor_descuento')" />
            </div>
          </FormField>
          <FormField id="docena" etiqueta="Docena" :error="error('docena')" ayuda="Es 12 salvo promoción del proveedor.">
            <input id="docena" v-model="form.docena" type="number" step="any" min="1" inputmode="decimal" class="campo" :aria-describedby="describe('docena')" />
          </FormField>
          <FormField id="val_min" etiqueta="Valor mínimo de venta" :error="error('val_min')" ayuda="No debería ser menor al costo.">
            <div class="relative">
              <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-mist-600">$</span>
              <input id="val_min" v-model="form.val_min" type="number" step="any" min="0" inputmode="decimal" class="campo pl-8" :aria-describedby="describe('val_min')" />
            </div>
          </FormField>
        </div>
      </fieldset>
    </form>

    <template #pie>
      <button type="button" class="btn-secundario" @click="emit('cerrar')">Cancelar</button>
      <button type="submit" form="form-producto" class="btn-primario" :disabled="guardando">
        {{ guardando ? 'Guardando…' : esNuevo ? 'Guardar producto' : 'Guardar cambios' }}
      </button>
    </template>
  </ModalDialog>
</template>