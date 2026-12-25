// Medio de pago al cobrar (lógica pura, probada en tests/pagos.test.js). Mismas reglas que el servidor
// (VentaController::cobrar), que es quien decide: aquí solo se avisa antes y se muestra el cambio.
//
//   efectivo:      el efectivo recibido cubre el total
//   transferencia: el total va por transferencia; la venta espera la notificación del banco
//   mixto:         una parte por transferencia (mayor que 0 y menor que el total) y el resto en efectivo

export const MEDIOS_PAGO = {
  efectivo: 'Efectivo',
  transferencia: 'Transferencia',
  mixto: 'Mixto',
}

export const ESTADOS_PAGO = {
  pendiente: { texto: 'Esperando la notificación del banco', corto: 'Esperando pago', tono: 'honey' },
  dudoso: { texto: 'Requiere revisión manual', corto: 'Dudoso', tono: 'crimson' },
  validado: { texto: 'Pago validado', corto: 'Validado', tono: 'jade' },
  no_validado: { texto: 'No validado', corto: 'No validado', tono: 'crimson' },
  cancelado: { texto: 'Cancelado', corto: 'Cancelado', tono: 'mist' },
}

const redondear = (n) => Math.round((Number(n) || 0) * 100) / 100
const vacio = (v) => v === '' || v === null || v === undefined

/**
 * @returns {{ transferencia: number, efectivoNecesario: number, efectivoRecibido: number, cambio: number, error: string }}
 */
export function calcularPago({ medio = 'efectivo', total, efectivo, transferencia }) {
  const t = redondear(total)
  const transferido = medio === 'transferencia' ? t : medio === 'mixto' ? redondear(transferencia) : 0
  const efectivoNecesario = redondear(t - transferido)
  const recibido = medio === 'transferencia' ? 0 : vacio(efectivo) ? NaN : redondear(efectivo)

  let error = ''
  if (medio === 'mixto' && (!(transferido > 0) || transferido >= t)) {
    error = 'La transferencia debe ser mayor que cero y menor que el total.'
  } else if (medio !== 'transferencia' && !(recibido + 0.001 >= efectivoNecesario)) {
    error = medio === 'mixto' ? 'El efectivo recibido es menor a la parte en efectivo.' : 'El pago es menor al total.'
  }

  return {
    transferencia: transferido,
    efectivoNecesario,
    efectivoRecibido: Number.isFinite(recibido) ? recibido : 0,
    cambio: Number.isFinite(recibido) ? redondear(recibido - efectivoNecesario) : 0,
    error,
  }
}

// ─── Canal de la transferencia ────────────────────────────────────
// Por dónde pagó el cliente. Misma lista que el servidor (PagoTransferencia::CANALES). Solo Bancolombia
// manda al sistema la notificación con firma: esos pagos se validan solos; los demás los valida una
// persona revisando la plataforma.
export const CANALES_TRANSFERENCIA = {
  addi: 'Addi',
  bold: 'BOLD',
  bancolombia: 'Bancolombia',
  nequi: 'Nequi',
  davivienda: 'Davivienda',
  daviplata: 'Daviplata',
}
// Todos los canales pagan a la llave de la cuenta Bancolombia: llega su notificación.
export const CANALES_AUTOMATICOS = ['addi', 'bold', 'bancolombia', 'nequi', 'davivienda', 'daviplata']
export const validaSolo = (canal) => CANALES_AUTOMATICOS.includes(canal)

// Con transferencia o mixto hay que elegir el canal y adjuntar la foto del comprobante (obligatoria:
// con ella se compara contra la notificación). Devuelve el error para mostrar o ''.
export function faltaParaTransferencia({ medio = 'efectivo', canal = '', comprobante = null } = {}) {
  if (medio === 'efectivo') return ''
  if (!CANALES_TRANSFERENCIA[canal]) return 'Elige por dónde pagó el cliente.'
  if (!comprobante) return 'Adjunta la foto del comprobante de la transferencia.'
  return ''
}

// ¿El pago acaba de quedar validado? (para sonar una sola vez, no en cada consulta)
export const recienValidado = (anterior, nuevo) => anterior !== 'validado' && nuevo === 'validado'
