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
import { abrirComprobante, compararComprobante, guardarDatosComprobante, leerComprobanteDeNuevo, rechazarPago, revisarTransferencias, validarPago } from './api'
import { CANALES_TRANSFERENCIA, ESTADOS_PAGO, validaSolo } from './pagos'
import { ESTADOS_CAMPO, ESTADOS_LECTURA, NOMBRES_CAMPO, RESULTADOS, elegirInicial, formularioDesde, prepararDatosManuales } from './comprobante'

// Pagos por transferencia. Los que se validan solos con la notificación del banco no requieren nada;
// aquí se atienden los dudosos, los pendientes que tardan y los no validados: quien tiene permiso
// revisa la cuenta en el banco y valida o rechaza con una nota. Nadie valida lo que registró él mismo
// (salvo un administrador): el servidor lo exige.

const auth = useAuthStore()
const { aviso, errorAccion, avisar } = useAvisos(8000)
const puedeAprobar = computed(() => auth.can('pagos.transferencias', 'aprobar'))

const listado = useListado('pagos-transferencia', { estado: 'dudoso', canal: '', id_almacen: '', fecha_desde: '', fecha_hasta: '' })
const { filas, pagina, ultimaPagina, total, cargando, error, filtros } = listado
watch(() => [filtros.canal, filtros.id_almacen, filtros.fecha_desde, filtros.fecha_hasta], () => listado.aplicarFiltros())
const nombreCanal = (p) => CANALES_TRANSFERENCIA[p?.banco] ?? 'Bancolombia'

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
const comparacion = ref(null) // { lectura, candidatas: [{ id, firma_valida, notificacion, comparacion }], sugerida, avisos }
const candidatas = computed(() => comparacion.value?.candidatas ?? [])
const lectura = computed(() => comparacion.value?.lectura ?? null)
const elegida = ref('')
const errorModal = ref('')
const enviando = ref(false)
const cargandoComparacion = ref(false)

// Datos del comprobante escritos a mano (si la foto no se pudo leer o se leyó mal)
const manual = ref(null) // formulario abierto o null
const errorManual = ref('')

async function abrir(pago, accion) {
  resolviendo.value = { pago, accion }
  nota.value = ''
  elegida.value = ''
  comparacion.value = null
  manual.value = null
  errorModal.value = ''
  if (accion === 'validar') {
    await cargarComparacion(() => compararComprobante(pago.id_pago))
  }
}

// El comprobante solo sugiere: la persona revisa, elige y escribe su nota
async function cargarComparacion(pedir) {
  cargandoComparacion.value = true
  try {
    comparacion.value = await pedir()
    elegida.value = elegirInicial(comparacion.value, resolviendo.value.pago.valor)
    return true
  } catch (e) {
    errorModal.value = mensajeError(e)
    return false
  } finally {
    cargandoComparacion.value = false
  }
}

const volverALeer = () => cargarComparacion(() => leerComprobanteDeNuevo(resolviendo.value.pago.id_pago))

function abrirManual() {
  errorManual.value = ''
  manual.value = formularioDesde(lectura.value?.datos)
}

async function guardarManual() {
  const { datos, error } = prepararDatosManuales(manual.value)
  errorManual.value = error
  if (!datos) return
  errorModal.value = ''
  if (await cargarComparacion(() => guardarDatosComprobante(resolviendo.value.pago.id_pago, datos))) manual.value = null
}

// Enter en un campo compara (y no envía la validación); en los botones hace lo suyo
function enterEnManual(e) {
  if (e.target.tagName !== 'INPUT') return
  e.preventDefault()
  guardarManual()
}

