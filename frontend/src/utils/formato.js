const moneda = new Intl.NumberFormat('es-CO', {
  style: 'currency',
  currency: 'COP',
  minimumFractionDigits: 0,
  maximumFractionDigits: 2,
})
const numero = new Intl.NumberFormat('es-CO', { maximumFractionDigits: 2 })

export const formatoMoneda = (valor) => moneda.format(Number(valor) || 0)
export const formatoNumero = (valor) => numero.format(Number(valor) || 0)

// El backend guarda los porcentajes como decimales (0.19 = 19 %); las pantallas
// muestran y piden porcentajes. Estas dos funciones hacen la conversión sin ruido de coma flotante.
export const aPorcentaje = (decimal) => Number((Number(decimal || 0) * 100).toFixed(2))
export const aDecimal = (porcentaje) => Number((Number(porcentaje || 0) / 100).toFixed(4))