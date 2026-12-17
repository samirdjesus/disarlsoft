// Comprobante de transferencia frente a la notificación del banco (lógica pura, probada en
// tests/comprobante.test.js). La comparación la hace el servidor (ComparadorComprobante); aquí solo
// se muestra y se preparan los datos escritos a mano. Nunca valida: siempre confirma una persona.

export const ESTADOS_CAMPO = {
  coincide: { simbolo: '✓', texto: 'Coincide', tono: 'jade' },
  no_coincide: { simbolo: '✗', texto: 'No coincide', tono: 'crimson' },
  sin_dato: { simbolo: '–', texto: 'Sin dato', tono: 'mist' },
}

export const NOMBRES_CAMPO = {
  valor: 'Valor',
  hora: 'Fecha y hora',
  cuenta: 'Cuenta destino',
  referencia: 'Referencia',
  pagador: 'Quien paga',
}

export const RESULTADOS = {
  consistente: { texto: 'Coincide con el comprobante', tono: 'jade' },
  inconsistente: { texto: 'No coincide con el comprobante', tono: 'crimson' },
  insuficiente: { texto: 'Sin datos para comparar', tono: 'mist' },
}

export const ESTADOS_LECTURA = {
  leido: 'Leído de la foto',
  manual: 'Escrito a mano',
  sin_datos: 'La foto se leyó, pero no se reconocieron los datos',
  error: 'No se pudo leer la foto',
}

/**
 * Notificación que queda marcada al abrir: la sugerida por el comprobante; si no hay, la única
 * firmada del valor exacto; si no, ninguna.
 */
export function elegirInicial(comparacion, valorPago) {
  if (comparacion?.sugerida) return comparacion.sugerida
  const exactas = (comparacion?.candidatas ?? []).filter((c) => c.firma_valida && Number(c.notificacion?.valor) === Number(valorPago))
  return exactas.length === 1 ? exactas[0].id : ''
}

const MAYUS = (t) => String(t ?? '').trim()

// "$ 299.000" o "299000" → 299000 (en Colombia el punto separa miles; la coma, decimales)
export function leerValor(texto) {
  const limpio = MAYUS(texto).replace(/[$\s]/g, '')
  if (limpio === '') return null
  if (!/^\d{1,3}(\.\d{3})*(,\d{1,2})?$|^\d+(,\d{1,2})?$/.test(limpio)) return NaN
  return Number(limpio.replace(/\./g, '').replace(',', '.'))
}

/**
 * Datos escritos a mano → lo que se envía al servidor, o el error para mostrar.
 * @returns {{ datos: object|null, error: string }}
 */
export function prepararDatosManuales({ valor, fecha, hora, referencia, cuenta } = {}) {
  const v = leerValor(valor)
  if (Number.isNaN(v) || v === 0) return { datos: null, error: 'Escribe el valor como aparece en el comprobante, por ejemplo 299.000.' }

  const ref = MAYUS(referencia).replace(/[\s-]/g, '').toUpperCase()
  if (ref && !/^[A-Z0-9]{1,40}$/.test(ref)) return { datos: null, error: 'La referencia solo lleva letras y números.' }

  const c = MAYUS(cuenta).replace(/\D/g, '')
  if (MAYUS(cuenta) && (c.length < 3 || c.length > 6)) return { datos: null, error: 'De la cuenta destino escribe solo los últimos 3 a 6 dígitos.' }

  const f = MAYUS(fecha)
  const h = MAYUS(hora)
  if (h && !/^([01]\d|2[0-3]):[0-5]\d$/.test(h)) return { datos: null, error: 'Escribe la hora como 09:58 (24 horas).' }

  const datos = {
    valor: v,
    fecha: f || null,
    hora: h || null,
    referencia: ref || null,
    cuenta_destino: c || null,
  }
  if (Object.values(datos).every((x) => x === null)) return { datos: null, error: 'Escribe al menos un dato del comprobante.' }

  return { datos, error: '' }
}

// Formulario a mano a partir de lo que ya se leyó (para corregirlo)
export function formularioDesde(datos) {
  return {
    valor: datos?.valor ? new Intl.NumberFormat('es-CO', { maximumFractionDigits: 2 }).format(datos.valor) : '',
    fecha: datos?.fecha ?? '',
    hora: datos?.hora ?? '',
    referencia: datos?.referencia ?? '',
    cuenta: datos?.cuenta_destino ?? '',
  }
}