const campoFecha = (d) => [d?.fecha ? fechaCorta(d.fecha) : '', d?.hora ?? ''].filter(Boolean).join(' ')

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

    <form class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-5" role="search" @submit.prevent="listado.aplicarFiltros">
      <div>
        <label for="f-estado" class="mb-1.5 block text-sm font-semibold">Estado</label>
        <select id="f-estado" v-model="filtros.estado" class="campo" @change="listado.aplicarFiltros">
          <option value="">Todos</option>
          <option v-for="(e, clave) in ESTADOS_PAGO" :key="clave" :value="clave">{{ e.corto }}</option>
        </select>
      </div>
      <div>
        <label for="f-canal" class="mb-1.5 block text-sm font-semibold">Pagó por</label>
        <select id="f-canal" v-model="filtros.canal" class="campo">
          <option value="">Todos</option>
          <option v-for="(texto, clave) in CANALES_TRANSFERENCIA" :key="clave" :value="clave">{{ texto }}</option>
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
                · {{ nombreCanal(p) }} · {{ p.venta?.doc_venta ? `Venta N.º ${p.venta.doc_venta}` : 'Venta sin cerrar' }} · {{ p.venta?.cliente?.nombre_cliente ?? 'Sin cliente' }}
              </span>
            </p>
          </div>
          <span class="rounded-full px-2.5 py-1 text-xs font-semibold" :class="CLASES_TONO[ESTADOS_PAGO[p.estado]?.tono]">{{ ESTADOS_PAGO[p.estado]?.corto }}</span>
        </div>

        <p v-if="p.motivo" class="mt-3 rounded-lg bg-mist-50 px-3 py-2 text-sm">{{ p.motivo }}</p>
        <p v-if="!p.tiene_comprobante && ['pendiente', 'dudoso', 'no_validado'].includes(p.estado)" class="mt-2 text-sm font-semibold text-crimson-700">Falta la foto del comprobante: el cajero debe subirla antes de validar.</p>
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

    <ModalDialog :abierto="!!resolviendo" :titulo="resolviendo?.accion === 'validar' ? 'Validar pago' : 'Rechazar pago'" :ancho="resolviendo?.accion === 'validar' ? 'max-w-2xl' : 'max-w-lg'" @cerrar="!enviando && (resolviendo = null)">
      <form v-if="resolviendo" id="form-resolver-pago" class="space-y-4" @submit.prevent="confirmar">
        <p class="text-sm">
          Transferencia por <span class="font-bold">{{ formatoMoneda(resolviendo.pago.valor) }}</span>
          de la venta de {{ resolviendo.pago.venta?.cliente?.nombre_cliente ?? 'un cliente sin registrar' }}.
        </p>
        <template v-if="resolviendo.accion === 'validar'">
          <p class="rounded-lg bg-honey-100 px-3 py-2 text-sm text-honey-700">
            Verifica en {{ nombreCanal(resolviendo.pago) }} que el dinero entró antes de validar. Al validar, la venta se cierra y descuenta el inventario.
          </p>
          <p v-if="!resolviendo.pago.tiene_comprobante" role="alert" class="rounded-lg bg-crimson-100 px-3 py-2 text-sm font-semibold text-crimson-700">
            Falta la foto del comprobante: no se puede validar hasta que el cajero la suba.
          </p>
          <p v-if="cargandoComparacion" role="status" class="text-sm text-mist-600">Leyendo el comprobante…</p>

          <!-- Lo que dice el comprobante (solo ayuda a decidir) -->
          <section v-else-if="comparacion" class="rounded-lg border border-mist-200 px-3 py-3 text-sm" aria-labelledby="titulo-comprobante">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <h3 id="titulo-comprobante" class="font-semibold">Comprobante</h3>
              <div class="flex flex-wrap gap-2">
                <button v-if="resolviendo.pago.tiene_comprobante" type="button" class="btn-secundario px-2.5 py-1 text-xs" @click="verComprobante(resolviendo.pago)">Ver foto</button>
                <button v-if="resolviendo.pago.tiene_comprobante" type="button" class="btn-secundario px-2.5 py-1 text-xs" @click="volverALeer">Volver a leer</button>
                <button v-if="!manual" type="button" class="btn-secundario px-2.5 py-1 text-xs" @click="abrirManual">
                  {{ lectura?.datos ? 'Corregir datos' : 'Escribir datos a mano' }}
                </button>
              </div>
            </div>

            <p v-if="!lectura?.estado" class="mt-1 text-mist-600">
              {{ resolviendo.pago.tiene_comprobante ? 'El comprobante aún no se ha leído.' : 'El cajero no subió comprobante. Puedes escribir los datos que mandó el cliente.' }}
            </p>
            <template v-else>
              <p class="mt-1 text-mist-600">{{ ESTADOS_LECTURA[lectura.estado] }}<template v-if="lectura.detalle">: {{ lectura.detalle }}</template></p>
              <dl v-if="lectura.datos" class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1">
                <template v-if="lectura.datos.valor"><dt class="text-mist-600">Valor</dt><dd class="font-semibold">{{ formatoMoneda(lectura.datos.valor) }}</dd></template>
                <template v-if="campoFecha(lectura.datos)"><dt class="text-mist-600">Fecha y hora</dt><dd>{{ campoFecha(lectura.datos) }}</dd></template>
                <template v-if="lectura.datos.referencia"><dt class="text-mist-600">Referencia</dt><dd class="font-mono">{{ lectura.datos.referencia }}</dd></template>
                <template v-if="lectura.datos.cuenta_destino"><dt class="text-mist-600">Cuenta destino</dt><dd>terminada en {{ lectura.datos.cuenta_destino }}</dd></template>
                <template v-if="lectura.datos.app"><dt class="text-mist-600">App</dt><dd>{{ lectura.datos.app }}</dd></template>
              </dl>
            </template>

            <div v-if="manual" role="group" class="mt-3 grid gap-2 sm:grid-cols-2" aria-label="Datos del comprobante" @keydown.enter="enterEnManual">
              <FormField id="cm-valor" etiqueta="Valor"><input id="cm-valor" v-model="manual.valor" inputmode="decimal" class="campo" placeholder="299.000" /></FormField>
              <FormField id="cm-referencia" etiqueta="Referencia o comprobante"><input id="cm-referencia" v-model="manual.referencia" maxlength="40" class="campo" /></FormField>
              <FormField id="cm-fecha" etiqueta="Fecha"><input id="cm-fecha" v-model="manual.fecha" type="date" class="campo" /></FormField>
              <FormField id="cm-hora" etiqueta="Hora"><input id="cm-hora" v-model="manual.hora" type="time" class="campo" /></FormField>
              <FormField id="cm-cuenta" etiqueta="Cuenta destino (últimos dígitos)"><input id="cm-cuenta" v-model="manual.cuenta" inputmode="numeric" maxlength="8" class="campo" placeholder="0331" /></FormField>
              <p v-if="errorManual" role="alert" class="text-sm text-crimson-700 sm:col-span-2">{{ errorManual }}</p>
              <div class="flex justify-end gap-2 sm:col-span-2">
                <button type="button" class="btn-secundario" @click="manual = null">Cancelar</button>
                <button type="button" class="btn-primario" :disabled="cargandoComparacion" @click="guardarManual">Comparar</button>
              </div>
            </div>

            <ul v-if="comparacion.avisos.length" class="mt-2 space-y-1">
              <li v-for="a in comparacion.avisos" :key="a" role="alert" class="rounded bg-crimson-100 px-2 py-1 text-crimson-700">{{ a }}</li>
            </ul>
          </section>

          <fieldset v-if="candidatas.length">
            <legend class="mb-1.5 text-sm font-semibold">Notificación que lo respalda (opcional)</legend>
            <label v-for="c in candidatas" :key="c.id" class="mb-1.5 flex items-start gap-2 rounded-lg border px-3 py-2 text-sm" :class="c.id === comparacion?.sugerida ? 'border-jade-500' : 'border-mist-200'">
              <input v-model="elegida" type="radio" name="notificacion" :value="c.id" class="mt-0.5 size-4 accent-plum-600" />
              <span class="min-w-0 flex-1">
                <span class="font-semibold">{{ formatoMoneda(c.notificacion.valor) }}</span> de {{ c.notificacion.pagador }} · {{ fechaHora(c.notificacion.transferencia_at) }}
                <span v-if="c.id === comparacion?.sugerida" class="ml-1 rounded-full bg-jade-100 px-2 py-0.5 text-xs font-semibold text-jade-700">Sugerida por el comprobante</span>
                <span v-if="!c.firma_valida" class="block text-xs font-semibold text-crimson-700">Sin firma válida del banco: verifica en la cuenta.</span>
                <span v-if="lectura?.datos" class="mt-1 block text-xs">
                  <span class="rounded-full px-2 py-0.5 font-semibold" :class="CLASES_TONO[RESULTADOS[c.comparacion.resultado].tono]">{{ RESULTADOS[c.comparacion.resultado].texto }}</span>
                </span>
                <span v-if="lectura?.datos" class="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-xs">
                  <span v-for="(campo, clave) in c.comparacion.campos" :key="clave" :title="campo.detalle" :class="campo.estado === 'no_coincide' ? 'text-crimson-700' : campo.estado === 'coincide' ? 'text-jade-700' : 'text-mist-600'">
                    <span aria-hidden="true">{{ ESTADOS_CAMPO[campo.estado].simbolo }}</span> {{ NOMBRES_CAMPO[clave] }}<span class="sr-only">: {{ campo.detalle }}</span>
                  </span>
                </span>
              </span>
            </label>
            <label class="flex items-center gap-2 text-sm"><input v-model="elegida" type="radio" name="notificacion" value="" class="size-4 accent-plum-600" /> Ninguna (lo verifiqué directamente en la cuenta)</label>
          </fieldset>
          <p v-else-if="comparacion && !validaSolo(resolviendo.pago.banco)" class="text-sm text-mist-600">
            Pago por {{ nombreCanal(resolviendo.pago) }}: no hay notificación del banco con qué compararlo. Compara la foto del comprobante con lo que muestra {{ nombreCanal(resolviendo.pago) }}.
          </p>
          <p v-else-if="comparacion" class="text-sm text-mist-600">No hay notificaciones del banco de un valor parecido. Verifica en la cuenta.</p>
        </template>
        <p v-else class="text-sm">El pago queda como no validado. El cajero podrá cobrar de otra forma o cancelar la venta.</p>
        <p v-if="errorModal" role="alert" class="rounded-lg bg-crimson-100 px-4 py-3 text-sm text-crimson-700">{{ errorModal }}</p>
        <FormField id="nota-pago" :etiqueta="resolviendo.accion === 'validar' ? '¿Cómo lo verificaste?' : 'Motivo del rechazo'">
          <textarea id="nota-pago" v-model="nota" rows="2" maxlength="300" class="campo"></textarea>
        </FormField>
      </form>
      <template #pie>
        <button type="button" class="btn-secundario" :disabled="enviando" @click="resolviendo = null">Cancelar</button>
        <button type="submit" form="form-resolver-pago" class="btn-primario" :disabled="enviando || (resolviendo?.accion === 'validar' && !resolviendo.pago.tiene_comprobante)">
          {{ enviando ? 'Guardando…' : resolviendo?.accion === 'validar' ? 'Sí, validar' : 'Rechazar pago' }}
        </button>
      </template>
    </ModalDialog>
  </div>
</template>
