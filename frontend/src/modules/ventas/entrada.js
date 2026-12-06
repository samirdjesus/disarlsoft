// Interpreta lo que se escribe (o escanea) en el cuadro de búsqueda de productos.
//
//   "7701234567890"     → código de barras, 1 unidad
//   "3*7701234567890"   → 3 unidades de ese código
//   "2 x shampoo"       → 2 unidades de lo que se busque
//   "shampoo"           → búsqueda por nombre

const CON_CANTIDAD = /^\s*(\d+(?:[.,]\d+)?)\s*[*xX]\s*(\S.*)$/

export function analizarEntrada(texto) {
  const limpio = String(texto ?? '').trim()
  const m = CON_CANTIDAD.exec(limpio)

  const cantidad = m ? Number(m[1].replace(',', '.')) : null
  const termino = (m ? m[2] : limpio).trim()

  return {
    cantidad: cantidad !== null && cantidad > 0 ? cantidad : null,
    termino,
    // Los códigos de barras (EAN, UPC) son solo dígitos y de 6 o más. Una palabra como
    // "shampoo" es una búsqueda por nombre, no un código.
    esCodigo: /^\d{6,}$/.test(termino),
  }
}