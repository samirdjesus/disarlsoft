// Fechas de las ventas. Laravel entrega fecha_venta como ISO ("2026-11-28T00:00:00.000000Z"),
// pero la fecha es la del día de la venta: se toman solo los 10 primeros caracteres para que
// la zona horaria del navegador no la corra un día.

export function fechaCorta(valor) {
  const texto = String(valor ?? '').slice(0, 10)
  const [anio, mes, dia] = texto.split('-')
  return anio && mes && dia ? `${dia}/${mes}/${anio}` : ''
}

export function horaCorta(valor) {
  return String(valor ?? '').slice(0, 5)
}

// Hoy en hora local, en el formato que usan los campos de fecha ("2026-11-28")
export function hoyISO(ahora = new Date()) {
  const dos = (n) => String(n).padStart(2, '0')
  return `${ahora.getFullYear()}-${dos(ahora.getMonth() + 1)}-${dos(ahora.getDate())}`
}