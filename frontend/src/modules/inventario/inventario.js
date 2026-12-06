// Lógica pura del módulo de Inventario (sin Vue ni red), probada en tests/inventario.test.js.

// Situación de un producto en un almacén, para la etiqueta de color de Existencias.
export function situacionExistencia(stock, minimo) {
  const actual = Number(stock) || 0
  const min = Number(minimo) || 0
  if (actual < 0) return { clave: 'negativo', texto: 'Negativo', tono: 'crimson' }
  if (actual === 0) return { clave: 'agotado', texto: 'Agotado', tono: 'crimson' }
  if (min > 0 && actual <= min) return { clave: 'bajo_minimo', texto: 'Bajo el mínimo', tono: 'honey' }
  return { clave: 'disponible', texto: 'Disponible', tono: 'jade' }
}

// Tipos de movimiento tal como los guarda el backend
export const TIPOS_MOVIMIENTO = {
  entrada: { texto: 'Entrada', signo: 1 },
  salida: { texto: 'Salida', signo: -1 },
  traslado_entrada: { texto: 'Traslado recibido', signo: 1 },
  traslado_salida: { texto: 'Traslado enviado', signo: -1 },
  ajuste_positivo: { texto: 'Ajuste (suma)', signo: 1 },
  ajuste_negativo: { texto: 'Ajuste (resta)', signo: -1 },
  embalaje_entrada: { texto: 'Cambio de embalaje (entra)', signo: 1 },
  embalaje_salida: { texto: 'Cambio de embalaje (sale)', signo: -1 },
}

export function tipoMovimiento(tipo) {
  return TIPOS_MOVIMIENTO[tipo] ?? { texto: tipo, signo: 0 }
}

// Cantidad con signo para el kardex: +5 en entradas, -5 en salidas
export function cantidadConSigno(tipo, cantidad) {
  return tipoMovimiento(tipo).signo * (Number(cantidad) || 0)
}

// De qué documento viene un movimiento, a partir de su referencia ("V-12", "AJ-3", "TOMA-4"...)
export function origenMovimiento(referencia) {
  const texto = String(referencia ?? '')
  const prefijos = [
    ['ANULACION-V-', 'Anulación de venta'],
    ['TOMA-', 'Toma física'],
    ['TRAS-', 'Traslado'],
    ['EMB-', 'Cambio de embalaje'],
    ['DEVCLI-', 'Devolución de cliente'],
    ['DEVPROV-', 'Devolución a proveedor'],
    ['AJ-', 'Ajuste'],
    ['V-', 'Venta'],
    ['FAC-', 'Compra'],
    ['NOV-', 'Novedad de compra'],
  ]
  const encontrado = prefijos.find(([p]) => texto.startsWith(p))
  return encontrado ? encontrado[1] : texto ? 'Documento' : ''
}

// Avance de una toma: porcentaje entero de productos ya contados
export function avanceToma(resumen) {
  const total = Number(resumen?.total_productos) || 0
  const contados = Number(resumen?.contados) || 0
  return total === 0 ? 0 : Math.floor((contados / total) * 100)
}

// Diferencia de un renglón de la toma: texto y tono para mostrarla
export function diferenciaConteo(diferencia) {
  if (diferencia === null || diferencia === undefined || diferencia === '') return { tono: 'mist', texto: 'Sin contar' }
  const n = Number(diferencia)
  if (n > 0) return { tono: 'jade', texto: `Sobran ${n}` }
  if (n < 0) return { tono: 'crimson', texto: `Faltan ${-n}` }
  return { tono: 'mist', texto: 'Cuadra' }
}

// Cómo quedaría el producto si se aprueba un ajuste
export function stockTrasAjuste(stockActual, tipo, cantidad) {
  const actual = Number(stockActual) || 0
  const c = Number(cantidad) || 0
  return Math.round((tipo === 'negativo' ? actual - c : actual + c) * 100) / 100
}

// Quien pidió un ajuste no lo puede aprobar ni rechazar (salvo un administrador)
export function puedeResolverAjuste(ajuste, usuario, puedeAprobar) {
  if (!ajuste || ajuste.estado !== 'pendiente' || !puedeAprobar) return false
  return !!usuario?.es_admin || ajuste.id_usuario_solicita !== usuario?.id_usuario
}

export const ESTADOS_AJUSTE = {
  pendiente: { texto: 'Pendiente', tono: 'honey' },
  aprobado: { texto: 'Aprobado', tono: 'jade' },
  rechazado: { texto: 'Rechazado', tono: 'crimson' },
  anulado: { texto: 'Anulado', tono: 'mist' },
}

// Alcance de una toma: "Completa" o "Parcial: línea X · marca Y · proveedor Z"
export function describirAlcance(toma) {
  const partes = [
    toma?.linea && `línea ${toma.linea.nombre_linea}`,
    toma?.marca && `marca ${toma.marca.nombre_marca}`,
    toma?.proveedor && `proveedor ${toma.proveedor.nombre_proveedor}`,
  ].filter(Boolean)
  return partes.length ? `Parcial: ${partes.join(' · ')}` : 'Completa'
}

export const ESTADOS_TOMA = {
  abierta: { texto: 'Abierta', tono: 'honey' },
  cerrada: { texto: 'Cerrada', tono: 'jade' },
  anulada: { texto: 'Anulada', tono: 'mist' },
}

// Clases de las etiquetas por tono (Tailwind necesita ver las clases completas)
export const CLASES_TONO = {
  jade: 'bg-jade-100 text-jade-700',
  honey: 'bg-honey-100 text-honey-700',
  crimson: 'bg-crimson-100 text-crimson-700',
  mist: 'bg-mist-100 text-mist-600',
  plum: 'bg-plum-100 text-plum-700',
}

// Nombre de archivo que manda el servidor en Content-Disposition (o uno por defecto)
export function nombreArchivo(contentDisposition, porDefecto) {
  const m = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(String(contentDisposition ?? ''))
  return m ? decodeURIComponent(m[1]) : porDefecto
}
