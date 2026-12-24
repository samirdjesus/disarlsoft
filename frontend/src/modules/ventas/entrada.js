// Interpreta lo que se escribe (o escanea) en el cuadro de búsqueda de productos.
//
//   "7701234567890"     → código de barras, 1 unidad
//   "3*7701234567890"   → 3 unidades de ese código (siempre enteras: "2,5*…" da un aviso)
//   "2 x shampoo"       → 2 unidades de lo que se busque
//   "shampoo"           → búsqueda por nombre

import { DESCUENTOS_CARRITO, DESCUENTOS_LINEA } from './precios.js'

// Se reconoce también una cantidad con decimales, pero solo para avisar: en ventas las cantidades son enteras
const CON_CANTIDAD = /^\s*(\d+(?:[.,]\d+)?)\s*[*xX]\s*(\S.*)$/

export const ERROR_CANTIDAD = 'Las cantidades van sin decimales: escribe, por ejemplo, 3*código.'

export function analizarEntrada(texto) {
  const limpio = String(texto ?? '').trim()
  const m = CON_CANTIDAD.exec(limpio)

  const cantidad = m ? Number(m[1].replace(',', '.')) : null
  const termino = (m ? m[2] : limpio).trim()
  const valida = cantidad !== null && Number.isInteger(cantidad) && cantidad > 0

  return {
    cantidad: valida ? cantidad : null,
    error: m && !valida ? ERROR_CANTIDAD : '',
    termino,
    // Los códigos de barras (EAN, UPC) son solo dígitos y de 6 o más. Una palabra como
    // "shampoo" es una búsqueda por nombre, no un código.
    esCodigo: /^\d{6,}$/.test(termino),
  }
}
// Códigos de barras de descuento (Code 128 impreso en tarjetas):
//   "DTOL10" → 10 % al último producto agregado      "DTOL00" → le quita el descuento
//   "DTOC05" →  5 % a toda la venta                   "DTOC00" → le quita el descuento
// Solo letras y números: un producto (solo dígitos) o una cantidad ("3*código") nunca se confunden con estos.
// Mayúsculas o minúsculas da igual (el lector puede enviarlas distinto según el Bloq Mayús).
// El servidor vuelve a validar el porcentaje y pide autorización si la venta queda bajo el valor mínimo.
const CODIGO_DESCUENTO = /^DTO([LC])(\d{2})$/i

export function analizarCodigoDescuento(texto) {
  const m = CODIGO_DESCUENTO.exec(String(texto ?? '').trim())
  if (!m) return null
  const ambito = m[1].toUpperCase() === 'L' ? 'linea' : 'venta'
  const pct = Number(m[2])
  const permitidos = ambito === 'linea' ? DESCUENTOS_LINEA : DESCUENTOS_CARRITO
  if (pct !== 0 && !permitidos.includes(pct)) {
    return { ambito, pct, error: `El ${pct} % no es un descuento permitido ${ambito === 'linea' ? 'por producto' : 'para la venta'} (${permitidos.join(', ')} %).` }
  }
  return { ambito, pct }
}
