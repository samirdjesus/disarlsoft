// Lógica pura de Cambio de embalaje (sin Vue ni red), probada en tests/embalajes.test.js.
// Copia para mostrar de backend/app/Services/Embalaje.php: el servidor es quien calcula y aplica.

export const SENTIDOS = {
  desarmar: { texto: 'Desarmar', ayuda: 'De un empaque grande salen unidades' },
  armar: { texto: 'Armar', ayuda: 'Con unidades se arma un empaque grande' },
}

const redondear = (n) => Math.round((Number(n) + Number.EPSILON) * 100) / 100

// Lo que sale y entra al convertir N padres (null si los datos no sirven)
export function calcularConversion(sentido, factor, cantidadPadre) {
  const f = Number(factor)
  const n = Number(cantidadPadre)
  if (!SENTIDOS[sentido] || !(f > 0) || !(n > 0)) return null
  const padre = redondear(n)
  const hijo = redondear(padre * f)
  const signo = sentido === 'desarmar' ? 1 : -1
  return { cantidad_padre: padre, cantidad_hijo: hijo, delta_padre: -signo * padre, delta_hijo: signo * hijo }
}

// Cuántos padres se pueden convertir como máximo con las existencias actuales
export function maximoConvertible(relacion, sentido) {
  const factor = Number(relacion?.factor_conversion)
  if (!(factor > 0)) return 0
  if (sentido === 'desarmar') return Math.max(0, Math.floor((Number(relacion.stock_padre) || 0) * 100) / 100)
  return Math.max(0, Math.floor(((Number(relacion.stock_hijo) || 0) / factor) * 100 + 1e-9) / 100)
}

// Texto corto de la relación: "1 Caja = 12 Unidad"
export function describirRelacion(r) {
  return `1 ${r?.producto_padre?.nombre_producto ?? '—'} = ${Number(r?.factor_conversion) || 0} × ${r?.producto_hijo?.nombre_producto ?? '—'}`
}
